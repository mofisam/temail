<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * Users type in their own SMTP/IMAP hosts, which makes the server connect to arbitrary addresses.
 * Refuse hosts that point inside our own network (loopback, private ranges, cloud metadata).
 */
final class NetGuard
{
    /** @return string|null error message, or null when the host is acceptable */
    public static function hostError(string $host): ?string
    {
        $host = strtolower(trim($host));
        if ($host === '' || strlen($host) > 190 || !preg_match('/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$/', $host)) {
            return 'Enter a valid server host name (for example smtp.example.com).';
        }
        if (Config::get('allow_private_hosts', false) === true) {
            return null;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return 'Could not resolve "' . $host . '". Check the spelling.';
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'That host points to a private or reserved address, which is not allowed.';
            }
        }
        return null;
    }
}
