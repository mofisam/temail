<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Mailbox;
use App\Models\SmtpAccount;

/**
 * Which sending accounts (SMTP) and mailboxes the signed-in person may use.
 * Owners and the vendor admin: everything in the account. Team members: only what the owner ticked for them.
 */
final class Senders
{
    /** @var array<string,?int[]> */
    private static array $cache = [];

    /** @param 'smtp'|'mailbox' $kind @return int[]|null null = no restriction */
    public static function allowed(string $kind, ?array $user = null): ?array
    {
        $user ??= Auth::user();
        if ($user === null || ($user['owner_id'] ?? null) === null) {
            return null;
        }
        $key = $kind . ':' . $user['id'];
        if (!array_key_exists($key, self::$cache)) {
            $rows = Database::conn()->all('SELECT resource_id FROM member_access WHERE member_id = ? AND kind = ?', [(int) $user['id'], $kind]);
            self::$cache[$key] = array_map(static fn($r) => (int) $r['resource_id'], $rows);
        }
        return self::$cache[$key];
    }

    /** SQL fragment limiting a query to the allowed mailboxes, e.g. " AND mailbox_id IN (1,2)". Empty string = no limit. */
    public static function mailboxSql(string $column = 'mailbox_id'): string
    {
        $ids = self::allowed('mailbox');
        if ($ids === null) {
            return '';
        }
        return $ids === [] ? ' AND 1 = 0' : " AND {$column} IN (" . implode(',', array_map('intval', $ids)) . ')';
    }

    /** @return array<int,array<string,mixed>> */
    public static function smtp(int $accountId): array
    {
        $ids = self::allowed('smtp');
        $all = SmtpAccount::forAccount($accountId);
        return $ids === null ? $all : array_values(array_filter($all, static fn($a) => in_array((int) $a['id'], $ids, true)));
    }

    public static function smtpOwned(int $id, int $accountId): ?array
    {
        $ids = self::allowed('smtp');
        if ($ids !== null && !in_array($id, $ids, true)) {
            return null;
        }
        return SmtpAccount::owned($id, $accountId);
    }

    /** @return array<int,array<string,mixed>> */
    public static function mailboxes(int $accountId): array
    {
        $ids = self::allowed('mailbox');
        $all = Mailbox::forAccount($accountId);
        return $ids === null ? $all : array_values(array_filter($all, static fn($m) => in_array((int) $m['id'], $ids, true)));
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
