<?php
declare(strict_types=1);

// Run: php tests/mail_test.php   (starts its own fake SMTP server on 127.0.0.1:2525; no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\Crypto;
use App\Services\Csv;
use App\Services\MimeMessage;
use App\Services\NetGuard;
use App\Services\SmtpClient;
use App\Services\SmtpException;

$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $extra === '' ? '' : "  [$extra]") . PHP_EOL;
    if (!$cond) { $fail++; }
}

Config::set('app_key', 'base64:' . base64_encode(random_bytes(32)));
Config::set('allow_private_hosts', false);

echo "Crypto\n";
$enc = Crypto::encrypt('p@ss w0rd ✓');
check('round trip', Crypto::decrypt($enc) === 'p@ss w0rd ✓');
check('random nonce (two encryptions differ)', Crypto::encrypt('x') !== Crypto::encrypt('x'));
check('tampered value rejected', Crypto::decrypt(substr($enc, 0, -3) . 'AAA') === null);
check('garbage rejected', Crypto::decrypt('nope') === null);
Config::set('app_key', 'base64:' . base64_encode(random_bytes(32)));
check('wrong key rejected', Crypto::decrypt($enc) === null);

echo "NetGuard\n";
check('loopback blocked', NetGuard::hostError('127.0.0.1') !== null);
check('private 10.x blocked', NetGuard::hostError('10.0.0.5') !== null);
check('private 192.168.x blocked', NetGuard::hostError('192.168.1.1') !== null);
check('cloud metadata blocked', NetGuard::hostError('169.254.169.254') !== null);
check('public IP allowed', NetGuard::hostError('8.8.8.8') === null);
check('junk host rejected', NetGuard::hostError('bad host!') !== null);
check('empty host rejected', NetGuard::hostError('') !== null);

echo "MIME\n";
[$id, $raw] = MimeMessage::build([
    'from_email' => 'me@example.com', 'from_name' => 'Ada "The" Lovelace', 'to' => 'you@example.com',
    'subject' => "Hello\r\nBcc: evil@x.com", 'html' => '<p>Héllo <a href="https://x.co">link</a></p>',
    'message_id_domain' => 'example.com', 'headers' => ['List-Unsubscribe' => '<https://x.co/u>', 'Bad Name' => 'x'],
]);
check('Message-ID returned and in headers', str_contains($raw, "Message-ID: <$id>") && str_ends_with($id, '@example.com'));
check('CRLF in subject cannot inject a header', !preg_match('/^Bcc:/mi', $raw));
check('multipart/alternative', str_contains($raw, 'multipart/alternative'));
check('text part auto-generated with link', str_contains(quoted_printable_decode($raw), 'link (https://x.co)'));
check('custom header added', str_contains($raw, 'List-Unsubscribe: <https://x.co/u>'));
check('invalid header name skipped', !str_contains($raw, 'Bad Name'));
[, $raw2] = MimeMessage::build(['from_email' => 'a@b.co', 'to' => 'c@d.co', 'subject' => 'Привет', 'text' => 'hi']);
check('non-ascii subject encoded', str_contains($raw2, 'Subject: =?UTF-8?B?'));
check('email validator', MimeMessage::isValidEmail('a@b.co') && !MimeMessage::isValidEmail("a@b.co\nBcc:x@y.z") && !MimeMessage::isValidEmail('nope'));

echo "CSV\n";
$tmp = tempnam(sys_get_temp_dir(), 'csv');
file_put_contents($tmp, "\xEF\xBB\xBFE-mail Address;First Name;Last Name\r\nada@x.co;Ada;Lovelace\r\n\r\nbob@x.co;Bob;\r\n");
[$hdr, $rows] = Csv::read($tmp);
check('BOM stripped + semicolon detected', $hdr === ['e_mail_address', 'first_name', 'last_name'], implode(',', $hdr));
check('rows parsed, blank line skipped', count($rows) === 2 && $rows[0]['first_name'] === 'Ada' && $rows[1]['last_name'] === '');
file_put_contents($tmp, "email,name\nz@x.co,\"Caf\xE9\"\n");
check('latin-1 converted to UTF-8', Csv::read($tmp)[1][0]['name'] === 'Café');
unlink($tmp);
check('csv formula escaped', Csv::safeCell('=cmd()') === "'=cmd()" && Csv::safeCell('ok') === 'ok');
check('csv: +cmd and @SUM escaped', Csv::safeCell('+cmd|calc') === "'+cmd|calc" && Csv::safeCell('@SUM(A1)') === "'@SUM(A1)");
check('csv: phone numbers left alone', Csv::safeCell('+234 801 234 5678') === '+234 801 234 5678' && Csv::safeCell('-5') === '-5');

echo "SMTP against fake server\n";
$out = sys_get_temp_dir() . '/fake_smtp_' . getmypid() . '.jsonl';
$port = 2525;
$proc = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string) $port, $out, 'me@example.com', 's3cret'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
usleep(400000);

$new = fn(string $pw = 's3cret') => new SmtpClient('127.0.0.1', $port, 'none', 'me@example.com', $pw, 5);
try {
    $c = $new();
    $c->connect();
    $reply = $c->send('me@example.com', 'you@example.com', $raw);
    check('send accepted with server reply', str_contains($reply, 'FAKE123'), $reply);
    $c->close();
    $got = json_decode((string) file($out)[0], true);
    check('envelope recorded', str_contains($got['from'], 'me@example.com') && str_contains($got['to'], 'you@example.com'));
    check('body arrived intact', str_contains($got['data'], "Message-ID: <$id>"));

    $c = $new();
    $c->connect();
    $c->send('me@example.com', 'a@b.co', "Subject: dots\r\n\r\n.leading dot line\r\n..two dots\r\n");
    $c->close();
    $lines = array_map('json_decode', file($out));
    $d = json_decode((string) file($out)[1], true)['data'];
    check('dot-stuffing applied on the wire', str_contains($d, "\r\n..leading dot line") && str_contains($d, "\r\n...two dots"));

    $c = $new();
    $c->connect();
    try {
        $c->send('me@example.com', 'reject@example.com', $raw);
        check('550 raises exception', false);
    } catch (SmtpException $e) {
        check('550 raises permanent SmtpException', $e->isPermanent() && $e->getCode() === 550, $e->getMessage());
    }
    $c->reset();
    $c->send('me@example.com', 'ok@example.com', $raw);
    check('connection reusable after a rejected recipient (RSET)', count(file($out)) === 3);
    $c->close();

    try {
        $new('wrong')->connect();
        check('bad password raises exception', false);
    } catch (SmtpException $e) {
        check('bad password -> "Login failed" with 535', str_contains($e->getMessage(), 'Login failed') && $e->getCode() === 535, $e->getMessage());
    }

    try {
        (new SmtpClient('127.0.0.1', 1, 'none', '', '', 2))->connect();
        check('closed port raises exception', false);
    } catch (SmtpException $e) {
        check('closed port -> friendly connect error', str_contains($e->getMessage(), 'Could not connect'), $e->getMessage());
    }
} finally {
    proc_terminate($proc);
    @unlink($out);
}


echo "Campaign message end-to-end (builder -> SMTP -> fake server)\n";
$out2 = sys_get_temp_dir() . '/fake_smtp2_' . getmypid() . '.jsonl';
$proc2 = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', '2527', $out2, 'me@example.com', 's3cret'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $p2pipes);
usleep(400000);
try {
    $camp = ['subject' => 'Hi {{first_name|friend}}, news', 'track_opens' => 1, 'track_clicks' => 1, 'text_body' => '',
        'html_body' => '<html><body><p>Hello {{first_name}} from {{company}}!</p><a href="https://shop.example/offer?a=1&amp;b=2">Offer</a> <a href="mailto:x@y.z">mail</a></body></html>'];
    $acct = ['from_email' => 'me@example.com', 'from_name' => 'Ada Co', 'reply_to' => ''];
    $row = ['email' => 'bob@x.co', 'first_name' => 'Bob', 'last_name' => 'Ray', 'company' => '<i>Acme</i>', 'phone' => null, 'custom_fields' => null];
    $tid = str_repeat('ab', 16);
    [$mid, $rawMsg] = \App\Services\MessageBuilder::build($camp, $acct, $row, $tid, ['https://shop.example/offer?a=1&b=2' => 77], 'https://app.test/');

    $c = new SmtpClient('127.0.0.1', 2527, 'none', 'me@example.com', 's3cret', 5);
    $c->connect();
    $c->send('me@example.com', 'bob@x.co', $rawMsg);
    $c->close();
    $got = json_decode((string) file($out2)[0], true)['data'];
    $dec = quoted_printable_decode($got);

    check('To header carries the recipient name', (bool) preg_match('/^To: "Bob Ray" <bob@x.co>/m', $got));
    check('subject merged', str_contains($got, 'Subject: Hi Bob, news'));
    check('List-Unsubscribe header points at /u/{tracking_id}', str_contains($got, "List-Unsubscribe: <https://app.test/u/$tid>"));
    check('one-click unsubscribe header present', str_contains($got, 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'));
    check('Message-ID header matches the id we stored', str_contains($got, "Message-ID: <$mid>"));
    check('name merged and HTML-escaped', str_contains($dec, 'Hello Bob from &lt;i&gt;Acme&lt;/i&gt;!'));
    $htmlOnly = explode('Content-Type: text/html', $dec, 2)[1] ?? '';
    check('offer link rewritten to tracked link 77 (HTML part)', str_contains($htmlOnly, "https://app.test/t/c/$tid/77") && !str_contains($htmlOnly, 'shop.example'));
    check('mailto link untouched', str_contains($dec, 'mailto:x@y.z'));
    check('open-tracking pixel added', str_contains($dec, "https://app.test/t/o/$tid.gif"));
    check('unsubscribe footer auto-added with real link', str_contains($dec, "https://app.test/u/$tid") && str_contains($dec, 'Unsubscribe'));
    // The plain-text part must show the real destination, not the tracking redirect
    $textPart = explode('Content-Type: text/html', $dec)[0];
    check('plain-text part shows the real offer URL', str_contains($textPart, 'https://shop.example/offer?a=1&b=2') && !str_contains($textPart, '/t/c/'));

    [, $testRaw] = \App\Services\MessageBuilder::build($camp, $acct, $row, null, [], 'https://app.test');
    $testDec = quoted_printable_decode($testRaw);
    check('test message: no tracking pixel and no rewritten links', !str_contains($testDec, '/t/o/') && !str_contains($testDec, '/t/c/') && str_contains($testDec, 'shop.example'));

    [, $noTrack] = \App\Services\MessageBuilder::build(['track_opens' => 0, 'track_clicks' => 0] + $camp, $acct, $row, $tid, ['https://shop.example/offer?a=1&b=2' => 77], 'https://app.test');
    $ntDec = quoted_printable_decode($noTrack);
    check('tracking switched off: no pixel, original links kept', !str_contains($ntDec, '/t/o/') && !str_contains($ntDec, '/t/c/') && str_contains($ntDec, 'shop.example'));
    check('unsubscribe link still present with tracking off', str_contains($ntDec, "https://app.test/u/$tid"));

    [, $nasty] = \App\Services\MessageBuilder::build(['subject' => "Sale\r\nBcc: evil@x.co"] + $camp, $acct, ['first_name' => "x\r\nBcc: evil@x.co"] + $row, $tid, [], 'https://app.test');
    [$nastyHeaders] = explode("\r\n\r\n", $nasty, 2); // only the header block counts; a "Bcc:" line in body text is harmless
    $hdrNames = array_map(static fn($l) => strtolower(strtok($l, ':')), array_filter(explode("\r\n", $nastyHeaders), static fn($l) => $l !== '' && $l[0] !== ' '));
    check('header injection via subject/name impossible', !in_array('bcc', $hdrNames, true) && str_contains($nastyHeaders, 'Subject: Sale Bcc: evil@x.co'));
} finally {
    proc_terminate($proc2);
    @unlink($out2);
}

echo "IMAP against fake server\n";
$iport = 2526;
$iproc = proc_open([PHP_BINARY, __DIR__ . '/fake_imap.php', (string) $iport, 'me@example.com', 'p"w\\d'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $ipipes);
usleep(400000);
try {
    $im = new \App\Services\ImapClient('127.0.0.1', $iport, 'none', 5);
    $im->connect();
    $im->login('me@example.com', 'p"w\\d');
    check('login with quotes/backslash in password + select returns count', $im->select('INBOX') === 42);
    $im->close();

    $im = new \App\Services\ImapClient('127.0.0.1', $iport, 'none', 5);
    $im->connect();
    try {
        $im->login('me@example.com', 'wrong');
        check('bad IMAP password raises exception', false);
    } catch (\RuntimeException $e) {
        check('bad IMAP password -> "Login failed"', str_contains($e->getMessage(), 'Login failed') && str_contains($e->getMessage(), 'Invalid credentials'), $e->getMessage());
    }
    try {
        $im->login("a\r\nb", 'x');
        check('CRLF in IMAP credentials rejected', false);
    } catch (\RuntimeException $e) {
        check('CRLF in IMAP credentials rejected', str_contains($e->getMessage(), 'Invalid characters') || str_contains($e->getMessage(), 'Login failed'));
    }
} finally {
    proc_terminate($iproc);
}

echo "IMAP fetching new messages\n";
$msgs = [
    '5'  => "From: a@b.co\r\nSubject: first\r\n\r\nHello one\r\n",
    '9'  => "From: c@d.co\r\nSubject: second\r\n\r\n" . str_repeat("line with {braces} and ) parens\r\n", 400),
    '12' => "From: e@f.co\r\nSubject: third\r\n\r\nLast",
];
$store = sys_get_temp_dir() . '/mf_imap_' . getmypid() . '.json';
file_put_contents($store, json_encode($msgs));
$fport = 2528;
$fproc = proc_open([PHP_BINARY, __DIR__ . '/fake_imap.php', (string) $fport, 'u@x.co', 'pw', $store], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $fpipes);
usleep(400000);
try {
    $im = new \App\Services\ImapClient('127.0.0.1', $fport, 'none', 5);
    $im->connect();
    $im->login('u@x.co', 'pw');
    check('select reports count and UIDVALIDITY', $im->select('INBOX') === 3 && $im->uidValidity() === 777);
    check('first sync sees every UID', $im->uidsAfter(0) === [5, 9, 12]);
    check('later sync only sees newer UIDs', $im->uidsAfter(9) === [12]);
    check('"n:*" quirk (newest returned even if older) is filtered out', $im->uidsAfter(12) === []);
    check('fetch returns the exact raw message', $im->fetch(5) === $msgs['5']);
    check('fetch handles a larger message with braces and parens', $im->fetch(9) === $msgs['9']);
    check('fetch of unknown UID gives null', $im->fetch(77) === null);
    $im->close();
} finally {
    proc_terminate($fproc);
    @unlink($store);
}

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
