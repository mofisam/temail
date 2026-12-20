<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Models\Plan;

/**
 * HOSTED EDITION ONLY. The vendor's license server: self-hosted copies call activate / verify / deactivate and get an
 * Ed25519-signed answer. The rules live in LicenseProtocol::decide(); this class does the database work around them.
 */
final class LicenseServer
{
    private const MAX_BODY = 4096;
    private const HITS_PER_10_MIN = 90;
    private const FAILS_PER_10_MIN = 15;

    /** @return array{0:int,1:array<string,mixed>} [http status, JSON body] */
    public static function handle(string $action, string $rawBody, string $ip): array
    {
        if (!in_array($action, ['activate', 'verify', 'deactivate', 'module'], true)) {
            return [404, self::error('not_found', 'Unknown action.')];
        }
        $db = Database::conn();
        $since = gmdate('Y-m-d H:i:s', time() - 600);
        $row = $db->one('SELECT COUNT(*) AS n, COALESCE(SUM(ok = 0), 0) AS bad FROM license_api_hits WHERE ip_address = ? AND created_at > ?', [$ip, $since]);
        if ((int) ($row['n'] ?? 0) >= self::HITS_PER_10_MIN || (int) ($row['bad'] ?? 0) >= self::FAILS_PER_10_MIN) {
            return [429, self::error('rate_limited', 'Too many requests. Try again in a few minutes.')];
        }
        if (random_int(1, 200) === 1) {
            $db->run('DELETE FROM license_api_hits WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        }

        $secret = (string) Config::get('license.private_key', '');
        if ($secret === '') {
            return [500, self::error('server_not_ready', 'The license server has no signing key. Run tools/make_license_keys.php.')];
        }
        $in = strlen($rawBody) <= self::MAX_BODY ? json_decode($rawBody, true) : null;
        [$req, $err] = is_array($in) ? LicenseProtocol::parseRequest($in) : [null, 'Send a JSON object.'];
        if ($req === null) {
            self::hit($ip, false);
            return [400, self::error('bad_request', (string) $err)];
        }

        $now = time();
        $db->begin();
        try {
            $token = $db->one('SELECT t.*, (SELECT p.allow_selfhost FROM plans p WHERE p.id = t.plan_id) AS plan_allow_selfhost FROM license_tokens t WHERE t.token_hash = ? FOR UPDATE', [$req['token_hash']]);
            $active = $token ? $db->all('SELECT id, domain, instance_id FROM license_activations WHERE token_id = ? AND is_active = 1', [$token['id']]) : [];
            $d = LicenseProtocol::decide($action === 'module' ? 'verify' : $action, $req['domain'], $token, $active, $now);
            $d = LicenseProtocol::applyIntegrity($d, $req['integrity'], \App\Models\Setting::get('integrity_enforce', '0') === '1');

            if ($token) {
                if ($d['expire']) {
                    $db->run("UPDATE license_tokens SET status = 'expired' WHERE id = ?", [$token['id']]);
                }
                if ($d['start']) {
                    $plan0 = Plan::find((int) $token['plan_id']);
                    $days0 = PlanTerms::daysFor($plan0, $token['term_days'] !== null ? (int) $token['term_days'] : null);
                    $expires = ($plan0 && $plan0['duration_days'] !== null && $days0 !== null) ? gmdate('Y-m-d H:i:s', $now + 86400 * $days0) : null;
                    $db->run("UPDATE license_tokens SET status = 'active', activated_at = ?, expires_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', $now), $expires, $token['id']]);
                    $token['status'] = 'active';
                    $token['expires_at'] = $expires;
                }
                if ($d['bind']) {
                    $db->run(
                        'INSERT INTO license_activations (token_id, user_id, domain, instance_id, app_version, ip_address, last_check_at, integrity_status, integrity_detail, owner_name, owner_email, owner_company, owner_reported_at) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$token['id'], $req['domain'], $req['instance_id'], $req['app_version'] ?: null, $ip, gmdate('Y-m-d H:i:s', $now), $req['integrity']['status'], self::detail($req['integrity']), $req['owner']['name'], $req['owner']['email'], $req['owner']['company'], $req['owner']['name'] !== null ? gmdate('Y-m-d H:i:s', $now) : null]
                    );
                }
                if ($d['touch']) {
                    $db->run(
                        'UPDATE license_activations SET last_check_at = ?, instance_id = ?, app_version = ?, ip_address = ?, integrity_status = ?, integrity_detail = ? WHERE token_id = ? AND domain = ? AND is_active = 1',
                        [gmdate('Y-m-d H:i:s', $now), $req['instance_id'], $req['app_version'] ?: null, $ip, $req['integrity']['status'], self::detail($req['integrity']), $token['id'], $req['domain']]
                    );
                    if ($req['owner']['name'] !== null) { // keep the latest details of who runs this copy
                        $db->run('UPDATE license_activations SET owner_name = ?, owner_email = ?, owner_company = ?, owner_reported_at = ? WHERE token_id = ? AND domain = ? AND is_active = 1',
                            [$req['owner']['name'], $req['owner']['email'], $req['owner']['company'], gmdate('Y-m-d H:i:s', $now), $token['id'], $req['domain']]);
                    }
                }
                if ($d['release']) {
                    $db->run('UPDATE license_activations SET is_active = 0 WHERE token_id = ? AND domain = ?', [$token['id'], $req['domain']]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            error_log('license server: ' . $e->getMessage());
            return [500, self::error('server_error', 'The license server had a problem. Try again later.')];
        }

        $plan = ($token && $d['status'] === 'active') ? Plan::find((int) $token['plan_id']) : null;
        $module = null;
        if ($plan !== null && $token && $token['edition'] === 'selfhosted') {
            $module = ['key' => CoreModule::deriveKey($secret, $req['token_hash'], $req['domain'], $req['instance_id']), 'version' => CoreModule::version(ROOT_PATH)];
            if ($action === 'module') { // the sealed code itself, only for a license that just checked out as active
                $files = [];
                foreach (CoreModule::PROVIDED as $rel) {
                    $files[$rel] = (string) file_get_contents(ROOT_PATH . '/' . $rel);
                }
                try {
                    $blob = CoreModule::seal($files, $module['version'], (string) ($req['owner']['email'] ?? '') . ' @ ' . $req['domain'], $secret, $module['key']);
                } catch (\Throwable) {
                    return [500, self::error('server_error', 'Could not prepare the core module.')];
                }
                self::hit($ip, true);
                return [200, ['module' => $blob, 'version' => $module['version']]];
            }
        }
        if ($action === 'module') {
            self::hit($ip, false);
            return [403, self::error('not_licensed', 'No core module for this license.')];
        }
        $payload = LicenseProtocol::payload($d['status'], $d['message'], $req, $plan, $token ?: null, $now, $module);
        try {
            $signed = LicenseSigner::sign($payload, $secret);
        } catch (\Throwable $e) {
            return [500, self::error('server_not_ready', 'The license server signing key is invalid.')];
        }
        self::hit($ip, in_array($d['status'], ['active', 'released'], true));
        return [200, $signed];
    }

    /** @param array{count:int,files:string[]} $i */
    private static function detail(array $i): ?string
    {
        return $i['count'] > 0 ? substr($i['count'] . ' file(s): ' . implode(', ', $i['files']), 0, 500) : null;
    }

    private static function hit(string $ip, bool $ok): void
    {
        Database::conn()->run('INSERT INTO license_api_hits (ip_address, ok) VALUES (?, ?)', [$ip, $ok ? 1 : 0]);
    }

    /** @return array{error:array{code:string,message:string}} */
    private static function error(string $code, string $message): array
    {
        return ['error' => ['code' => $code, 'message' => $message]];
    }
}
