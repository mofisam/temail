<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Visual email builder, server side: turns a list of blocks into email-safe HTML (tables, inline styles) and back.
 * The blocks are kept inside the HTML as a comment, so the builder can open a design it made earlier.
 * Pure (no database), so every rule is unit-tested.
 */
final class EmailBlocks
{
    public const MAX_BLOCKS = 60;
    public const TYPES = ['heading', 'text', 'image', 'button', 'divider', 'spacer', 'footer'];
    private const MARK = '<!--tm-blocks:';

    public const DEFAULT_THEME = ['accent' => '#2f5bea', 'background' => '#f3f4f6'];

    /**
     * Clean untrusted input. Unknown types and fields are dropped; every value is cut to length.
     * @param mixed $blocks decoded JSON
     * @param mixed $theme  decoded JSON
     * @return array{0:list<array<string,mixed>>,1:array{accent:string,background:string},2:?string} [blocks, theme, error]
     */
    public static function clean(mixed $blocks, mixed $theme = null): array
    {
        $t = self::DEFAULT_THEME;
        if (is_array($theme)) {
            foreach (['accent', 'background'] as $k) {
                if (isset($theme[$k]) && is_string($theme[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $theme[$k])) {
                    $t[$k] = strtolower($theme[$k]);
                }
            }
        }
        if (!is_array($blocks) || !array_is_list($blocks)) {
            return [[], $t, 'The design is not valid.'];
        }
        if (count($blocks) > self::MAX_BLOCKS) {
            return [[], $t, 'A design can have at most 60 blocks.'];
        }
        $out = [];
        foreach ($blocks as $b) {
            if (!is_array($b) || !isset($b['type']) || !in_array($b['type'], self::TYPES, true)) {
                return [[], $t, 'The design is not valid.'];
            }
            $s = static fn(string $k, int $max): string => isset($b[$k]) && is_string($b[$k]) ? mb_substr(trim($b[$k]), 0, $max) : '';
            $align = isset($b['align']) && in_array($b['align'], ['left', 'center', 'right'], true) ? $b['align'] : 'left';
            switch ($b['type']) {
                case 'heading':
                    $out[] = ['type' => 'heading', 'text' => $s('text', 200), 'align' => $align];
                    break;
                case 'text':
                    $out[] = ['type' => 'text', 'text' => mb_substr(str_replace("\r", '', (string) ($b['text'] ?? '')), 0, 5000), 'align' => $align];
                    break;
                case 'image':
                    $src = $s('src', 500);
                    $link = $s('link', 500);
                    if ($src !== '' && !self::urlOk($src, false)) { return [[], $t, 'The image address must start with https:// (or http://).']; }
                    if ($link !== '' && !self::urlOk($link, true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                    $out[] = ['type' => 'image', 'src' => $src, 'alt' => $s('alt', 200), 'link' => $link];
                    break;
                case 'button':
                    $url = $s('url', 500);
                    if ($url !== '' && !self::urlOk($url, true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                    $color = isset($b['color']) && is_string($b['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $b['color']) ? strtolower($b['color']) : '';
                    $out[] = ['type' => 'button', 'label' => $s('label', 80), 'url' => $url, 'color' => $color, 'align' => $align];
                    break;
                case 'spacer':
                    $h = isset($b['height']) ? (int) $b['height'] : 24;
                    $out[] = ['type' => 'spacer', 'height' => max(8, min(120, $h))];
                    break;
                case 'footer':
                    $out[] = ['type' => 'footer', 'text' => $s('text', 500), 'label' => $s('label', 60) ?: 'Unsubscribe'];
                    break;
                default:
                    $out[] = ['type' => 'divider'];
            }
        }
        return [$out, $t, null];
    }

    /** http(s) always; mailto and merge tags only where $allowOther. Never javascript: or data:. */
    public static function urlOk(string $u, bool $allowOther): bool
    {
        if (preg_match('#^https?://[^\s<>"\']+$#i', $u)) {
            return true;
        }
        if (!$allowOther) {
            return false;
        }
        return (bool) preg_match('/^mailto:[^\s<>"\']+$/i', $u) || (bool) preg_match('/^\{\{\s*[a-z][a-z0-9_]*\s*(\|[^}]*)?\}\}$/i', $u);
    }

    /** Black or white, whichever is easier to read on this background colour. */
    public static function contrastText(string $hex): string
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#111111' : '#ffffff';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param list<array<string,mixed>> $blocks already cleaned
     * @param array{accent:string,background:string} $theme
     */
    public static function render(array $blocks, array $theme = self::DEFAULT_THEME): string
    {
        $accent = $theme['accent'];
        $body = '';
        foreach ($blocks as $b) {
            $a = self::esc((string) ($b['align'] ?? 'left'));
            switch ($b['type']) {
                case 'heading':
                    $body .= '<h1 style="margin:0 0 16px;font-size:26px;line-height:1.25;color:' . $accent . ';text-align:' . $a . ';">' . self::esc($b['text']) . "</h1>\n";
                    break;
                case 'text':
                    foreach (preg_split('/\n{2,}/', trim($b['text'])) ?: [] as $para) {
                        if (trim($para) === '') { continue; }
                        $body .= '<p style="margin:0 0 16px;text-align:' . $a . ';">' . nl2br(self::esc(trim($para)), false) . "</p>\n";
                    }
                    break;
                case 'image':
                    if ($b['src'] === '') { break; }
                    $img = '<img src="' . self::esc($b['src']) . '" alt="' . self::esc($b['alt']) . '" width="536" style="display:block;margin:0 auto;max-width:100%;height:auto;border:0;">';
                    if ($b['link'] !== '') { $img = '<a href="' . self::esc($b['link']) . '">' . $img . '</a>'; }
                    $body .= '<p style="margin:0 0 16px;text-align:center;">' . $img . "</p>\n";
                    break;
                case 'button':
                    if ($b['label'] === '' || $b['url'] === '') { break; }
                    $bg = $b['color'] !== '' ? $b['color'] : $accent;
                    $body .= '<p style="margin:0 0 16px;text-align:' . $a . ';"><a href="' . self::esc($b['url']) . '" style="display:inline-block;background:' . $bg . ';color:' . self::contrastText($bg) . ';text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:6px;">' . self::esc($b['label']) . "</a></p>\n";
                    break;
                case 'divider':
                    $body .= "<hr style=\"border:0;border-top:1px solid #dddddd;margin:24px 0;\">\n";
                    break;
                case 'spacer':
                    $h = (int) $b['height'];
                    $body .= '<div style="height:' . $h . 'px;line-height:' . $h . "px;\">&nbsp;</div>\n";
                    break;
                case 'footer':
                    if ($b['text'] !== '') {
                        $body .= '<p style="margin:24px 0 4px;font-size:12px;line-height:1.5;color:#6b7280;text-align:center;">' . nl2br(self::esc($b['text']), false) . "</p>\n";
                    }
                    $body .= '<p style="margin:0;font-size:12px;text-align:center;"><a href="{{unsubscribe_url}}" style="color:#6b7280;">' . self::esc($b['label']) . "</a></p>\n";
                    break;
            }
        }
        $marker = self::MARK . base64_encode((string) json_encode(['b' => $blocks, 't' => $theme], JSON_UNESCAPED_UNICODE)) . "-->\n";
        return $marker
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $theme['background'] . ";\"><tr><td align=\"center\" style=\"padding:24px 12px;\">\n"
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px;"><tr><td style="padding:32px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#222222;">' . "\n"
            . $body
            . "</td></tr></table>\n</td></tr></table>\n";
    }

    /**
     * Find the blocks a design was made from.
     * @return ?array{0:list<array<string,mixed>>,1:array{accent:string,background:string}} null when this HTML was not made by the builder
     */
    public static function extract(string $html): ?array
    {
        $html = ltrim($html);
        if (!str_starts_with($html, self::MARK)) {
            return null;
        }
        $end = strpos($html, '-->');
        if ($end === false) {
            return null;
        }
        $raw = base64_decode(substr($html, strlen(self::MARK), $end - strlen(self::MARK)), true);
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data) || !isset($data['b'])) {
            return null;
        }
        [$blocks, $theme, $err] = self::clean($data['b'], $data['t'] ?? null);
        return $err === null ? [$blocks, $theme] : null;
    }

    /** A starting design for an empty editor. */
    public static function starter(): array
    {
        return [
            ['type' => 'heading', 'text' => 'Hello {{first_name|there}}', 'align' => 'left'],
            ['type' => 'text', 'text' => 'Write your message here.', 'align' => 'left'],
            ['type' => 'button', 'label' => 'Read more', 'url' => '', 'color' => '', 'align' => 'left'],
            ['type' => 'footer', 'text' => '', 'label' => 'Unsubscribe'],
        ];
    }
}
