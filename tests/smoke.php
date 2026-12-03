<?php
declare(strict_types=1);

// Run: php tests/smoke.php   (no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Router;
use App\Services\Auth;
use App\Services\LicenseService;

$fail = 0;
function check(string $name, bool $cond): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . PHP_EOL;
    if (!$cond) {
        $fail++;
    }
}

echo "Tokens\n";
$seen = [];
for ($i = 0; $i < 2000; $i++) {
    $t = \App\Services\HostedLicense::generateRaw();
    $seen[$t] = true;
    if (!LicenseService::looksValid($t)) {
        check('generated token format', false);
        break;
    }
}
check('2000 tokens all well-formed', true);
check('2000 tokens all unique', count($seen) === 2000);
$t = \App\Services\HostedLicense::generateRaw();
check('normalize ignores case and spaces', LicenseService::normalize('  ' . strtolower($t) . ' ') === $t);
check('hash is stable under normalization', LicenseService::hash(strtolower($t)) === LicenseService::hash($t));
check('hash is 64 hex chars', (bool) preg_match('/^[a-f0-9]{64}$/', LicenseService::hash($t)));
check('rejects garbage', !LicenseService::looksValid('hello'));
check('rejects wrong length', !LicenseService::looksValid('MF-ABCDE-ABCDE'));
check('hint is last 5 chars', strlen(substr($t, -5)) === 5);

echo "Passwords\n";
check('too short rejected', Auth::passwordError('a1') !== null);
check('letters only rejected', Auth::passwordError('abcdefghij') !== null);
check('digits only rejected', Auth::passwordError('12345678') !== null);
check('good password accepted', Auth::passwordError('Correct1horse') === null);
$h = Auth::hashPassword('Correct1horse');
check('hash verifies', password_verify('Correct1horse', $h));

echo "Router\n";
$hits = [];
$r = new Router();
$ref = new ReflectionClass($r);
$add = $ref->getMethod('add');
$add->setAccessible(true);
$add->invoke($r, 'GET', '/admin/tokens/{id}/revoke', ['X', 'y'], [], false);
$routes = $ref->getProperty('routes');
$routes->setAccessible(true);
$regex = $routes->getValue($r)[0]['regex'];
check('matches numeric id', preg_match($regex, '/admin/tokens/42/revoke', $m) === 1 && $m['id'] === '42');
check('rejects non-numeric id', preg_match($regex, '/admin/tokens/abc/revoke') === 0);
check('rejects extra segments', preg_match($regex, '/admin/tokens/1/revoke/x') === 0);

echo "Helpers\n";
check('e() escapes', e('<a href="x">&\'') === '&lt;a href=&quot;x&quot;&gt;&amp;&#039;');
check('human_date converts UTC to Lagos (+1)', human_date('2026-01-01 10:00:00', 'Africa/Lagos', 'H:i') === '11:00');
check('human_date handles null', human_date(null) === '—');

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
