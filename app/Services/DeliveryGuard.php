<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure rules that protect a customer's sender reputation. No database, no clock of its own.
 *  - warm-up: a new sending account starts small and doubles its daily cap every day;
 *  - auto-pause: stop a campaign when too many addresses bounce or too many people press "spam".
 */
final class DeliveryGuard
{
    public const WARMUP_START = 50;          // emails on the first day
    public const MIN_SAMPLE = 50;            // do not judge a campaign on fewer sent emails
    public const MAX_BOUNCE_RATE = 0.10;     // 10% hard bounces
    public const MAX_COMPLAINT_RATE = 0.003; // 0.3% spam complaints (and at least 2)

    /** Whole days since warm-up started (0 on the first day). */
    public static function warmupDay(?string $startedAt, int $now): int
    {
        if ($startedAt === null || $startedAt === '' || ($t = strtotime($startedAt . ' UTC')) === false) {
            return -1;
        }
        return max(0, intdiv($now - $t, 86400));
    }

    /**
     * Limits for today. Without warm-up the limits are returned unchanged.
     * @return array{daily:int,hourly:int,day:int,active:bool}
     */
    public static function limits(int $daily, int $hourly, ?string $warmupStartedAt, int $now): array
    {
        $day = self::warmupDay($warmupStartedAt, $now);
        if ($day < 0) {
            return ['daily' => $daily, 'hourly' => $hourly, 'day' => -1, 'active' => false];
        }
        $cap = self::WARMUP_START * (2 ** min($day, 30));
        if ($cap >= $daily) {
            return ['daily' => $daily, 'hourly' => $hourly, 'day' => $day, 'active' => false]; // warm-up finished
        }
        $h = max(5, (int) ceil($hourly * $cap / max(1, $daily)));
        return ['daily' => $cap, 'hourly' => min($hourly, $h), 'day' => $day, 'active' => true];
    }

    /** Reason to pause, or null when the campaign looks healthy. */
    public static function pauseReason(int $sent, int $hardBounces, int $complaints): ?string
    {
        if ($sent < self::MIN_SAMPLE) {
            return null;
        }
        if ($hardBounces / $sent >= self::MAX_BOUNCE_RATE) {
            return 'bounce';
        }
        if ($complaints >= 2 && $complaints / $sent >= self::MAX_COMPLAINT_RATE) {
            return 'complaint';
        }
        return null;
    }
}
