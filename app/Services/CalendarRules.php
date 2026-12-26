<?php
declare(strict_types=1);

namespace App\Services;

/** Pure date logic for the Schedule and Calendar pages. All "local" values are in the person's own time zone. */
final class CalendarRules
{
    /** "2026-12" or junk -> [year, month]; junk and far-away months fall back to the current month. */
    public static function parseMonth(?string $raw, string $todayLocal): array
    {
        [$ty, $tm] = array_map('intval', explode('-', substr($todayLocal, 0, 7)));
        if ($raw !== null && preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            if ($mo >= 1 && $mo <= 12 && abs(($y - $ty) * 12 + ($mo - $tm)) <= 36) {
                return [$y, $mo];
            }
        }
        return [$ty, $tm];
    }

    /** @return array{0:string,1:string} previous and next month as "YYYY-MM" */
    public static function neighbours(int $y, int $m): array
    {
        $d = new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m));
        return [$d->modify('-1 month')->format('Y-m'), $d->modify('+1 month')->format('Y-m')];
    }

    /**
     * Weeks (Monday first) covering the month. Each day: ['date' => 'Y-m-d', 'inMonth' => bool].
     * @return array<int,array<int,array{date:string,inMonth:bool}>>
     */
    public static function grid(int $y, int $m): array
    {
        $first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m));
        $start = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
        $last = $first->modify('last day of this month');
        $weeks = [];
        $d = $start;
        while ($d <= $last) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $week[] = ['date' => $d->format('Y-m-d'), 'inMonth' => (int) $d->format('n') === $m];
                $d = $d->modify('+1 day');
            }
            $weeks[] = $week;
        }
        return $weeks;
    }

    /** UTC range (inclusive start, exclusive end) that covers the whole grid, with a day of slack for time zones. @return array{0:string,1:string} */
    public static function utcRange(int $y, int $m, string $tz): array
    {
        $grid = self::grid($y, $m);
        $zone = new \DateTimeZone($tz);
        $from = new \DateTimeImmutable($grid[0][0]['date'] . ' 00:00:00', $zone);
        $to = (new \DateTimeImmutable(end($grid)[6]['date'] . ' 00:00:00', $zone))->modify('+1 day');
        $utc = new \DateTimeZone('UTC');
        return [$from->setTimezone($utc)->format('Y-m-d H:i:s'), $to->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /** UTC "Y-m-d H:i:s" -> local "Y-m-d". */
    public static function localDay(string $utc, string $tz): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($tz))->format('Y-m-d');
    }

    /** The moment that places a campaign on the calendar: when it started, otherwise when it is due. */
    public static function whenOf(array $c): ?string
    {
        $w = $c['started_at'] ?? null;
        $w = ($w !== null && $w !== '') ? $w : ($c['scheduled_at'] ?? null);
        return ($w !== null && $w !== '') ? (string) $w : null;
    }

    /**
     * Future runs of a repeating campaign that fall before $untilUtc (the real next run is its own campaign once this one finishes).
     * @return string[] UTC times, excluding the first run itself
     */
    public static function projectRepeats(array $c, string $untilUtc, int $cap = 62): array
    {
        $rule = (string) ($c['repeat_rule'] ?? 'none');
        $from = $c['scheduled_at'] ?? null;
        if ($rule === 'none' || $from === null || !in_array($c['status'] ?? '', ['scheduled', 'sending'], true)) {
            return [];
        }
        $out = [];
        $cur = (string) $from;
        $tz = (string) ($c['timezone'] ?? 'UTC');
        while (count($out) < $cap) {
            $cur = CampaignRules::nextRun($rule, $cur, $tz);
            if ($cur === null || $cur >= $untilUtc) {
                break;
            }
            if (!empty($c['repeat_until']) && $cur > $c['repeat_until']) {
                break;
            }
            $out[] = $cur;
        }
        return $out;
    }

    /**
     * Put campaigns on days. Each item: id, name, kind, status, time (local "H:i"), projected.
     * @param array<int,array<string,mixed>> $campaigns @return array<string,array<int,array<string,mixed>>> local day => items by time
     */
    public static function place(array $campaigns, string $tz, string $untilUtc): array
    {
        $days = [];
        $add = static function (string $utc, array $c, bool $projected) use (&$days, $tz): void {
            $local = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($tz));
            $days[$local->format('Y-m-d')][] = [
                'id' => (int) $c['id'], 'name' => (string) $c['name'], 'kind' => (string) ($c['kind'] ?? 'bulk'), 'status' => (string) $c['status'],
                'time' => $local->format('H:i'), 'projected' => $projected, 'sort' => $local->format('H:i') . ($projected ? '1' : '0'),
            ];
        };
        foreach ($campaigns as $c) {
            $when = self::whenOf($c);
            if ($when !== null) {
                $add($when, $c, false);
            }
            foreach (self::projectRepeats($c, $untilUtc) as $p) {
                $add($p, $c, true);
            }
        }
        foreach ($days as &$items) {
            usort($items, static fn($a, $b) => strcmp($a['sort'], $b['sort']));
        }
        unset($items);
        ksort($days);
        return $days;
    }

    /** "Today", "Tomorrow" or "Wed 10 Dec" (adds the year when it is not the current one). */
    public static function dayLabel(string $localDay, string $todayLocal): string
    {
        $d = new \DateTimeImmutable($localDay);
        $t = new \DateTimeImmutable($todayLocal);
        $diff = (int) $t->diff($d)->format('%r%a');
        if ($diff === 0) {
            return t('Today');
        }
        if ($diff === 1) {
            return t('Tomorrow');
        }
        return loc_date($d, $d->format('Y') === $t->format('Y') ? 'D j M' : 'D j M Y');
    }

    /** Default time for a day picked on the calendar: 09:00 local, as a UTC time (or null for bad input). */
    public static function dayToUtc(string $localDay, string $tz): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $localDay)) {
            return null;
        }
        return CampaignRules::localToUtc($localDay . 'T09:00', $tz);
    }
}
