<?php
declare(strict_types=1);

namespace App\Services;

/** VENDOR ONLY. Rules for the downloadable self-hosted package. Pure: no database, no files. */
final class ReleaseRules
{
    public const MAX_DOWNLOADS = 20;          // per paid receipt
    public const LINK_DAYS = 7;               // signed link lifetime
    public const MAX_BYTES = 80 * 1024 * 1024;

    public static function validVersion(string $v): bool
    {
        return (bool) preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}([-.][a-z0-9.]{1,15})?$/i', $v);
    }

    /**
     * Is this zip the customer build and nothing that must stay private?
     * @param string[] $entries file names inside the zip
     * @return ?string error, or null when fine
     */
    public static function entriesError(array $entries): ?string
    {
        $names = [];
        foreach ($entries as $e) {
            $e = str_replace('\\', '/', (string) $e);
            if (str_contains($e, '../') || str_starts_with($e, '/')) {
                return 'The zip contains an unsafe path (' . $e . ').';
            }
            $names[] = ltrim(preg_replace('#^[^/]+/#', '', $e, 1) ?? $e, '/'); // drop the top folder
        }
        $has = static fn(string $n): bool => in_array($n, $names, true);
        if (!$has('app/Services/LicenseService.php') || !$has('public/index.php')) {
            return 'This does not look like a TEmailBox package. Build it with: php tools/build_editions.php --server=https://temailbox.com';
        }
        $banned = ['.env', 'config/config.php', 'config/installed.lock', 'app/Services/HostedLicense.php', 'app/Services/PaystackClient.php',
            'app/Services/PaymentService.php', 'app/Services/LicenseServer.php', 'app/Controllers/BuyController.php'];
        foreach ($names as $n) {
            if (in_array($n, $banned, true) || str_starts_with($n, 'storage/releases') || str_starts_with($n, 'app/Controllers/Admin/') || (str_starts_with($n, 'storage/logs/') && !str_ends_with($n, '/') && !str_ends_with($n, '.gitkeep'))) {
                return 'This is the wrong package: it contains ' . $n . '. Upload temailbox-selfhosted.zip, not the hosted one.';
            }
        }
        return null;
    }

    public static function fileLabel(string $version): string
    {
        return 'temailbox-' . preg_replace('/[^A-Za-z0-9.\-]/', '', $version) . '.zip';
    }

    public static function makeLink(int $releaseId, int $time, string $key): string
    {
        $payload = rtrim(strtr(base64_encode($releaseId . '.' . $time), '+/', '-_'), '=');
        return $payload . '.' . substr(hash_hmac('sha256', 'release|' . $payload, $key), 0, 32);
    }

    /** @return ?int the release id, or null when forged, malformed or expired */
    public static function verifyLink(string $token, string $key, int $now): ?int
    {
        if (!preg_match('/^([A-Za-z0-9_\-]{4,60})\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        if (!hash_equals(substr(hash_hmac('sha256', 'release|' . $m[1], $key), 0, 32), $m[2])) {
            return null;
        }
        $raw = base64_decode(strtr($m[1], '-_', '+/'), true);
        if ($raw === false || !preg_match('/^(\d+)\.(\d+)$/', $raw, $p)) {
            return null;
        }
        $t = (int) $p[2];
        return ($t > $now + 300 || $now - $t > self::LINK_DAYS * 86400) ? null : (int) $p[1];
    }

    /** May this payment download? @return ?string reason it may not, or null when allowed */
    public static function paymentError(array $p, bool $done): ?string
    {
        if (!$done || ($p['status'] ?? '') !== 'paid') {
            return 'Download is available once the payment is confirmed.';
        }
        if (($p['edition'] ?? '') !== 'selfhosted') {
            return 'This license runs on TEmailBox\'s servers, so there is nothing to download.';
        }
        if (!empty($p['renews_token_id']) || !empty($p['upgrade_token_id'])) {
            return 'Renewals and upgrades do not need a new download. Use the receipt of your first purchase.';
        }
        if ((int) ($p['downloads'] ?? 0) >= self::MAX_DOWNLOADS) {
            return 'This receipt has reached its download limit. Please contact us and we will reset it.';
        }
        return null;
    }
}
