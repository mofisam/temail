<?php
declare(strict_types=1);

// Run: php tests/qr_test.php  (QR encoder: structure always; a real decode with OpenCV when python3 + cv2 are available)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\QrCode;
use App\Services\Totp;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$m = QrCode::matrix('HELLO', 'M');
check('short text gives a version 1 symbol (21x21)', count($m) === 21 && count($m[0]) === 21);
check('capacity: 14 bytes fit version 1 at level M, 15 need version 2', count(QrCode::matrix(str_repeat('a', 14), 'M')) === 21 && count(QrCode::matrix(str_repeat('a', 15), 'M')) === 25);
check('capacity: level L holds more (17 bytes in version 1)', count(QrCode::matrix(str_repeat('a', 17), 'L')) === 21 && count(QrCode::matrix(str_repeat('a', 18), 'L')) === 25);
$tooLong = false;
try { QrCode::matrix(str_repeat('a', 400), 'M'); } catch (\LengthException $e) { $tooLong = true; }
check('text that is too long is refused, not cut', $tooLong);
$bad = false;
try { QrCode::matrix('x', 'Z'); } catch (\InvalidArgumentException $e) { $bad = true; }
check('unknown error-correction level refused', $bad);

$n = count($m);
$finder = static function (array $m, int $ox, int $oy): bool {
    for ($y = 0; $y < 7; $y++) {
        for ($x = 0; $x < 7; $x++) {
            $edge = $x === 0 || $x === 6 || $y === 0 || $y === 6;
            $core = $x >= 2 && $x <= 4 && $y >= 2 && $y <= 4;
            if ($m[$oy + $y][$ox + $x] !== ($edge || $core)) { return false; }
        }
    }
    return true;
};
check('three finder squares in the right corners', $finder($m, 0, 0) && $finder($m, $n - 7, 0) && $finder($m, 0, $n - 7));
$timing = true;
for ($i = 8; $i < $n - 8; $i++) { $timing = $timing && $m[6][$i] === ($i % 2 === 0) && $m[$i][6] === ($i % 2 === 0); }
check('timing lines alternate', $timing);
check('the always-dark module is dark', $m[$n - 8][8] === true);

// Format information: 15 bits around the top-left finder, a BCH(15,5) codeword xor 0x5412 that names the level.
$fmt = 0;
$pos = [[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8], [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]];
foreach ($pos as $i => [$x, $y]) { $fmt |= ($m[$y][$x] ? 1 : 0) << $i; }
$fmt ^= 0x5412;
$rem = $fmt >> 10 << 10;
for ($i = 14; $i >= 10; $i--) { if (($rem >> $i) & 1) { $rem ^= 0x537 << ($i - 10); } }
$check = ($fmt >> 10 << 10) ^ $rem; // data bits with their remainder appended
check('format bits are a valid code word', ($fmt ^ $check) === 0 && (($fmt >> 13) & 3) === 0 /* level M */ && (($fmt >> 10) & 7) <= 7);

// Version information appears from version 7 and must be a valid BCH(18,6) code word.
$m7 = QrCode::matrix(str_repeat('a', 110), 'M');
$v = (count($m7) - 17) / 4;
check('a 110-byte text at level M is version 7', $v === 7);
$n7 = count($m7);
$bits = 0;
for ($i = 0; $i < 18; $i++) { $bits |= ($m7[intdiv($i, 3)][$n7 - 11 + $i % 3] ? 1 : 0) << $i; }
$r = $bits >> 12 << 12;
for ($i = 17; $i >= 12; $i--) { if (($r >> $i) & 1) { $r ^= 0x1F25 << ($i - 12); } }
check('version information is a valid code word naming version 7', ($bits >> 12) === 7 && (($bits >> 12 << 12) ^ $r) === $bits);

check('same text always gives the same picture', QrCode::matrix('abc', 'Q') === QrCode::matrix('abc', 'Q') && QrCode::matrix('abc', 'Q') !== QrCode::matrix('abd', 'Q'));

$uri = Totp::uri(Totp::newSecret(), 'ada.lovelace@example.com', 'TEmailBox');
$svg = QrCode::svg($uri, 200, 'M', 'a <label>');
check('SVG is self-contained, sized, labelled (and the label is escaped)', str_starts_with($svg, '<svg ') && str_contains($svg, 'width="200"') && str_contains($svg, 'aria-label="a &lt;label&gt;"')
    && !str_contains($svg, '<script') && !str_contains($svg, 'href=') && str_contains($svg, 'fill="#fff"') && str_contains($svg, 'fill="#000"'));
check('a real two-step sign-in link fits', strlen($uri) < 200 && count(QrCode::matrix($uri, 'M')) <= 57);

// Real decode, when OpenCV is around.
$py = <<<'PY'
import sys, json
try:
    import cv2, numpy as np
except Exception:
    print("SKIP"); sys.exit(0)
cases = json.load(open(sys.argv[1])); bad = 0
dets = [cv2.QRCodeDetector()]
try: dets.append(cv2.QRCodeDetectorAruco())
except Exception: pass
for c in cases:
    n = c["n"]
    ok = False
    for d in dets:
        for sc in (6, 8, 10):
            img = np.ones((n + 8, n + 8), np.uint8) * 255
            for y, r in enumerate(c["rows"]):
                for x, ch in enumerate(r):
                    if ch == "1": img[y + 4, x + 4] = 0
            img = cv2.resize(img, None, fx=sc, fy=sc, interpolation=cv2.INTER_NEAREST)
            if d.detectAndDecode(img)[0] == c["text"]: ok = True; break
        if ok: break
    if not ok: bad += 1; print("BAD", c["ecl"], len(c["text"]))
print("DONE", len(cases), bad)
PY;
$dir = sys_get_temp_dir() . '/qr_' . bin2hex(random_bytes(4));
mkdir($dir);
$cases = [];
mt_srand(11);
foreach (['L', 'M', 'Q', 'H'] as $e) {
    foreach ([3, 10, 20, 33, 47, 62, 80, 99, 118, 140, 160, 180] as $len) {
        $t = '';
        for ($i = 0; $i < $len; $i++) { $t .= chr(mt_rand(33, 126)); }
        try { $mx = QrCode::matrix($t, $e); } catch (\LengthException $x) { continue; }
        $cases[] = ['ecl' => $e, 'text' => $t, 'n' => count($mx), 'rows' => array_map(static fn($r) => implode('', array_map(static fn($b) => $b ? '1' : '0', $r)), $mx)];
    }
}
$cases[] = ['ecl' => 'M', 'text' => $uri, 'n' => count(QrCode::matrix($uri, 'M')), 'rows' => array_map(static fn($r) => implode('', array_map(static fn($b) => $b ? '1' : '0', $r)), QrCode::matrix($uri, 'M'))];
file_put_contents("$dir/cases.json", json_encode($cases));
file_put_contents("$dir/dec.py", $py);
$res = trim((string) shell_exec('python3 ' . escapeshellarg("$dir/dec.py") . ' ' . escapeshellarg("$dir/cases.json") . ' 2>&1'));
if (str_contains($res, 'SKIP') || $res === '') {
    echo "  skip decoding (python3 with OpenCV not available)\n";
} else {
    check('every symbol decodes back to its text (' . count($cases) . ' symbols, versions 1-10, levels L/M/Q/H)', (bool) preg_match('/DONE \d+ 0$/', $res));
    if ($fail) { echo $res . "\n"; }
}
echo $fail === 0 ? "\nAll QR tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
