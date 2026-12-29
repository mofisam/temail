<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/** Sends the vendor's own mail (receipts, reminders) through the SMTP settings in .env (MAIL_*). Hosted edition only. */
final class VendorMail
{
    /** Test hook: when set, called instead of opening a connection: fn(string $to, string $subject, string $raw): void */
    public static ?\Closure $transport = null;

    public static function configured(): bool
    {
        return self::$transport !== null || (Config::get('mail.host', '') !== '' && Config::get('mail.from', '') !== '');
    }

    public static function appUrl(): string
    {
        $u = rtrim((string) Config::get('app_url', ''), '/');
        if ($u === '' && ($d = (string) Config::get('license.domain', '')) !== '') {
            $u = 'https://' . $d;
        }
        return $u;
    }

    /** @return ?string error text, null when sent */
    public static function send(string $to, array $mail): ?string
    {
        if (!self::configured()) {
            return 'Mail is not set up (MAIL_* in .env).';
        }
        $from = (string) Config::get('mail.from', 'billing@localhost');
        try {
            [, $raw] = MimeMessage::build([
                'from_email' => $from, 'from_name' => (string) Config::get('mail.from_name', 'TEmailBox'), 'to' => $to,
                'subject' => $mail['subject'], 'text' => $mail['text'], 'html' => $mail['html'],
                'message_id_domain' => substr(strrchr($from, '@') ?: '@localhost', 1),
            ]);
            if (self::$transport !== null) {
                (self::$transport)($to, $mail['subject'], $raw);
                return null;
            }
            $host = (string) Config::get('mail.host');
            if (($err = NetGuard::hostError($host)) !== null) {
                return $err;
            }
            $c = new SmtpClient($host, (int) Config::get('mail.port', 587), (string) Config::get('mail.encryption', 'tls'),
                (string) Config::get('mail.user', ''), (string) Config::get('mail.pass', ''), 15, true);
            $c->connect();
            try { $c->send($from, $to, $raw); } finally { $c->close(); }
            return null;
        } catch (\Throwable $e) {
            error_log('vendor mail to ' . $to . ': ' . $e->getMessage());
            return $e->getMessage();
        }
    }
}
