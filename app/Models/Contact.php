<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Contact extends Model
{
    protected static string $table = 'contacts';

    public const MANUAL_STATUSES = ['subscribed', 'unsubscribed', 'blocked'];
    public const SORTS = [
        'newest' => 'c.id DESC', 'oldest' => 'c.id ASC', 'email' => 'c.email ASC',
        'name' => 'c.first_name ASC, c.last_name ASC, c.email ASC',
    ];

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    /** @return array{0:string,1:array} WHERE clause (starting with "WHERE") and params */
    private static function filterSql(int $accountId, array $f): array
    {
        $where = ['c.user_id = ?'];
        $params = [$accountId];
        $join = '';
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(c.email LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.company LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $status = (string) ($f['status'] ?? '');
        if (in_array($status, ['subscribed', 'pending', 'unsubscribed', 'bounced', 'complained', 'blocked'], true)) {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        $group = (string) ($f['group'] ?? '');
        if ($group === 'none') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM contact_group_members x WHERE x.contact_id = c.id)';
        } elseif (ctype_digit($group) && (int) $group > 0) {
            $join = ' JOIN contact_group_members gm ON gm.contact_id = c.id AND gm.group_id = ?';
            array_unshift($params, (int) $group); // join placeholder comes first in the SQL text
        }
        return [$join, ' WHERE ' . implode(' AND ', $where), $params];
    }

    public static function countFiltered(int $accountId, array $f): int
    {
        [$join, $where, $params] = self::filterSql($accountId, $f);
        return (int) static::db()->value('SELECT COUNT(*) FROM contacts c' . $join . $where, $params);
    }

    public static function search(int $accountId, array $f, int $page, int $perPage): array
    {
        [$join, $where, $params] = self::filterSql($accountId, $f);
        $order = self::SORTS[$f['sort'] ?? 'newest'] ?? self::SORTS['newest'];
        $params[] = $perPage;
        $params[] = max(0, ($page - 1) * $perPage);
        return static::db()->all('SELECT c.* FROM contacts c' . $join . $where . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?', $params);
    }

    /** Every contact matching the filter, for export. Generator keeps memory flat. */
    public static function stream(int $accountId, array $f): \Generator
    {
        $page = 1;
        do {
            $rows = self::search($accountId, $f, $page++, 1000);
            yield from $rows;
        } while (count($rows) === 1000);
    }

    /** @return array<int, array<int, array{id:int,name:string,color:string}>> contact_id => groups */
    public static function groupsMap(array $contactIds): array
    {
        if (!$contactIds) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($contactIds), '?'));
        $rows = static::db()->all(
            'SELECT m.contact_id, g.id, g.name, g.color FROM contact_group_members m
               JOIN contact_groups g ON g.id = m.group_id WHERE m.contact_id IN (' . $marks . ') ORDER BY g.name',
            array_map('intval', $contactIds)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['contact_id']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'color' => $r['color']];
        }
        return $out;
    }

    /** @return int[] */
    public static function groupIds(int $contactId): array
    {
        return array_map(
            static fn($r) => (int) $r['group_id'],
            static::db()->all('SELECT group_id FROM contact_group_members WHERE contact_id = ?', [$contactId])
        );
    }

    /** Make the contact a member of exactly these groups (ids must already be validated as owned). */
    public static function syncGroups(int $contactId, array $groupIds): void
    {
        $db = static::db();
        $db->begin();
        if ($groupIds) {
            $marks = implode(',', array_fill(0, count($groupIds), '?'));
            $db->run('DELETE FROM contact_group_members WHERE contact_id = ? AND group_id NOT IN (' . $marks . ')', array_merge([$contactId], $groupIds));
            foreach ($groupIds as $gid) {
                $db->run('INSERT IGNORE INTO contact_group_members (group_id, contact_id) VALUES (?, ?)', [$gid, $contactId]);
            }
        } else {
            $db->run('DELETE FROM contact_group_members WHERE contact_id = ?', [$contactId]);
        }
        $db->commit();
    }

    /**
     * Change a contact's status and keep the suppression list in step.
     * Bounced/complained contacts are never changed by hand.
     */
    public static function setStatus(int $accountId, array $contact, string $status): bool
    {
        if (!in_array($status, self::MANUAL_STATUSES, true) || in_array($contact['status'], ['bounced', 'complained'], true)) {
            return false;
        }
        if ($contact['status'] === $status) {
            return true;
        }
        static::update((int) $contact['id'], ['status' => $status]);
        if ($status === 'subscribed') {
            Suppression::lift($accountId, $contact['email']);
        } else {
            Suppression::add($accountId, $contact['email'], $status === 'blocked' ? 'manual' : 'unsubscribed');
        }
        return true;
    }

    /** "key=value" lines -> JSON string (or null). @return array{0:?string,1:?string} [json, error] */
    public static function parseCustomFields(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match('/^([a-z][a-z0-9_]{0,39})\s*=\s*(.*)$/i', $line, $m)) {
                return [null, 'Custom fields must be written as key=value, one per line (letters, numbers and underscores in the key).'];
            }
            $key = strtolower($m[1]);
            if (in_array($key, ['email', 'first_name', 'last_name', 'phone', 'company'], true)) {
                return [null, "\"{$key}\" is a built-in field. Use its own box instead."];
            }
            $out[$key] = mb_substr($m[2], 0, 255);
        }
        if (count($out) > 20) {
            return [null, 'At most 20 custom fields per contact.'];
        }
        return [$out ? json_encode($out, JSON_UNESCAPED_UNICODE) : null, null];
    }

    /** Rows from the form (parallel key and value lists) -> "key=value" lines. Rows with nothing in them are dropped. */
    public static function textFromRows(array $keys, array $values): string
    {
        $lines = [];
        foreach ($keys as $i => $k) {
            $k = trim((string) $k);
            $v = trim(str_replace(["\r", "\n"], ' ', (string) ($values[$i] ?? '')));
            if ($k === '' && $v === '') {
                continue;
            }
            $lines[] = $k . '=' . $v;
        }
        return implode("\n", $lines);
    }

    /** "key=value" lines -> [[key, value], ...] for the editor rows. @return array<int,array{0:string,1:string}> */
    public static function rowsFromText(string $text): array
    {
        $rows = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = explode('=', $line, 2);
            $rows[] = [trim($p[0]), trim($p[1] ?? '')];
        }
        return $rows;
    }

    public static function customFieldsText(?string $json): string
    {
        $arr = $json ? (json_decode($json, true) ?: []) : [];
        $lines = [];
        foreach ($arr as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        return implode("\n", $lines);
    }
}
