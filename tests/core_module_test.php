<?php
declare(strict_types=1);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\CoreModule;
use App\Services\LicenseSigner;

$fail = 0;
function ok(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL: $m\n"; } }

$kp = LicenseSigner::generateKeyPair();
$other = LicenseSigner::generateKeyPair();
$k = CoreModule::deriveKey($kp['secret'], 'hash', 'a.com', 'inst1');
ok($k === CoreModule::deriveKey($kp['secret'], 'hash', 'A.com', 'inst1'), 'key ignores domain case');
ok($k !== CoreModule::deriveKey($kp['secret'], 'hash', 'b.com', 'inst1'), 'key differs per domain');
ok($k !== CoreModule::deriveKey($kp['secret'], 'hash', 'a.com', 'inst2'), 'key differs per install');
ok($k !== CoreModule::deriveKey($kp['secret'], 'other', 'a.com', 'inst1'), 'key differs per token');

$files = ['app/Services/X.php' => "<?php\nreturn 1;"];
$blob = CoreModule::seal($files, 'v1', 'me@a.com @ a.com', $kp['secret'], $k);
$m = CoreModule::open($blob, $k, $kp['public']);
ok($m !== null && $m['files'] === $files && $m['version'] === 'v1', 'roundtrip');
ok(CoreModule::open($blob, CoreModule::deriveKey($kp['secret'], 'hash', 'b.com', 'inst1'), $kp['public']) === null, 'wrong key refused');
ok(CoreModule::open($blob, $k, $other['public']) === null, 'wrong vendor key refused');
$raw = base64_decode($blob); $raw[40] = $raw[40] ^ "\x01";
ok(CoreModule::open(base64_encode($raw), $k, $kp['public']) === null, 'tampering refused');
// a blob sealed with the right key but signed by someone else
$forged = CoreModule::seal($files, 'v1', 'x', $other['secret'], $k);
ok(CoreModule::open($forged, $k, $kp['public']) === null, 'forged signature refused');
ok(CoreModule::open('not base64!!', $k, $kp['public']) === null, 'garbage refused');
ok(strlen(CoreModule::version(ROOT_PATH)) === 16, 'version length');
echo $fail ? "$fail failure(s)\n" : "Core module OK\n";
exit($fail ? 1 : 0);
