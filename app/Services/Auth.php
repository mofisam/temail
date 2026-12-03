<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\User;

final class Auth
{
    private const MAX_FAILS = 5;            // per account before lockout
    private const LOCK_MINUTES = 15;
    private const IP_MAX_FAILS = 20;        // per IP in the window
    private const IP_WINDOW_MINUTES = 15;

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        $u = User::find((int) $id);
        if (!$u || $u['status'] !== 'active') {
            Session::destroy();
            return null;
        }
        return self::$user = $u;
    }

    public static function hashPassword(string $plain): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($plain, $algo);
    }

    /** @return string|null error message, or null when the password is acceptable */
    public static function passwordError(string $plain): ?string
    {
        if (mb_strlen($plain) < 8) {
            return 'Password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $plain) || !preg_match('/\d/', $plain)) {
            return 'Password must contain at least one letter and one number.';
        }
        if (strlen($plain) > 200) {
            return 'Password is too long.';
        }
        return null;
    }

    /** @return array{0:bool,1:string} [ok, message] */
    public static function attempt(string $email, string $password): array
    {
        $db = Database::conn();
        $ip = Request::ip();
        $email = strtolower(trim($email));
        $generic = 'Invalid email or password.';

        $since = gmdate('Y-m-d H:i:s', time() - self::IP_WINDOW_MINUTES * 60);
        $ipFails = (int) $db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND created_at > ?',
            [$ip, $since]
        );
        if ($ipFails >= self::IP_MAX_FAILS) {
            return [false, 'Too many failed attempts from your network. Try again in a few minutes.'];
        }

        $user = $email !== '' ? User::findByEmail($email) : null;

        if (!$user) {
            // Spend the same time as a real check so response time doesn't reveal valid emails.
            password_verify($password, '$2y$10$usesomesillystringforsalt.0123456789abcdefghijklmnopq');
            self::record($email, $ip, false);
            return [false, $generic];
        }

        if ($user['locked_until'] !== null && $user['locked_until'] > now()) {
            $mins = max(1, (int) ceil((strtotime($user['locked_until'] . ' UTC') - time()) / 60));
            return [false, "Too many failed attempts. Try again in {$mins} minute(s)."];
        }

        if (!password_verify($password, $user['password_hash'])) {
            $fails = (int) $user['failed_logins'] + 1;
            if ($fails >= self::MAX_FAILS) {
                $db->run('UPDATE users SET failed_logins = 0, locked_until = ? WHERE id = ?',
                    [gmdate('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60), $user['id']]);
                ActivityLog::log((int) $user['id'], 'auth.locked', 'user', (int) $user['id']);
            } else {
                $db->run('UPDATE users SET failed_logins = ? WHERE id = ?', [$fails, $user['id']]);
            }
            self::record($email, $ip, false);
            return [false, $generic];
        }

        if ($user['status'] === 'suspended') {
            return [false, 'Your account has been suspended. Contact the vendor.'];
        }
        if ($user['status'] !== 'active') {
            return [false, 'Your account is not active yet.'];
        }

        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            $db->run('UPDATE users SET password_hash = ? WHERE id = ?', [self::hashPassword($password), $user['id']]);
        }
        $db->run('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = ? WHERE id = ?', [now(), $user['id']]);
        self::record($email, $ip, true);
        self::login((int) $user['id']);
        ActivityLog::log((int) $user['id'], 'auth.login', 'user', (int) $user['id']);

        // Occasional housekeeping so the table doesn't grow forever
        if (random_int(1, 50) === 1) {
            $db->run('DELETE FROM login_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        }
        return [true, ''];
    }

    public static function login(int $userId): void
    {
        Session::regenerate();
        Session::set('user_id', $userId);
        self::$loaded = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$loaded = true;
        self::$user = null;
    }

    private static function record(string $email, string $ip, bool $ok): void
    {
        Database::conn()->run(
            'INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)',
            [mb_substr($email, 0, 190), $ip, $ok ? 1 : 0]
        );
    }
}
