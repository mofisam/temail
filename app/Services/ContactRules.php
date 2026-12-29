<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Rules for the public contact page (no account needed). Pure: no database, no clock of its own. */
final class ContactRules
{
    public const TOPICS = ['sales' => 'Buying TEmailBox', 'support' => 'Help with my account', 'billing' => 'Payments and invoices', 'selfhost' => 'Self-hosting my own copy', 'other' => 'Something else'];
    public const MIN_SECONDS = 3;       // a person needs longer than this to fill the form; bots do not
    public const MAX_SECONDS = 7200;
    public const PER_IP_PER_HOUR = 5;
    public const PER_EMAIL_PER_DAY = 3;

    /** Signed timestamp put in the form when it is shown. */
    public static function formToken(int $now, string $key): string
    {
        return $now . '.' . hash_hmac('sha256', 'contact|' . $now, $key);
    }

    /** Seconds since the form was shown, or null when the token is missing or forged. */
    public static function formAge(string $token, int $now, string $key): ?int
    {
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m) || !hash_equals(hash_hmac('sha256', 'contact|' . $m[1], $key), $m[2])) {
            return null;
        }
        return $now - (int) $m[1];
    }

    /**
     * @return array{0:?array<string,string>,1:?string,2:bool} [clean data, message for the visitor, silent]
     * "silent" means: pretend it worked but keep nothing (a bot filled the hidden field or was too fast).
     */
    public static function parse(array $in, ?int $age, string $lang): array
    {
        if (trim((string) ($in['website'] ?? '')) !== '' || $age === null || $age < self::MIN_SECONDS) {
            return [null, null, true];
        }
        if ($age > self::MAX_SECONDS) {
            return [null, 'This page was open for a long time. Please send your message again.', false];
        }
        $clean = static fn($v, int $max): string => trim(mb_substr((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_scalar($v) ? (string) $v : ''), 0, $max));
        $name = preg_replace('/\s+/', ' ', $clean($in['name'] ?? '', 120)) ?? '';
        $email = strtolower($clean($in['email'] ?? '', 190));
        $topic = (string) ($in['topic'] ?? 'other');
        $msg = str_replace("\r\n", "\n", $clean($in['message'] ?? '', 4000));
        if ($name === '') {
            return [null, 'Please tell us your name.', false];
        }
        if (strlen($email) > 190 || !MimeMessage::isValidEmail($email)) {
            return [null, 'That email address does not look right. We need it to answer you.', false];
        }
        if (!isset(self::TOPICS[$topic])) {
            $topic = 'other';
        }
        if (mb_strlen($msg) < 10) {
            return [null, 'Please write a few words about what you need (at least 10 characters).', false];
        }
        if (preg_match_all('#https?://#i', $msg) > 3) {
            return [null, 'Please send at most three links in one message.', false];
        }
        return [['name' => $name, 'email' => $email, 'topic' => $topic, 'message' => $msg, 'lang' => preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $lang) ? $lang : ''], null, false];
    }

    public static function throttled(int $fromIpLastHour, int $fromEmailLastDay): ?string
    {
        if ($fromIpLastHour >= self::PER_IP_PER_HOUR || $fromEmailLastDay >= self::PER_EMAIL_PER_DAY) {
            return 'You have sent several messages already. Please wait a while; we will answer the ones we have.';
        }
        return null;
    }

    public static function replyError(string $text): ?string
    {
        $t = trim($text);
        if (mb_strlen($t) < 2) {
            return 'Write your reply first.';
        }
        return mb_strlen($t) > 8000 ? 'The reply is too long (8,000 characters at most).' : null;
    }

    /** One-line, header-safe subject for mail we send about a message. */
    public static function subjectFor(string $topic): string
    {
        return 'TEmailBox: ' . (self::TOPICS[$topic] ?? self::TOPICS['other']);
    }
}
