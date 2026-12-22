<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules: when is an account close to, or at, a plan limit? No database. */
final class UsageWarnings
{
    public const NEAR = 80; // percent

    /** @return ?string null (fine or unlimited), 'near' (80% or more) or 'full' (at or over the limit) */
    public static function level(int $used, int $limit): ?string
    {
        if ($limit <= 0) {
            return null;
        }
        if ($used >= $limit) {
            return 'full';
        }
        return $used * 100 >= $limit * self::NEAR ? 'near' : null;
    }

    /**
     * @param array<int,array{0:string,1:int,2:int,3:string}> $meters [label, used, limit, what happens at the limit]
     * @return array<int,array{level:string,text:string}> most serious first
     */
    public static function assess(array $meters): array
    {
        $out = [];
        foreach ($meters as [$label, $used, $limit, $consequence]) {
            $lv = self::level($used, $limit);
            if ($lv === null) {
                continue;
            }
            $n = t(':used of :limit', ['used' => number_format($used), 'limit' => number_format($limit)]);
            $out[] = [
                'level' => $lv,
                'text' => $lv === 'full'
                    ? t("You have reached your plan's limit for :label (:n). :consequence", ['label' => t($label), 'n' => $n, 'consequence' => t($consequence)])
                    : t('You have used :n :label this period (:pct%). :consequence', ['n' => $n, 'label' => t($label), 'pct' => (int) floor($used / $limit * 100), 'consequence' => t($consequence)]),
            ];
        }
        usort($out, static fn($a, $b) => ($a['level'] === 'full' ? 0 : 1) <=> ($b['level'] === 'full' ? 0 : 1));
        return $out;
    }
}
