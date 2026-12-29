<?php
declare(strict_types=1);

// Run: php tests/integrity_test.php  (signed file list, tamper detection, report parsing, strict mode)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\IntegrityService as I;
use App\Services\LicenseProtocol as P;
use App\Services\LicenseSigner as S;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

// compare()
$exp = ['app/a.php' => 'h1', 'app/b.php' => 'h2', 'public/x.css' => 'h3'];
check('identical = ok', I::compare($exp, $exp)['status'] === 'ok');
$r = I::compare($exp, ['app/a.php' => 'CHANGED', 'app/b.php' => 'h2', 'public/x.css' => 'h3']);
check('changed file found', $r['status'] === 'modified' && $r['modified'] === ['app/a.php']);
$r = I::compare($exp, ['app/a.php' => 'h1', 'public/x.css' => 'h3']);
check('deleted file found', $r['missing'] === ['app/b.php'] && $r['status'] === 'modified');
$r = I::compare($exp, $exp + ['app/backdoor.php' => 'zz', 'public/readme.txt' => 'q']);
check('extra php file found, extra non-php ignored', $r['added'] === ['app/backdoor.php']);

// summary + parseIntegrity (what travels to the vendor)
$sum = I::summary(['status' => 'modified', 'modified' => ['app/a.php'], 'missing' => ['app/b.php'], 'added' => []]);
check('summary counts', $sum['count'] === 2 && $sum['status'] === 'modified');
$p = P::parseIntegrity(['status' => 'modified', 'count' => 3, 'files' => ['app/a.php', "ev<il>/../x\n"]]);
check('server cleans reported file names', $p['status'] === 'modified' && $p['count'] === 3 && $p['files'][1] === 'evil/../x');
check('unknown status becomes unreported', P::parseIntegrity(['status' => 'hax'])['status'] === 'unreported');
check('missing report becomes unreported', P::parseIntegrity(null)['status'] === 'unreported' && P::parseIntegrity('x')['status'] === 'unreported');
check('huge file list capped', count(P::parseIntegrity(['status' => 'ok', 'files' => array_fill(0, 500, 'a')])['files']) === 8);

// strict mode
$active = ['status' => 'active', 'message' => 'License active.', 'bind' => false, 'touch' => true, 'release' => false, 'start' => false, 'expire' => false];
$mod = ['status' => 'modified', 'count' => 1, 'files' => ['app/a.php']];
check('strict off: modified still active', P::applyIntegrity($active, $mod, false)['status'] === 'active');
check('strict on: modified refused', P::applyIntegrity($active, $mod, true)['status'] === 'tampered');
check('strict on: intact stays active', P::applyIntegrity($active, ['status' => 'ok', 'count' => 0, 'files' => []], true)['status'] === 'active');
check('strict on: unreported stays active (old copies)', P::applyIntegrity($active, ['status' => 'unreported', 'count' => 0, 'files' => []], true)['status'] === 'active');
check('strict never upgrades a refusal', P::applyIntegrity(['status' => 'revoked'] + $active, $mod, true)['status'] === 'revoked');

// real files on disk: build, sign, scan, tamper
$kp = S::generateKeyPair();
$root = sys_get_temp_dir() . '/temailbox_integrity_' . bin2hex(random_bytes(4));
mkdir($root . '/app/Core', 0775, true);
mkdir($root . '/public/assets', 0775, true);
mkdir($root . '/storage/uploads', 0775, true);
file_put_contents($root . '/app/Core/A.php', "<?php echo 1;\n");
file_put_contents($root . '/app/b.php', "<?php echo 2;\n");
file_put_contents($root . '/public/assets/app.css', "body{}\n");
file_put_contents($root . '/storage/uploads/user.pdf', 'customer data');
file_put_contents($root . '/' . I::MANIFEST, I::buildManifest(I::hashTree($root), '1.2.3', $kp['secret']));
check('fresh copy is intact', I::scan($root, $kp['public'])['status'] === 'ok');
file_put_contents($root . '/storage/uploads/more.bin', 'x');
check('customer uploads are not scanned', I::scan($root, $kp['public'])['status'] === 'ok');
file_put_contents($root . '/app/b.php', "<?php return true; // license patched\n");
$s = I::scan($root, $kp['public']);
check('edited file detected', $s['status'] === 'modified' && $s['modified'] === ['app/b.php']);
file_put_contents($root . '/app/b.php', "<?php echo 2;\n");
check('restoring the file clears it', I::scan($root, $kp['public'])['status'] === 'ok');
file_put_contents($root . '/app/crack.php', '<?php');
check('added php file detected', I::scan($root, $kp['public'])['added'] === ['app/crack.php']);
unlink($root . '/app/crack.php');
// a customer re-signs the manifest with their own key to hide edits: rejected because the public key is the vendor's
$mine = S::generateKeyPair();
file_put_contents($root . '/app/b.php', "<?php return true;\n");
file_put_contents($root . '/' . I::MANIFEST, I::buildManifest(I::hashTree($root), '1.2.3', $mine['secret']));
check('manifest re-signed with a different key is rejected', I::scan($root, $kp['public'])['status'] === 'bad_signature');
unlink($root . '/' . I::MANIFEST);
check('missing manifest reported', I::scan($root, $kp['public'])['status'] === 'no_manifest');
exec('rm -rf ' . escapeshellarg($root));

echo $fail === 0 ? "\nAll integrity tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
