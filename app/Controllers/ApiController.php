<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Suppression;
use App\Models\User;
use App\Services\ApiInput;
use App\Services\ApiKeys;
use App\Services\LicenseService;

/**
 * JSON API for other websites and apps. No session, no cookies; the key is the credential.
 * Every response is JSON; errors look like {"error":{"code":"...","message":"..."}}.
 */
final class ApiController extends Controller
{
    private const RATE_PER_MINUTE = 120;
    private const MAX_BODY = 1048576;

    private int $accountId = 0;
    /** @var array<string,mixed>|null */
    private ?array $plan = null;
    private bool $unlimited = false;

    // ---------------------------------------------------------------- endpoints

    public function ping(): void
    {
        $this->authenticate();
        $this->ok(['status' => 'ok', 'time' => gmdate('Y-m-d\TH:i:s\Z')]);
    }

    public function groups(): void
    {
        $this->authenticate();
        $rows = Database::conn()->all(
            'SELECT g.id, g.name, (SELECT COUNT(*) FROM contact_group_members m WHERE m.group_id = g.id) AS contacts
               FROM contact_groups g WHERE g.user_id = ? ORDER BY g.name ASC',
            [$this->accountId]
        );
        $this->ok(['data' => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'contacts' => (int) $r['contacts']], $rows)]);
    }

    /** POST /api/v1/contacts: add or update one contact. */
    public function addContact(): void
    {
        $this->authenticate();
        [$in, $err] = ApiInput::contact($this->body());
        if ($in === null) {
            $this->fail(422, 'invalid_input', (string) $err);
        }
        $db = Database::conn();
        $email = $in['email'];

        // Resolve groups first so a bad group name changes nothing.
        $groupIds = [];
        foreach ($in['groups'] as $g) {
            $row = is_int($g)
                ? $db->one('SELECT id FROM contact_groups WHERE id = ? AND user_id = ?', [$g, $this->accountId])
                : $db->one('SELECT id FROM contact_groups WHERE name = ? AND user_id = ?', [$g, $this->accountId]);
            if (!$row) {
                $this->fail(422, 'unknown_group', 'Group ' . (is_int($g) ? '#' . $g : '"' . $g . '"') . ' does not exist. Create it in the app first.');
            }
            $groupIds[] = (int) $row['id'];
        }

        $existing = Contact::firstWhere(['user_id' => $this->accountId, 'email' => $email]);
        $created = false;
        $custom = $in['custom'];

        if ($existing === null) {
            if (!$this->unlimited && $this->plan !== null) {
                $max = (int) $this->plan['max_contacts'];
                if ($max > 0 && Contact::count(['user_id' => $this->accountId]) >= $max) {
                    $this->fail(402, 'plan_limit', "Your plan allows {$max} contacts. Upgrade or delete contacts to add more.");
                }
            }
            $sup = Suppression::lookup($this->accountId, [$email])[$email] ?? null;
            $status = $sup !== null ? (Suppression::STATUS_FOR_REASON[$sup] ?? 'blocked') : 'subscribed';
            $cf = array_filter($custom ?? [], static fn($v) => $v !== null);
            $id = Contact::insert([
                'user_id' => $this->accountId, 'email' => $email, 'status' => $status, 'source' => 'api',
                'first_name' => $in['fields']['first_name'] ?? null, 'last_name' => $in['fields']['last_name'] ?? null,
                'phone' => $in['fields']['phone'] ?? null, 'company' => $in['fields']['company'] ?? null,
                'custom_fields' => $cf ? json_encode($cf, JSON_UNESCAPED_UNICODE) : null,
            ]);
            $created = true;
            $contact = Contact::find($id);
        } else {
            $update = $in['fields'];
            if ($custom !== null) {
                $merged = $existing['custom_fields'] ? (json_decode((string) $existing['custom_fields'], true) ?: []) : [];
                foreach ($custom as $k => $v) {
                    if ($v === null) {
                        unset($merged[$k]);
                    } else {
                        $merged[$k] = $v;
                    }
                }
                $update['custom_fields'] = $merged ? json_encode($merged, JSON_UNESCAPED_UNICODE) : null;
            }
            if ($update) {
                Contact::update((int) $existing['id'], $update); // status is never touched here
            }
            $contact = Contact::find((int) $existing['id']);
        }

        foreach ($groupIds as $gid) {
            $db->run('INSERT IGNORE INTO contact_group_members (group_id, contact_id) VALUES (?, ?)', [$gid, (int) $contact['id']]);
        }
        $this->ok(['created' => $created, 'data' => $this->contactOut($contact)], $created ? 201 : 200);
    }

    public function getContact(string $email): void
    {
        $this->authenticate();
        $c = $this->findContact($email);
        $this->ok(['data' => $this->contactOut($c)]);
    }

    public function unsubscribeContact(string $email): void
    {
        $this->authenticate();
        $c = $this->findContact($email);
        if (!Contact::setStatus($this->accountId, $c, 'unsubscribed')) {
            $this->fail(409, 'not_changeable', 'This contact is ' . $c['status'] . ' and cannot be changed.');
        }
        $this->ok(['data' => $this->contactOut(Contact::find((int) $c['id']))]);
    }

    public function campaigns(): void
    {
        $this->authenticate();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
        $status = (string) ($_GET['status'] ?? '');
        if ($status !== '' && !in_array($status, ['draft', 'scheduled', 'sending', 'paused', 'completed', 'cancelled', 'failed'], true)) {
            $this->fail(422, 'invalid_input', 'Unknown status filter.');
        }
        $rows = Campaign::listFor($this->accountId, $status, $page, $per);
        $this->ok([
            'page' => $page, 'per_page' => $per, 'total' => Campaign::countFor($this->accountId, $status),
            'data' => array_map(fn($r) => $this->campaignOut($r), $rows),
        ]);
    }

    public function getCampaign(int $id): void
    {
        $this->authenticate();
        $c = Campaign::owned($id, $this->accountId);
        if (!$c || $c['automation_step_id'] !== null) {
            $this->fail(404, 'not_found', 'Campaign not found.');
        }
        $this->ok(['data' => $this->campaignOut($c) + ['stats' => Campaign::stats($id)]]);
    }

    // ---------------------------------------------------------------- plumbing

    private function authenticate(): void
    {
        header('Cache-Control: no-store');
        $key = ApiKeys::fromServer($_SERVER);
        if ($key === null || !ApiKeys::looksValid($key)) {
            header('WWW-Authenticate: Bearer realm="TEmailBox"');
            $this->fail(401, 'unauthorized', 'Send your API key as "Authorization: Bearer mf_...".');
        }
        $db = Database::conn();
        $row = $db->one('SELECT id, user_id, is_active FROM api_keys WHERE key_hash = ? LIMIT 1', [ApiKeys::hash($key)]);
        if (!$row || (int) $row['is_active'] !== 1) {
            header('WWW-Authenticate: Bearer realm="TEmailBox"');
            $this->fail(401, 'unauthorized', 'This API key is not valid or has been turned off.');
        }
        $owner = User::find((int) $row['user_id']);
        if (!$owner || $owner['status'] !== 'active') {
            $this->fail(403, 'account_disabled', 'This account is disabled.');
        }
        $lic = LicenseService::check($owner);
        if (!$lic['valid']) {
            $this->fail(402, 'license_invalid', $lic['reason'] !== '' ? $lic['reason'] : 'The account license is not active.');
        }
        $this->accountId = (int) $owner['id'];
        $this->plan = $lic['plan'];
        $this->unlimited = (bool) $lic['admin'];

        // Fixed one-minute window per key.
        $minute = intdiv(time(), 60);
        $db->run(
            'UPDATE api_keys SET rate_count = IF(rate_window = ?, rate_count + 1, 1), rate_window = ?, last_used_at = ? WHERE id = ?',
            [$minute, $minute, now(), $row['id']]
        );
        $count = (int) $db->value('SELECT rate_count FROM api_keys WHERE id = ?', [$row['id']]);
        header('X-RateLimit-Limit: ' . self::RATE_PER_MINUTE);
        header('X-RateLimit-Remaining: ' . max(0, self::RATE_PER_MINUTE - $count));
        if ($count > self::RATE_PER_MINUTE) {
            $wait = max(1, 60 - (time() % 60));
            header('Retry-After: ' . $wait);
            $this->fail(429, 'rate_limited', "Too many requests. Limit is " . self::RATE_PER_MINUTE . " per minute; retry in {$wait}s.");
        }
    }

    /** @return array<mixed> */
    private function body(): array
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) {
            $this->fail(413, 'too_large', 'Request body is too large.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $this->fail(400, 'invalid_json', 'Send a JSON object with Content-Type: application/json.');
        }
        return $data;
    }

    private function findContact(string $email): array
    {
        $email = strtolower(trim(rawurldecode($email)));
        $c = Contact::firstWhere(['user_id' => $this->accountId, 'email' => $email]);
        if (!$c) {
            $this->fail(404, 'not_found', 'Contact not found.');
        }
        return $c;
    }

    private function contactOut(array $c): array
    {
        $groups = Database::conn()->all(
            'SELECT g.id, g.name FROM contact_groups g JOIN contact_group_members m ON m.group_id = g.id WHERE m.contact_id = ? ORDER BY g.name',
            [$c['id']]
        );
        return [
            'email' => $c['email'], 'first_name' => $c['first_name'], 'last_name' => $c['last_name'],
            'phone' => $c['phone'], 'company' => $c['company'],
            'custom_fields' => $c['custom_fields'] ? (json_decode((string) $c['custom_fields'], true) ?: new \stdClass()) : new \stdClass(),
            'status' => $c['status'], 'source' => $c['source'],
            'groups' => array_map(static fn($g) => ['id' => (int) $g['id'], 'name' => $g['name']], $groups),
            'created_at' => ApiInput::iso($c['created_at'] ?? null),
        ];
    }

    private function campaignOut(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'name' => $c['name'], 'subject' => $c['subject'], 'status' => $c['status'],
            'scheduled_at' => ApiInput::iso($c['scheduled_at'] ?? null),
            'started_at' => ApiInput::iso($c['started_at'] ?? null),
            'completed_at' => ApiInput::iso($c['completed_at'] ?? null),
            'total_recipients' => (int) $c['total_recipients'],
        ];
    }

    private function ok(array $data, int $status = 200): never
    {
        $this->json($data, $status);
    }

    private function fail(int $status, string $code, string $message): never
    {
        $this->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
