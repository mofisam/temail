<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Decides whether a parsed message is a bounce (non-delivery report) and why.
 * Pure. It never touches the database: MailSync matches the result to a campaign recipient.
 */
final class BounceParser
{
    /**
     * @param array $m result of MailParser::parse()
     * @return ?array{kind:string,email:?string,message_id:?string,status:?string,reason:string}
     *         kind is "complaint" (recipient pressed spam), "hard" (address is bad: suppress) or "soft" (temporary/unclear: count it). null = not a bounce.
     */
    public static function analyse(array $m): ?array
    {
        if (($m['report_type'] ?? null) === 'feedback-report') {
            return self::complaint($m);
        }
        $isReport = $m['report_type'] === 'delivery-status';
        $fromDaemon = (bool) preg_match('/^(mailer-daemon|mailerdaemon|postmaster|mail-daemon|bounces?)(\+[^@]*)?@/i', (string) $m['from_email']);

        // Only a delivery-status report or a mail-system sender counts. A person writing "my parcel was not delivered"
        // must never be read as a bounce of one of our emails.
        if (!$isReport && !$fromDaemon) {
            return null;
        }
        // Out-of-office replies are not bounces, unless the server marked it as a delivery report.
        if (!$isReport && $m['is_auto'] && !$fromDaemon) {
            return null;
        }

        $fields = self::dsnFields((string) ($m['dsn'] ?? ''));
        $action = strtolower($fields['action'] ?? '');
        if ($action !== '' && $action !== 'failed') {
            return null; // delayed / delivered / relayed / expanded
        }

        $status = $fields['status'] ?? null;
        $diag = trim(($fields['diagnostic-code'] ?? '') . ' ' . ($fields['diag'] ?? ''));
        $text = (string) $m['text'];
        $reasonSrc = $diag !== '' ? $diag : mb_substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, 400);

        $email = $fields['final-recipient'] ?? ($fields['original-recipient'] ?? null);
        if ($email === null && preg_match('/^x-failed-recipients:\s*(\S+@\S+)/mi', (string) $m['original_headers'] . "\n" . $text, $x)) {
            $email = $x[1];
        }
        if ($email === null && preg_match('/(?:to|for|recipient|address)\s*:?\s*<?([\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+)>?/i', $text, $x)) {
            $email = $x[1];
        }
        $email = $email !== null ? strtolower(trim($email, " <>\t\n.,;:")) : null;

        $messageId = $m['original_message_id'];
        if ($messageId === null && preg_match('/message-id:\s*<([^<>\s]+)>/i', $text, $x)) {
            $messageId = $x[1];
        }
        if ($messageId === null) { // some servers answer "In-Reply-To" our message
            $messageId = $m['in_reply_to'] ?? ($m['references'][0] ?? null);
        }

        $kind = self::classify($status, $reasonSrc);
        if ($kind === null) {
            // A report that we cannot interpret: only a proper DSN with a failed action is certain enough to count.
            if ($isReport && $action === 'failed') {
                $kind = 'soft';
            } else {
                return null;
            }
        }
        return ['kind' => $kind, 'email' => $email, 'message_id' => $messageId, 'status' => $status, 'reason' => mb_substr($reasonSrc, 0, 480)];
    }

    /** A feedback-loop report (ARF): a person pressed "this is spam". */
    private static function complaint(array $m): array
    {
        $blob = (string) ($m['dsn'] ?? '') . "\n" . (string) $m['text'];
        $email = null;
        if (preg_match('/^original-rcpt-to:\s*<?([^\s<>]+@[^\s<>]+)>?/mi', $blob, $x)
            || preg_match('/^removal-recipient:\s*<?([^\s<>]+@[^\s<>]+)>?/mi', $blob, $x)
            || preg_match('/^to:\s*<?([^\s<>]+@[^\s<>]+)>?/mi', (string) $m['original_headers'], $x)) {
            $email = strtolower(trim($x[1], " <>\t\n.,;:"));
        }
        $messageId = $m['original_message_id'];
        if ($messageId === null && preg_match('/message-id:\s*<([^<>\s]+)>/i', $blob . "\n" . (string) $m['original_headers'], $x)) {
            $messageId = $x[1];
        }
        return ['kind' => 'complaint', 'email' => $email, 'message_id' => $messageId, 'status' => null, 'reason' => 'Marked as spam by the recipient'];
    }

    /** "hard", "soft" or null when it cannot tell. */
    public static function classify(?string $status, string $diagnostic): ?string
    {
        $d = strtolower($diagnostic);
        if (preg_match('/(mailbox (is )?full|over ?quota|quota exceeded|insufficient (system )?storage|storage limit)/', $d)) {
            return 'soft';
        }
        if (preg_match('/(spam|blocked|blacklist|blocklist|reputation|policy|rbl|rate limit|too many|greylist|try again|temporar)/', $d)
            && !preg_match('/(user unknown|no such user|does not exist)/', $d)) {
            return 'soft';
        }
        if ($status !== null && preg_match('/^([245])\.(\d{1,3})\.(\d{1,3})$/', $status, $s)) {
            if ($s[1] === '4') {
                return 'soft';
            }
            if ($s[1] === '5') {
                if ($s[2] === '2' && $s[3] === '2') { return 'soft'; }          // mailbox full
                if ($s[2] === '3' && $s[3] === '4') { return 'soft'; }          // message too big
                if ($s[2] === '4' || $s[2] === '7') { return 'soft'; }          // routing / policy
                return 'hard';
            }
            return null; // 2.x.x is success
        }
        if (preg_match('/(user unknown|no such user|does not exist|unknown recipient|invalid recipient|address rejected|mailbox unavailable|account (is )?(disabled|inactive)|recipient not found|no mailbox here)/', $d)) {
            return 'hard';
        }
        return null;
    }

    /** @return array<string,string> fields of the first per-recipient block that has an Action */
    private static function dsnFields(string $dsn): array
    {
        $dsn = str_replace("\r", '', $dsn);
        foreach (preg_split('/\n\s*\n/', $dsn) ?: [] as $block) {
            $block = preg_replace('/\n[ \t]+/', ' ', $block) ?? $block;
            $f = [];
            foreach (explode("\n", $block) as $line) {
                if (preg_match('/^([\w\-]+):\s*(.*)$/', $line, $x)) {
                    $f[strtolower($x[1])] = trim($x[2]);
                }
            }
            if (isset($f['action']) || isset($f['final-recipient'])) {
                foreach (['final-recipient', 'original-recipient'] as $k) {
                    if (isset($f[$k])) {
                        $f[$k] = trim((string) preg_replace('/^[\w\-]+;\s*/', '', $f[$k]));
                    }
                }
                if (isset($f['status']) && !preg_match('/^\d\.\d{1,3}\.\d{1,3}$/', $f['status'])) {
                    unset($f['status']);
                }
                if (isset($f['diagnostic-code'])) {
                    $f['diagnostic-code'] = trim((string) preg_replace('/^[\w\-]+;\s*/', '', $f['diagnostic-code']));
                }
                return $f;
            }
        }
        return [];
    }
}
