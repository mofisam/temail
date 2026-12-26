<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\SignupForm;
use App\Models\SmtpAccount;
use App\Models\Suppression;
use App\Models\User;

/**
 * Public sign-up forms. Written so that a stranger typing someone else's address can do little harm:
 *  - double opt-in by default (nobody is emailed campaigns until they click the link),
 *  - per-IP rate limit and a per-address cooldown on confirmation emails,
 *  - the same answer whether or not the address already exists (no address probing),
 *  - bounced, complained and manually blocked addresses are silently ignored,
 *  - someone who unsubscribed can only come back through a confirmation link.
 */
final class SignupService
{
    public const IP_LIMIT = 8;          // submissions per IP ...
    public const IP_WINDOW = 600;       // ... per 10 minutes
    public const COOLDOWN = 600;        // seconds between confirmation emails to one address

    /** @return string "ok" | "invalid" | "rate" | "unavailable" */
    public static function subscribe(array $form, string $email, string $first, string $last, string $ip, array $extra = []): string
    {
        $db = Database::conn();
        if ((int) $db->value('SELECT COUNT(*) FROM signup_hits WHERE ip_address = ? AND created_at > ?', [$ip, gmdate('Y-m-d H:i:s', time() - self::IP_WINDOW)]) >= self::IP_LIMIT) {
            return 'rate';
        }
        $db->run('INSERT INTO signup_hits (ip_address) VALUES (?)', [$ip]);
        if (random_int(1, 50) === 1) {
            $db->run('DELETE FROM signup_hits WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        }

        $email = strtolower(trim($email));
        if (strlen($email) > 190 || !MimeMessage::isValidEmail($email)) {
            return 'invalid';
        }
        $first = self::cleanName($first);
        $last = self::cleanName($last);

        $aid = (int) $form['user_id'];
        $owner = User::find($aid);
        if (CampaignSender::blockReason($owner) !== null) {
            return 'unavailable';
        }

        $sup = Suppression::lookup($aid, [$email])[$email] ?? null;
        if (in_array($sup, ['hard_bounce', 'complaint', 'manual'], true)) {
            return 'ok'; // never reveal, never email
        }
        $contact = Contact::firstWhere(['user_id' => $aid, 'email' => $email]);
        if ($contact && in_array($contact['status'], ['bounced', 'complained', 'blocked'], true)) {
            return 'ok';
        }
        $groupId = (int) $form['group_id'];
        if ($contact && $contact['status'] === 'subscribed' && self::inGroup($groupId, (int) $contact['id'])) {
            return 'ok';
        }

        $double = (int) $form['double_opt_in'] === 1 || $sup === 'unsubscribed'
            || ($contact && in_array($contact['status'], ['unsubscribed', 'pending'], true));

        if (!$contact) {
            $lic = LicenseService::check($owner);
            $max = $lic['admin'] ? null : (int) ($lic['plan']['max_contacts'] ?? 0);
            if ($max !== null && (int) $db->value('SELECT COUNT(*) FROM contacts WHERE user_id = ?', [$aid]) >= $max) {
                return 'unavailable';
            }
            try {
                $cid = Contact::insert([
                    'user_id' => $aid, 'email' => $email, 'first_name' => $first ?: null, 'last_name' => $last ?: null,
                    'status' => $double ? 'pending' : 'subscribed', 'source' => 'form',
                    'custom_fields' => $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null,
                ]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() !== 1062) {
                    throw $e;
                }
                return 'ok'; // two submissions raced; the first one does the work
            }
            $contact = ['id' => $cid, 'status' => $double ? 'pending' : 'subscribed', 'confirm_sent_at' => null];
        } elseif (($first !== '' || $last !== '')) {
            $db->run('UPDATE contacts SET first_name = COALESCE(first_name, ?), last_name = COALESCE(last_name, ?) WHERE id = ?', [$first ?: null, $last ?: null, $contact['id']]);
        }

        if ($contact && $extra && isset($contact['email'])) { // existing person: only fill blanks, never overwrite
            $merged = SignupFields::mergeKeepingExisting($contact['custom_fields'] ?? null, $extra);
            $db->run('UPDATE contacts SET custom_fields = ? WHERE id = ?', [$merged, $contact['id']]);
        }
        if (!$double) {
            self::join($groupId, (int) $contact['id']);
            return 'ok';
        }
        $sentAt = $contact['confirm_sent_at'] ?? null;
        if ($sentAt && strtotime($sentAt . ' UTC') > time() - self::COOLDOWN) {
            return 'ok';
        }
        $db->run('UPDATE contacts SET confirm_sent_at = ? WHERE id = ?', [now(), $contact['id']]);
        self::sendConfirmation($form, (int) $contact['id'], $email, $first);
        return 'ok';
    }

    /** @return array{ok:bool,message:string,form_name:?string} */
    public static function confirm(string $token): array
    {
        $t = ConfirmToken::verify($token, Crypto::signingKey(), time());
        if ($t === null) {
            return ['ok' => false, 'message' => 'This confirmation link is invalid or has expired. Please sign up again.', 'form_name' => null];
        }
        $form = SignupForm::find($t['form_id']);
        $contact = $form ? Contact::firstWhere(['id' => $t['contact_id'], 'user_id' => $form['user_id']]) : null;
        if (!$form || !$contact || in_array($contact['status'], ['bounced', 'complained', 'blocked'], true)) {
            return ['ok' => false, 'message' => 'This confirmation link is no longer valid.', 'form_name' => null];
        }
        $db = Database::conn();
        if (in_array($contact['status'], ['pending', 'unsubscribed'], true)) {
            $db->run("UPDATE contacts SET status = 'subscribed' WHERE id = ?", [$contact['id']]);
            Suppression::lift((int) $form['user_id'], (string) $contact['email']);
        }
        self::join((int) $form['group_id'], (int) $contact['id']);
        return ['ok' => true, 'message' => 'Thank you! Your subscription is confirmed.', 'form_name' => (string) $form['name']];
    }

    /** Subject and body for the confirmation email. Pure, so it can be tested. @return array{0:string,1:string} [message_id, raw] */
    public static function confirmationMessage(array $acct, array $form, string $to, string $first, string $link): array
    {
        $hello = $first !== '' ? Lang::tr('Hi :name,', ['name' => $first]) : Lang::tr('Hello,');
        $text = "{$hello}\n\n" . Lang::tr('Please confirm that you want to receive emails by opening this link:') . "\n\n{$link}\n\n"
            . Lang::tr('If you did not sign up, just ignore this message and you will not be added.') . "\n";
        $html = '<div style="font:15px/1.6 system-ui,sans-serif;max-width:520px"><p>' . e($hello) . '</p>'
            . '<p>' . e(Lang::tr('Please confirm that you want to receive emails from us.')) . '</p>'
            . '<p><a href="' . e($link) . '" style="display:inline-block;background:#0d6efd;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">' . e(Lang::tr('Confirm my subscription')) . '</a></p>'
            . '<p style="color:#666;font-size:13px">' . e(Lang::tr('Or open this address:')) . ' ' . e($link) . '<br>' . e(Lang::tr('If you did not sign up, ignore this message and you will not be added.')) . '</p></div>';
        return MimeMessage::build([
            'from_email' => (string) $acct['from_email'], 'from_name' => (string) $acct['from_name'], 'to' => $to,
            'reply_to' => (string) ($acct['reply_to'] ?? ''), 'subject' => Lang::tr('Please confirm your subscription'),
            'text' => $text, 'html' => $html,
            'message_id_domain' => substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1),
            'headers' => ['Auto-Submitted' => 'auto-generated'],
        ]);
    }

    private static function sendConfirmation(array $form, int $contactId, string $email, string $first): void
    {
        $aid = (int) $form['user_id'];
        try {
            $acct = SmtpAccount::forAccount($aid)[0] ?? null;
            $base = rtrim((string) \App\Models\Setting::get('base_url', ''), '/');
            if (!$acct || $base === '') {
                throw new \RuntimeException(!$acct ? 'no sending account is set up' : 'base_url is not set');
            }
            $link = $base . '/f/confirm/' . ConfirmToken::make($contactId, (int) $form['id'], time(), Crypto::signingKey());
            [, $raw] = self::confirmationMessage($acct, $form, $email, $first, $link);
            $client = Mailer::connect($acct, 10);
            try {
                $client->send((string) $acct['from_email'], $email, $raw);
            } finally {
                $client->close();
            }
        } catch (\Throwable $e) {
            // The owner needs to know sign-ups are not getting their confirmation email.
            ActivityLog::log($aid, 'form.confirm_failed', 'signup_form', (int) $form['id'], $e->getMessage());
        }
    }

    private static function join(int $groupId, int $contactId): void
    {
        Database::conn()->run('INSERT IGNORE INTO contact_group_members (group_id, contact_id) VALUES (?, ?)', [$groupId, $contactId]);
    }

    private static function inGroup(int $groupId, int $contactId): bool
    {
        return Database::conn()->value('SELECT 1 FROM contact_group_members WHERE group_id = ? AND contact_id = ?', [$groupId, $contactId]) !== null;
    }

    public static function cleanName(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F<>]/u', '', $s) ?? '';
        return mb_substr(trim($s), 0, 100);
    }
}
