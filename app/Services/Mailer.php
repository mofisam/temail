<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/** Glue between a stored smtp_accounts row and the SMTP client. */
final class Mailer
{
    /** Open an authenticated connection for an smtp_accounts row. */
    public static function connect(array $acct, int $timeout = 15): SmtpClient
    {
        $pass = Crypto::decrypt((string) $acct['password_enc']);
        if ($pass === null) {
            throw new SmtpException('The saved password could not be read. Edit the account and enter the password again.');
        }
        if (($err = NetGuard::hostError((string) $acct['host'])) !== null) {
            throw new SmtpException($err);
        }
        $client = new SmtpClient(
            (string) $acct['host'], (int) $acct['port'], (string) $acct['encryption'],
            (string) $acct['username'], $pass, $timeout,
            Config::get('smtp_verify_peer', true) !== false && (int) ($acct['verify_cert'] ?? 1) === 1
        );
        $client->connect();
        return $client;
    }

    /** Send one test message. Returns the server's final reply. Throws SmtpException on failure. */
    public static function sendTest(array $acct, string $to): string
    {
        $domain = substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1);
        [, $raw] = MimeMessage::build([
            'from_email' => $acct['from_email'], 'from_name' => $acct['from_name'], 'to' => $to,
            'reply_to' => $acct['reply_to'] ?? '',
            'subject' => 'Test email from ' . app_name(),
            'html' => '<p>This is a test message.</p><p>If you can read it, your SMTP settings (<strong>'
                . e($acct['label']) . '</strong>) are working.</p>',
            'message_id_domain' => $domain,
        ]);
        $client = self::connect($acct);
        try {
            return $client->send((string) $acct['from_email'], $to, $raw);
        } finally {
            $client->close();
        }
    }
}
