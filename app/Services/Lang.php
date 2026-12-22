<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Interface languages. English text is the key: t('Sign in') returns the translation from app/lang/<code>.php, or the
 * English text itself when a language has no entry (so a missing translation never breaks a page).
 */
final class Lang
{
    /** code => [name in its own language, text direction] */
    public const LANGS = [
        'en' => ['English', 'ltr'], 'es' => ['Español', 'ltr'], 'fr' => ['Français', 'ltr'], 'pt' => ['Português', 'ltr'],
        'de' => ['Deutsch', 'ltr'], 'ar' => ['العربية', 'rtl'], 'zh' => ['中文', 'ltr'], 'hi' => ['हिन्दी', 'ltr'],
        'ru' => ['Русский', 'ltr'], 'ja' => ['日本語', 'ltr'], 'sw' => ['Kiswahili', 'ltr'],
    ];
    public const COOKIE = 'tm_lang';

    private static ?string $current = null;
    /** @var array<string,array<string,string>> */
    private static array $catalogs = [];
    /** Tests replace the catalog folder. */
    public static ?string $dir = null;

    public static function supported(?string $code): bool
    {
        return $code !== null && isset(self::LANGS[$code]);
    }

    /** "es-MX,es;q=0.9,en;q=0.5" => ['es','en'] in the visitor's order, only languages we have. */
    public static function parseAccept(string $header): array
    {
        $found = [];
        foreach (explode(',', mb_substr($header, 0, 300)) as $i => $part) {
            if (!preg_match('/^\s*([A-Za-z]{2,3})(?:-[A-Za-z0-9]+)*\s*(?:;\s*q=([0-9.]+))?\s*$/', $part, $m)) {
                continue;
            }
            $code = strtolower($m[1]);
            $q = isset($m[2]) ? (float) $m[2] : 1.0;
            if ($q > 0 && self::supported($code) && !isset($found[$code])) {
                $found[$code] = [$q, -$i];
            }
        }
        uasort($found, static fn($a, $b) => $b <=> $a);
        return array_keys($found);
    }

    /** Pure choice: the person's explicit pick wins, then their saved language, then the browser, then the default. */
    public static function choose(?string $cookie, ?string $saved, string $acceptHeader, string $default): string
    {
        foreach ([$cookie, $saved] as $c) {
            if (self::supported($c)) {
                return (string) $c;
            }
        }
        return self::parseAccept($acceptHeader)[0] ?? (self::supported($default) ? $default : 'en');
    }

    public static function current(): string
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $saved = null;
        try {
            if (session_status() === PHP_SESSION_ACTIVE && ($u = Auth::user()) !== null) {
                $saved = (string) ($u['language'] ?? '') ?: null;
            }
        } catch (\Throwable) {
            $saved = null;
        }
        $default = 'en';
        try {
            if (\App\Core\Config::installed()) {
                $default = (string) (\App\Models\Setting::get('default_language', 'en') ?: 'en');
            }
        } catch (\Throwable) {
        }
        return self::$current = self::choose($_COOKIE[self::COOKIE] ?? null, $saved, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $default);
    }

    public static function set(string $code): void
    {
        self::$current = self::supported($code) ? $code : 'en';
    }

    public static function reset(): void
    {
        self::$current = null;
        self::$catalogs = [];
    }

    public static function dir(?string $code = null): string
    {
        return self::LANGS[$code ?? self::current()][1] ?? 'ltr';
    }

    /** @return array<string,string> */
    public static function catalog(string $code): array
    {
        if (!isset(self::$catalogs[$code])) {
            $f = (self::$dir ?? dirname(__DIR__) . '/lang') . '/' . $code . '.php';
            self::$catalogs[$code] = self::supported($code) && $code !== 'en' && is_file($f) ? (array) require $f : [];
        }
        return self::$catalogs[$code];
    }

    /** @param array<string,string|int> $vars replaces :name placeholders (after translating; values are not translated) */
    public static function tr(string $text, array $vars = [], ?string $code = null): string
    {
        $out = self::catalog($code ?? self::current())[$text] ?? $text;
        uksort($vars, static fn($a, $b) => strlen((string) $b) <=> strlen((string) $a)); // :name before :n
        foreach ($vars as $k => $v) {
            $out = str_replace(':' . $k, (string) $v, $out);
        }
        return $out;
    }

    /** Where to go after switching: only a path on this site, never an outside address. */
    public static function safeBack(?string $referer, string $host): string
    {
        if ($referer === null || $referer === '') {
            return '';
        }
        $p = parse_url($referer);
        if (!is_array($p) || (isset($p['host']) && strcasecmp((string) $p['host'], $host) !== 0)) {
            return '';
        }
        $path = (string) ($p['path'] ?? '/');
        return preg_match('#^/[A-Za-z0-9/_.~%-]*$#', $path) && !str_contains($path, '//') ? $path . (isset($p['query']) && preg_match('/^[A-Za-z0-9=&_.%-]*$/', $p['query']) ? '?' . $p['query'] : '') : '';
    }
}
