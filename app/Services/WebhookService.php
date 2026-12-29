<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Sends email_events to the owner's webhook URLs. Each webhook has a cursor (last_event_id), so events are sent in order,
 * each at least once. A failing receiver is retried later with a growing wait and turned off after many failures.
 * The transport is replaceable so tests need no network: fn(string $url, string $body, array $headers): array{0:int,1:?string}.
 */
final class WebhookService
{
    /** @var ?callable */
    public static $transport = null;

    /** @return array{webhooks:int,sent:int,failed:int,disabled:int} */
    public static function run(): array
    {
        $db = Database::conn();
        $sum = ['webhooks' => 0, 'sent' => 0, 'failed' => 0, 'disabled' => 0];
        $hooks = $db->all('SELECT * FROM webhooks WHERE is_active = 1 AND (next_attempt_at IS NULL OR next_attempt_at <= ?) ORDER BY id ASC', [now()]);
        foreach ($hooks as $h) {
            $sum['webhooks']++;
            [$s, $f, $d] = self::deliver($h);
            $sum['sent'] += $s;
            $sum['failed'] += $f;
            $sum['disabled'] += $d;
        }
        return $sum;
    }

    /** @param array<string,mixed> $h @return array{0:int,1:int,2:int} sent, failed, disabled */
    private static function deliver(array $h): array
    {
        $db = Database::conn();
        $secret = Crypto::decrypt((string) $h['secret_enc']);
        if ($secret === null) {
            $db->run('UPDATE webhooks SET is_active = 0, last_error = ? WHERE id = ?', ['The signing secret could not be read. Delete this webhook and make a new one.', $h['id']]);
            return [0, 0, 1];
        }
        $types = WebhookRules::parseEvents((string) $h['events']);
        $events = $db->all(
            'SELECT e.id, e.event_type, e.detail, e.created_at, e.campaign_id, c.name AS campaign_name, r.email, r.contact_id, l.url AS link_url
               FROM email_events e
               JOIN campaigns c ON c.id = e.campaign_id
               JOIN campaign_recipients r ON r.id = e.recipient_id
               LEFT JOIN tracked_links l ON l.id = e.link_id
              WHERE e.id > ? AND c.user_id = ? ORDER BY e.id ASC LIMIT ' . WebhookRules::BATCH,
            [$h['last_event_id'], $h['user_id']]
        );
        $sent = 0;
        foreach ($events as $e) {
            if (!in_array($e['event_type'], $types, true)) {
                $db->run('UPDATE webhooks SET last_event_id = ? WHERE id = ?', [$e['id'], $h['id']]);
                continue;
            }
            [$status, $err] = self::post((string) $h['url'], $secret, WebhookRules::payload($e));
            if (WebhookRules::success($status)) {
                $sent++;
                $db->run('UPDATE webhooks SET last_event_id = ?, failures = 0, next_attempt_at = NULL, last_status = ?, last_error = NULL, last_success_at = ? WHERE id = ?',
                    [$e['id'], $status, now(), $h['id']]);
                continue;
            }
            $fails = (int) $h['failures'] + 1;
            $off = WebhookRules::shouldDisable($fails);
            $next = gmdate('Y-m-d H:i:s', time() + 60 * WebhookRules::backoffMinutes($fails));
            $db->run('UPDATE webhooks SET failures = ?, next_attempt_at = ?, last_status = ?, last_error = ?, is_active = ? WHERE id = ?',
                [$fails, $next, $status > 0 ? $status : null, mb_substr($err ?? ('The receiver answered ' . $status . '.'), 0, 250), $off ? 0 : 1, $h['id']]);
            return [$sent, 1, $off ? 1 : 0];
        }
        return [$sent, 0, 0];
    }

    /** One signed POST. @param array<string,mixed> $payload @return array{0:int,1:?string} */
    public static function post(string $url, string $secret, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers = [
            'Content-Type: application/json',
            'User-Agent: TEmailBox-Webhooks/1',
            'X-TEmailBox-Event: ' . $payload['type'],
            'X-TEmailBox-Signature: ' . WebhookRules::signature($secret, $body, time()),
        ];
        $t = self::$transport;
        if ($t !== null) {
            return $t($url, $body, $headers);
        }
        return self::curl($url, $body, $headers);
    }

    /** @param array<int,string> $headers @return array{0:int,1:?string} */
    private static function curl(string $url, string $body, array $headers): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $bad = WebhookRules::urlError($url) ?? NetGuard::hostError($host);
        if ($bad !== null) {
            return [0, $bad];
        }
        if (!function_exists('curl_init')) {
            return [0, 'PHP cURL is not installed on this server.'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$status, $status === 0 ? ($err !== '' ? $err : 'No answer from the receiver.') : null];
    }
}
