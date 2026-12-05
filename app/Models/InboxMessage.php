<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Services\Senders;

final class InboxMessage extends Model
{
    protected static string $table = 'inbox_messages';

    public const FOLDERS = ['inbox' => 'Inbox', 'sent' => 'Sent', 'archive' => 'Archive', 'spam' => 'Spam', 'trash' => 'Trash'];

    public static function owned(int $id, int $accountId): ?array
    {
        // team members only see messages in the mailboxes the owner gave them
        return static::db()->one('SELECT * FROM inbox_messages WHERE id = ? AND user_id = ?' . Senders::mailboxSql(), [$id, $accountId]);
    }

    /** Builds WHERE for the list views. $folder may be "starred". */
    private static function filter(int $accountId, string $folder, string $q, bool $unreadOnly): array
    {
        $where = 'user_id = ?' . Senders::mailboxSql();
        $p = [$accountId];
        if ($folder === 'starred') {
            $where .= " AND is_starred = 1 AND folder <> 'trash'";
        } else {
            $where .= ' AND folder = ?';
            $p[] = $folder;
        }
        if ($unreadOnly) {
            $where .= ' AND is_read = 0';
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (subject LIKE ? OR from_email LIKE ? OR from_name LIKE ? OR body_text LIKE ?)';
            array_push($p, $like, $like, $like, $like);
        }
        return [$where, $p];
    }

    public static function countIn(int $accountId, string $folder, string $q, bool $unreadOnly): int
    {
        [$w, $p] = self::filter($accountId, $folder, $q, $unreadOnly);
        return (int) static::db()->value("SELECT COUNT(*) FROM inbox_messages WHERE {$w}", $p);
    }

    public static function listIn(int $accountId, string $folder, string $q, bool $unreadOnly, int $page, int $perPage): array
    {
        [$w, $p] = self::filter($accountId, $folder, $q, $unreadOnly);
        $p[] = $perPage;
        $p[] = max(0, ($page - 1) * $perPage);
        return static::db()->all(
            "SELECT id, from_name, from_email, to_emails, subject, LEFT(COALESCE(body_text, ''), 160) AS snippet, folder, is_read, is_starred, has_attachments, received_at, thread_key
               FROM inbox_messages WHERE {$w} ORDER BY received_at DESC, id DESC LIMIT ? OFFSET ?",
            $p
        );
    }

    /** Unread counts per folder (for the tabs and the menu badge). @return array<string,int> */
    public static function unreadByFolder(int $accountId): array
    {
        $out = [];
        foreach (static::db()->all('SELECT folder, COUNT(*) AS c FROM inbox_messages WHERE user_id = ? AND is_read = 0' . Senders::mailboxSql() . ' GROUP BY folder', [$accountId]) as $r) {
            $out[$r['folder']] = (int) $r['c'];
        }
        return $out;
    }

    /** Other messages in the same conversation, oldest first (without bodies). */
    public static function thread(int $accountId, string $threadKey, int $exceptId): array
    {
        return static::db()->all(
            "SELECT id, from_name, from_email, subject, folder, received_at, LEFT(COALESCE(body_text, ''), 200) AS snippet
               FROM inbox_messages WHERE user_id = ? AND thread_key = ? AND id <> ? AND folder <> 'trash'" . Senders::mailboxSql() . " ORDER BY received_at ASC LIMIT 30",
            [$accountId, $threadKey, $exceptId]
        );
    }

    /** @param int[] $ids already validated as owned */
    public static function bulkSet(int $accountId, array $ids, string $column, string|int $value): int
    {
        if (!$ids || !in_array($column, ['is_read', 'is_starred', 'folder'], true)) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return static::db()->run(
            "UPDATE inbox_messages SET {$column} = ? WHERE user_id = ? AND id IN ({$marks})" . Senders::mailboxSql(),
            array_merge([$value, $accountId], array_values($ids))
        );
    }

    /** Of these ids, the ones in Trash (the only ones that can be deleted for good). @return int[] */
    public static function trashedIds(int $accountId, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = static::db()->all("SELECT id FROM inbox_messages WHERE user_id = ? AND folder = 'trash' AND id IN ({$marks})" . Senders::mailboxSql(), array_merge([$accountId], array_values($ids)));
        return array_map(static fn($r) => (int) $r['id'], $rows);
    }

    public static function bulkDelete(int $accountId, array $ids): int
    {
        if (!$ids) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return static::db()->run("DELETE FROM inbox_messages WHERE user_id = ? AND folder = 'trash' AND id IN ({$marks})" . Senders::mailboxSql(), array_merge([$accountId], array_values($ids)));
    }
}
