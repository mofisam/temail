<?php
declare(strict_types=1);

// Run: php tests/reset_test.php  (forgot-password link rules, wording, and the screens)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\ResetRules as R;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
[$t, $h] = R::newToken();
check('token is 64 hex chars and its hash is different', R::looksValid($t) && strlen($h) === 64 && $h !== $t && R::hash($t) === $h);
check('two tokens differ', R::newToken()[0] !== $t);
check('junk tokens are refused before touching the database', !R::looksValid('abc') && !R::looksValid(str_repeat('g', 64)) && !R::looksValid($t . 'a') && !R::looksValid(''));
$now = strtotime('2026-12-08 12:00:00 UTC');
$row = fn(string $exp, ?string $used = null) => ['expires_at' => $exp, 'used_at' => $used];
check('a fresh link works', R::usable($row('2026-12-08 12:30:00'), $now));
check('an expired link does not', !R::usable($row('2026-12-08 11:59:59'), $now));
check('a used link does not', !R::usable($row('2026-12-08 12:30:00', '2026-12-08 11:00:00'), $now));
check('no row, no link', !R::usable(null, $now));
check('limits: 3 per account and 10 per IP an hour', R::mayRequest(2, 9) && !R::mayRequest(3, 0) && !R::mayRequest(0, 10));
$m = R::mail('Ada <b>', 'https://x.co/reset-password/abc', 'TEmailBox');
check('email carries the link, the lifetime and escapes the name', str_contains($m['text'], 'https://x.co/reset-password/abc') && str_contains($m['text'], '60 minutes') && str_contains($m['html'], 'Ada &lt;b&gt;') && str_contains($m['subject'], 'TEmailBox'));
check('email says to ignore it if not requested', str_contains($m['text'], 'ignore this email'));
echo $fail === 0 ? "\nAll reset tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
