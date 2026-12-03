<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Parses a raw RFC 5322 / MIME message into plain PHP data. Pure: no network, no database.
 * Handles multipart (nested), base64 / quoted-printable, charsets, RFC 2047 headers,
 * delivery-status reports (bounces) and attached original messages.
 * Attachments come back with name, type, size and (when within the size limit) their decoded bytes in 'data'; the caller decides what to keep.
 */
final class MailParser
{
    private const MAX_DEPTH = 8;

    /**
     * @return array{
     *   message_id:?string, in_reply_to:?string, references:string[], from_name:string, from_email:string,
     *   to:string[], cc:string[], reply_to:?string, subject:string, date:string, text:string, html:string,
     *   attachments:array<int,array{name:string,type:string,size:int,data:?string}>, has_attachments:bool, is_auto:bool,
     *   report_type:?string, dsn:?string, original_message_id:?string, original_headers:?string, return_path:?string
     * }
     */
    public static function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        [$hdrBlock, $body] = self::split($raw);
        $h = self::headers($hdrBlock);

        $acc = ['text' => '', 'html' => '', 'attachments' => [], 'dsn' => null, 'original_headers' => null, 'original_message_id' => null];
        self::walk($h, $body, $acc, 0);

        $html = $acc['html'];
        $text = $acc['text'];
        if (trim($text) === '' && trim($html) !== '') {
            $text = MimeMessage::htmlToText($html);
        }

        $from = self::addresses(self::value($h, 'from'));
        $ct = self::contentType($h);
        $subject = trim(self::decodeHeader(self::value($h, 'subject')));
        $auto = strtolower(self::value($h, 'auto-submitted'));
        $isAuto = ($auto !== '' && $auto !== 'no')
            || (bool) preg_match('/^(auto(matic)?[ -]?reply|out of office|autoreply|away from)/i', $subject)
            || strtolower(self::value($h, 'x-autoreply')) !== '' || strtolower(self::value($h, 'x-autorespond')) !== '';

        return [
            'message_id'  => self::msgId(self::value($h, 'message-id')),
            'in_reply_to' => self::msgId(self::value($h, 'in-reply-to')),
            'references'  => self::msgIds(self::value($h, 'references')),
            'from_name'   => $from[0]['name'] ?? '',
            'from_email'  => $from[0]['email'] ?? '',
            'to'          => array_column(self::addresses(self::value($h, 'to')), 'email'),
            'cc'          => array_column(self::addresses(self::value($h, 'cc')), 'email'),
            'reply_to'    => (self::addresses(self::value($h, 'reply-to'))[0]['email'] ?? null),
            'subject'     => mb_substr($subject, 0, 500),
            'date'        => self::date(self::value($h, 'date')),
            'text'        => $text,
            'html'        => $html,
            'attachments' => $acc['attachments'],
            'has_attachments' => $acc['attachments'] !== [],
            'is_auto'     => $isAuto,
            'report_type' => $ct['type'] === 'multipart/report' ? strtolower($ct['params']['report-type'] ?? '') : null,
            'dsn'         => $acc['dsn'],
            'original_message_id' => $acc['original_message_id'],
            'original_headers'    => $acc['original_headers'],
            'return_path' => (self::addresses(self::value($h, 'return-path'))[0]['email'] ?? null),
        ];
    }

    // ---- structure --------------------------------------------------------

    private static function walk(array $h, string $body, array &$acc, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        $ct = self::contentType($h);
        $type = $ct['type'];

        if (str_starts_with($type, 'multipart/')) {
            $boundary = $ct['params']['boundary'] ?? '';
            if ($boundary === '') {
                return;
            }
            foreach (self::splitParts($body, $boundary) as $part) {
                [$ph, $pb] = self::split($part);
                self::walk(self::headers($ph), $pb, $acc, $depth + 1);
            }
            return;
        }
        if ($type === 'message/delivery-status') {
            $acc['dsn'] = ($acc['dsn'] ?? '') . $body . "\n\n";
            return;
        }
        if ($type === 'message/rfc822' || $type === 'text/rfc822-headers') {
            [$oh] = self::split($body);
            $oh = $oh !== '' ? $oh : $body;
            if ($acc['original_headers'] === null) {
                $acc['original_headers'] = mb_substr($oh, 0, 4000);
                $acc['original_message_id'] = self::msgId(self::value(self::headers($oh), 'message-id'));
            }
            return;
        }

        $disp = strtolower(self::value($h, 'content-disposition'));
        $isAttachment = str_starts_with($disp, 'attachment') || (isset($ct['params']['name']) && !str_starts_with($type, 'text/'))
            || (!str_starts_with($type, 'text/') && $type !== '');
        if (str_starts_with($type, 'text/') && !str_starts_with($disp, 'attachment') && ($type === 'text/plain' || $type === 'text/html')) {
            $decoded = self::decodeBody($body, strtolower(trim(self::value($h, 'content-transfer-encoding'))), $ct['params']['charset'] ?? 'utf-8');
            if ($type === 'text/html') {
                $acc['html'] .= $decoded;
            } else {
                $acc['text'] .= ($acc['text'] !== '' ? "\n\n" : '') . $decoded;
            }
            return;
        }
        if ($isAttachment || $type === 'text/calendar' || $type === 'text/csv') {
            $name = $ct['params']['name'] ?? '';
            if ($name === '' && preg_match('/filename\*?=(?:"([^"]*)"|([^;\s]+))/i', self::value($h, 'content-disposition'), $m)) {
                $name = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
            }
            $cte = strtolower(trim(self::value($h, 'content-transfer-encoding')));
            $estimate = (int) (strlen($body) * ($cte === 'base64' ? 0.75 : 1));
            $data = null;
            if ($estimate <= AttachmentRules::MAX_INBOUND_BYTES) {
                $data = self::decodeBinary($body, $cte);
            }
            $acc['attachments'][] = [
                'name' => mb_substr(self::decodeHeader($name) ?: 'attachment', 0, 190),
                'type' => $type !== '' ? $type : 'application/octet-stream',
                'size' => $data !== null ? strlen($data) : $estimate,
                'data' => $data,
            ];
        }
    }

    private static function split(string $s): array
    {
        $pos = strpos($s, "\n\n");
        if ($pos === false) {
            return [str_starts_with($s, "\n") ? '' : $s, str_starts_with($s, "\n") ? substr($s, 1) : ''];
        }
        return [substr($s, 0, $pos), substr($s, $pos + 2)];
    }

    /** @return string[] */
    private static function splitParts(string $body, string $boundary): array
    {
        $parts = [];
        $q = preg_quote($boundary, '/');
        if (preg_match('/^--' . $q . '--[ \t]*$/m', $body, $end, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $end[0][1]); // drop the epilogue after the closing boundary
        }
        $chunks = preg_split('/^--' . $q . '[ \t]*$/m', $body);
        foreach (array_slice($chunks ?: [], 1) as $c) { // first chunk is the preamble (often empty)
            $c = ltrim($c, "\n");
            if (trim($c) !== '') {
                $parts[] = rtrim($c, "\n") . "\n";
            }
        }
        return $parts;
    }

    // ---- headers ----------------------------------------------------------

    /** @return array<string,string[]> lowercase name => raw (unfolded) values */
    private static function headers(string $block): array
    {
        $block = preg_replace('/\n[ \t]+/', ' ', $block) ?? $block;
        $out = [];
        foreach (explode("\n", $block) as $line) {
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$name, $val] = explode(':', $line, 2);
            $out[strtolower(trim($name))][] = trim($val);
        }
        return $out;
    }

    private static function value(array $h, string $name): string
    {
        return $h[$name][0] ?? '';
    }

    /** @return array{type:string,params:array<string,string>} */
    private static function contentType(array $h): array
    {
        $raw = self::value($h, 'content-type');
        if ($raw === '') {
            return ['type' => 'text/plain', 'params' => []];
        }
        $bits = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $raw) ?: [$raw];
        $type = strtolower(trim((string) array_shift($bits)));
        $params = [];
        foreach ($bits as $b) {
            if (preg_match('/^\s*([\w\-]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^\s;]*))/', $b, $m)) {
                $params[strtolower($m[1])] = $m[2] !== '' ? stripslashes($m[2]) : ($m[3] ?? '');
            }
        }
        return ['type' => $type, 'params' => $params];
    }

    public static function decodeHeader(string $v): string
    {
        if ($v === '' || !str_contains($v, '=?')) {
            return self::utf8($v);
        }
        $d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        if ($d === false || $d === '') {
            $d = (string) @mb_decode_mimeheader($v);
        }
        return self::utf8($d);
    }

    /** @return array<int,array{name:string,email:string}> */
    public static function addresses(string $v): array
    {
        $v = self::decodeHeader($v);
        $out = [];
        // "Name" <a@b>, Name <a@b>, a@b
        preg_match_all('/(?:"([^"]*)"|([^<>,;"]*?))\s*<\s*([^<>\s,;]+@[^<>\s,;]+)\s*>|([^\s<>,;"]+@[^\s<>,;"]+)/', $v, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $email = strtolower(trim($x[3] !== '' ? $x[3] : ($x[4] ?? '')));
            if ($email === '' || !MimeMessage::isValidEmail($email)) {
                continue;
            }
            $name = trim($x[1] !== '' ? $x[1] : ($x[2] ?? ''));
            $out[] = ['name' => mb_substr($name, 0, 190), 'email' => mb_substr($email, 0, 190)];
        }
        return $out;
    }

    private static function msgId(string $v): ?string
    {
        return self::msgIds($v)[0] ?? null;
    }

    /** @return string[] ids without angle brackets */
    private static function msgIds(string $v): array
    {
        preg_match_all('/<([^<>\s]{3,250})>/', $v, $m);
        return $m[1];
    }

    private static function date(string $v): string
    {
        $t = $v !== '' ? strtotime($v) : false;
        if ($t === false || $t > time() + 86400 || $t < 0) {
            $t = time();
        }
        return gmdate('Y-m-d H:i:s', $t);
    }

    // ---- bodies -----------------------------------------------------------

    private static function decodeBody(string $body, string $cte, string $charset): string
    {
        if ($cte === 'base64') {
            $body = (string) base64_decode(preg_replace('/\s+/', '', $body) ?? '', false);
        } elseif ($cte === 'quoted-printable') {
            $body = quoted_printable_decode($body);
        }
        $charset = strtolower(trim($charset, " \"'"));
        if ($charset !== '' && $charset !== 'utf-8' && $charset !== 'us-ascii') {
            $conv = @mb_convert_encoding($body, 'UTF-8', $charset);
            if (is_string($conv)) {
                $body = $conv;
            }
        }
        return self::utf8($body);
    }

    /** Attachment bytes: undo base64 / quoted-printable, nothing else. */
    private static function decodeBinary(string $body, string $cte): string
    {
        if ($cte === 'base64') {
            return (string) base64_decode(preg_replace('/\s+/', '', $body) ?? '', false);
        }
        if ($cte === 'quoted-printable') {
            return quoted_printable_decode($body);
        }
        return $body;
    }

    private static function utf8(string $s): string
    {
        return mb_check_encoding($s, 'UTF-8') ? $s : (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
