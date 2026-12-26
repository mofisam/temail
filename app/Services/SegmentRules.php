<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Segments: a saved set of conditions that narrows the contacts of the groups chosen for a campaign
 * ("opened an email in the last 30 days", "joined in the last week", "city is Lagos").
 * Everything here is pure: it validates what the form sends and builds the SQL fragment. Values only ever
 * travel as bound parameters, never inside the SQL text.
 */
final class SegmentRules
{
    public const MAX_CONDITIONS = 8;
    public const MAX_DAYS = 3650;
    public const SOURCES = ['manual', 'import', 'form', 'api'];

    /** type => [label, kind of input]. Labels are English keys for t(). */
    public const TYPES = [
        'opened'            => ['Opened an email sent in the last :n days', 'days'],
        'not_opened'        => ['Was sent email in the last :n days but opened none', 'days'],
        'clicked'           => ['Clicked a link in an email sent in the last :n days', 'days'],
        'not_clicked'       => ['Was sent email in the last :n days but clicked nothing', 'days'],
        'added_within'      => ['Joined in the last :n days', 'days'],
        'added_before'      => ['Joined more than :n days ago', 'days'],
        'not_emailed'       => ['Has not been emailed in the last :n days (or never)', 'days'],
        'in_group'          => ['Is also in group', 'group'],
        'not_in_group'      => ['Is not in group', 'group'],
        'source'            => ['Came from', 'source'],
        'email_domain'      => ['Email domain is', 'text'],
        'company_contains'  => ['Company contains', 'text'],
        'custom_equals'     => ['Custom field equals', 'custom'],
    ];

    /**
     * Turns posted rows into clean conditions.
     * @param mixed $rows list of ['type'=>..., 'value'=>..., 'key'=>...]
     * @param int[] $ownedGroupIds groups the account owns (a condition may only point at those)
     * @return array{0:array<int,array<string,mixed>>,1:?string} [conditions, error]
     */
    public static function clean(mixed $rows, array $ownedGroupIds): array
    {
        if (!is_array($rows)) {
            return [[], 'Add at least one condition.'];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string) ($row['type'] ?? '');
            $raw = trim((string) ($row['value'] ?? ''));
            if ($type === '' && $raw === '') {
                continue; // an empty spare row
            }
            if (!isset(self::TYPES[$type])) {
                return [[], 'One of the conditions is not valid.'];
            }
            $kind = self::TYPES[$type][1];
            if ($kind === 'days') {
                if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > self::MAX_DAYS) {
                    return [[], 'Days must be a whole number from 1 to 3650.'];
                }
                $out[] = ['type' => $type, 'value' => (int) $raw];
            } elseif ($kind === 'group') {
                if (!ctype_digit($raw) || !in_array((int) $raw, $ownedGroupIds, true)) {
                    return [[], 'Choose one of your groups.'];
                }
                $out[] = ['type' => $type, 'value' => (int) $raw];
            } elseif ($kind === 'source') {
                if (!in_array($raw, self::SOURCES, true)) {
                    return [[], 'One of the conditions is not valid.'];
                }
                $out[] = ['type' => $type, 'value' => $raw];
            } elseif ($kind === 'custom') {
                $key = trim((string) ($row['key'] ?? ''));
                if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $key) || $raw === '' || mb_strlen($raw) > 190) {
                    return [[], 'A custom field needs a name (letters, numbers, underscore) and a value.'];
                }
                $out[] = ['type' => $type, 'key' => $key, 'value' => $raw];
            } else { // text
                $raw = $type === 'email_domain' ? strtolower(ltrim($raw, '@ ')) : $raw;
                if ($raw === '' || mb_strlen($raw) > 190) {
                    return [[], 'Fill in the value for each condition.'];
                }
                if ($type === 'email_domain' && !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $raw)) {
                    return [[], 'The email domain should look like example.com.'];
                }
                $out[] = ['type' => $type, 'value' => $raw];
            }
        }
        if (!$out) {
            return [[], 'Add at least one condition.'];
        }
        if (count($out) > self::MAX_CONDITIONS) {
            return [[], 'A segment can have at most 8 conditions.'];
        }
        return [$out, null];
    }

    /** Escapes LIKE wildcards so "100%" means 100%. */
    public static function like(string $s): string
    {
        return addcslashes($s, '\\%_');
    }

    /**
     * SQL condition on the contacts table aliased `c`, plus its bound values.
     * @param array<int,array<string,mixed>> $conditions
     * @return array{0:string,1:array<int,mixed>}
     */
    public static function toSql(array $conditions, string $match, int $now): array
    {
        $parts = [];
        $params = [];
        foreach ($conditions as $cond) {
            $type = (string) ($cond['type'] ?? '');
            $v = $cond['value'] ?? null;
            $cut = static fn(int $days): string => gmdate('Y-m-d H:i:s', $now - $days * 86400);
            $sentIn = 'EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.contact_id = c.id AND r.sent_at >= ?)';
            switch ($type) {
                case 'opened':
                    $parts[] = 'EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.contact_id = c.id AND r.open_count > 0 AND r.sent_at >= ?)';
                    $params[] = $cut((int) $v);
                    break;
                case 'not_opened':
                    $parts[] = '(' . $sentIn . ' AND NOT EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.contact_id = c.id AND r.open_count > 0 AND r.sent_at >= ?))';
                    array_push($params, $cut((int) $v), $cut((int) $v));
                    break;
                case 'clicked':
                    $parts[] = 'EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.contact_id = c.id AND r.click_count > 0 AND r.sent_at >= ?)';
                    $params[] = $cut((int) $v);
                    break;
                case 'not_clicked':
                    $parts[] = '(' . $sentIn . ' AND NOT EXISTS (SELECT 1 FROM campaign_recipients r WHERE r.contact_id = c.id AND r.click_count > 0 AND r.sent_at >= ?))';
                    array_push($params, $cut((int) $v), $cut((int) $v));
                    break;
                case 'added_within':
                    $parts[] = 'c.created_at >= ?';
                    $params[] = $cut((int) $v);
                    break;
                case 'added_before':
                    $parts[] = 'c.created_at < ?';
                    $params[] = $cut((int) $v);
                    break;
                case 'not_emailed':
                    $parts[] = '(c.last_emailed_at IS NULL OR c.last_emailed_at < ?)';
                    $params[] = $cut((int) $v);
                    break;
                case 'in_group':
                    $parts[] = 'EXISTS (SELECT 1 FROM contact_group_members gm WHERE gm.contact_id = c.id AND gm.group_id = ?)';
                    $params[] = (int) $v;
                    break;
                case 'not_in_group':
                    $parts[] = 'NOT EXISTS (SELECT 1 FROM contact_group_members gm WHERE gm.contact_id = c.id AND gm.group_id = ?)';
                    $params[] = (int) $v;
                    break;
                case 'source':
                    $parts[] = 'c.source = ?';
                    $params[] = (string) $v;
                    break;
                case 'email_domain':
                    $parts[] = "c.email LIKE ? ESCAPE '\\\\'";
                    $params[] = '%@' . self::like((string) $v);
                    break;
                case 'company_contains':
                    $parts[] = "c.company LIKE ? ESCAPE '\\\\'";
                    $params[] = '%' . self::like((string) $v) . '%';
                    break;
                case 'custom_equals':
                    $parts[] = "JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, ?)) = ?";
                    array_push($params, '$.' . (string) ($cond['key'] ?? ''), (string) $v);
                    break;
                default:
                    // An unknown type can never widen the audience: it matches nobody.
                    $parts[] = '1 = 0';
            }
        }
        if (!$parts) {
            return ['1 = 0', []]; // an empty segment matches nobody, never everybody
        }
        return ['(' . implode($match === 'any' ? ' OR ' : ' AND ', $parts) . ')', $params];
    }

    /** One line in the user's language for a saved condition. */
    public static function describe(array $cond, array $groupNames = []): string
    {
        $type = (string) ($cond['type'] ?? '');
        $v = $cond['value'] ?? '';
        if (!isset(self::TYPES[$type])) {
            return '?';
        }
        $kind = self::TYPES[$type][1];
        $label = t(self::TYPES[$type][0], ['n' => (int) $v]);
        return match ($kind) {
            'days'   => $label,
            'group'  => $label . ': ' . ($groupNames[(int) $v] ?? '#' . (int) $v),
            'custom' => $label . ': ' . ($cond['key'] ?? '') . ' = ' . $v,
            default  => $label . ': ' . $v,
        };
    }
}
