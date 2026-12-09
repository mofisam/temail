<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for Compose (a message to one or a few people). */
final class ComposeRules
{
    public const MAX_RECIPIENTS = 20;

    /**
     * Reads "ada@x.com, Bob <bob@y.com>; carol@z.com" (commas, semicolons, spaces or new lines).
     * @return array{0:string[],1:string[]} [valid lowercase unique addresses, things that were not addresses]
     */
    public static function parseRecipients(string $raw): array
    {
        $raw = (string) preg_replace('/<([^<>]*)>/', ' $1 ', $raw); // "Bob <bob@y.com>" -> "Bob  bob@y.com "
        $valid = [];
        $bad = [];
        foreach (preg_split('/[\s,;]+/', trim($raw)) ?: [] as $piece) {
            $piece = trim($piece, " \t\"'<>()");
            if ($piece === '') {
                continue;
            }
            $email = strtolower($piece);
            if (MimeMessage::isValidEmail($email)) {
                $valid[$email] = true;
            } elseif (str_contains($piece, '@')) {
                $bad[$piece] = true; // looked like an address but is not valid; plain words from a "Name <x>" are ignored
            }
        }
        return [array_keys($valid), array_keys($bad)];
    }

    /** Plain text typed in Compose -> simple HTML: paragraphs, line breaks, web addresses made clickable. Merge tags are left alone. */
    public static function toHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        $paras = preg_split('/\n{2,}/', $text) ?: [];
        $out = [];
        foreach ($paras as $p) {
            $h = htmlspecialchars($p, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $h = (string) preg_replace_callback('~\bhttps?://[^\s<>"]+~i', static function (array $m): string {
                $url = $m[0];
                $trail = '';
                while ($url !== '' && str_contains('.,;:!?)', substr($url, -1))) {
                    $trail = substr($url, -1) . $trail;
                    $url = substr($url, 0, -1);
                }
                return '<a href="' . $url . '">' . $url . '</a>' . $trail;
            }, $h);
            $out[] = '<p style="margin:0 0 14px;line-height:1.5">' . nl2br($h, false) . '</p>';
        }
        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#222">' . implode("\n", $out) . '</div>';
    }

    /** Name shown in the campaign list and reports. */
    public static function title(array $emails, string $subject): string
    {
        $first = $emails[0] ?? '';
        $more = count($emails) > 1 ? ' +' . (count($emails) - 1) : '';
        return mb_substr('To ' . $first . $more . ': ' . $subject, 0, 150);
    }

    /** @return ?string error text */
    public static function validate(array $emails, array $bad, string $subject, string $body): ?string
    {
        if ($bad) {
            return 'These do not look like email addresses: ' . implode(', ', array_slice($bad, 0, 3)) . '.';
        }
        if (!$emails) {
            return 'Enter at least one email address to send to.';
        }
        if (count($emails) > self::MAX_RECIPIENTS) {
            return 'Compose is for individuals: up to ' . self::MAX_RECIPIENTS . ' people at a time. Use a campaign to write to a group.';
        }
        if (trim($subject) === '') {
            return 'Write a subject.';
        }
        if (trim($body) === '') {
            return 'Write your message.';
        }
        if (strlen($body) > 200_000) {
            return 'That message is too long.';
        }
        return null;
    }
}
