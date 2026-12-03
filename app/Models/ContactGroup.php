<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class ContactGroup extends Model
{
    protected static string $table = 'contact_groups';

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    /** Groups with member counts (total, and how many can actually be emailed). */
    public static function withCounts(int $accountId): array
    {
        return static::db()->all(
            "SELECT g.*,
                    (SELECT COUNT(*) FROM contact_group_members m WHERE m.group_id = g.id) AS total,
                    (SELECT COUNT(*) FROM contact_group_members m JOIN contacts c ON c.id = m.contact_id
                      WHERE m.group_id = g.id AND c.status = 'subscribed') AS subscribed
               FROM contact_groups g WHERE g.user_id = ? ORDER BY g.name ASC",
            [$accountId]
        );
    }

    /** Keep only ids that belong to this account. @return int[] */
    public static function filterOwned(int $accountId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = static::db()->all('SELECT id FROM contact_groups WHERE user_id = ? AND id IN (' . $marks . ')', array_merge([$accountId], $ids));
        return array_map(static fn($r) => (int) $r['id'], $rows);
    }
}
