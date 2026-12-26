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
use App\Services\CampaignAnalytics as A;

$tl = A::timeline([['h' => 0, 'opens' => 5, 'clicks' => 1], ['h' => 3, 'opens' => 2, 'clicks' => 0]], 6);
check('timeline fills empty hours', count($tl) === 6 && $tl[1]['opens'] === 0 && $tl[3]['opens'] === 2 && $tl[5]['clicks'] === 0);
check('hours beyond the window are dropped', count(A::timeline([['h' => 99, 'opens' => 9, 'clicks' => 9]], 4)) === 4 && array_sum(array_column(A::timeline([['h' => 99, 'opens' => 9, 'clicks' => 9]], 4), 'opens')) === 0);
check('share within the first hours', A::shareWithin($tl, 1, 10) === 50 && A::shareWithin($tl, 4, 10) === 70);
check('share is null with no opens, never above 100', A::shareWithin($tl, 4, 0) === null && A::shareWithin($tl, 4, 3) === 100);

$by = array_fill(0, 24, 0); $by[9] = 30; $by[14] = 10; $by[20] = 5;
$b = A::bestHour($by);
check('best hour found with its share', $b && $b['hour'] === 9 && $b['opens'] === 30 && $b['share'] === 67);
check('too little data gives no advice', A::bestHour(array_fill(0, 24, 0)) === null && A::bestHour([9 => 5, 10 => 3]) === null);
check('hour label', A::hourLabel(9) === '09:00' && A::hourLabel(23) === '23:00' && A::hourLabel(99) === '23:00');

$rows = [
    ['id' => 1, 'name' => 'A', 'sent' => 100, 'opened' => 40, 'clicked' => 10, 'bounced' => 5, 'unsub' => 2],
    ['id' => 2, 'name' => 'B', 'sent' => 200, 'opened' => 60, 'clicked' => 30, 'bounced' => 2, 'unsub' => 1],
    ['id' => 3, 'name' => 'C', 'sent' => 0, 'opened' => 0, 'clicked' => 0, 'bounced' => 0, 'unsub' => 0],
];
$c = A::compare($rows);
check('rates are worked out', abs($c['rows'][0]['open_rate'] - 0.4) < 1e-9 && abs($c['rows'][1]['click_rate'] - 0.15) < 1e-9 && $c['rows'][2]['open_rate'] === 0.0);
check('best open rate is A, best click rate is B', $c['best']['open_rate'] === 1 && $c['best']['click_rate'] === 2);
check('lowest bounce and unsubscribe win', $c['best']['bounce_rate'] === 2 && $c['best']['unsub_rate'] === 2);
check('a campaign with nothing sent never wins', $c['best']['bounce_rate'] !== 3);
$tie = A::compare([['id' => 1, 'name' => 'A', 'sent' => 10, 'opened' => 5, 'clicked' => 0, 'bounced' => 0, 'unsub' => 0], ['id' => 2, 'name' => 'B', 'sent' => 20, 'opened' => 10, 'clicked' => 0, 'bounced' => 0, 'unsub' => 0]]);
check('a tie has no winner', $tie['best']['open_rate'] === null && $tie['best']['click_rate'] === null);
check('nothing sent anywhere has no winner', A::compare([['id' => 3, 'name' => 'C', 'sent' => 0, 'opened' => 0, 'clicked' => 0, 'bounced' => 0, 'unsub' => 0]])['best']['open_rate'] === null);

check('ids: whole numbers only', A::parseIds(['3', '4', 'x', '-1', '0', '5.5', ['9']]) === [3, 4]);
check('ids: no repeats, capped at four', A::parseIds(['1', '1', '2', '3', '4', '5']) === [1, 2, 3, 4]);
check('ids: junk input', A::parseIds('1,2') === [] && A::parseIds(null) === []);

echo $fail ? "\n$fail FAILED\n" : "\nAll analytics checks passed\n";
exit($fail ? 1 : 0);
