<?php
declare(strict_types=1);

namespace App\Services;

/** API key format and header parsing. Pure. Keys are shown once; only a SHA-256 hash is stored. */
final class ApiKeys
{
    public static function generate(): string
    {
        return 'mf_' . bin2hex(random_bytes(20));
    }

    public static function looksValid(string $key): bool
    {
        return (bool) preg_match('/^mf_[a-f0-9]{40}$/', $key);
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function hint(string $key): string
    {
        return substr($key, -5);
    }

    /** Key from "Authorization: Bearer <key>" or "X-API-Key: <key>". @param array<string,mixed> $server $_SERVER */
    public static function fromServer(array $server): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $k) {
            if (isset($server[$k]) && is_string($server[$k]) && preg_match('/^Bearer\s+(\S+)\s*$/i', $server[$k], $m)) {
                return $m[1];
            }
        }
        $x = $server['HTTP_X_API_KEY'] ?? null;
        return is_string($x) && trim($x) !== '' ? trim($x) : null;
    }
}
