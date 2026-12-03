<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Edition;
use App\Core\Request;

/**
 * Front door for licensing. The hosted edition checks its own database (HostedLicense); the self-hosted edition asks
 * the vendor's license server (RemoteLicense) and trusts only answers signed with the vendor's key.
 */
final class LicenseService
{
    private static ?array $current = null;

    /** Uppercase, strip whitespace and anything that is not A-Z, 0-9 or "-". */
    public static function normalize(string $token): string
    {
        return (string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($token));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', self::normalize($token));
    }

    public static function looksValid(string $token): bool
    {
        return (bool) preg_match('/^(TM|MF)-([A-Z0-9]{5}-){3}[A-Z0-9]{5}$/', self::normalize($token));
    }

    /** Domain this installation is licensed for (config override wins, else the Host header). */
    public static function currentDomain(): string
    {
        $override = (string) Config::get('license.domain', '');
        if ($override !== '') {
            return strtolower($override);
        }
        $host = Request::host();
        if ($host === '' && PHP_SAPI === 'cli') {
            // Cron jobs have no Host header: use the site address saved at install time.
            $h = strtolower((string) parse_url((string) \App\Models\Setting::get('base_url', ''), PHP_URL_HOST));
            $host = (string) preg_replace('/^www\\./', '', $h);
        }
        return $host;
    }

    /** @return array{0:bool,1:string} [success, message] */
    public static function activate(int $userId, string $rawToken): array
    {
        self::$current = null;
        return Edition::selfHosted() ? RemoteLicense::activate($rawToken) : HostedLicense::activate($userId, $rawToken);
    }

    /** Memoised per request. */
    public static function current(array $user): array
    {
        return self::$current ??= self::check($user);
    }

    /** @return array{valid:bool, reason:string, token:?array, plan:?array, days_left:?int, domain:string, admin:bool} */
    public static function check(array $user): array
    {
        return Edition::selfHosted() ? RemoteLicense::check() : HostedLicense::check($user);
    }
}
