<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\Staff;
use App\Models\StaffLog;
use App\Models\StaffRole;

/**
 * HOSTED EDITION ONLY. Sign-in for the vendor's staff. Separate from customer sign-in (Auth): different table,
 * different session keys, stricter rules (two-step sign-in required, 30 minutes idle sign-out, 12 hours at most).
 */
final class StaffAuth
{
    public const IDLE_SECONDS = 1800;
    public const MAX_SECONDS = 43200;
    private const MAX_FAILS = 5;
    private const LOCK_MINUTES = 30;
    private const IP_MAX_FAILS = 15;
    private const IP_WINDOW_MINUTES = 15;

    private static ?array $staff = null;
    private static bool $loaded = false;

    /** @return ?array the staff row plus 'role_name', 'is_founder' and 'perms' (list) */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$staff;
        }
        self::$loaded = true;
        $id = (int) Session::get('staff_id', 0);
        if ($id === 0) {
            return null;
        }
        $now = time();
        $s = Staff::find($id);
        $role = $s ? StaffRole::find((int) $s['role_id']) : null;
        if (!$s || !$role || $s['status'] !== 'active'
            || (int) Session::get('staff_epoch', -1) !== (int) $s['session_epoch']
            || $now - (int) Session::get('staff_seen', 0) > self::IDLE_SECONDS
            || $now - (int) Session::get('staff_since', 0) > self::MAX_SECONDS) {
            self::forget();
            return null;
        }
        Session::set('staff_seen', $now);
        $s['role_name'] = $role['name'];
        $s['is_founder'] = (int) $role['is_founder'];
        $s['perms'] = StaffRules::granted($role);
        return self::$staff = $s;
    }

    public static function can(string $permission): bool
    {
        $u = self::user();
        return $u !== null && StaffRules::allows($u['perms'], $permission);
    }

    /** @return array{0:bool,1:string} [ok, message]. message "mfa" means the password was right and a code is needed. */
    public static function attempt(string $email, string $password): array
    {
        $db = Database::conn();
        $ip = Request::ip();
        $email = strtolower(trim($email));
        $generic = 'Invalid email or password.';
        $since = gmdate('Y-m-d H:i:s', time() - self::IP_WINDOW_MINUTES * 60);
        if ((int) $db->value('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND email LIKE \'staff:%\' AND created_at > ?', [$ip, $since]) >= self::IP_MAX_FAILS) {
            return [false, 'Too many failed attempts from your network. Try again in a few minutes.'];
        }
        $s = $email !== '' ? Staff::findByEmail($email) : null;
        if (!$s) {
            password_verify($password, '$2y$10$usesomesillystringforsalt.0123456789abcdefghijklmnopq'); // same time as a real check
            self::record($email, $ip, false);
            return [false, $generic];
        }
        if ($s['locked_until'] !== null && $s['locked_until'] > now()) {
            return [false, 'This account is locked for a while after too many wrong passwords. Try again later.'];
        }
        if (!password_verify($password, $s['password_hash'])) {
            $fails = (int) $s['failed_logins'] + 1;
            if ($fails >= self::MAX_FAILS) {
                Staff::update((int) $s['id'], ['failed_logins' => 0, 'locked_until' => gmdate('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60)]);
                StaffLog::log($s, 'auth.locked', 'staff', (int) $s['id']);
            } else {
                Staff::update((int) $s['id'], ['failed_logins' => $fails]);
            }
            StaffLog::log($s, 'auth.login_failed', 'staff', (int) $s['id']);
            self::record($email, $ip, false);
            return [false, $generic];
        }
        if ($s['status'] !== 'active') {
            return [false, 'This account is suspended. Ask a Founder.'];
        }
        Staff::update((int) $s['id'], ['failed_logins' => 0, 'locked_until' => null]);
        self::record($email, $ip, true);
        if (!empty($s['totp_secret_enc'])) {
            Session::set('staff_mfa', (int) $s['id']);
            Session::set('staff_mfa_at', time());
            Session::set('staff_mfa_fails', 0);
            return [true, 'mfa'];
        }
        self::finish((int) $s['id']); // first sign-in: allowed, but every page sends them to set up two-step sign-in
        return [true, ''];
    }

    /** @return array{0:bool,1:string} [ok, message]; "expired" means start again */
    public static function completeMfa(string $typed): array
    {
        $id = (int) Session::get('staff_mfa', 0);
        if ($id === 0 || time() - (int) Session::get('staff_mfa_at', 0) > 600) {
            self::cancelMfa();
            return [false, 'expired'];
        }
        $s = Staff::find($id);
        if (!$s || $s['status'] !== 'active' || empty($s['totp_secret_enc'])) {
            self::cancelMfa();
            return [false, 'expired'];
        }
        $db = Database::conn();
        $secret = Crypto::decrypt((string) $s['totp_secret_enc']);
        $step = $secret !== null ? Totp::verify($secret, $typed, time(), $s['totp_last_step'] !== null ? (int) $s['totp_last_step'] : null) : null;
        $ok = false;
        if ($step !== null) {
            $ok = $db->run('UPDATE staff SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', [$step, $id, $step]) === 1;
        } else {
            $left = Totp::useRecovery((array) json_decode((string) ($s['recovery_codes_json'] ?? '[]'), true), $typed);
            if ($left !== null) {
                $ok = $db->run('UPDATE staff SET recovery_codes_json = ? WHERE id = ? AND recovery_codes_json = ?', [json_encode($left), $id, $s['recovery_codes_json']]) === 1;
                if ($ok) {
                    StaffLog::log($s, 'auth.recovery_code_used', 'staff', $id);
                }
            }
        }
        if (!$ok) {
            StaffLog::log($s, 'auth.2fa_failed', 'staff', $id);
            $fails = (int) Session::get('staff_mfa_fails', 0) + 1;
            if ($fails >= 5) {
                self::cancelMfa();
                return [false, 'expired'];
            }
            Session::set('staff_mfa_fails', $fails);
            return [false, 'That code did not work. Check the time on your phone and try again, or use a recovery code.'];
        }
        self::cancelMfa();
        self::finish($id);
        return [true, ''];
    }

    public static function mfaPending(): bool
    {
        return (int) Session::get('staff_mfa', 0) > 0 && time() - (int) Session::get('staff_mfa_at', 0) <= 600;
    }

    public static function cancelMfa(): void
    {
        Session::forget('staff_mfa');
        Session::forget('staff_mfa_at');
        Session::forget('staff_mfa_fails');
    }

    private static function finish(int $id): void
    {
        Database::conn()->run('UPDATE staff SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [now(), Request::ip(), $id]);
        Session::regenerate();
        Session::set('staff_id', $id);
        Session::set('staff_epoch', (int) Database::conn()->value('SELECT session_epoch FROM staff WHERE id = ?', [$id]));
        Session::set('staff_since', time());
        Session::set('staff_seen', time());
        self::$loaded = false;
        self::$staff = null;
        StaffLog::log(Staff::find($id), 'auth.login', 'staff', $id);
    }

    /** Sign this person out everywhere (after a password change, reset or role change). */
    public static function revokeAll(int $id): void
    {
        Database::conn()->run('UPDATE staff SET session_epoch = session_epoch + 1 WHERE id = ?', [$id]);
    }

    public static function logout(): void
    {
        self::forget();
    }

    private static function forget(): void
    {
        foreach (['staff_id', 'staff_epoch', 'staff_since', 'staff_seen', 'staff_mfa', 'staff_mfa_at', 'staff_mfa_fails'] as $k) {
            Session::forget($k);
        }
        Session::regenerate();
        self::$loaded = true;
        self::$staff = null;
    }

    private static function record(string $email, string $ip, bool $ok): void
    {
        Database::conn()->run('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)', ['staff:' . mb_substr($email, 0, 180), $ip, $ok ? 1 : 0]);
    }
}
