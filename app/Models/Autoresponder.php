<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Autoresponder extends Model
{
    protected static string $table = 'autoresponders';

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    public static function listFor(int $accountId): array
    {
        return static::db()->all(
            "SELECT a.*, g.name AS group_name,
                    (SELECT COUNT(*) FROM autoresponder_steps s WHERE s.autoresponder_id = a.id) AS steps,
                    (SELECT COUNT(*) FROM autoresponder_progress p WHERE p.autoresponder_id = a.id AND p.status = 'active') AS in_progress,
                    (SELECT COUNT(*) FROM autoresponder_progress p WHERE p.autoresponder_id = a.id AND p.status = 'completed') AS finished
               FROM autoresponders a JOIN contact_groups g ON g.id = a.trigger_group_id
              WHERE a.user_id = ? ORDER BY a.created_at DESC",
            [$accountId]
        );
    }

    /** @return array<int,array{id:int,step_order:int,template_id:int,delay_hours:int,campaign_id:?int,template_name:?string}> */
    public static function steps(int $id): array
    {
        return static::db()->all(
            'SELECT s.id, s.step_order, s.template_id, s.delay_hours, c.id AS campaign_id, t.name AS template_name
               FROM autoresponder_steps s LEFT JOIN campaigns c ON c.automation_step_id = s.id LEFT JOIN templates t ON t.id = s.template_id
              WHERE s.autoresponder_id = ? ORDER BY s.step_order',
            [$id]
        );
    }

    /** @return array<string,int> active / completed / stopped */
    public static function progressCounts(int $id): array
    {
        $out = ['active' => 0, 'completed' => 0, 'stopped' => 0];
        foreach (static::db()->all('SELECT status, COUNT(*) AS n FROM autoresponder_progress WHERE autoresponder_id = ? GROUP BY status', [$id]) as $r) {
            $out[(string) $r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
