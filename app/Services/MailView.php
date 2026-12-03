<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Prepares a received email for display. Incoming mail is untrusted, so there are three layers:
 *  1. this class strips scripts, event handlers, forms, <base>/<link>/<meta> and (by default) remote images;
 *  2. the page puts the result in an <iframe sandbox> without allow-scripts / allow-same-origin;
 *  3. the document carries a Content-Security-Policy that forbids scripts, frames and (by default) remote loads.
 * Blocking remote images also stops senders from seeing that and when you opened their mail.
 */
final class MailView
{
    /** @return array{html:string,blocked:int} full srcdoc document and how many remote resources were blocked */
    public static function document(string $html, bool $allowImages): array
    {
        $html = StarterTemplates::sanitize($html);
        $html = (string) preg_replace('#<\s*(base|link|meta|title|svg|math)\b[^>]*>(.*?<\s*/\s*\1\s*>)?#is', '', $html);
        $html = (string) preg_replace('#<\s*/?\s*(html|head|body)\b[^>]*>#i', '', $html);
        $html = (string) preg_replace('/\ssrcdoc\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $html);

        $blocked = 0;
        if (!$allowImages) {
            $html = (string) preg_replace_callback('/\s(src|srcset|background|poster)\s*=\s*("([^"]*)"|\'([^\']*)\')/i', static function (array $m) use (&$blocked): string {
                $val = trim($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
                if (preg_match('#^(https?:)?//#i', $val) || preg_match('/^(srcset)$/i', $m[1])) {
                    $blocked++;
                    return '';
                }
                return $m[0];
            }, $html);
            $html = (string) preg_replace_callback('/url\(\s*[\'"]?\s*((?:https?:)?\/\/[^)]*)\)/i', static function () use (&$blocked): string {
                $blocked++;
                return 'none';
            }, $html);
        }
        $html = (string) preg_replace('/@import[^;]*;?/i', '', $html);

        $img = $allowImages ? "img-src https: http: data:;" : "img-src data:;";
        $csp = "default-src 'none'; {$img} style-src 'unsafe-inline'; font-src data:; base-uri 'none'; form-action 'none'";
        $doc = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="' . $csp . '">'
            . '<base target="_blank"><style>body{font:14px/1.5 system-ui,sans-serif;margin:12px;word-wrap:break-word}img{max-width:100%;height:auto}</style></head><body>'
            . $html . '</body></html>';
        return ['html' => $doc, 'blocked' => $blocked];
    }

    /** Plain-text body as safe HTML: escaped, line breaks kept, bare links clickable. */
    public static function text(string $text): string
    {
        $t = e($text);
        $t = (string) preg_replace('~(https?://[^\s<>"\']+[^\s<>"\'.,;:!?)])~i', '<a href="$1" target="_blank" rel="noopener noreferrer nofollow">$1</a>', $t);
        return nl2br($t, false);
    }

    /** "> " quoted copy of a message for the reply box. */
    public static function quote(string $text, string $who, string $when): string
    {
        $text = trim(str_replace("\r", '', $text));
        $lines = explode("\n", mb_substr($text, 0, 6000));
        return "\n\nOn {$when}, {$who} wrote:\n" . implode("\n", array_map(static fn($l) => '> ' . $l, $lines));
    }

    public static function replySubject(string $s): string
    {
        $s = trim($s);
        return preg_match('/^re:/i', $s) ? $s : 'Re: ' . ($s !== '' ? $s : '(no subject)');
    }
}
