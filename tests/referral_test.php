<?php
declare(strict_types=1);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\ReferralRules as R;

$fail = 0;
function check(string $n, bool $ok): void { global $fail; echo ($ok ? '  ok   ' : '  FAIL ') . $n . "\n"; if (!$ok) { $fail++; } }

[$d, $e] = R::parse('', '', '');
check('all blank = ordinary coupon, no error', $e === null && $d === ['referrer_name' => null, 'referrer_email' => null, 'commission_percent' => null]);
[$d, $e] = R::parse('Ben', 'ben@example.com', '12.5');
check('valid referrer', $e === null && $d['referrer_name'] === 'Ben' && $d['commission_percent'] === 12.5);
[$d, $e] = R::parse('Ben', '', '');
check('name alone is fine (commission paid by hand)', $e === null && $d['commission_percent'] === null && $d['referrer_email'] === null);
check('email or commission without a name is refused', R::parse('', 'a@b.co', '')[1] !== null && R::parse('', '', '10')[1] !== null);
check('bad email refused', R::parse('Ben', 'nope', '')[1] !== null);
check('commission limits: 0 ok, 50 ok, 50.01 and -1 and text refused', R::parse('B', '', '0')[1] === null && R::parse('B', '', '50')[1] === null && R::parse('B', '', '50.01')[1] !== null && R::parse('B', '', '-1')[1] !== null && R::parse('B', '', 'abc')[1] !== null);
check('long name is cut to 120', mb_strlen(R::parse(str_repeat('x', 300), '', '')[0]['referrer_name']) === 120);

check('commission is rounded down', R::commissionMinor(999, 10.0) === 99 && R::commissionMinor(5000000, 10.0) === 500000);
check('no commission when none set, zero, or no revenue', R::commissionMinor(1000, null) === 0 && R::commissionMinor(1000, 0.0) === 0 && R::commissionMinor(0, 10.0) === 0 && R::commissionMinor(-5, 10.0) === 0);

check('?ref= link is cleaned like a coupon code', R::fromLink('launch-20') === 'LAUNCH-20' && R::fromLink('<script>') === 'SCRIPT' && R::fromLink('') === '' && R::fromLink('a!') === '' && R::fromLink(str_repeat('a', 100)) === '');

echo $fail ? "\n$fail FAILED\n" : "\nAll referral checks passed\n";
exit($fail ? 1 : 0);
