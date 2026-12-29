<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for reading a templates backup file. */
final class BackupRules
{
    public const MAX_BYTES = 4 * 1024 * 1024;
    public const MAX_TEMPLATES = 200;

    /**
     * @return array{0:array<int,array{name:string,subject:string,html_body:string,text_body:?string,category:?string}>,1:?string} [templates, error]
     */
    public static function parseTemplates(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            return [[], 'That file is too large (4 MB maximum).'];
        }
        $d = json_decode($json, true);
        if (!is_array($d) || !in_array($d['format'] ?? '', ['temailbox-templates', 'temail-templates'], true) || !is_array($d['templates'] ?? null)) {
            return [[], 'This is not a TEmailBox templates backup. Use the templates.json file from a backup download.'];
        }
        if (count($d['templates']) > self::MAX_TEMPLATES) {
            return [[], 'Too many templates in one file (' . self::MAX_TEMPLATES . ' maximum).'];
        }
        $out = [];
        foreach ($d['templates'] as $t) {
            if (!is_array($t)) {
                continue;
            }
            $name = trim(mb_substr((string) ($t['name'] ?? ''), 0, 150));
            $subject = trim(str_replace(["\r", "\n"], ' ', mb_substr((string) ($t['subject'] ?? ''), 0, 255)));
            $html = (string) ($t['html_body'] ?? '');
            if ($name === '' || $subject === '' || $html === '') {
                continue;
            }
            $text = isset($t['text_body']) && trim((string) $t['text_body']) !== '' ? (string) $t['text_body'] : null;
            $cat = isset($t['category']) && trim((string) $t['category']) !== '' ? mb_substr(trim((string) $t['category']), 0, 60) : null;
            $out[] = ['name' => $name, 'subject' => $subject, 'html_body' => $html, 'text_body' => $text, 'category' => $cat];
        }
        return $out ? [$out, null] : [[], 'No usable templates were found in that file.'];
    }

    /** A name that does not clash with the ones already there. @param string[] $taken lower-cased names */
    public static function uniqueName(string $name, array $taken): string
    {
        if (!in_array(mb_strtolower($name), $taken, true)) {
            return $name;
        }
        $base = mb_substr($name, 0, 130) . ' (restored)';
        $n = $base;
        for ($i = 2; in_array(mb_strtolower($n), $taken, true); $i++) {
            $n = $base . ' ' . $i;
        }
        return $n;
    }
}
