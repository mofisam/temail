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
        if (!$u || $u['status'] !== 'active' || !self::epochOk((int) Session::get('epoch', 0), (int) $u['session_epoch'])) {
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
            ActivityLog::log((int) $user['id'], 'auth.login_failed', 'user', (int) $user['id']);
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
        $db->run('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$user['id']]);
        self::record($email, $ip, true);
        if (!empty($user['totp_secret_enc'])) {
            // Password was right; the second step decides. Nothing is signed in yet.
            Session::set('mfa_user', (int) $user['id']);
            Session::set('mfa_at', time());
            Session::set('mfa_fails', 0);
            return [true, 'mfa'];
        }
        self::finishLogin((int) $user['id']);

        // Occasional housekeeping so the table doesn't grow forever
        if (random_int(1, 50) === 1) {
            $db->run('DELETE FROM login_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        }
        return [true, ''];
    }

    public static function finishLogin(int $userId): void
    {
        Database::conn()->run('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $userId]);
        self::login($userId);
        ActivityLog::log($userId, 'auth.login', 'user', $userId);
    }

    /**
     * Second step of sign-in. @return array{0:bool,1:string} [ok, message]. Five wrong tries cancel the attempt.
     */
    public static function completeMfa(string $typed): array
    {
        $uid = (int) Session::get('mfa_user', 0);
        if ($uid === 0 || time() - (int) Session::get('mfa_at', 0) > 600) {
            self::cancelMfa();
            return [false, 'expired'];
        }
        $u = \App\Models\User::find($uid);
        if (!$u || $u['status'] !== 'active' || empty($u['totp_secret_enc'])) {
            self::cancelMfa();
            return [false, 'expired'];
        }
        $db = Database::conn();
        $secret = Crypto::decrypt((string) $u['totp_secret_enc']);
        $step = $secret !== null ? Totp::verify($secret, $typed, time(), $u['totp_last_step'] !== null ? (int) $u['totp_last_step'] : null) : null;
        $ok = false;
        if ($step !== null) {
            $ok = $db->run('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', [$step, $uid, $step]) === 1;
        } else {
            $left = Totp::useRecovery((array) json_decode((string) ($u['recovery_codes_json'] ?? '[]'), true), $typed);
            if ($left !== null) {
                $ok = $db->run('UPDATE users SET recovery_codes_json = ? WHERE id = ? AND recovery_codes_json = ?', [json_encode($left), $uid, $u['recovery_codes_json']]) === 1;
                if ($ok) {
                    ActivityLog::log($uid, 'auth.recovery_code_used', 'user', $uid);
                }
            }
        }
        if (!$ok) {
            ActivityLog::log($uid, 'auth.2fa_failed', 'user', $uid);
            $fails = (int) Session::get('mfa_fails', 0) + 1;
            if ($fails >= 5) {
                self::cancelMfa();
                return [false, 'expired'];
            }
            Session::set('mfa_fails', $fails);
            return [false, 'That code did not work. Check the time on your phone and try again, or use a recovery code.'];
        }
        self::cancelMfa();
        self::finishLogin($uid);
        return [true, ''];
    }

    public static function cancelMfa(): void
    {
        Session::forget('mfa_user');
        Session::forget('mfa_at');
        Session::forget('mfa_fails');
    }

    public static function mfaPending(): bool
    {
        return (int) Session::get('mfa_user', 0) > 0 && time() - (int) Session::get('mfa_at', 0) <= 600;
    }

    public static function login(int $userId): void
    {
        Session::regenerate();
        Session::set('user_id', $userId);
        Session::set('epoch', (int) Database::conn()->value('SELECT session_epoch FROM users WHERE id = ?', [$userId]));
        self::$loaded = false;
        self::$user = null;
    }

    /** A session stays valid only while its stamp equals the person's current number. */
    public static function epochOk(int $sessionEpoch, int $userEpoch): bool
    {
        return $sessionEpoch === $userEpoch;
    }

    /** Sign this person out everywhere except the browser making this call. */
    public static function revokeOthers(int $userId): void
    {
        $db = Database::conn();
        $db->run('UPDATE users SET session_epoch = session_epoch + 1 WHERE id = ?', [$userId]);
        Session::set('epoch', (int) $db->value('SELECT session_epoch FROM users WHERE id = ?', [$userId]));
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
