<?php
declare(strict_types=1);

// Run: php tests/signup_test.php   (double opt-in tokens, confirmation email, report helpers; no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\ConfirmToken;
use App\Services\MailParser;
use App\Services\ReportService as R;
use App\Services\SignupService;

$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $extra === '' ? '' : "  [$extra]") . PHP_EOL;
    if (!$cond) { $fail++; }
}

echo "Confirmation tokens\n";
$key = str_repeat('k', 32);
$now = 1_800_000_000;
$tok = ConfirmToken::make(42, 7, $now, $key);
check('valid token verifies', ConfirmToken::verify($tok, $key, $now + 60) === ['contact_id' => 42, 'form_id' => 7, 'time' => $now]);
check('token is URL-safe', (bool) preg_match('/^[A-Za-z0-9_\-]+\.[a-f0-9]{32}$/', $tok), $tok);
check('wrong key rejected', ConfirmToken::verify($tok, str_repeat('x', 32), $now) === null);
[$p, $sig] = explode('.', $tok);
$forged = rtrim(strtr(base64_encode('43.7.' . $now), '+/', '-_'), '=') . '.' . $sig;
check('edited payload (other contact id) rejected', ConfirmToken::verify($forged, $key, $now) === null);
check('truncated / garbage tokens rejected', ConfirmToken::verify('abc', $key, $now) === null && ConfirmToken::verify('', $key, $now) === null && ConfirmToken::verify($p . '.zz', $key, $now) === null);
check('expires after 7 days', ConfirmToken::verify($tok, $key, $now + 7 * 86400 - 5) !== null && ConfirmToken::verify($tok, $key, $now + 7 * 86400 + 5) === null);
check('token from the future rejected', ConfirmToken::verify(ConfirmToken::make(1, 1, $now + 9999, $key), $key, $now) === null);
check('two contacts get different tokens', ConfirmToken::make(1, 7, $now, $key) !== ConfirmToken::make(2, 7, $now, $key));

echo "Confirmation email\n";
$acct = ['from_email' => 'hello@shop.example', 'from_name' => "Shop\r\nBcc: x@evil.co", 'reply_to' => ''];
[$mid, $raw] = SignupService::confirmationMessage($acct, ['name' => 'Newsletter'], 'sam@x.co', '<b>Sam</b>', 'https://app.example/f/confirm/' . $tok);
$m = MailParser::parse($raw);
check('goes to the right person with the right subject', $m['to'] === ['sam@x.co'] && $m['subject'] === 'Please confirm your subscription');
check('text part holds the full link', str_contains($m['text'], 'https://app.example/f/confirm/' . $tok));
check('html part holds the link and escapes the name', str_contains($m['html'], 'href="https://app.example/f/confirm/' . $tok . '"') && str_contains($m['html'], '&lt;b&gt;Sam&lt;/b&gt;') && !str_contains($m['html'], '<b>Sam'));
$hdr = substr($raw, 0, strpos($raw, "\r\n\r\n"));
check('no header injection through the sender name', !preg_match('/^Bcc:/mi', $hdr));
check('marked as automatic mail', str_contains($hdr, 'Auto-Submitted: auto-generated'));
check('message id uses the sender domain', str_ends_with($mid, '@shop.example'));
check('names are cleaned', SignupService::cleanName("  <script>Bob\x00\n ") === 'scriptBob' && mb_strlen(SignupService::cleanName(str_repeat('é', 300))) === 100);

echo "Report helpers\n";
check('rate', R::rate(1, 3) === '33.3%' && R::rate(0, 0) === '—' && R::rate(5, 5) === '100.0%');
$tz = new DateTimeZone('Africa/Lagos');
$t = gmmktime(23, 30, 0, 3, 10, 2026); // 00:30 on 11 March in Lagos
$days = R::fillDays(['2026-03-11' => ['sent' => 5, 'opened' => 2], '2026-03-09' => ['sent' => 1, 'opened' => 0], '2026-01-01' => ['sent' => 9, 'opened' => 9]], 3, $tz, $t);
check('fillDays: 3 consecutive local days, oldest first, zeros filled, outside rows ignored',
    array_column($days, 'date') === ['2026-03-09', '2026-03-10', '2026-03-11'] && array_column($days, 'sent') === [1, 0, 5] && array_sum(array_column($days, 'opened')) === 2, json_encode($days));
check('sinceUtc: start of the first local day, in UTC', R::sinceUtc(3, $tz, $t) === '2026-03-08 23:00:00', R::sinceUtc(3, $tz, $t));
check('sinceUtc for 1 day = start of today (local)', R::sinceUtc(1, $tz, $t) === '2026-03-10 23:00:00');

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
