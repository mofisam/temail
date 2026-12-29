<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Models\Setting;

/**
 * SELF-HOSTED EDITION. Asks the vendor's license server whether this copy may run, and trusts only answers signed with
 * the vendor's key (the matching public key is in config/config.php). The last good answer is stored and re-verified on
 * every request, so editing the database cannot switch a license on.
 */
final class RemoteLicense
{
    /** Tests replace the network with a function(string $url, string $json): ?array{status:int,body:string}. */
    public static $transport = null;

    // ------------------------------------------------------------------ what the app asks

    /** @return array{valid:bool, reason:string, token:?array, plan:?array, days_left:?int, domain:string, admin:bool} */
    public static function check(): array
    {
        $domain = LicenseService::currentDomain();
        $base = ['valid' => false, 'reason' => '', 'token' => null, 'plan' => null, 'days_left' => null, 'domain' => $domain, 'admin' => false];
        $state = self::state();
        if ($state === null) {
            return ['reason' => t('No license token has been activated for this installation yet.')] + $base;
        }
        $p = LicenseSigner::open((string) $state['payload'], (string) $state['signature'], self::publicKey());
        if ($p === null) {
            return ['reason' => t('The stored license could not be verified. Enter your token again.')] + $base;
        }
        $now = time();
        $ev = LicenseProtocol::evaluate($p, $domain, self::instanceId(), $now);
        $expires = $p['expires_at'] ?? null;
        $base['token'] = ['status' => $p['status'] ?? '', 'token_hint' => $p['token_hint'] ?? '', 'expires_at' => $expires];
        $base['plan'] = isset($p['plan']) && is_array($p['plan']) ? $p['plan'] : null;
        if ($expires !== null && ($t = strtotime($expires . ' UTC')) !== false) {
            $base['days_left'] = max(0, (int) ceil(($t - $now) / 86400));
        }
        if (!$ev['valid']) {
            return ['reason' => $ev['reason']] + $base;
        }
        return ['valid' => true] + $base;
    }

    /** @return array{0:bool,1:string} */
    public static function activate(string $rawToken): array
    {
        if (!LicenseService::looksValid($rawToken)) {
            return [false, t('That token is not valid. Check it and try again.')];
        }
        $domain = LicenseService::currentDomain();
        if ($domain === '') {
            return [false, t('Could not determine the domain this site is running on.')];
        }
        [$p, $err] = self::call('activate', LicenseService::normalize($rawToken), $domain);
        if ($p === null) {
            return [false, (string) $err];
        }
        if (($p['status'] ?? '') !== 'active') {
            return [false, (string) ($p['message'] ?? 'The license server refused this token.')];
        }
        return [true, t('License activated for :domain.', ['domain' => $domain])];
    }

    /** Re-check with the vendor (cron and the "Check license now" button). @return array{0:bool,1:string} */
    public static function verify(): array
    {
        $token = self::storedToken();
        if ($token === null) {
            return [false, t('No license token is stored yet.')];
        }
        [$p, $err] = self::call('verify', $token, LicenseService::currentDomain());
        if ($p === null) {
            Setting::set('license_last_error', gmdate('Y-m-d H:i:s') . ' ' . (string) $err);
            return [false, (string) $err];
        }
        return ($p['status'] ?? '') === 'active' ? [true, 'License is active.'] : [false, (string) ($p['message'] ?? 'License not valid.')];
    }

    /** Tell the vendor this domain is free again, then forget the license here. @return array{0:bool,1:string} */
    public static function release(): array
    {
        $token = self::storedToken();
        if ($token === null) {
            return [true, t('Nothing to release.')];
        }
        $domain = LicenseService::currentDomain();
        [$p, $err] = self::call('deactivate', $token, $domain, false);
        if ($p === null) {
            return [false, t('Could not reach the license server, so the token was not released.') . ' ' . $err];
        }
        Setting::set('license_state', '');
        return [true, t('The token has been released. You can activate it on another domain.')];
    }

    public static function lastCheckAt(): ?string
    {
        $s = Setting::get('license_checked_at', '');
        return $s !== null && $s !== '' ? $s : null;
    }

    public static function lastError(): ?string
    {
        $s = Setting::get('license_last_error', '');
        return $s !== null && $s !== '' ? $s : null;
    }

    // ------------------------------------------------------------------ plumbing

    public static function instanceId(): string
    {
        $id = (string) Setting::get('license_instance', '');
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            $id = bin2hex(random_bytes(16));
            Setting::set('license_instance', $id);
        }
        return $id;
    }

    /**
     * The server address and public key are written into app/license_anchor.php when the customer package is built, so
     * changing them means changing program code (which the integrity check reports). config/config.php is only a
     * fallback for development copies that have no anchor file.
     */
    private static function anchor(): array
    {
        static $a = null;
        if ($a === null) {
            $f = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/app/license_anchor.php';
            $a = is_file($f) ? (array) require $f : [];
        }
        return $a;
    }

    public static function trustedPublicKey(): string
    {
        return (string) (self::anchor()['public_key'] ?? Config::get('license.public_key', ''));
    }

    private static function publicKey(): string
    {
        return self::trustedPublicKey();
    }

    private static function serverUrl(): string
    {
        return rtrim((string) (self::anchor()['server'] ?? Config::get('license.server', '')), '/');
    }

    /** Where this copy's owner renews: the vendor's own site. */
    public static function renewUrl(): string
    {
        $u = self::serverUrl();
        return $u !== '' ? $u . '/renew' : '';
    }

    /** The token this copy runs on, for the "Renew" button (sent over HTTPS to the vendor's renew page). */
    public static function renewToken(): ?string
    {
        return self::storedToken();
    }

    /** @return ?array{payload:string,signature:string,token_enc:string} */
    private static function state(): ?array
    {
        $raw = (string) Setting::get('license_state', '');
        $s = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($s) && isset($s['payload'], $s['signature']) ? $s : null;
    }

    private static function storedToken(): ?string
    {
        $s = self::state();
        return $s !== null && !empty($s['token_enc']) ? Crypto::decrypt((string) $s['token_enc']) : null;
    }

    /**
     * One round trip. Stores the answer when $store is true.
     * @return array{0:?array<string,mixed>,1:?string} [verified payload, error message]
     */
    /** Who installed this copy (the account owner). Sent with every check so the vendor knows who runs each license. */
    private static function ownerDetails(): array
    {
        try {
            $u = \App\Core\Database::conn()->one("SELECT name, email, company FROM users WHERE role = 'owner' AND owner_id IS NULL ORDER BY id LIMIT 1");
        } catch (\Throwable) {
            $u = null;
        }
        return $u ? ['name' => (string) $u['name'], 'email' => (string) $u['email'], 'company' => (string) ($u['company'] ?? '')] : [];
    }

    private static function call(string $action, string $token, string $domain, bool $store = true): array
    {
        $server = self::serverUrl();
        $pub = self::publicKey();
        if ($server === '' || $pub === '') {
            return [null, 'This copy is not configured with a license server (LICENSE_SERVER and LICENSE_PUBLIC_KEY in .env, or license.server and license.public_key in config/config.php).'];
        }
        $host = strtolower((string) parse_url($server, PHP_URL_HOST));
        if (!str_starts_with(strtolower($server), 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            return [null, 'The license server address must start with https://.'];
        }
        $req = [
            'token' => $token, 'domain' => $domain, 'instance_id' => self::instanceId(),
            'nonce' => bin2hex(random_bytes(16)), 'app_version' => Migrator::appVersion(),
            'integrity' => IntegrityService::summary(IntegrityService::scan()),
            'owner' => self::ownerDetails(),
        ];
        $res = self::post($server . '/api/license/v1/' . $action, json_encode($req, JSON_UNESCAPED_SLASHES));
        if ($res === null) {
            return [null, 'Could not reach the license server. Check this server\'s internet connection and try again.'];
        }
        $body = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($body) || isset($body['error'])) {
            $msg = is_array($body) && isset($body['error']['message']) ? (string) $body['error']['message'] : 'The license server answered with an error (HTTP ' . $res['status'] . ').';
            return [null, $msg];
        }
        $hash = LicenseService::hash($token);
        [$p, $err] = LicenseProtocol::acceptAnswer($body, ['token_hash' => $hash, 'domain' => $domain, 'instance_id' => $req['instance_id'], 'nonce' => $req['nonce']], $pub, time());
        if ($p === null) {
            return [null, (string) $err];
        }
        Setting::set('license_checked_at', gmdate('Y-m-d H:i:s'));
        Setting::set('license_last_error', '');
        if ($store && ($action === 'verify' || ($p['status'] ?? '') === 'active')) {
            Setting::set('license_state', json_encode([
                'payload' => $body['payload'], 'signature' => $body['signature'], 'token_enc' => Crypto::encrypt($token),
            ], JSON_UNESCAPED_SLASHES));
        }
        if ($store && ($p['status'] ?? '') === 'active' && !empty($p['mk'])) {
            self::syncModule($server, $token, $domain, $p);
        }
        return [$p, null];
    }

    /** The key for the API-delivered core code, only while the stored license answer is valid. */
    public static function moduleKey(): ?string
    {
        $state = self::state();
        if ($state === null) {
            return null;
        }
        $p = LicenseSigner::open((string) $state['payload'], (string) $state['signature'], self::publicKey());
        if ($p === null || empty($p['mk']) || !LicenseProtocol::evaluate($p, LicenseService::currentDomain(), self::instanceId(), time())['valid']) {
            return null;
        }
        return (string) $p['mk'];
    }

    /** Download the sealed core code when we have none or the vendor has a newer one. */
    private static function syncModule(string $server, string $token, string $domain, array $p): void
    {
        $have = Setting::get('core_module_version', '');
        if ($have === (string) ($p['mv'] ?? '') && is_file(CoreModule::cachePath())) {
            return;
        }
        $req = [
            'token' => $token, 'domain' => $domain, 'instance_id' => self::instanceId(),
            'nonce' => bin2hex(random_bytes(16)), 'app_version' => Migrator::appVersion(),
            'integrity' => IntegrityService::summary(IntegrityService::scan()), 'owner' => self::ownerDetails(),
        ];
        $res = self::post($server . '/api/license/v1/module', json_encode($req, JSON_UNESCAPED_SLASHES));
        $body = $res !== null && $res['status'] === 200 ? json_decode($res['body'], true) : null;
        if (is_array($body) && isset($body['module']) && CoreModule::store((string) $body['module'], (string) $p['mk'], self::publicKey())) {
            Setting::set('core_module_version', (string) ($p['mv'] ?? ''));
        }
    }

    /** @return ?array{status:int,body:string} */
    private static function post(string $url, string $json): ?array
    {
        if (self::$transport !== null) {
            return (self::$transport)($url, $json);
        }
        if (!function_exists('curl_init')) {
            return null;
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'TEmailBox/' . Migrator::appVersion(),
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$body): int {
                $body .= $chunk;
                return strlen($body) > 65536 ? 0 : strlen($chunk); // abort oversized answers
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $ok === false || $status === 0 ? null : ['status' => $status, 'body' => $body];
    }
}
