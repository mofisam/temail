<?php
declare(strict_types=1);

// Run: php tests/abtest_test.php  (subject A/B test split and comparison)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\AbTest as T;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$a = 0; $b = 0;
for ($i = 0; $i < 4000; $i++) { T::variantFor(bin2hex(random_bytes(16))) === 'a' ? $a++ : $b++; }
check('split is close to 50/50', abs($a - $b) < 300);
check('same tracking id always gets the same variant', T::variantFor('3abc') === T::variantFor('3abc') && T::variantFor('0f') === 'a' && T::variantFor('1f') === 'b' && T::variantFor('ff') === 'b' && T::variantFor('ef') === 'a');
$c = ['subject' => 'Hello', 'subject_b' => 'Big news'];
check('variant B gets subject B, A gets subject', T::subjectFor($c, 'b') === 'Big news' && T::subjectFor($c, 'a') === 'Hello');
check('no subject B means everyone gets the subject', T::subjectFor(['subject' => 'Hello', 'subject_b' => null], 'b') === 'Hello' && T::subjectFor(['subject' => 'Hello'], 'b') === 'Hello');

$mk = fn(int $sa, int $oa, int $sb, int $ob) => ['a' => ['sent' => $sa, 'opened' => $oa, 'clicked' => 0], 'b' => ['sent' => $sb, 'opened' => $ob, 'clicked' => 0]];
$r = T::compare($mk(10, 5, 12, 1));
check('too few sent: no leader, says so', $r['leader'] === null && str_contains($r['message'], 'Not enough'));
$r = T::compare($mk(500, 200, 500, 140));
check('a clear gap picks the leader', $r['leader'] === 'a' && str_contains($r['message'], 'Subject A'));
$r = T::compare($mk(500, 140, 500, 200));
check('and works the other way round', $r['leader'] === 'b');
$r = T::compare($mk(100, 30, 100, 36));
check('a small gap is not called', $r['leader'] === null && str_contains($r['message'], 'No clear winner'));
check('rates are worked out', abs(T::compare($mk(200, 50, 200, 40))['a']['open_rate'] - 0.25) < 1e-9);
check('z is zero with no data or no variation', T::zTest(0, 0, 0, 0) === 0.0 && T::zTest(0, 100, 0, 100) === 0.0 && T::zTest(50, 100, 50, 100) === 0.0);
check('z is positive when A is higher', T::zTest(60, 100, 40, 100) > 0 && T::zTest(40, 100, 60, 100) < 0);

echo $fail === 0 ? "\nAll A/B tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
