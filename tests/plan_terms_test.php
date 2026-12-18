<?php
declare(strict_types=1);
define("ROOT_PATH", dirname(__DIR__));
require ROOT_PATH . "/app/bootstrap.php";
$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) { $fail++; }
}
use App\Services\PlanTerms as T;

$plan = ['id' => 1, 'price' => '5000.00', 'duration_days' => 30];
$extra = [['days' => 365, 'price' => '50000.00']];
check('labels', T::label(30) === '1 month' && T::label(365) === '1 year' && T::label(null) === 'Lifetime' && T::label(10) === '10 days' && T::label(730) === '2 years');
$o = T::options($plan, $extra);
check('base and extra, shortest first', count($o) === 2 && $o[0]['days'] === 30 && $o[1]['days'] === 365);
check('year has its own price in kobo', $o[1]['minor'] === 5000000 && $o[0]['minor'] === 500000);
check('saving vs monthly price is worked out', $o[1]['save'] === 17 && $o[0]['save'] === 0);
check('lifetime plan has one option', count(T::options(['price' => '9000', 'duration_days' => null], [])) === 1);
check('no pick means the main length', T::resolve($plan, $extra, null)['days'] === 30 && T::resolve($plan, $extra, 0)['days'] === 30);
check('pick a year', T::resolve($plan, $extra, 365)['minor'] === 5000000);
check('a length the plan does not sell is refused', T::resolve($plan, $extra, 90) === null);
check('extra rows equal to base days are ignored', count(T::options($plan, [['days' => 30, 'price' => '1']])) === 1);
[$rows, $err] = T::parseInput(['365', '', '90'], ['50000', '', '12000'], 30);
check('parse keeps filled rows, skips blank', $err === null && count($rows) === 2 && $rows[0]['days'] === 90);
check('half-filled row is an error', T::parseInput(['365'], [''], 30)[1] !== null);
check('duplicate days is an error', T::parseInput(['365', '365'], ['1', '2'], 30)[1] !== null);
check('same as main length is an error', T::parseInput(['30'], ['1'], 30)[1] !== null);
check('lifetime plans reject extra lengths', T::parseInput(['365'], ['1'], null)[1] !== null);
check('too many lengths is an error', T::parseInput(range(1, 8), array_fill(0, 8, '1'), 400)[1] !== null);
check('negative price is an error', T::parseInput(['365'], ['-5'], 30)[1] !== null);
check('daysFor uses the bought length', T::daysFor($plan, 365) === 365 && T::daysFor($plan, null) === 30);
check('daysFor lifetime stays lifetime', T::daysFor(['duration_days' => null], null) === null);
echo $fail === 0 ? "\nPlan terms OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
