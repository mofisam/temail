<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for autoresponders (no database), so they can be unit-tested. */
final class AutoresponderRules
{
    public const MAX_STEPS = 10;
    public const MAX_DELAY_HOURS = 8760; // one year

    /**
     * Turns the posted rows into clean steps.
     * @param array<int,mixed> $templateIds posted template id per row (empty = row ignored)
     * @param array<int,mixed> $delays      posted wait per row, in hours
     * @param int[] $allowedTemplateIds     templates that belong to this account
     * @return array{0:array<int,array{template_id:int,delay_hours:int}>,1:?string} [steps, error]
     */
    public static function parseSteps(array $templateIds, array $delays, array $allowedTemplateIds): array
    {
        $steps = [];
        foreach ($templateIds as $k => $t) {
            if ($t === '' || $t === null || (int) $t === 0) {
                continue;
            }
            $tid = (int) $t;
            if (!in_array($tid, $allowedTemplateIds, true)) {
                return [[], 'One of the chosen templates does not exist any more.'];
            }
            $raw = trim((string) ($delays[$k] ?? '0'));
            $d = filter_var($raw === '' ? '0' : $raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_DELAY_HOURS]]);
            if ($d === false) {
                return [[], 'Waiting time must be a whole number of hours between 0 and ' . self::MAX_DELAY_HOURS . '.'];
            }
            $steps[] = ['template_id' => $tid, 'delay_hours' => $d];
        }
        if (!$steps) {
            return [[], 'Add at least one email to the sequence.'];
        }
        if (count($steps) > self::MAX_STEPS) {
            return [[], 'A sequence can have at most ' . self::MAX_STEPS . ' emails.'];
        }
        return [$steps, null];
    }

    /**
     * When a newly enrolled contact gets step 1: the wait counts from when they joined, but never in the past.
     * @return int unix time
     */
    public static function firstRun(int $joinedAt, int $delayHours, int $now): int
    {
        return max($joinedAt + $delayHours * 3600, $now);
    }

    /** "24" -> "1 day", "36" -> "1 day 12 h", "0" -> "immediately". */
    public static function describeDelay(int $hours): string
    {
        if ($hours <= 0) {
            return 'immediately';
        }
        $d = intdiv($hours, 24);
        $h = $hours % 24;
        $out = [];
        if ($d > 0) {
            $out[] = $d . ($d === 1 ? ' day' : ' days');
        }
        if ($h > 0) {
            $out[] = $h . ' h';
        }
        return implode(' ', $out);
    }
}
