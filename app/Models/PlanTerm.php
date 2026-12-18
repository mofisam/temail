<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class PlanTerm extends Model
{
    protected static string $table = 'plan_terms';

    /** @return array<int,array<string,mixed>> extra lengths of one plan, shortest first */
    public static function forPlan(int $planId): array
    {
        return static::db()->all('SELECT * FROM plan_terms WHERE plan_id = ? ORDER BY days ASC', [$planId]);
    }

    /** @param int[] $planIds @return array<int,array<int,array<string,mixed>>> plan id => rows */
    public static function forPlans(array $planIds): array
    {
        $out = [];
        if (!$planIds) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($planIds), '?'));
        foreach (static::db()->all("SELECT * FROM plan_terms WHERE plan_id IN ($in) ORDER BY days ASC", array_values($planIds)) as $r) {
            $out[(int) $r['plan_id']][] = $r;
        }
        return $out;
    }

    /** @param array<int,array{days:int,price:string}> $rows */
    public static function replace(int $planId, array $rows): void
    {
        $db = static::db();
        $db->begin();
        try {
            $db->run('DELETE FROM plan_terms WHERE plan_id = ?', [$planId]);
            foreach ($rows as $r) {
                $db->run('INSERT INTO plan_terms (plan_id, days, price) VALUES (?, ?, ?)', [$planId, $r['days'], $r['price']]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
}
