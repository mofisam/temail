<?php
declare(strict_types=1);

// Run: php tests/totp_test.php  (authenticator codes against the RFC 6238 vectors, replay protection, recovery codes)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\Totp as T;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

$secret = T::base32('12345678901234567890'); // the RFC 6238 test key
check('base32 round trip', T::unbase32($secret) === '12345678901234567890' && $secret === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
check('RFC 6238: t=59 -> 287082', T::code($secret, intdiv(59, 30)) === '287082');
check('RFC 6238: t=1111111109 -> 081804', T::code($secret, intdiv(1111111109, 30)) === '081804');
check('RFC 6238: t=2000000000 -> 279037', T::code($secret, intdiv(2000000000, 30)) === '279037');
check('8-digit RFC vector', T::code($secret, 1, 8) === '94287082');

$now = 1111111109;
$step = intdiv($now, 30);
check('a correct code is accepted and returns its step', T::verify($secret, '081804', $now) === $step);
check('spaces in the typed code are fine', T::verify($secret, '081 804', $now) === $step);
check('wrong code refused', T::verify($secret, '000000', $now) === null);
check('non-numeric and short input refused', T::verify($secret, 'abcdef', $now) === null && T::verify($secret, '1234', $now) === null && T::verify($secret, '', $now) === null);
check('one step of clock drift allowed', T::verify($secret, T::code($secret, $step - 1), $now) === $step - 1 && T::verify($secret, T::code($secret, $step + 1), $now) === $step + 1);
check('two steps of drift refused', T::verify($secret, T::code($secret, $step - 2), $now) === null);
check('the same code cannot be used twice', T::verify($secret, '081804', $now, $step) === null);
check('an older code than the last one is refused', T::verify($secret, T::code($secret, $step - 1), $now, $step) === null);

$s = T::newSecret();
check('new secrets are 32 base32 chars and differ', strlen($s) === 32 && preg_match('/^[A-Z2-7]+$/', $s) === 1 && $s !== T::newSecret());
check('otpauth link carries secret and issuer', str_contains(T::uri($s, 'ada@x.co', 'TEmailBox'), 'secret=' . $s) && str_contains(T::uri($s, 'ada@x.co', 'TEmailBox'), 'issuer=TEmailBox'));

$codes = T::recoveryCodes();
check('eight unique recovery codes in xxxx-xxxx form', count($codes) === 8 && count(array_unique($codes)) === 8 && preg_match('/^[a-z0-9]{4}-[a-z0-9]{4}$/', $codes[0]) === 1);
$hashes = array_map([T::class, 'hashRecovery'], $codes);
check('hashes do not contain the code', !str_contains(implode('', $hashes), str_replace('-', '', $codes[0])));
$left = T::useRecovery($hashes, strtoupper($codes[2]));
check('a recovery code works once, any case', $left !== null && count($left) === 7 && T::useRecovery($left, $codes[2]) === null);
check('dashes and spaces are ignored', T::useRecovery($hashes, str_replace('-', ' ', $codes[0])) !== null);
check('a wrong or short recovery code is refused', T::useRecovery($hashes, 'aaaa-bbbb') === null && T::useRecovery($hashes, 'abc') === null);

check('security events have plain labels', \App\Services\SecurityEvents::describe('auth.login')[0] === 'Signed in' && \App\Services\SecurityEvents::describe('x.y') === ['x.y', 'secondary'] && in_array('auth.locked', \App\Services\SecurityEvents::actions(), true));
echo $fail === 0 ? "\nAll two-step tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
