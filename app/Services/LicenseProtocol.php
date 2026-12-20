<?php
declare(strict_types=1);

namespace App\Services;

/**
 * The conversation between a self-hosted copy and the vendor's license server. Everything here is pure (no database,
 * no network) so both sides use the same rules and the rules can be tested.
 *
 * Client -> server (JSON POST): token, domain, instance_id, nonce, app_version
 * Server -> client: {"payload": "<json string>", "signature": "<base64 Ed25519 of that exact string>"}
 */
final class LicenseProtocol
{
    public const VERSION = 1;
    /** An answer stays good for this long; the copy re-checks every few hours, so a 3-day outage is tolerated. */
    public const VALID_SECONDS = 259200;
    /** A fresh answer must have been issued within this many seconds of "now" (clock drift allowance). */
    public const FRESH_SECONDS = 900;
    public const PLAN_KEYS = ['name', 'max_contacts', 'max_emails_month', 'max_smtp_accounts', 'max_team_members'];

    // ------------------------------------------------------------------ requests

    /**
     * @param array<mixed> $in decoded JSON
     * @return array{0:?array{token:string,token_hash:string,domain:string,instance_id:string,nonce:string,app_version:string},1:?string}
     */
    public static function parseRequest(array $in): array
    {
        $token = LicenseService::normalize((string) ($in['token'] ?? ''));
        if (!LicenseService::looksValid($token)) {
            return [null, 'That token is not valid. Check it and try again.'];
        }
        $domain = strtolower(trim((string) ($in['domain'] ?? '')));
        if (!self::validDomain($domain)) {
            return [null, 'The domain is not valid.'];
        }
        $instance = strtolower((string) ($in['instance_id'] ?? ''));
        $nonce = strtolower((string) ($in['nonce'] ?? ''));
        if (!preg_match('/^[a-f0-9]{32}$/', $instance) || !preg_match('/^[a-f0-9]{32}$/', $nonce)) {
            return [null, 'The request is malformed.'];
        }
        $ver = substr(preg_replace('/[^0-9A-Za-z.\-]/', '', (string) ($in['app_version'] ?? '')) ?? '', 0, 20);
        return [['token' => $token, 'token_hash' => LicenseService::hash($token), 'domain' => $domain, 'instance_id' => $instance, 'nonce' => $nonce, 'app_version' => $ver,
                 'integrity' => self::parseIntegrity($in['integrity'] ?? null), 'owner' => self::parseOwner($in['owner'] ?? null)], null];
    }

    /** Who the copy says installed it. Untrusted text: cleaned and capped. @return array{name:?string,email:?string,company:?string} */
    public static function parseOwner(mixed $in): array
    {
        $clean = static fn($v, int $max): ?string => ($s = trim(mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', is_scalar($v) ? (string) $v : ''), 0, $max))) !== '' ? $s : null;
        $a = is_array($in) ? $in : [];
        $email = $clean($a['email'] ?? '', 190);
        return ['name' => $clean($a['name'] ?? '', 120), 'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null, 'company' => $clean($a['company'] ?? '', 120)];
    }

    public const INTEGRITY_STATES = ['ok', 'modified', 'no_manifest', 'bad_signature', 'unreadable', 'unreported'];

    /** What the copy says about its own files. Anything unexpected becomes "unreported". @return array{status:string,count:int,files:string[]} */
    public static function parseIntegrity(mixed $in): array
    {
        $out = ['status' => 'unreported', 'count' => 0, 'files' => []];
        if (!is_array($in)) {
            return $out;
        }
        $st = (string) ($in['status'] ?? '');
        $out['status'] = in_array($st, self::INTEGRITY_STATES, true) ? $st : 'unreported';
        $out['count'] = max(0, min(100000, (int) ($in['count'] ?? 0)));
        foreach (array_slice(is_array($in['files'] ?? null) ? $in['files'] : [], 0, 8) as $f) {
            $out['files'][] = substr((string) preg_replace('/[^A-Za-z0-9_.\/-]/', '', (string) $f), 0, 80);
        }
        return $out;
    }

    /**
     * Optional strict mode: when the vendor turns it on, a copy that reports modified or unverifiable program files is
     * not given an active license. Off by default (the vendor sees the flag and decides).
     * @param array{status:string,message:string,bind:bool,touch:bool,release:bool,start:bool,expire:bool} $d
     * @param array{status:string,count:int,files:string[]} $integrity
     */
    public static function applyIntegrity(array $d, array $integrity, bool $enforce): array
    {
        if ($enforce && in_array($d['status'], ['active'], true) && in_array($integrity['status'], ['modified', 'bad_signature'], true)) {
            return ['status' => 'tampered', 'message' => 'Program files on this server differ from the original release. Restore the original files, or contact the vendor.', 'bind' => false, 'touch' => true, 'release' => false, 'start' => false, 'expire' => false];
        }
        return $d;
    }

    public static function validDomain(string $d): bool
    {
        return strlen($d) >= 1 && strlen($d) <= 190 && (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $d);
    }

    // ------------------------------------------------------------------ server decision

    /**
     * What the server should do, given the facts. No side effects here; the caller applies the result.
     *
     * @param string $action activate | verify | deactivate
     * @param ?array<string,mixed> $token license_tokens row (status, expires_at, max_activations, edition) or null
     * @param array<int,array{domain:string,instance_id:?string}> $active the token's active activations
     * @return array{status:string,message:string,bind:bool,touch:bool,release:bool,start:bool,expire:bool}
     */
    public static function decide(string $action, string $domain, ?array $token, array $active, int $now): array
    {
        $r = ['status' => 'invalid', 'message' => 'That token is not valid. Check it and try again.', 'bind' => false, 'touch' => false, 'release' => false, 'start' => false, 'expire' => false];
        if ($token === null || ($token['edition'] ?? 'hosted') !== 'selfhosted') {
            if ($token !== null) {
                $r['message'] = 'This token is for the hosted service, not for a self-hosted copy. Contact the vendor.';
            }
            return $r;
        }
        $status = (string) $token['status'];
        if ($status === 'revoked') {
            return ['status' => 'revoked', 'message' => 'This license has been revoked.'] + $r;
        }
        if ($status === 'suspended') {
            return ['status' => 'suspended', 'message' => 'This license is suspended. Contact the vendor.'] + $r;
        }
        $expires = $token['expires_at'] ?? null;
        if ($status === 'expired' && $expires !== null && strtotime($expires . ' UTC') > $now) {
            $status = 'active'; // the vendor extended the date
        }
        if ($status !== 'unused' && $expires !== null && strtotime($expires . ' UTC') <= $now) {
            return ['status' => 'expired', 'message' => 'This license expired. Contact the vendor to renew.', 'expire' => $status !== 'expired'] + $r;
        }

        $mine = null;
        foreach ($active as $a) {
            if ($a['domain'] === $domain) {
                $mine = $a;
                break;
            }
        }

        if ($action === 'deactivate') {
            return ['status' => 'released', 'message' => 'This copy has been released. The token can be used on another domain.', 'release' => $mine !== null] + $r;
        }
        if ($action === 'verify') {
            if ($mine === null) {
                return ['status' => 'domain_mismatch', 'message' => 'This license is not activated for ' . $domain . '. Enter the token again, or ask the vendor to reset its domain binding.'] + $r;
            }
            return ['status' => 'active', 'message' => 'License active.', 'touch' => true] + $r;
        }
        // activate
        if ($mine === null && array_key_exists('plan_allow_selfhost', $token) && (int) $token['plan_allow_selfhost'] !== 1) {
            return ['status' => 'plan_hosted_only', 'message' => 'This plan runs on the vendor\'s servers only and cannot be installed on your own domain. Contact the vendor.'] + $r;
        }
        if ($mine !== null) {
            return ['status' => 'active', 'message' => 'License active.', 'touch' => true, 'start' => $status === 'unused'] + $r;
        }
        if (count($active) >= max(1, (int) ($token['max_activations'] ?? 1))) {
            return ['status' => 'limit', 'message' => 'This token is already used on another domain. Ask the vendor to reset its domain binding.'] + $r;
        }
        return ['status' => 'active', 'message' => 'License activated for ' . $domain . '.', 'bind' => true, 'start' => $status === 'unused'] + $r;
    }

    // ------------------------------------------------------------------ server payload

    /**
     * @param array{token_hash:string,domain:string,instance_id:string,nonce:string} $req
     * @param ?array<string,mixed> $plan plan row
     * @param ?array<string,mixed> $token license_tokens row
     * @return array<string,mixed>
     */
    public static function payload(string $status, string $message, array $req, ?array $plan, ?array $token, int $now, ?array $module = null): array
    {
        $p = [
            'v' => self::VERSION, 'status' => $status, 'message' => $message,
            'token_hash' => $req['token_hash'], 'domain' => $req['domain'], 'instance_id' => $req['instance_id'], 'nonce' => $req['nonce'],
            'issued_at' => $now, 'valid_until' => $now + self::VALID_SECONDS,
        ];
        if ($status === 'active' && $plan !== null && $token !== null) {
            $p['token_hint'] = (string) ($token['token_hint'] ?? '');
            $p['expires_at'] = $token['expires_at'] ?? null;
            $p['plan'] = [];
            foreach (self::PLAN_KEYS as $k) {
                $p['plan'][$k] = $k === 'name' ? (string) ($plan[$k] ?? '') : (int) ($plan[$k] ?? 0);
            }
            if ($module !== null) { // key and version of the API-delivered core code
                $p['mk'] = $module['key'];
                $p['mv'] = $module['version'];
            }
            if ($token['expires_at'] !== null) {
                $p['valid_until'] = min($p['valid_until'], (int) strtotime($token['expires_at'] . ' UTC'));
            }
        }
        return $p;
    }

    // ------------------------------------------------------------------ client side

    /**
     * Check a server answer to a request we just made.
     * @param array{token_hash:string,domain:string,instance_id:string,nonce:string} $req what we sent
     * @param array<mixed> $answer decoded response body
     * @return array{0:?array<string,mixed>,1:?string} [payload, error]
     */
    public static function acceptAnswer(array $answer, array $req, string $publicKeyB64, int $now): array
    {
        $json = $answer['payload'] ?? null;
        $sig = $answer['signature'] ?? null;
        if (!is_string($json) || !is_string($sig)) {
            return [null, 'The license server sent an unreadable answer.'];
        }
        $p = LicenseSigner::open($json, $sig, $publicKeyB64);
        if ($p === null) {
            return [null, 'The license server\'s answer could not be verified (wrong signature). Check the server address in your configuration.'];
        }
        if (($p['v'] ?? null) !== self::VERSION
            || !hash_equals($req['nonce'], (string) ($p['nonce'] ?? ''))
            || !hash_equals($req['token_hash'], (string) ($p['token_hash'] ?? ''))
            || ($p['domain'] ?? '') !== $req['domain']
            || ($p['instance_id'] ?? '') !== $req['instance_id']) {
            return [null, 'The license server\'s answer did not match the request.'];
        }
        $issued = (int) ($p['issued_at'] ?? 0);
        if (abs($now - $issued) > self::FRESH_SECONDS) {
            return [null, 'The license answer is out of date. Check that this server\'s clock is correct.'];
        }
        return [$p, null];
    }

    /**
     * Is a stored, already-verified payload still good right now?
     * @param array<string,mixed> $p
     * @return array{valid:bool,reason:string}
     */
    public static function evaluate(array $p, string $domain, string $instanceId, int $now): array
    {
        if (($p['domain'] ?? '') !== $domain) {
            return ['valid' => false, 'reason' => 'This license was activated for ' . ($p['domain'] ?? 'another domain') . ', not ' . ($domain ?: 'this domain') . '. Enter the token again.'];
        }
        if (($p['instance_id'] ?? '') !== $instanceId) {
            return ['valid' => false, 'reason' => 'This license belongs to a different installation. Enter the token again.'];
        }
        if (($p['status'] ?? '') !== 'active') {
            return ['valid' => false, 'reason' => (string) ($p['message'] ?? 'License not valid.')];
        }
        if ($now < (int) ($p['issued_at'] ?? 0) - self::FRESH_SECONDS) {
            return ['valid' => false, 'reason' => 'This server\'s clock is set earlier than the last license check. Correct the date and time.'];
        }
        if ($now >= (int) ($p['valid_until'] ?? 0)) {
            $exp = $p['expires_at'] ?? null;
            if ($exp !== null && strtotime($exp . ' UTC') <= $now) {
                return ['valid' => false, 'reason' => 'Your license has expired. Contact the vendor to renew.'];
            }
            return ['valid' => false, 'reason' => 'The license could not be re-checked with the vendor for several days. Check that this server can reach the internet and that the cron job is running, then use "Check license now".'];
        }
        return ['valid' => true, 'reason' => ''];
    }
}
