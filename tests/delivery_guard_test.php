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
use App\Services\DeliveryGuard as G;

$now = strtotime('2027-01-10 12:00:00 UTC');
$l = G::limits(500, 100, null, $now);
check('no warm-up: limits unchanged', $l['daily'] === 500 && $l['hourly'] === 100 && !$l['active']);
$l = G::limits(500, 100, '2027-01-10 08:00:00', $now);
check('day 0: 50 a day, hourly scaled down', $l['daily'] === 50 && $l['active'] && $l['hourly'] === 10 && $l['day'] === 0);
$l = G::limits(500, 100, '2027-01-09 11:00:00', $now);
check('day 1: 100 a day', $l['daily'] === 100 && $l['hourly'] === 20);
$l = G::limits(500, 100, '2027-01-07 11:00:00', $now);
check('day 3: 400 a day', $l['daily'] === 400 && $l['active']);
$l = G::limits(500, 100, '2027-01-06 11:00:00', $now);
check('day 4: reaches the real limits, warm-up over', $l['daily'] === 500 && $l['hourly'] === 100 && !$l['active']);
$l = G::limits(30, 10, '2027-01-10 08:00:00', $now);
check('a small limit is never raised by warm-up', $l['daily'] === 30 && $l['hourly'] === 10 && !$l['active']);
$l = G::limits(100000, 5000, '2027-01-10 08:00:00', $now);
check('hourly never below 5 and never above the real hourly', $l['hourly'] >= 5 && $l['hourly'] <= 5000);

check('few sends: never paused', G::pauseReason(49, 40, 5) === null);
check('healthy campaign', G::pauseReason(1000, 20, 1) === null);
check('10% hard bounces pauses', G::pauseReason(100, 10, 0) === 'bounce');
check('9% does not', G::pauseReason(100, 9, 0) === null);
check('complaints at 0.3% with at least 2 pause', G::pauseReason(1000, 0, 3) === 'complaint');
check('a single complaint never pauses', G::pauseReason(100, 0, 1) === null);

echo $fail ? "\n$fail FAILED\n" : "\nAll delivery guard checks passed\n";
exit($fail ? 1 : 0);
