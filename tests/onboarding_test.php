<?php
declare(strict_types=1);

// Run: php tests/onboarding_test.php  (the "get started" checklist)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\Onboarding as O;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$none = ['smtp_verified' => 0, 'contacts' => 0, 'campaigns' => 0, 'sent' => 0, 'cron_seen' => false];
$p = O::progress(O::steps($none));
check('a new account has nothing done and starts with the sending account', $p['done'] === 0 && $p['total'] === 5 && $p['next']['key'] === 'smtp');
$p = O::progress(O::steps(['smtp_verified' => 1, 'contacts' => 20] + $none));
check('steps tick off and the next one moves on', $p['done'] === 2 && $p['next']['key'] === 'campaign');
$p = O::progress(O::steps(['smtp_verified' => 1, 'contacts' => 20, 'campaigns' => 1, 'cron_seen' => true, 'sent' => 50]));
check('everything done leaves no next step', $p['done'] === 5 && $p['next'] === null);
$p = O::progress(O::steps(['sent' => 10] + $none));
check('steps are independent (sent without a verified account still counts as sent)', $p['done'] === 1);
check('every step has a link and a hint', count(array_filter(O::steps($none), fn($s) => $s['path'] !== '' && $s['hint'] !== '' && $s['title'] !== '')) === 5);
echo $fail === 0 ? "\nAll onboarding tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
