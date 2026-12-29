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
    public const TYPES = ['heading', 'text', 'image', 'button', 'divider', 'spacer', 'footer', 'quote', 'list', 'columns', 'social', 'coupon', 'video', 'menu'];

    /** social networks the "social" block knows (key => label, colour) */
    public const NETWORKS = [
        'facebook' => ['Facebook', '#1877f2'], 'x' => ['X', '#111111'], 'instagram' => ['Instagram', '#c13584'], 'linkedin' => ['LinkedIn', '#0a66c2'],
        'youtube' => ['YouTube', '#e00000'], 'tiktok' => ['TikTok', '#222222'], 'whatsapp' => ['WhatsApp', '#1fa855'], 'website' => ['Website', '#555555'],
    ];

    /** fonts an email can rely on (key => CSS stack) */
    public const FONTS = [
        'arial' => 'Arial,Helvetica,sans-serif', 'verdana' => 'Verdana,Geneva,sans-serif', 'tahoma' => 'Tahoma,Geneva,sans-serif',
        'trebuchet' => '\'Trebuchet MS\',Helvetica,sans-serif', 'georgia' => 'Georgia,\'Times New Roman\',serif', 'times' => '\'Times New Roman\',Times,serif',
        'courier' => '\'Courier New\',Courier,monospace',
    ];
    private const MARK = '<!--tm-blocks:';

    /** top, right, bottom, left (px) a new block starts with */
    public const DEFAULT_PAD = [
        'heading' => [0, 0, 16, 0], 'text' => [0, 0, 16, 0], 'image' => [0, 0, 16, 0], 'button' => [0, 0, 16, 0],
        'divider' => [12, 0, 12, 0], 'spacer' => [0, 0, 0, 0], 'footer' => [24, 0, 0, 0],
        'quote' => [0, 0, 16, 0], 'list' => [0, 0, 16, 0], 'columns' => [0, 0, 16, 0], 'social' => [0, 0, 16, 0], 'coupon' => [0, 0, 16, 0], 'video' => [0, 0, 16, 0], 'menu' => [0, 0, 16, 0],
    ];

    public const DEFAULT_THEME = ['accent' => '#2f5bea', 'background' => '#f3f4f6', 'content' => '#ffffff', 'font' => 'arial', 'width' => 600, 'radius' => 8];

    /**
     * Clean untrusted input. Unknown types and fields are dropped; every value is cut to length.
     * @param mixed $blocks decoded JSON
     * @param mixed $theme  decoded JSON
     * @return array{0:list<array<string,mixed>>,1:array<string,mixed>,2:?string} [blocks, theme, error]
     */
    public static function clean(mixed $blocks, mixed $theme = null): array
    {
        $t = self::DEFAULT_THEME;
        if (is_array($theme)) {
            foreach (['accent', 'background', 'content'] as $k) {
                if (isset($theme[$k]) && is_string($theme[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $theme[$k])) {
                    $t[$k] = strtolower($theme[$k]);
                }
            }
        }
        if (is_array($theme)) {
            if (isset($theme['font']) && is_string($theme['font']) && isset(self::FONTS[$theme['font']])) { $t['font'] = $theme['font']; }
            if (isset($theme['width']) && is_numeric($theme['width'])) { $t['width'] = max(480, min(700, (int) $theme['width'])); }
            if (isset($theme['radius']) && is_numeric($theme['radius'])) { $t['radius'] = max(0, min(24, (int) $theme['radius'])); }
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
            $type = (string) $b['type'];
            $s = static fn(string $k, int $max): string => isset($b[$k]) && is_string($b[$k]) ? mb_substr(trim($b[$k]), 0, $max) : '';
            $int = static fn(string $k, int $min, int $max, int $def): int => isset($b[$k]) && is_numeric($b[$k]) ? max($min, min($max, (int) $b[$k])) : $def;
            $hex = static fn(string $k): string => isset($b[$k]) && is_string($b[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $b[$k]) ? strtolower($b[$k]) : '';
            $align = isset($b['align']) && in_array($b['align'], ['left', 'center', 'right'], true) ? $b['align'] : 'left';
            [$dt, $dr, $db, $dl] = self::DEFAULT_PAD[$type];
            // every block can have its own spacing (px) and background
            $common = ['pt' => $int('pt', 0, 96, $dt), 'pr' => $int('pr', 0, 96, $dr), 'pb' => $int('pb', 0, 96, $db), 'pl' => $int('pl', 0, 96, $dl), 'bg' => $hex('bg')];
            switch ($type) {
                case 'heading':
                    $out[] = ['type' => 'heading', 'text' => $s('text', 200), 'align' => $align, 'size' => $int('size', 14, 56, 26), 'color' => $hex('color')] + $common;
                    break;
                case 'text':
                    $out[] = ['type' => 'text', 'text' => mb_substr(str_replace("\r", '', (string) ($b['text'] ?? '')), 0, 5000), 'align' => $align, 'size' => $int('size', 11, 28, 16), 'color' => $hex('color')] + $common;
                    break;
                case 'image':
                    $src = $s('src', 500);
                    $link = $s('link', 500);
                    if ($src !== '' && !self::urlOk($src, false)) { return [[], $t, 'The image address must start with https:// (or http://).']; }
                    if ($link !== '' && !self::urlOk($link, true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                    $out[] = ['type' => 'image', 'src' => $src, 'alt' => $s('alt', 200), 'link' => $link, 'width' => $int('width', 10, 100, 100), 'radius' => $int('radius', 0, 40, 0), 'align' => $align] + $common;
                    break;
                case 'button':
                    $url = $s('url', 500);
                    if ($url !== '' && !self::urlOk($url, true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                    $out[] = ['type' => 'button', 'label' => $s('label', 80), 'url' => $url, 'color' => $hex('color'), 'align' => $align, 'radius' => $int('radius', 0, 40, 6), 'full' => !empty($b['full'])] + $common;
                    break;
                case 'spacer':
                    $out[] = ['type' => 'spacer', 'height' => $int('height', 8, 120, 24)] + $common;
                    break;
                case 'footer':
                    $out[] = ['type' => 'footer', 'text' => $s('text', 500), 'label' => $s('label', 60) ?: 'Unsubscribe', 'size' => $int('size', 10, 18, 12)] + $common;
                    break;
                case 'quote':
                    $out[] = ['type' => 'quote', 'text' => $s('text', 600), 'author' => $s('author', 100), 'size' => $int('size', 12, 32, 18), 'color' => $hex('color'), 'align' => $align] + $common;
                    break;
                case 'list':
                    $out[] = ['type' => 'list', 'text' => mb_substr(str_replace("\r", '', (string) ($b['text'] ?? '')), 0, 2000), 'numbered' => !empty($b['numbered']), 'size' => $int('size', 11, 28, 16), 'color' => $hex('color')] + $common;
                    break;
                case 'columns':
                    $col = [];
                    foreach ([1, 2] as $n) {
                        $img = $s('image' . $n, 500);
                        if ($img !== '' && !self::urlOk($img, false)) { return [[], $t, 'The image address must start with https:// (or http://).']; }
                        $col['image' . $n] = $img;
                        $col['title' . $n] = $s('title' . $n, 120);
                        $col['text' . $n] = mb_substr(str_replace("\r", '', (string) ($b['text' . $n] ?? '')), 0, 1500);
                    }
                    $out[] = ['type' => 'columns', 'gap' => $int('gap', 0, 48, 20), 'size' => $int('size', 11, 24, 15), 'color' => $hex('color'), 'align' => $align] + $col + $common;
                    break;
                case 'social':
                    $links = [];
                    foreach (self::NETWORKS as $k => $_) {
                        $u = isset($b['links'][$k]) && is_string($b['links'][$k]) ? mb_substr(trim($b['links'][$k]), 0, 500) : '';
                        if ($u !== '' && !self::urlOk($u, false)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                        $links[$k] = $u;
                    }
                    $out[] = ['type' => 'social', 'links' => $links, 'mono' => !empty($b['mono']), 'radius' => $int('radius', 0, 40, 6), 'align' => $align] + $common;
                    break;
                case 'coupon':
                    $out[] = ['type' => 'coupon', 'code' => $s('code', 40), 'note' => $s('note', 200), 'color' => $hex('color'), 'align' => $align] + $common;
                    break;
                case 'video':
                    $src = $s('src', 500);
                    $url = $s('url', 500);
                    if ($src !== '' && !self::urlOk($src, false)) { return [[], $t, 'The image address must start with https:// (or http://).']; }
                    if ($url !== '' && !self::urlOk($url, true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                    $out[] = ['type' => 'video', 'src' => $src, 'url' => $url, 'label' => $s('label', 80), 'radius' => $int('radius', 0, 40, 8), 'align' => 'center'] + $common;
                    break;
                case 'menu':
                    $lines = [];
                    foreach (preg_split('/\n/', str_replace("\r", '', (string) ($b['text'] ?? ''))) ?: [] as $ln) {
                        $ln = trim($ln);
                        if ($ln === '') { continue; }
                        $parts = array_map('trim', explode('|', $ln, 2));
                        if (count($parts) === 2 && $parts[1] !== '' && !self::urlOk($parts[1], true)) { return [[], $t, 'A link must start with https://, http://, mailto: or be a merge tag.']; }
                        $lines[] = mb_substr($parts[0], 0, 60) . '|' . ($parts[1] ?? '');
                        if (count($lines) >= 8) { break; }
                    }
                    $out[] = ['type' => 'menu', 'text' => implode("\n", $lines), 'size' => $int('size', 11, 20, 14), 'color' => $hex('color'), 'align' => $align] + $common;
                    break;
                default:
                    $out[] = ['type' => 'divider', 'color' => $hex('color')] + $common;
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
     * @param array<string,mixed> $theme
     * @param bool $editor true = the preview shown inside the builder (blocks are tagged so they can be clicked, empty
     *                     blocks get a visible placeholder). Never used for the HTML that is saved or sent.
     */
    public static function render(array $blocks, array $theme = self::DEFAULT_THEME, bool $editor = false): string
    {
        $accent = $theme['accent'];
        $body = '';
        foreach ($blocks as $i => $b) {
            $a = self::esc((string) ($b['align'] ?? 'left'));
            $inner = '';
            switch ($b['type']) {
                case 'heading':
                    $c = $b['color'] !== '' ? $b['color'] : $accent;
                    $inner = '<h1 style="margin:0;font-size:' . (int) $b['size'] . 'px;line-height:1.25;color:' . $c . ';text-align:' . $a . ';">' . self::esc($b['text']) . '</h1>';
                    break;
                case 'text':
                    $c = $b['color'] !== '' ? $b['color'] : '#222222';
                    $paras = array_values(array_filter(array_map('trim', preg_split('/\n{2,}/', trim($b['text'])) ?: []), static fn($p) => $p !== ''));
                    foreach ($paras as $k => $para) {
                        $mb = $k === count($paras) - 1 ? 0 : max(8, (int) round($b['size'] * 0.75));
                        $inner .= '<p style="margin:0 0 ' . $mb . 'px;font-size:' . (int) $b['size'] . 'px;line-height:1.6;color:' . $c . ';text-align:' . $a . ';">' . nl2br(self::esc($para), false) . '</p>';
                    }
                    break;
                case 'image':
                    if ($b['src'] === '') {
                        if ($editor) { $inner = '<div style="height:120px;background:#e5e7eb;border-radius:6px;"></div>'; }
                        break;
                    }
                    $m = $a === 'left' ? '0 auto 0 0' : ($a === 'right' ? '0 0 0 auto' : '0 auto');
                    $inner = '<img src="' . self::esc($b['src']) . '" alt="' . self::esc($b['alt']) . '" width="' . (int) round(536 * $b['width'] / 100) . '" style="display:block;margin:' . $m . ';width:' . (int) $b['width'] . '%;max-width:100%;height:auto;border:0;border-radius:' . (int) $b['radius'] . 'px;">';
                    if ($b['link'] !== '') { $inner = '<a href="' . self::esc($b['link']) . '">' . $inner . '</a>'; }
                    break;
                case 'button':
                    if ($b['label'] === '' || $b['url'] === '') {
                        if ($editor) { $inner = '<div style="height:44px;"></div>'; }
                        break;
                    }
                    $bg = $b['color'] !== '' ? $b['color'] : $accent;
                    $inner = '<div style="text-align:' . $a . ';"><a href="' . self::esc($b['url']) . '" style="display:' . ($b['full'] ? 'block;text-align:center' : 'inline-block') . ';background:' . $bg . ';color:' . self::contrastText($bg) . ';text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:' . (int) $b['radius'] . 'px;">' . self::esc($b['label']) . '</a></div>';
                    break;
                case 'divider':
                    $inner = '<hr style="border:0;border-top:1px solid ' . ($b['color'] !== '' ? $b['color'] : '#dddddd') . ';margin:0;">';
                    break;
                case 'spacer':
                    $h = (int) $b['height'];
                    $inner = '<div style="height:' . $h . 'px;line-height:' . $h . 'px;">&nbsp;</div>';
                    break;
                case 'quote':
                    if ($b['text'] === '') { if ($editor) { $inner = '<div style="height:60px;background:#e5e7eb;border-radius:6px;"></div>'; } break; }
                    $c = $b['color'] !== '' ? $b['color'] : $accent;
                    $inner = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="border-left:4px solid ' . $c . ';padding:4px 0 4px 16px;"><p style="margin:0;font-size:' . (int) $b['size'] . 'px;line-height:1.5;font-style:italic;color:#333333;text-align:' . $a . ';">' . nl2br(self::esc($b['text']), false) . '</p>'
                        . ($b['author'] !== '' ? '<p style="margin:6px 0 0;font-size:13px;color:#6b7280;text-align:' . $a . ';">&mdash; ' . self::esc($b['author']) . '</p>' : '') . '</td></tr></table>';
                    break;
                case 'list':
                    $items = array_values(array_filter(array_map('trim', explode("\n", $b['text'])), static fn($x) => $x !== ''));
                    if (!$items) { if ($editor) { $inner = '<div style="height:60px;background:#e5e7eb;border-radius:6px;"></div>'; } break; }
                    $c = $b['color'] !== '' ? $b['color'] : '#222222';
                    $tag = $b['numbered'] ? 'ol' : 'ul';
                    $inner = '<' . $tag . ' style="margin:0;padding:0 0 0 22px;font-size:' . (int) $b['size'] . 'px;line-height:1.6;color:' . $c . ';">';
                    foreach ($items as $it) { $inner .= '<li style="margin:0 0 4px;">' . self::esc($it) . '</li>'; }
                    $inner .= '</' . $tag . '>';
                    break;
                case 'columns':
                    $c = $b['color'] !== '' ? $b['color'] : '#222222';
                    $cells = '';
                    $any = false;
                    foreach ([1, 2] as $n) {
                        $cell = '';
                        if ($b['image' . $n] !== '') { $cell .= '<img src="' . self::esc($b['image' . $n]) . '" alt="" width="260" style="display:block;width:100%;max-width:100%;height:auto;border:0;margin:0 0 10px;border-radius:6px;">'; }
                        if ($b['title' . $n] !== '') { $cell .= '<p style="margin:0 0 6px;font-size:' . ((int) $b['size'] + 3) . 'px;font-weight:bold;line-height:1.3;color:' . $c . ';text-align:' . $a . ';">' . self::esc($b['title' . $n]) . '</p>'; }
                        if ($b['text' . $n] !== '') { $cell .= '<p style="margin:0;font-size:' . (int) $b['size'] . 'px;line-height:1.55;color:' . $c . ';text-align:' . $a . ';">' . nl2br(self::esc($b['text' . $n]), false) . '</p>'; }
                        $any = $any || $cell !== '';
                        $half = (int) floor((int) $b['gap'] / 2);
                        $pad = $n === 1 ? '0 ' . $half . 'px 0 0' : '0 0 0 ' . $half . 'px';
                        $cells .= '<td width="50%" valign="top" style="width:50%;padding:' . $pad . ';">' . $cell . '</td>';
                    }
                    if ($any || $editor) { $inner = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cells . '</tr></table>' . ($any ? '' : ''); }
                    if (!$any && $editor) { $inner = '<div style="height:90px;background:#e5e7eb;border-radius:6px;"></div>'; }
                    break;
                case 'social':
                    $parts = '';
                    foreach (self::NETWORKS as $k => [$label, $col]) {
                        if (($b['links'][$k] ?? '') === '') { continue; }
                        $bg = $b['mono'] ? '#374151' : $col;
                        $parts .= '<a href="' . self::esc($b['links'][$k]) . '" style="display:inline-block;margin:0 4px 6px 0;padding:7px 14px;background:' . $bg . ';color:#ffffff;text-decoration:none;font-size:13px;font-weight:bold;border-radius:' . (int) $b['radius'] . 'px;">' . self::esc($label) . '</a>';
                    }
                    if ($parts !== '') { $inner = '<div style="text-align:' . $a . ';">' . $parts . '</div>'; }
                    elseif ($editor) { $inner = '<div style="height:40px;background:#e5e7eb;border-radius:6px;"></div>'; }
                    break;
                case 'coupon':
                    if ($b['code'] === '') { if ($editor) { $inner = '<div style="height:80px;background:#e5e7eb;border-radius:6px;"></div>'; } break; }
                    $c = $b['color'] !== '' ? $b['color'] : $accent;
                    $inner = '<div style="text-align:' . $a . ';"><div style="display:inline-block;border:2px dashed ' . $c . ';border-radius:8px;padding:14px 28px;text-align:center;">'
                        . ($b['note'] !== '' ? '<div style="font-size:13px;color:#6b7280;margin:0 0 4px;">' . self::esc($b['note']) . '</div>' : '')
                        . '<div style="font-family:\'Courier New\',Courier,monospace;font-size:26px;font-weight:bold;letter-spacing:3px;color:' . $c . ';">' . self::esc($b['code']) . '</div></div></div>';
                    break;
                case 'video':
                    if ($b['src'] === '') { if ($editor) { $inner = '<div style="height:160px;background:#111827;border-radius:6px;"></div>'; } break; }
                    $img = '<img src="' . self::esc($b['src']) . '" alt="' . self::esc($b['label']) . '" width="536" style="display:block;width:100%;max-width:100%;height:auto;border:0;border-radius:' . (int) $b['radius'] . 'px;">';
                    $lbl = $b['label'] !== '' ? '<p style="margin:8px 0 0;font-size:14px;text-align:center;"><a href="' . self::esc($b['url']) . '" style="color:' . $accent . ';font-weight:bold;text-decoration:none;">&#9654; ' . self::esc($b['label']) . '</a></p>' : '';
                    $inner = ($b['url'] !== '' ? '<a href="' . self::esc($b['url']) . '">' . $img . '</a>' : $img) . ($b['url'] !== '' ? $lbl : '');
                    break;
                case 'menu':
                    $c = $b['color'] !== '' ? $b['color'] : $accent;
                    $links = [];
                    foreach (explode("\n", $b['text']) as $ln) {
                        if ($ln === '') { continue; }
                        [$lab, $u] = array_pad(explode('|', $ln, 2), 2, '');
                        if ($lab === '') { continue; }
                        $links[] = $u !== '' ? '<a href="' . self::esc($u) . '" style="color:' . $c . ';text-decoration:none;font-weight:bold;">' . self::esc($lab) . '</a>' : self::esc($lab);
                    }
                    if ($links) { $inner = '<p style="margin:0;font-size:' . (int) $b['size'] . 'px;line-height:1.6;text-align:' . $a . ';">' . implode('&nbsp;&nbsp;|&nbsp;&nbsp;', $links) . '</p>'; }
                    elseif ($editor) { $inner = '<div style="height:30px;background:#e5e7eb;border-radius:6px;"></div>'; }
                    break;
                case 'footer':
                    if ($b['text'] !== '') {
                        $inner .= '<p style="margin:0 0 4px;font-size:' . (int) $b['size'] . 'px;line-height:1.5;color:#6b7280;text-align:center;">' . nl2br(self::esc($b['text']), false) . '</p>';
                    }
                    $inner .= '<p style="margin:0;font-size:' . (int) $b['size'] . 'px;text-align:center;"><a href="{{unsubscribe_url}}" style="color:#6b7280;">' . self::esc($b['label']) . '</a></p>';
                    break;
            }
            if ($inner === '' && !$editor) {
                continue;
            }
            $bgCss = $b['bg'] !== '' ? 'background:' . $b['bg'] . ';' : '';
            $tag = $editor ? ' data-bid="' . (int) $i . '"' : '';
            $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"' . $tag . '><tr><td style="' . $bgCss . 'padding:' . (int) $b['pt'] . 'px ' . (int) $b['pr'] . 'px ' . (int) $b['pb'] . 'px ' . (int) $b['pl'] . 'px;">' . $inner . "</td></tr></table>\n";
        }
        $marker = self::MARK . base64_encode((string) json_encode(['b' => $blocks, 't' => $theme], JSON_UNESCAPED_UNICODE)) . "-->\n";
        return $marker
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $theme['background'] . ";\"><tr><td align=\"center\" style=\"padding:24px 12px;\">\n"
            . '<table role="presentation" width="' . (int) $theme['width'] . '" cellpadding="0" cellspacing="0" style="width:100%;max-width:' . (int) $theme['width'] . 'px;background:' . $theme['content'] . ';border-radius:' . (int) $theme['radius'] . 'px;"><tr><td style="padding:32px;font-family:' . self::FONTS[$theme['font']] . ';font-size:16px;line-height:1.6;color:#222222;">' . "\n"
            . $body
            . "</td></tr></table>\n</td></tr></table>\n";
    }

    /**
     * Find the blocks a design was made from.
     * @return ?array{0:list<array<string,mixed>>,1:array<string,mixed>} null when this HTML was not made by the builder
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
