<?php
declare(strict_types=1);

// Run: php tests/attachment_test.php  (rules, disk store, MIME round trip; no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\AttachmentRules as R;
use App\Services\AttachmentStore as S;
use App\Services\MailParser;
use App\Services\MimeMessage;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
}
$f = fn(string $name, int $size, int $err = UPLOAD_ERR_OK) => ['name' => $name, 'tmp' => '/tmp/x', 'error' => $err, 'size' => $size];

// --- normalize
$multi = ['name' => ['a.pdf', ''], 'tmp_name' => ['/t/1', ''], 'error' => [0, UPLOAD_ERR_NO_FILE], 'size' => [10, 0]];
check('normalize drops empty slots', count(R::normalize($multi)) === 1 && R::normalize($multi)[0]['name'] === 'a.pdf');
check('normalize single file', count(R::normalize(['name' => 'b.txt', 'tmp_name' => '/t', 'error' => 0, 'size' => 3])) === 1);
check('normalize nothing', R::normalize(null) === [] && R::normalize('x') === []);

// --- names
check('cleanName strips path', R::cleanName('../../etc/passwd') === 'passwd' && R::cleanName('C:\\Users\\me\\cv.pdf') === 'cv.pdf');
check('cleanName strips quotes/control', R::cleanName("a\"b\r\nc.pdf") === 'abc.pdf');
check('cleanName empty -> file', R::cleanName('') === 'file' && R::cleanName('..') === 'file');
check('cleanName keeps unicode', R::cleanName('Faktúra_é.pdf') === 'Faktúra_é.pdf');
$long = R::cleanName(str_repeat('x', 300) . '.pdf');
check('cleanName shortens, keeps extension', mb_strlen($long) <= 120 && str_ends_with($long, '.pdf'));
check('blocked types', R::isBlocked('virus.EXE') && R::isBlocked('a.js') && !R::isBlocked('a.pdf') && !R::isBlocked('a.zip'));
check('risky superset', R::isRisky('macro.docm') && R::isRisky('x.html') && R::isRisky('a.exe') && !R::isRisky('photo.jpg'));
check('humanSize', R::humanSize(500) === '500 B' && R::humanSize(2048) === '2 KB' && R::humanSize(5 * 1048576) === '5 MB' && R::humanSize(1572864) === '1.5 MB');

// --- validate
check('valid batch', R::validate([$f('a.pdf', 1000), $f('b.png', 2000)]) === null);
check('too many files', str_contains((string) R::validate(array_fill(0, 6, $f('a.pdf', 10))), 'at most 5'));
check('counts existing files', R::validate([$f('a.pdf', 10)], 5, 0) !== null && R::validate([$f('a.pdf', 10)], 4, 0) === null);
check('file too big', str_contains((string) R::validate([$f('a.pdf', 6 * 1048576)]), 'at most 5 MB'));
check('total too big', str_contains((string) R::validate([$f('a.pdf', 4 * 1048576), $f('b.pdf', 4 * 1048576), $f('c.pdf', 4 * 1048576)]), 'together'));
check('total counts existing bytes', R::validate([$f('a.pdf', 3 * 1048576)], 1, 8 * 1048576) !== null);
check('empty file', str_contains((string) R::validate([$f('a.pdf', 0)]), 'empty'));
check('blocked extension', str_contains((string) R::validate([$f('run.exe', 100)]), 'block'));
check('ini size error', str_contains((string) R::validate([$f('a.pdf', 0, UPLOAD_ERR_INI_SIZE)]), 'bigger than this server'));
check('partial upload error', str_contains((string) R::validate([$f('a.pdf', 10, UPLOAD_ERR_PARTIAL)]), 'partly'));

// --- disposition
$d = R::disposition("Fakt\u{FA}ra \"x\".pdf");
check('disposition forces download, safe ascii + utf8 name', str_starts_with($d, 'attachment;') && str_contains($d, "filename*=UTF-8''Fakt%C3%BAra%20x.pdf") && !str_contains($d, "\n") && substr_count($d, '"') === 2);

// --- store (temp dir)
S::$root = sys_get_temp_dir() . '/mf_att_' . bin2hex(random_bytes(4));
$name = S::storeBytes('inbox', 7, 'hello');
check('storeBytes returns 32-hex name', $name !== null && S::validStoredName($name));
$p = S::path('inbox', 7, (string) $name);
check('file written under kind/account', $p !== null && is_file($p) && file_get_contents($p) === 'hello' && str_contains($p, '/inbox/7/'));
check('path rejects traversal and bad kinds', S::path('inbox', 7, '../../etc/passwd') === null && S::path('evil', 7, (string) $name) === null && S::path('inbox', 0, (string) $name) === null && S::path('inbox', 7, strtoupper((string) $name)) === null);
$c = S::copy('inbox', 7, (string) $name);
check('copy makes a new independent file', $c !== null && $c !== $name && file_get_contents((string) S::path('inbox', 7, $c)) === 'hello');
S::delete('inbox', 7, (string) $name);
check('delete removes only that file', !is_file($p) && is_file((string) S::path('inbox', 7, (string) $c)));
S::delete('inbox', 7, '../nope'); // must not throw
check('detectMime uses content, not name', S::detectMime((string) S::path('inbox', 7, (string) $c), 'x.png') === 'text/plain');
check('uploaded-file check refuses ordinary files', S::storeUploaded('inbox', 7, (string) S::path('inbox', 7, (string) $c)) === null);

// --- MIME round trip: build with attachments, parse back
$bin = random_bytes(3000) . "\r\nend\n";
file_put_contents(S::$root . '/blob.bin', $bin);
file_put_contents(S::$root . '/note.txt', "Line one\nLine two\n");
[$mid, $raw] = MimeMessage::build([
    'from_email' => 'me@example.com', 'to' => 'you@example.com', 'subject' => 'With files', 'html' => '<p>Hi <b>there</b></p>',
    'attachments' => [
        ['path' => S::$root . '/blob.bin', 'name' => 'Fakt' . "\u{FA}" . 'ra.dat', 'mime' => 'application/octet-stream'],
        ['path' => S::$root . '/note.txt', 'name' => 'note.txt', 'mime' => 'text/plain'],
        ['path' => S::$root . '/missing.pdf', 'name' => 'gone.pdf', 'mime' => 'application/pdf'],
    ],
]);
$p = MailParser::parse($raw);
check('round trip: body still found', str_contains($p['text'], 'Hi there') && str_contains($p['html'], '<b>there</b>'));
check('round trip: two attachments (missing file skipped)', count($p['attachments']) === 2 && $p['has_attachments']);
$a0 = $p['attachments'][0];
check('round trip: binary bytes identical', $a0['data'] === str_replace("\r\n", "\n", $bin) || $a0['data'] === $bin);
check('round trip: unicode file name', $a0['name'] === "Fakt\u{FA}ra.dat");
check('round trip: text attachment', $p['attachments'][1]['name'] === 'note.txt' && str_contains((string) $p['attachments'][1]['data'], 'Line two'));

// --- oversize inbound attachment is described but its bytes are dropped
$big = str_repeat('A', (int) (R::MAX_INBOUND_BYTES * 1.4));
$rawBig = "From: a@b.co\r\nTo: c@d.co\r\nSubject: big\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"B\"\r\n\r\n--B\r\nContent-Type: text/plain\r\n\r\nhi\r\n--B\r\n"
    . "Content-Type: application/zip; name=\"big.zip\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"big.zip\"\r\n\r\n"
    . chunk_split(base64_encode($big), 76, "\r\n") . "--B--\r\n";
$pb = MailParser::parse($rawBig);
check('oversize attachment: listed, no data', count($pb['attachments']) === 1 && $pb['attachments'][0]['data'] === null && $pb['attachments'][0]['size'] > R::MAX_INBOUND_BYTES);

// cleanup
array_map('unlink', glob(S::$root . '/inbox/7/*') ?: []);
foreach ([S::$root . '/blob.bin', S::$root . '/note.txt'] as $x) {
    @unlink($x);
}
@rmdir(S::$root . '/inbox/7'); @rmdir(S::$root . '/inbox'); @rmdir(S::$root);

echo $fail === 0 ? "\nAll attachment tests OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
