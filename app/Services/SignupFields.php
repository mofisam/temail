<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Extra questions on a public sign-up form (beyond email and name). Pure rules, no database.
 * A question is {key,label,type:text|select,required,options[]}. Answers are posted as "x_<key>".
 */
final class SignupFields
{
    public const MAX_FIELDS = 10;
    public const RESERVED = ['email', 'first_name', 'last_name', 'phone', 'company', 'website'];

    /** @return array<int,array{key:string,label:string,type:string,required:bool,options:array<int,string>}> */
    public static function decode(?string $json): array
    {
        $a = $json ? json_decode($json, true) : null;
        $out = [];
        foreach (is_array($a) ? $a : [] as $d) {
            if (is_array($d) && isset($d['key'], $d['label']) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string) $d['key'])) {
                $out[] = [
                    'key' => (string) $d['key'], 'label' => (string) $d['label'],
                    'type' => ($d['type'] ?? 'text') === 'select' ? 'select' : 'text',
                    'required' => !empty($d['required']), 'options' => array_values(array_map('strval', (array) ($d['options'] ?? []))),
                ];
            }
        }
        return $out;
    }

    public static function slug(string $label): string
    {
        $s = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) ?: $label), '_'));
        if ($s === '' || !ctype_alpha($s[0])) {
            $s = 'q_' . $s;
        }
        return rtrim(substr($s, 0, 40), '_') ?: 'question';
    }

    /**
     * The editor's rows (fields[i][label|type|required|options|key]). Blank labels are ignored.
     * Keys stay the same for questions that already had one, so earlier answers keep their name.
     * @return array{0:array<int,array<string,mixed>>,1:?string,2:?string} [definitions, error]
     */
    public static function parseEditor(array $rows): array
    {
        $out = [];
        $used = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $label = trim((string) ($r['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            if (mb_strlen($label) > 60) {
                return [[], 'A question is longer than 60 characters: "' . mb_substr($label, 0, 30) . '…"', null];
            }
            $type = ($r['type'] ?? 'text') === 'select' ? 'select' : 'text';
            $opts = [];
            if ($type === 'select') {
                foreach (preg_split('/\R|,/', (string) ($r['options'] ?? '')) ?: [] as $o) {
                    $o = trim($o);
                    if ($o !== '' && mb_strlen($o) <= 60 && !in_array($o, $opts, true)) {
                        $opts[] = $o;
                    }
                }
                if (count($opts) < 2 || count($opts) > 20) {
                    return [[], 'The choices for "' . $label . '" need 2 to 20 options, separated by commas.', null];
                }
            }
            $key = strtolower((string) ($r['key'] ?? ''));
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
                $key = self::slug($label);
            }
            $base = $key;
            for ($n = 2; in_array($key, self::RESERVED, true) || isset($used[$key]); $n++) {
                $key = substr($base, 0, 36) . '_' . $n;
            }
            $used[$key] = true;
            $out[] = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => !empty($r['required']), 'options' => $opts];
            if (count($out) > self::MAX_FIELDS) {
                return [[], 'At most ' . self::MAX_FIELDS . ' extra questions per form.', null];
            }
        }
        return [$out, null, null];
    }

    /**
     * Read the visitor's answers.
     * @return array{0:array<string,string>,1:?string} [answers, error]
     */
    public static function collect(array $defs, array $post): array
    {
        $vals = [];
        foreach ($defs as $d) {
            $v = $post['x_' . $d['key']] ?? '';
            $v = is_string($v) ? trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $v) ?? '', 0, 255)) : '';
            if ($v === '') {
                if ($d['required']) {
                    return [[], 'Please fill in "' . $d['label'] . '".'];
                }
                continue;
            }
            if ($d['type'] === 'select' && !in_array($v, $d['options'], true)) {
                return [[], 'Please choose one of the options for "' . $d['label'] . '".'];
            }
            $vals[$d['key']] = $v;
        }
        return [$vals, null];
    }

    /** Inputs for the copy-and-paste embed code. */
    public static function embedHtml(array $defs): string
    {
        $h = '';
        foreach ($defs as $d) {
            $n = 'x_' . $d['key'];
            $req = $d['required'] ? ' required' : '';
            $lab = htmlspecialchars($d['label'], ENT_QUOTES);
            if ($d['type'] === 'select') {
                $h .= "  <select name=\"{$n}\"{$req}>\n    <option value=\"\">{$lab}</option>\n";
                foreach ($d['options'] as $o) {
                    $o = htmlspecialchars($o, ENT_QUOTES);
                    $h .= "    <option value=\"{$o}\">{$o}</option>\n";
                }
                $h .= "  </select>\n";
            } else {
                $h .= "  <input type=\"text\" name=\"{$n}\" placeholder=\"{$lab}\"{$req}>\n";
            }
        }
        return $h;
    }

    /** Merge new answers into a contact's stored JSON without replacing anything already there. */
    public static function mergeKeepingExisting(?string $existingJson, array $new): ?string
    {
        $cur = $existingJson ? json_decode($existingJson, true) : [];
        $cur = is_array($cur) ? $cur : [];
        foreach ($new as $k => $v) {
            if (!isset($cur[$k]) || $cur[$k] === '') {
                $cur[$k] = $v;
            }
        }
        return $cur ? json_encode($cur, JSON_UNESCAPED_UNICODE) : null;
    }
}
