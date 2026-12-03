<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Builds an RFC 5322 message: multipart/alternative (text + html), optional attachments.
 * Header values are stripped of CR/LF so user-supplied text can never inject headers.
 */
final class MimeMessage
{
    /**
     * @param array{
     *   from_email:string, from_name?:string, to:string, to_name?:string, subject:string,
     *   html?:string, text?:string, reply_to?:string, message_id_domain?:string,
     *   headers?:array<string,string>, attachments?:array<int,array{path:string,name:string,mime:string}>
     * } $m
     * @return array{0:string,1:string} [message_id (without <>), raw message]
     */
    public static function build(array $m): array
    {
        $domain = preg_replace('/[^a-z0-9.\-]/i', '', $m['message_id_domain'] ?? '') ?: 'localhost';
        $messageId = bin2hex(random_bytes(16)) . '@' . $domain;

        $h = [];
        $h[] = 'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000';
        $h[] = 'From: ' . self::address($m['from_email'], $m['from_name'] ?? '');
        $h[] = 'To: ' . self::address($m['to'], $m['to_name'] ?? '');
        if (!empty($m['reply_to'])) {
            $h[] = 'Reply-To: ' . self::clean($m['reply_to']);
        }
        $h[] = 'Subject: ' . self::encodeHeader($m['subject']);
        $h[] = 'Message-ID: <' . $messageId . '>';
        $h[] = 'MIME-Version: 1.0';
        foreach (($m['headers'] ?? []) as $name => $value) {
            if (preg_match('/^[A-Za-z0-9\-]+$/', (string) $name)) {
                $h[] = $name . ': ' . self::clean((string) $value);
            }
        }

        $html = (string) ($m['html'] ?? '');
        $text = (string) ($m['text'] ?? '');
        if ($text === '' && $html !== '') {
            $text = self::htmlToText($html);
        }
        $attachments = $m['attachments'] ?? [];

        $alt = self::alternative($text, $html);
        if (!$attachments) {
            $h[] = $alt['header'];
            $body = $alt['body'];
        } else {
            $b = '=_mix_' . bin2hex(random_bytes(8));
            $h[] = 'Content-Type: multipart/mixed; boundary="' . $b . '"';
            $body = "--{$b}\r\n" . $alt['header'] . "\r\n\r\n" . $alt['body'] . "\r\n";
            foreach ($attachments as $a) {
                $data = @file_get_contents($a['path']);
                if ($data === false) {
                    continue;
                }
                $fname = self::encodeHeader(str_replace(['"', "\r", "\n"], '', $a['name']));
                $mime = preg_match('#^[\w.+\-]+/[\w.+\-]+$#', $a['mime']) ? $a['mime'] : 'application/octet-stream';
                $body .= "--{$b}\r\nContent-Type: {$mime}; name=\"{$fname}\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$fname}\"\r\n\r\n"
                    . chunk_split(base64_encode($data), 76, "\r\n");
            }
            $body .= "--{$b}--\r\n";
        }

        return [$messageId, implode("\r\n", $h) . "\r\n\r\n" . $body];
    }

    public static function isValidEmail(string $e): bool
    {
        return strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $e);
    }

    /** Crude but serviceable plain-text version of an HTML body. */
    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $html = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|tr|li)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
    }

    // ---------------------------------------------------------------------

    /** @return array{header:string, body:string} */
    private static function alternative(string $text, string $html): array
    {
        if ($html === '') {
            return [
                'header' => "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable",
                'body'   => quoted_printable_encode($text),
            ];
        }
        $b = '=_alt_' . bin2hex(random_bytes(8));
        return [
            'header' => 'Content-Type: multipart/alternative; boundary="' . $b . '"',
            'body'   => "--{$b}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($text) . "\r\n"
                . "--{$b}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($html) . "\r\n--{$b}--",
        ];
    }

    private static function clean(string $v): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $v));
    }

    private static function encodeHeader(string $v): string
    {
        $v = self::clean($v);
        if (preg_match('/^[\x20-\x7E]*$/', $v)) {
            return $v;
        }
        // One encoded-word per ~36 chars keeps each line under the 76 char limit.
        $words = [];
        foreach (mb_str_split($v, 36, 'UTF-8') as $chunk) {
            $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        }
        return implode("\r\n ", $words);
    }

    private static function address(string $email, string $name): string
    {
        $email = str_replace(['<', '>', "\r", "\n", ' '], '', $email);
        $name = self::clean($name);
        if ($name === '') {
            return $email;
        }
        $enc = preg_match('/^[\x20-\x7E]*$/', $name) ? '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $name) . '"' : self::encodeHeader($name);
        return $enc . ' <' . $email . '>';
    }
}
