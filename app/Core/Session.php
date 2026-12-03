<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private const IDLE_TIMEOUT = 7200; // 2 hours

    /** Flash data available during THIS request (set during the previous one). */
    private static array $flash = [];

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('mf_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Request::base() === '' ? '/' : Request::base() . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (isset($_SESSION['_last_activity']) && time() - (int) $_SESSION['_last_activity'] > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last_activity'] = time();

        self::$flash = $_SESSION['_flash_next'] ?? [];
        unset($_SESSION['_flash_next']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                'httponly' => true, 'samesite' => 'Lax',
            ]);
            session_destroy();
        }
    }

    // ---- flash data (survives exactly one redirect) ----

    public static function flashNext(string $key, mixed $value): void
    {
        $_SESSION['_flash_next'][$key] = $value;
    }

    public static function flashed(string $key, mixed $default = null): mixed
    {
        return self::$flash[$key] ?? $default;
    }

    public static function addMessage(string $type, string $message): void
    {
        $_SESSION['_flash_next']['messages'][] = ['type' => $type, 'text' => $message];
    }

    /** @return array<int, array{type:string,text:string}> */
    public static function messages(): array
    {
        return self::$flash['messages'] ?? [];
    }
}
