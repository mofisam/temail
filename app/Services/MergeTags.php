<?php
declare(strict_types=1);

namespace App\Services;

/**
 * {{first_name}}, {{first_name|there}} (fallback when empty), and any custom field.
 * Values are HTML-escaped when merged into an HTML body, so a contact named <b>Bob</b> cannot inject markup.
 */
final class MergeTags
{
    public const BUILT_IN = [
        'first_name' => 'First name', 'last_name' => 'Last name', 'full_name' => 'Full name',
        'email' => 'Email', 'company' => 'Company', 'phone' => 'Phone', 'unsubscribe_url' => 'Unsubscribe link',
    ];

    public const SAMPLE = [
        'first_name' => 'Ada', 'last_name' => 'Lovelace', 'full_name' => 'Ada Lovelace', 'email' => 'ada@example.com',
        'company' => 'Analytical Engines Ltd', 'phone' => '+234 801 234 5678', 'unsubscribe_url' => '#unsubscribe',
    ];

    public static function render(string $template, array $data, bool $html): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([a-z][a-z0-9_]*)\s*(?:\|([^}]*))?\}\}/i',
            static function (array $m) use ($data, $html): string {
                $val = (string) ($data[strtolower($m[1])] ?? '');
                if ($val === '' && isset($m[2])) {
                    $val = trim($m[2]);
                }
                return $html ? htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $val;
            },
            $template
        );
    }

    /** Merge data for one recipient row (campaign_recipients joined with contacts). */
    public static function dataFor(array $row, string $unsubscribeUrl): array
    {
        $data = [
            'first_name' => (string) ($row['first_name'] ?? ''),
            'last_name'  => (string) ($row['last_name'] ?? ''),
            'email'      => (string) ($row['email'] ?? ''),
            'company'    => (string) ($row['company'] ?? ''),
            'phone'      => (string) ($row['phone'] ?? ''),
        ];
        $data['full_name'] = trim($data['first_name'] . ' ' . $data['last_name']);
        $custom = !empty($row['custom_fields']) ? json_decode((string) $row['custom_fields'], true) : [];
        if (is_array($custom)) {
            foreach ($custom as $k => $v) {
                if (is_string($k) && !isset($data[$k]) && is_scalar($v)) {
                    $data[strtolower($k)] = (string) $v;
                }
            }
        }
        $data['unsubscribe_url'] = $unsubscribeUrl; // set last so a custom field can never override it
        return $data;
    }

    /** Make sure every message carries an unsubscribe link, even if the author forgot it. */
    public static function ensureUnsubscribe(string $html, string $text): array
    {
        if (!str_contains($html, '{{unsubscribe_url') && !preg_match('/\{\{\s*unsubscribe_url/i', $html)) {
            $footer = '<p style="margin:24px 0 0;font-size:12px;color:#888;text-align:center">'
                . 'You received this email because you are on our mailing list. '
                . '<a href="{{unsubscribe_url}}" style="color:#888">Unsubscribe</a></p>';
            $html = preg_match('#</body>#i', $html)
                ? (string) preg_replace('#</body>#i', $footer . '</body>', $html, 1)
                : $html . $footer;
        }
        if ($text !== '' && !preg_match('/\{\{\s*unsubscribe_url/i', $text)) {
            $text .= "\n\n--\nUnsubscribe: {{unsubscribe_url}}";
        }
        return [$html, $text];
    }

    /** Names used by merge tags in a template, for validation warnings. @return string[] */
    public static function tagsIn(string $template): array
    {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*(?:\|[^}]*)?\}\}/i', $template, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }
}
