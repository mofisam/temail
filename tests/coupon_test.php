<?php
declare(strict_types=1);

// Run: php tests/coupon_test.php  (coupon parsing, eligibility and the maths)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\CouponRules as C;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$now = strtotime('2026-12-08 12:00:00 UTC');
$c = ['id' => 1, 'code' => 'LAUNCH20', 'kind' => 'percent', 'value' => '20.00', 'plan_id' => null, 'max_uses' => null, 'expires_at' => null, 'is_active' => 1];

check('codes are cleaned and upper-cased', C::normalize(' launch 20! ') === 'LAUNCH20');
[$d, $e] = C::parse('launch20', 'percent', '20', null, '', '2026-12-31', 'for Ada');
check('valid input parses', $e === null && $d['code'] === 'LAUNCH20' && $d['value'] === 20.0 && $d['expires_at'] === '2026-12-31 23:59:59' && $d['max_uses'] === null && $d['note'] === 'for Ada');
check('too-short code refused', C::parse('ab', 'percent', '20', null, '', '', '')[1] !== null);
check('100% refused, 0 refused, junk refused', C::parse('ABC', 'percent', '100', null, '', '', '')[1] !== null && C::parse('ABC', 'percent', '0', null, '', '', '')[1] !== null && C::parse('ABC', 'percent', 'x', null, '', '', '')[1] !== null);
check('fixed amount accepted over 99', C::parse('ABC', 'fixed', '5000', null, '', '', '')[1] === null);
check('bad max uses and bad date refused', C::parse('ABC', 'fixed', '10', null, '0', '', '')[1] !== null && C::parse('ABC', 'fixed', '10', null, '', 'not a date', '')[1] !== null);
check('unknown kind refused', C::parse('ABC', 'free', '10', null, '', '', '')[1] !== null);

check('a good coupon is usable', C::check($c, 3, $now, 0) === null);
check('unknown code refused', C::check(null, 3, $now, 0) !== null);
check('disabled coupon refused', C::check(['is_active' => 0] + $c, 3, $now, 0) !== null);
check('expired coupon refused', str_contains((string) C::check(['expires_at' => '2026-12-01 00:00:00'] + $c, 3, $now, 0), 'expired'));
check('still fine on its last day', C::check(['expires_at' => '2026-12-08 23:59:59'] + $c, 3, $now, 0) === null);
check('wrong plan refused, right plan fine', C::check(['plan_id' => 2] + $c, 3, $now, 0) !== null && C::check(['plan_id' => 3] + $c, 3, $now, 0) === null);
check('used up refused', C::check(['max_uses' => 5] + $c, 3, $now, 5) !== null && C::check(['max_uses' => 5] + $c, 3, $now, 4) === null);

check('20% of 15,000 naira', C::apply(1500000, $c) === [1200000, 300000, null]);
check('fixed 2,500 off 15,000', C::apply(1500000, ['kind' => 'fixed', 'value' => '2500'] + $c) === [1250000, 250000, null]);
check('rounds to a whole kobo', C::apply(9999, ['value' => '33.33'] + $c)[0] + C::apply(9999, ['value' => '33.33'] + $c)[1] === 9999);
[$f, $off, $err] = C::apply(1500000, ['kind' => 'fixed', 'value' => '99999'] + $c);
check('a coupon that makes it free is refused and charges the full price', $err !== null && $f === 1500000 && $off === 0);
check('descriptions', C::describe($c, 'NGN') === '20% off' && C::describe(['kind' => 'fixed', 'value' => '2500'] + $c, 'NGN') === '₦2,500 off');

echo $fail === 0 ? "\nAll coupon tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
