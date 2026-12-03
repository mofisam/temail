<?php
declare(strict_types=1);

// Run: php tests/autoresponder_test.php   (sequence rules; no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\AutoresponderRules as R;

$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $extra === '' ? '' : "  [$extra]") . PHP_EOL;
    if (!$cond) { $fail++; }
}

$allowed = [3, 5, 9];
echo "Step parsing\n";
[$s, $e] = R::parseSteps(['3', '', '5'], ['0', '12', '48'], $allowed);
check('empty rows are skipped and delays follow their own row', $e === null && $s === [['template_id' => 3, 'delay_hours' => 0], ['template_id' => 5, 'delay_hours' => 48]], json_encode($s));
[$s, $e] = R::parseSteps([3], [''], $allowed);
check('empty delay means 0', $e === null && $s[0]['delay_hours'] === 0);
[, $e] = R::parseSteps([], [], $allowed);
check('no emails is an error', $e !== null);
[, $e] = R::parseSteps(['', ''], ['1', '2'], $allowed);
check('only empty rows is an error', $e !== null);
[, $e] = R::parseSteps([3, 77], [0, 0], $allowed);
check("another account's template is rejected", $e !== null);
foreach (['-1', 'abc', '1.5', '99999'] as $bad) {
    [, $e] = R::parseSteps([3], [$bad], $allowed);
    check("delay '$bad' rejected", $e !== null);
}
[, $e] = R::parseSteps(array_fill(0, 11, 3), array_fill(0, 11, 1), $allowed);
check('more than 10 emails rejected', $e !== null);
[$s] = R::parseSteps(array_fill(0, 10, 3), array_fill(0, 10, 1), $allowed);
check('exactly 10 is fine', count($s) === 10);

echo "Timing\n";
$now = 1_800_000_000;
check('joined long ago, no delay: due now, never in the past', R::firstRun($now - 99999, 0, $now) === $now);
check('joined just now, 24h wait: due tomorrow', R::firstRun($now, 24, $now) === $now + 86400);
check('joined 10h ago, 24h wait: due in 14h', R::firstRun($now - 36000, 24, $now) === $now + 14 * 3600);
check('describeDelay', R::describeDelay(0) === 'immediately' && R::describeDelay(24) === '1 day' && R::describeDelay(36) === '1 day 12 h' && R::describeDelay(72) === '3 days' && R::describeDelay(5) === '5 h');

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
