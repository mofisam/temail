<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\SmtpAccount;
use App\Models\User;

/** "Forgot password": request a link, then use it once. */
final class PasswordReset
{
    /** Test hook: when set, mail goes here instead of SMTP: fn(string $to, array $mail): ?string */
    public static ?\Closure $mailer = null;

    /** Always looks the same from outside. Sends a link only when the account exists and the limits allow. */
    public static function request(string $email, string $ip): void
    {
        $db = Database::conn();
        $u = User::findByEmail($email);
        $since = gmdate('Y-m-d H:i:s', time() - 3600);
        $byIp = (int) $db->value('SELECT COUNT(*) FROM password_resets WHERE ip_address = ? AND created_at > ?', [$ip, $since]);
        if (!$u || $u['status'] !== 'active') {
            return;
        }
        $byUser = (int) $db->value('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?', [$u['id'], $since]);
        if (!ResetRules::mayRequest($byUser, $byIp)) {
            return;
        }
        [$token, $hash] = ResetRules::newToken();
        $db->run('INSERT INTO password_resets (user_id, token_hash, expires_at, ip_address) VALUES (?, ?, ?, ?)',
            [(int) $u['id'], $hash, gmdate('Y-m-d H:i:s', time() + ResetRules::TTL_MINUTES * 60), $ip]);
        ActivityLog::log((int) $u['id'], 'auth.reset_requested', 'user', (int) $u['id']);
        $err = self::send($u, ResetRules::mail((string) $u['name'], site_base() . '/reset-password/' . $token, app_name(), Lang::supported((string) ($u['language'] ?? '')) ? (string) $u['language'] : Lang::current()));
        if ($err !== null) {
            error_log('password reset email to user ' . $u['id'] . ': ' . $err);
        }
    }

    /** @return ?array the user the link belongs to, when the link can still be used */
    public static function lookup(string $token): ?array
    {
        if (!ResetRules::looksValid($token)) {
            return null;
        }
        $row = Database::conn()->one('SELECT * FROM password_resets WHERE token_hash = ?', [ResetRules::hash($token)]);
        return ResetRules::usable($row, time()) ? User::find((int) $row['user_id']) : null;
    }

    /** @return bool true when the password was changed */
    public static function complete(string $token, string $newPassword): bool
    {
        $u = self::lookup($token);
        if ($u === null) {
            return false;
        }
        $db = Database::conn();
        // The claim: only one request can flip used_at.
        if ($db->run('UPDATE password_resets SET used_at = ? WHERE token_hash = ? AND used_at IS NULL', [gmdate('Y-m-d H:i:s'), ResetRules::hash($token)]) !== 1) {
            return false;
        }
        $db->run('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [gmdate('Y-m-d H:i:s'), $u['id']]);
        $db->run('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL, session_epoch = session_epoch + 1 WHERE id = ?', [Auth::hashPassword($newPassword), $u['id']]);
        ActivityLog::log((int) $u['id'], 'auth.password_reset', 'user', (int) $u['id']);
        return true;
    }

    /** @return ?string error text (logged, never shown), null when sent */
    private static function send(array $user, array $mail): ?string
    {
        if (self::$mailer !== null) {
            return (self::$mailer)((string) $user['email'], $mail);
        }
        if (class_exists(VendorMail::class) && VendorMail::configured()) {
            return VendorMail::send((string) $user['email'], $mail);
        }
        // Self-hosted: use the account owner's own sending account.
        $ownerId = (int) ($user['owner_id'] ?? $user['id']);
        $acct = null;
        foreach (SmtpAccount::forAccount($ownerId) as $a) {
            if ((int) $a['is_verified'] === 1) { $acct = $a; break; }
            $acct ??= $a;
        }
        if (!$acct) {
            return 'No sending account is set up.';
        }
        try {
            [, $raw] = MimeMessage::build([
                'from_email' => $acct['from_email'], 'from_name' => $acct['from_name'], 'to' => $user['email'], 'reply_to' => (string) ($acct['reply_to'] ?? ''),
                'subject' => $mail['subject'], 'text' => $mail['text'], 'html' => $mail['html'],
                'message_id_domain' => substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1),
            ]);
            $c = Mailer::connect($acct);
            try { $c->send((string) $acct['from_email'], (string) $user['email'], $raw); } finally { $c->close(); }
            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }
}
