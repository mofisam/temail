<?php
declare(strict_types=1);

// Run: php tests/notices_test.php  (reminder timing, wording, vendor mail transport, MAIL_* in .env)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Env;
use App\Services\LicenseNotices as N;
use App\Services\VendorMail;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$now = strtotime('2026-12-05 08:00:00 UTC');
$at = fn (int $days) => gmdate('Y-m-d H:i:s', $now + $days * 86400);

check('nothing 30 days out', N::due($at(30), $now) === null);
check('d14 inside two weeks', N::due($at(10), $now) === 'd14' && N::due($at(14), $now) === 'd14');
check('d3 inside three days', N::due($at(2), $now) === 'd3' && N::due($at(3), $now) === 'd3');
check('expired right after the end', N::due($at(0) , $now) === 'expired' && N::due($at(-5), $now) === 'expired');
check('silent a week after the end', N::due($at(-8), $now) === null);
check('lifetime (no expiry) never reminded', N::due(null, $now) === null);
check('garbage date is ignored', N::due('not a date', $now) === null);

check('email from "Name <a@b.co>"', N::emailFrom('Ada <ada@x.co>') === 'ada@x.co');
check('email from bare address', N::emailFrom(' ada@x.co ') === 'ada@x.co');
check('no email found', N::emailFrom('Ada') === null && N::emailFrom(null) === null);

$m = N::reminder('d14', 'Ada <b>', '2026-12-19 00:00:00', 'https://temailbox.com/license/renew', 'TEmailBox', false);
check('reminder names the date and link', str_contains($m['subject'], '19 Dec 2026') && str_contains($m['text'], 'https://temailbox.com/license/renew'));
check('reminder html escapes the name', str_contains($m['html'], 'Ada &lt;b&gt;') && !str_contains($m['html'], 'Ada <b>'));
$m = N::reminder('expired', 'Ada', '2026-12-01 00:00:00', 'https://temailbox.com/renew', 'TEmailBox', true);
check('self-hosted wording asks for the token', str_contains($m['text'], 'paste your license token') && str_contains($m['subject'], 'expired'));
$r = N::receipt('Ada', 'Starter', '₦15,000.00', 'TM-1', 'https://temailbox.com/pay/return/abc', 'new', 'TEmailBox');
check('receipt has reference, amount and link', str_contains($r['text'], 'TM-1') && str_contains($r['text'], '₦15,000.00') && str_contains($r['text'], '/pay/return/abc'));
$r = N::receipt('Ada', 'Starter', '₦15,000.00', 'TM-1', 'https://x/y', 'renewal', 'TEmailBox');
check('renewal receipt does not promise a token', !str_contains($r['text'], 'license token') && str_contains($r['subject'], 'renewal'));

$u = N::receipt('Ada', 'Pro', '₦5,000', 'TM-2', 'https://x/y', 'upgrade', 'TEmailBox');
check('upgrade receipt wording', str_contains($u['subject'], 'plan upgrade') && !str_contains($u['text'], 'license token'));

// vendor mail with an injected transport
check('not configured without MAIL_*', !VendorMail::configured() && VendorMail::send('a@b.co', ['subject' => 's', 'text' => 't', 'html' => 'h']) !== null);
$sent = [];
VendorMail::$transport = function (string $to, string $subject, string $raw) use (&$sent): void { $sent[] = [$to, $subject, $raw]; };
check('configured with a transport', VendorMail::configured());
$err = VendorMail::send('ada@x.co', ['subject' => 'Hello', 'text' => 'Body text', 'html' => '<p>Body text</p>']);
check('sends one message', $err === null && count($sent) === 1 && $sent[0][0] === 'ada@x.co' && str_contains($sent[0][2], 'Subject: Hello'));
VendorMail::$transport = function (): void { throw new RuntimeException('smtp down'); };
check('a failing transport returns the error, not an exception', VendorMail::send('a@b.co', ['subject' => 's', 'text' => 't', 'html' => 'h']) === 'smtp down');
VendorMail::$transport = null;

// .env wiring
$o = Env::overrides(['MAIL_HOST' => 'smtp.x.co', 'MAIL_PORT' => '465', 'MAIL_PASS' => 'pw', 'MAIL_FROM' => 'billing@x.co', 'APP_URL' => 'https://x.co']);
check('MAIL_* and APP_URL map to config', $o === ['app_url' => 'https://x.co', 'mail.host' => 'smtp.x.co', 'mail.port' => 465, 'mail.pass' => 'pw', 'mail.from' => 'billing@x.co'] || ($o['mail.host'] ?? '') === 'smtp.x.co' && $o['mail.port'] === 465 && $o['app_url'] === 'https://x.co');

echo $fail === 0 ? "\nAll notice tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
