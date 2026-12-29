<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    /** Sub-folder the app lives in, e.g. "" or "/temailbox". Never ends with "/". */
    public static function base(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $script = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $uriPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $root = str_ends_with($script, '/public') ? substr($script, 0, -7) : $script;
        $direct = $script !== '' && ($uriPath === $script || str_starts_with($uriPath, $script . '/'));
        return $base = $direct ? $script : $root;
    }

    /** Request path relative to the app base, always starting with "/". */
    public static function path(): string
    {
        $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = rawurldecode($path);
        $base = self::base();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim($path, '/');
        return $path === '' ? '/' : $path;
    }

    public static function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    /** Trimmed string input from POST. */
    public static function str(string $key, int $max = 255): string
    {
        $v = $_POST[$key] ?? '';
        $v = is_string($v) ? trim($v) : '';
        return mb_substr($v, 0, $max);
    }

    public static function ip(): string
    {
        // Only REMOTE_ADDR is trusted. If you run behind a proxy, set it at the web server level.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }

    /** Normalised host name (lowercase, no port, no leading "www."). Empty when invalid. */
    public static function host(): string
    {
        $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        $h = (string) preg_replace('/:\d+$/', '', $h);
        if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $h)) {
            return '';
        }
        return (string) preg_replace('/^www\./', '', $h);
    }
}
