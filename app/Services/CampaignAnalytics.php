<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Deeper numbers for campaigns: how opens and clicks build up after sending, which hour of the day works best,
 * and a side-by-side comparison. The calculations are pure and unit-tested; the SQL is not.
 */
final class CampaignAnalytics
{
    public const HOURS = 48;
    public const MAX_COMPARE = 4;

    /**
     * Unique opens/clicks per hour since the campaign started, with the hours that have nothing filled in.
     * @param array<int,array{h:int,opens:int,clicks:int}> $rows h = whole hours after the start
     * @return array<int,array{h:int,opens:int,clicks:int}>
     */
    public static function timeline(array $rows, int $hours = self::HOURS): array
    {
        $by = [];
        foreach ($rows as $r) {
            $by[(int) $r['h']] = $r;
        }
        $out = [];
        for ($h = 0; $h < $hours; $h++) {
            $out[] = ['h' => $h, 'opens' => (int) ($by[$h]['opens'] ?? 0), 'clicks' => (int) ($by[$h]['clicks'] ?? 0)];
        }
        return $out;
    }

    /** Share of all opens that arrived within the first $h hours, as a percentage; null when there are no opens. */
    public static function shareWithin(array $timeline, int $h, int $totalOpens): ?int
    {
        if ($totalOpens <= 0) {
            return null;
        }
        $n = 0;
        foreach ($timeline as $p) {
            if ($p['h'] < $h) {
                $n += $p['opens'];
            }
        }
        return (int) round(min($n, $totalOpens) / $totalOpens * 100);
    }

    /**
     * The best hour of the day to send, by opens. Needs enough data to mean anything.
     * @param array<int,int> $opensByHour hour 0-23 => number of opens
     * @return ?array{hour:int,opens:int,share:int}
     */
    public static function bestHour(array $opensByHour, int $minOpens = 20): ?array
    {
        $total = array_sum($opensByHour);
        if ($total < $minOpens) {
            return null;
        }
        arsort($opensByHour);
        $hour = (int) array_key_first($opensByHour);
        $opens = (int) $opensByHour[$hour];
        return ['hour' => $hour, 'opens' => $opens, 'share' => (int) round($opens / $total * 100)];
    }

    /** "9:00 AM - 10:00 AM" style label would need locale rules, so only the 24-hour start is shown. */
    public static function hourLabel(int $hour): string
    {
        return sprintf('%02d:00', max(0, min(23, $hour)));
    }

    /**
     * Rates for each campaign and which one is best on each measure. Campaigns with nothing sent never win.
     * @param array<int,array<string,mixed>> $rows id, name, sent, opened, clicked, bounced, unsub
     * @return array{rows:array<int,array<string,mixed>>,best:array<string,?int>}
     */
    public static function compare(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $s = (int) $r['sent'];
            $out[] = $r + [
                'open_rate'   => $s > 0 ? (int) $r['opened'] / $s : 0.0,
                'click_rate'  => $s > 0 ? (int) $r['clicked'] / $s : 0.0,
                'bounce_rate' => $s > 0 ? (int) $r['bounced'] / $s : 0.0,
                'unsub_rate'  => $s > 0 ? (int) $r['unsub'] / $s : 0.0,
            ];
        }
        $pick = static function (string $key, bool $highest) use ($out): ?int {
            $best = null;
            foreach ($out as $r) {
                if ((int) $r['sent'] <= 0) {
                    continue;
                }
                if ($best === null || ($highest ? $r[$key] > $best[$key] : $r[$key] < $best[$key])) {
                    $best = $r;
                }
            }
            if ($best === null) {
                return null;
            }
            // A tie for best means there is no winner worth highlighting.
            foreach ($out as $r) {
                if ((int) $r['sent'] > 0 && $r['id'] !== $best['id'] && abs($r[$key] - $best[$key]) < 1e-9) {
                    return null;
                }
            }
            return (int) $best['id'];
        };
        return ['rows' => $out, 'best' => [
            'open_rate' => $pick('open_rate', true), 'click_rate' => $pick('click_rate', true),
            'bounce_rate' => $pick('bounce_rate', false), 'unsub_rate' => $pick('unsub_rate', false),
        ]];
    }

    /** Ids from a query string: whole numbers only, no repeats, at most MAX_COMPARE. @return array<int,int> */
    public static function parseIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $v) {
            if (is_scalar($v) && ctype_digit((string) $v) && (int) $v > 0) {
                $ids[(int) $v] = (int) $v;
            }
        }
        return array_slice(array_values($ids), 0, self::MAX_COMPARE);
    }

    // ---- database ----

    /** @return array<int,array{h:int,opens:int,clicks:int}> */
    public static function timelineRows(int $campaignId, string $startedAtUtc, int $hours = self::HOURS): array
    {
        return array_map(static fn($r) => ['h' => (int) $r['h'], 'opens' => (int) $r['opens'], 'clicks' => (int) $r['clicks']], Database::conn()->all(
            "SELECT FLOOR(TIMESTAMPDIFF(MINUTE, ?, e.created_at) / 60) AS h,
                    COUNT(DISTINCT CASE WHEN e.event_type = 'open' THEN e.recipient_id END) AS opens,
                    COUNT(DISTINCT CASE WHEN e.event_type = 'click' THEN e.recipient_id END) AS clicks
               FROM email_events e
              WHERE e.campaign_id = ? AND e.event_type IN ('open','click') AND e.created_at >= ?
              GROUP BY h HAVING h >= 0 AND h < ?",
            [$startedAtUtc, $campaignId, $startedAtUtc, $hours]
        ));
    }

    /** @return array<int,int> hour of day in the given offset (seconds) => opens */
    public static function opensByHour(int $accountId, string $sinceUtc, int $offsetSeconds): array
    {
        $by = array_fill(0, 24, 0);
        foreach (Database::conn()->all(
            "SELECT HOUR(DATE_ADD(e.created_at, INTERVAL ? SECOND)) AS hr, COUNT(*) AS n
               FROM email_events e JOIN campaigns c ON c.id = e.campaign_id
              WHERE c.user_id = ? AND e.event_type = 'open' AND e.created_at >= ? GROUP BY hr",
            [$offsetSeconds, $accountId, $sinceUtc]
        ) as $r) {
            $by[(int) $r['hr']] = (int) $r['n'];
        }
        return $by;
    }

    /** Recent sent campaigns to pick from. */
    public static function pickList(int $accountId, int $limit = 25): array
    {
        return Database::conn()->all(
            "SELECT c.id, c.name, c.started_at, c.status FROM campaigns c WHERE c.user_id = ? AND c.started_at IS NOT NULL ORDER BY c.started_at DESC LIMIT ?",
            [$accountId, $limit]
        );
    }

    /** @param array<int,int> $ids @return array<int,array<string,mixed>> */
    public static function compareRows(int $accountId, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        return Database::conn()->all(
            "SELECT c.id, c.name, c.subject, c.started_at, COUNT(r.id) AS sent,
                    COALESCE(SUM(r.open_count > 0), 0) AS opened, COALESCE(SUM(r.click_count > 0), 0) AS clicked,
                    COALESCE(SUM(r.status IN ('bounced_hard','bounced_soft')), 0) AS bounced,
                    COALESCE(SUM(r.unsubscribed_at IS NOT NULL), 0) AS unsub
               FROM campaigns c LEFT JOIN campaign_recipients r ON r.campaign_id = c.id AND r.status IN ('sent','delivered','bounced_soft','bounced_hard','complained')
              WHERE c.user_id = ? AND c.id IN ($in) GROUP BY c.id, c.name, c.subject, c.started_at ORDER BY c.started_at DESC",
            array_merge([$accountId], $ids)
        );
    }
}
