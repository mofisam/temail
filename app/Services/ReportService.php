<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Account-wide numbers for the Reports page. Pure helpers (fillDays, rate) are unit-tested; the SQL is not. */
final class ReportService
{
    public const PERIODS = [7, 30, 90];

    /** Percentage with one decimal, or "—" when there is nothing to divide by. */
    public static function rate(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1) . '%' : '—';
    }

    /**
     * Gives every one of the last $days days a row (zeros when nothing was sent), oldest first.
     * @param array<string,array{sent:int,opened:int}> $byDate keyed Y-m-d in the user's time zone
     * @return array<int,array{date:string,sent:int,opened:int}>
     */
    public static function fillDays(array $byDate, int $days, \DateTimeZone $tz, int $now): array
    {
        $out = [];
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0);
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $today->modify("-{$i} days")->format('Y-m-d');
            $out[] = ['date' => $d, 'sent' => (int) ($byDate[$d]['sent'] ?? 0), 'opened' => (int) ($byDate[$d]['opened'] ?? 0)];
        }
        return $out;
    }

    /** UTC datetime string for the start of the first day shown. */
    public static function sinceUtc(int $days, \DateTimeZone $tz, int $now): string
    {
        $start = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0)->modify('-' . ($days - 1) . ' days');
        return $start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** @return array<string,mixed> */
    public static function overview(int $accountId, int $days, \DateTimeZone $tz): array
    {
        $db = Database::conn();
        $now = time();
        $since = self::sinceUtc($days, $tz, $now);
        $offset = $tz->getOffset(new \DateTimeImmutable('@' . $now)); // seconds; fine for zones without DST changes inside the window

        $t = $db->one(
            "SELECT COUNT(*) AS sent,
                    COALESCE(SUM(r.open_count > 0), 0) AS opened, COALESCE(SUM(r.click_count > 0), 0) AS clicked,
                    COALESCE(SUM(r.status IN ('bounced_hard','bounced_soft')), 0) AS bounced,
                    COALESCE(SUM(r.status = 'bounced_hard'), 0) AS hard,
                    COALESCE(SUM(r.unsubscribed_at IS NOT NULL), 0) AS unsub
               FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
              WHERE c.user_id = ? AND r.sent_at >= ?",
            [$accountId, $since]
        ) ?? [];

        $daily = [];
        foreach ($db->all(
            "SELECT DATE(DATE_ADD(r.sent_at, INTERVAL ? SECOND)) AS d, COUNT(*) AS sent, SUM(r.open_count > 0) AS opened
               FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
              WHERE c.user_id = ? AND r.sent_at >= ? GROUP BY d",
            [$offset, $accountId, $since]
        ) as $r) {
            $daily[(string) $r['d']] = ['sent' => (int) $r['sent'], 'opened' => (int) $r['opened']];
        }

        return [
            'days'      => $days,
            'since'     => $since,
            'totals'    => array_map('intval', $t + ['sent' => 0, 'opened' => 0, 'clicked' => 0, 'bounced' => 0, 'hard' => 0, 'unsub' => 0]),
            'daily'     => self::fillDays($daily, $days, $tz, $now),
            'campaigns' => $db->all(
                "SELECT c.id, c.name, c.status, MAX(r.sent_at) AS last_sent, COUNT(*) AS sent,
                        SUM(r.open_count > 0) AS opened, SUM(r.click_count > 0) AS clicked,
                        SUM(r.status IN ('bounced_hard','bounced_soft')) AS bounced, SUM(r.unsubscribed_at IS NOT NULL) AS unsub
                   FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.sent_at >= ? GROUP BY c.id, c.name, c.status ORDER BY last_sent DESC LIMIT 15",
                [$accountId, $since]
            ),
            'bounces'   => $db->all(
                "SELECT r.email, r.error_message, r.status, r.campaign_id, c.name AS campaign, r.sent_at
                   FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id
                  WHERE c.user_id = ? AND r.status IN ('bounced_hard','bounced_soft') AND r.sent_at >= ? ORDER BY r.id DESC LIMIT 10",
                [$accountId, $since]
            ),
            'links'     => $db->all(
                "SELECT l.url, SUM(l.click_total) AS clicks, COUNT(DISTINCT l.campaign_id) AS campaigns
                   FROM tracked_links l JOIN campaigns c ON c.id = l.campaign_id
                  WHERE c.user_id = ? AND l.click_total > 0 AND c.started_at >= ? GROUP BY l.url ORDER BY clicks DESC LIMIT 10",
                [$accountId, $since]
            ),
            'contacts'  => self::contactCounts($accountId, $since),
            'replies'   => (int) $db->value('SELECT COUNT(*) FROM inbox_messages WHERE user_id = ? AND related_campaign_id IS NOT NULL AND received_at >= ?', [$accountId, $since]),
        ];
    }

    /** @return array{by_status:array<string,int>,new:int,suppressed:int} */
    private static function contactCounts(int $accountId, string $since): array
    {
        $db = Database::conn();
        $by = [];
        foreach ($db->all('SELECT status, COUNT(*) AS n FROM contacts WHERE user_id = ? GROUP BY status', [$accountId]) as $r) {
            $by[(string) $r['status']] = (int) $r['n'];
        }
        return [
            'by_status'  => $by,
            'new'        => (int) $db->value('SELECT COUNT(*) FROM contacts WHERE user_id = ? AND created_at >= ?', [$accountId, $since]),
            'suppressed' => (int) $db->value('SELECT COUNT(*) FROM suppression_list WHERE user_id = ?', [$accountId]),
        ];
    }
}
