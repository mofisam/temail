<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Campaign extends Model
{
    protected static string $table = 'campaigns';

    public const EDITABLE = ['draft', 'scheduled'];

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    public static function countFor(int $accountId, string $status = ''): int
    {
        return $status !== ''
            ? (int) static::db()->value('SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND kind = \'bulk\' AND status = ?', [$accountId, $status])
            : (int) static::db()->value('SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND kind = \'bulk\'', [$accountId]);
    }

    /** @return array<string,int> how many bulk campaigns are in each status */
    public static function statusCounts(int $accountId): array
    {
        $out = [];
        foreach (static::db()->all('SELECT status, COUNT(*) AS n FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND kind = \'bulk\' GROUP BY status', [$accountId]) as $r) {
            $out[(string) $r['status']] = (int) $r['n'];
        }
        return $out;
    }

    /** List rows (no bodies) with how many recipients are finished. */
    public static function listFor(int $accountId, string $status, int $page, int $perPage): array
    {
        $where = 'c.user_id = ? AND c.automation_step_id IS NULL AND kind = \'bulk\'';
        $params = [$accountId];
        if ($status !== '') {
            $where .= ' AND c.status = ?';
            $params[] = $status;
        }
        $params[] = $perPage;
        $params[] = max(0, ($page - 1) * $perPage);
        return static::db()->all(
            "SELECT c.id, c.name, c.subject, c.status, c.scheduled_at, c.timezone, c.repeat_rule, c.total_recipients, c.started_at, c.completed_at, c.last_error,
                    (SELECT COUNT(*) FROM campaign_recipients r WHERE r.campaign_id = c.id AND r.status NOT IN ('pending','processing')) AS finished,
                    (SELECT COUNT(*) FROM campaign_recipients r WHERE r.campaign_id = c.id AND r.open_count > 0) AS opened
               FROM campaigns c WHERE {$where} ORDER BY c.id DESC LIMIT ? OFFSET ?",
            $params
        );
    }

    /** @return int[] */
    public static function groupIds(int $campaignId): array
    {
        return array_map(
            static fn($r) => (int) $r['group_id'],
            static::db()->all('SELECT group_id FROM campaign_groups WHERE campaign_id = ?', [$campaignId])
        );
    }

    public static function groupNames(int $campaignId): array
    {
        return static::db()->all(
            'SELECT g.id, g.name, g.color FROM campaign_groups cg JOIN contact_groups g ON g.id = cg.group_id WHERE cg.campaign_id = ? ORDER BY g.name',
            [$campaignId]
        );
    }

    /** @param int[] $groupIds already validated as owned */
    public static function saveGroups(int $campaignId, array $groupIds): void
    {
        $db = static::db();
        $db->begin();
        $db->run('DELETE FROM campaign_groups WHERE campaign_id = ?', [$campaignId]);
        foreach ($groupIds as $gid) {
            $db->run('INSERT IGNORE INTO campaign_groups (campaign_id, group_id) VALUES (?, ?)', [$campaignId, $gid]);
        }
        $db->commit();
    }

    /** Recipient status counts plus unique opens/clicks/unsubscribes. */
    /** Per-subject results for an A/B test. @return array{a:array,b:array} */
    public static function abStats(int $campaignId): array
    {
        $out = ['a' => ['sent' => 0, 'opened' => 0, 'clicked' => 0], 'b' => ['sent' => 0, 'opened' => 0, 'clicked' => 0]];
        foreach (static::db()->all(
            "SELECT variant, COUNT(*) AS sent, SUM(open_count > 0) AS opened, SUM(click_count > 0) AS clicked
               FROM campaign_recipients WHERE campaign_id = ? AND status IN ('sent','delivered','complained') GROUP BY variant",
            [$campaignId]
        ) as $r) {
            if (isset($out[$r['variant']])) {
                $out[$r['variant']] = ['sent' => (int) $r['sent'], 'opened' => (int) $r['opened'], 'clicked' => (int) $r['clicked']];
            }
        }
        return $out;
    }

    public static function stats(int $campaignId): array
    {
        $db = static::db();
        $by = [];
        foreach ($db->all('SELECT status, COUNT(*) AS c FROM campaign_recipients WHERE campaign_id = ? GROUP BY status', [$campaignId]) as $r) {
            $by[$r['status']] = (int) $r['c'];
        }
        $row = $db->one(
            'SELECT SUM(open_count > 0) AS opened, SUM(click_count > 0) AS clicked, SUM(unsubscribed_at IS NOT NULL) AS unsubscribed, COUNT(*) AS total
               FROM campaign_recipients WHERE campaign_id = ?',
            [$campaignId]
        );
        $g = static fn(string $k): int => (int) ($by[$k] ?? 0);
        $bounced = $g('bounced_hard') + $g('bounced_soft');
        $sentOk = $g('sent') + $g('delivered') + $g('complained');
        return [
            'total'        => (int) ($row['total'] ?? 0),
            'pending'      => $g('pending') + $g('processing'),
            'sent'         => $sentOk + $bounced, // handed to the mail server
            'accepted'     => $sentOk,
            'delivered'    => $g('delivered'),
            'bounced'      => $bounced,
            'failed'       => $g('failed'),
            'skipped'      => $g('skipped'),
            'opened'       => (int) ($row['opened'] ?? 0),
            'clicked'      => (int) ($row['clicked'] ?? 0),
            'unsubscribed' => (int) ($row['unsubscribed'] ?? 0),
        ];
    }

    public static function recipients(int $campaignId, string $status, int $page, int $perPage): array
    {
        $where = 'r.campaign_id = ?';
        $params = [$campaignId];
        if ($status === 'opened') {
            $where .= ' AND r.open_count > 0';
        } elseif ($status === 'clicked') {
            $where .= ' AND r.click_count > 0';
        } elseif ($status === 'unsubscribed') {
            $where .= ' AND r.unsubscribed_at IS NOT NULL';
        } elseif ($status !== '') {
            $where .= ' AND r.status = ?';
            $params[] = $status;
        }
        $params[] = $perPage;
        $params[] = max(0, ($page - 1) * $perPage);
        return static::db()->all("SELECT r.* FROM campaign_recipients r WHERE {$where} ORDER BY r.id ASC LIMIT ? OFFSET ?", $params);
    }

    public static function recipientCount(int $campaignId, string $status): int
    {
        $where = 'campaign_id = ?';
        $params = [$campaignId];
        if ($status === 'opened') {
            $where .= ' AND open_count > 0';
        } elseif ($status === 'clicked') {
            $where .= ' AND click_count > 0';
        } elseif ($status === 'unsubscribed') {
            $where .= ' AND unsubscribed_at IS NOT NULL';
        } elseif ($status !== '') {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        return (int) static::db()->value("SELECT COUNT(*) FROM campaign_recipients WHERE {$where}", $params);
    }

    public static function links(int $campaignId): array
    {
        return static::db()->all('SELECT id, url, click_total FROM tracked_links WHERE campaign_id = ? ORDER BY click_total DESC, id ASC', [$campaignId]);
    }
}
