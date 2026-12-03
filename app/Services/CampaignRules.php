<?php
declare(strict_types=1);

namespace App\Services;

/** Pure decision logic for campaigns (no database), kept separate so it can be unit tested. */
final class CampaignRules
{
    public const MAX_ATTEMPTS = 3;

    /** Value of <input type="datetime-local"> in $tz -> UTC "Y-m-d H:i:s", or null if invalid. */
    public static function localToUtc(string $local, string $tz): ?string
    {
        $local = trim($local);
        if ($local === '' || !in_array($tz, timezone_identifiers_list(), true)) {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $local, new \DateTimeZone($tz));
            $err = \DateTimeImmutable::getLastErrors();
            if ($dt !== false && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
                return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    /** UTC "Y-m-d H:i:s" -> value for datetime-local in $tz. */
    public static function utcToLocalInput(?string $utc, string $tz): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }
        try {
            return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($tz))->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return '';
        }
    }

    /** Next run of a repeating campaign, as UTC. Keeps the same wall-clock time in $tz (DST-safe). */
    public static function nextRun(string $rule, string $fromUtc, string $tz): ?string
    {
        $zone = new \DateTimeZone($tz);
        $d = (new \DateTimeImmutable($fromUtc, new \DateTimeZone('UTC')))->setTimezone($zone);
        switch ($rule) {
            case 'daily':
                $n = $d->modify('+1 day');
                break;
            case 'weekly':
                $n = $d->modify('+7 days');
                break;
            case 'monthly':
                // Jan 31 -> Feb 28/29, not Mar 3
                $first = $d->modify('first day of next month');
                $day = min((int) $d->format('j'), (int) $first->format('t'));
                $n = $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
                break;
            default:
                return null;
        }
        return $n->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Minutes to wait before retrying after the Nth failed attempt. */
    public static function retryDelayMinutes(int $attempts): int
    {
        return match (true) {
            $attempts <= 1 => 5,
            $attempts === 2 => 15,
            default => 60,
        };
    }

    /**
     * What to do about an SMTP failure.
     *  auth        our login/sender is refused: pause the campaign
     *  hard_bounce the recipient address does not exist: suppress it
     *  permanent   this message was refused for another reason: fail it, don't retry
     *  temporary   try again later
     *  connection  server unreachable/dropped: stop this batch, retry later
     */
    public static function classify(?string $stage, int $code, string $message): string
    {
        if ($code === 0) {
            return 'connection';
        }
        if (in_array($code, [530, 534, 535, 538], true)) {
            return 'auth';
        }
        if ($code >= 400 && $code < 500) {
            return 'temporary';
        }
        if ($code >= 500 && $code < 600) {
            if ($stage === 'rcpt' && self::looksLikeBadMailbox($message)) {
                return 'hard_bounce';
            }
            return 'permanent';
        }
        return 'temporary';
    }

    private static function looksLikeBadMailbox(string $m): bool
    {
        return (bool) preg_match(
            '/\b5\.1\.[0-6]\b|user unknown|unknown user|no such user|mailbox (not found|unavailable|does not exist|doesn\'t exist)|does not exist|invalid recipient|recipient (address )?rejected|address rejected|undeliverable/i',
            $m
        );
    }

    /** Messages per run the SMTP account may still send. */
    public static function quota(int $batchSize, int $hourlyLimit, int $sentLastHour, int $dailyLimit, int $sentLastDay): int
    {
        return max(0, min($batchSize, $hourlyLimit - $sentLastHour, $dailyLimit - $sentLastDay));
    }
}
