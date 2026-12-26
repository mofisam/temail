<?php
declare(strict_types=1);

namespace App\Services;

/**
 * HOSTED EDITION ONLY. A plan is sold for its main length (plan.duration_days at plan.price) and, optionally, for extra
 * lengths that each have their own price (for example 30 days for 5,000 and 365 days for 50,000). Pure rules, no database.
 */
final class PlanTerms
{
    public const MAX_EXTRA = 6;

    /** "30" -> "1 month", "365" -> "1 year", "45" -> "45 days". */
    public static function label(?int $days): string
    {
        if ($days === null) {
            return t('Lifetime');
        }
        if ($days % 365 === 0) {
            $y = intdiv($days, 365);
            return t($y === 1 ? ':n year' : ':n years', ['n' => $y]);
        }
        if ($days % 30 === 0 && $days < 360) {
            $m = intdiv($days, 30);
            return t($m === 1 ? ':n month' : ':n months', ['n' => $m]);
        }
        if ($days % 7 === 0 && $days <= 28) {
            $w = intdiv($days, 7);
            return t($w === 1 ? ':n week' : ':n weeks', ['n' => $w]);
        }
        return t($days === 1 ? ':n day' : ':n days', ['n' => $days]);
    }

    /**
     * Every length the plan can be bought for, shortest first.
     * @param array<string,mixed> $plan  @param array<int,array<string,mixed>> $extra plan_terms rows
     * @return array<int,array{days:?int,price:string,minor:int,label:string,base:bool,save:int}>
     */
    public static function options(array $plan, array $extra): array
    {
        if ($plan['duration_days'] === null) {
            return [['days' => null, 'price' => (string) $plan['price'], 'minor' => PaymentRules::toMinor($plan['price']), 'label' => 'Lifetime', 'base' => true, 'save' => 0]];
        }
        $baseDays = (int) $plan['duration_days'];
        $opts = [['days' => $baseDays, 'price' => (string) $plan['price'], 'base' => true]];
        foreach ($extra as $t) {
            if ((int) $t['days'] !== $baseDays && (int) $t['days'] > 0) {
                $opts[] = ['days' => (int) $t['days'], 'price' => (string) $t['price'], 'base' => false];
            }
        }
        usort($opts, static fn($a, $b) => $a['days'] <=> $b['days']);
        $basePerDay = (float) $plan['price'] / max(1, $baseDays);
        foreach ($opts as &$o) {
            $o['minor'] = PaymentRules::toMinor($o['price']);
            $o['label'] = self::label($o['days']);
            $perDay = (float) $o['price'] / max(1, $o['days']);
            $o['save'] = $basePerDay > 0 && !$o['base'] ? max(0, (int) floor((1 - $perDay / $basePerDay) * 100)) : 0;
        }
        unset($o);
        return $opts;
    }

    /**
     * The length the buyer picked. No pick (null) means the plan's main length; a length the plan does not sell is refused.
     * @return ?array{days:?int,price:string,minor:int,label:string,base:bool,save:int}
     */
    public static function resolve(array $plan, array $extra, ?int $days): ?array
    {
        $opts = self::options($plan, $extra);
        if ($days === null || $days <= 0) {
            foreach ($opts as $o) {
                if ($o['base']) {
                    return $o;
                }
            }
            return $opts[0] ?? null;
        }
        foreach ($opts as $o) {
            if ($o['days'] === $days) {
                return $o;
            }
        }
        return null;
    }

    /**
     * The admin form's extra lengths. Blank rows are ignored.
     * @param array<int,mixed> $days @param array<int,mixed> $prices @return array{0:array<int,array{days:int,price:string}>,1:?string}
     */
    public static function parseInput(array $days, array $prices, ?int $baseDays): array
    {
        $rows = [];
        $seen = [];
        foreach ($days as $i => $d) {
            $d = trim((string) $d);
            $p = trim((string) ($prices[$i] ?? ''));
            if ($d === '' && $p === '') {
                continue;
            }
            $dv = filter_var($d, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
            $pv = filter_var(str_replace(',', '', $p), FILTER_VALIDATE_FLOAT);
            if ($dv === false || $pv === false || $pv <= 0 || $pv > 100000000) {
                return [[], 'For each extra length, enter the number of days (1 or more) and a price above 0, or clear the row.'];
            }
            if ($baseDays === null) {
                return [[], 'A lifetime plan has one price. Give the plan a number of days to add other lengths.'];
            }
            if ($dv === $baseDays) {
                return [[], 'The plan already sells ' . $baseDays . ' days at its main price. Use a different number of days for an extra length.'];
            }
            if (isset($seen[$dv])) {
                return [[], 'You entered ' . $dv . ' days twice.'];
            }
            $seen[$dv] = true;
            $rows[] = ['days' => $dv, 'price' => number_format((float) $pv, 2, '.', '')];
        }
        if (count($rows) > self::MAX_EXTRA) {
            return [[], 'At most ' . self::MAX_EXTRA . ' extra lengths per plan.'];
        }
        usort($rows, static fn($a, $b) => $a['days'] <=> $b['days']);
        return [$rows, null];
    }

    /** Days a payment or token adds: the length that was bought, else the plan's own. */
    public static function daysFor(?array $plan, ?int $bought): ?int
    {
        if ($bought !== null && $bought > 0) {
            return $bought;
        }
        return $plan && $plan['duration_days'] !== null ? (int) $plan['duration_days'] : null;
    }
}
