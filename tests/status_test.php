<?php
declare(strict_types=1);

// Run: php tests/status_test.php  (vendor platform status rules)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\Health;
use App\Services\PlatformStatus as S;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$good = ['cron' => ['send_queue' => [Health::OK, 'Last ran just now.']], 'overdue_scheduled' => 0, 'paused_with_error' => 0, 'unfulfilled_paid' => 0,
    'paystack_ready' => true, 'paystack_test' => false, 'mail_ready' => true, 'app_url' => 'https://temailbox.com', 'integrity_ok' => true];
$by = fn(array $rows, string $label) => array_values(array_filter($rows, fn($r) => $r['label'] === $label))[0] ?? null;

$rows = S::evaluate($good);
check('a healthy platform has no warnings or failures', Health::summary($rows)['fail'] === 0 && Health::summary($rows)['warn'] === 0);
check('cron lines pass through with a readable name', $by($rows, 'Sending (send_queue)')['status'] === Health::OK);
$r = S::evaluate(['cron' => ['send_queue' => [Health::FAIL, 'Has never run.']]] + $good);
check('a dead cron job is a failure', $by($r, 'Sending (send_queue)')['status'] === Health::FAIL);
$r = S::evaluate(['overdue_scheduled' => 2] + $good);
check('overdue campaigns warn, with the count', $by($r, 'Campaigns waiting to start')['status'] === Health::WARN && str_contains($by($r, 'Campaigns waiting to start')['detail'], '2 campaign(s) were due'));
check('one overdue campaign shows its count', str_contains($by(S::evaluate(['overdue_scheduled' => 1] + $good), 'Campaigns waiting to start')['detail'], '1 campaign(s) were due'));
$r = S::evaluate(['paused_with_error' => 3] + $good);
check('paused campaigns warn', $by($r, 'Paused campaigns')['status'] === Health::WARN);
$r = S::evaluate(['unfulfilled_paid' => 1] + $good);
check('a paid order with nothing delivered is a failure', $by($r, 'Paid orders without a license')['status'] === Health::FAIL && str_contains($by($r, 'Paid orders without a license')['detail'], '1 paid order(s) have'));
check('no Paystack key fails, test key warns', $by(S::evaluate(['paystack_ready' => false] + $good), 'Paystack')['status'] === Health::FAIL && $by(S::evaluate(['paystack_test' => true] + $good), 'Paystack')['status'] === Health::WARN);
check('no mail config warns and hides the URL row', $by(S::evaluate(['mail_ready' => false] + $good), 'Receipts and reminders')['status'] === Health::WARN && $by(S::evaluate(['mail_ready' => false] + $good), 'Site address in emails') === null);
check('missing APP_URL warns when mail is on', $by(S::evaluate(['app_url' => ''] + $good), 'Site address in emails')['status'] === Health::WARN);
check('modified code warns; unknown integrity is not shown', $by(S::evaluate(['integrity_ok' => false] + $good), 'Code matches its signed manifest')['status'] === Health::WARN && $by(S::evaluate(['integrity_ok' => null] + $good), 'Code matches its signed manifest') === null);

echo $fail === 0 ? "\nAll status tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
