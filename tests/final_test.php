<?php
declare(strict_types=1);

// Run: php tests/final_test.php  (setup check + SPF/DKIM/DMARC analysis; pure logic)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\DnsCheck as D;
use App\Services\Health as H;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
}

// ---- Health
check('iniBytes', H::iniBytes('8M') === 8388608 && H::iniBytes('512K') === 524288 && H::iniBytes('1G') === 1073741824 && H::iniBytes('-1') === PHP_INT_MAX && H::iniBytes('2048') === 2048);
$now = strtotime('2026-11-30 12:00:00 UTC');
check('cron never ran', H::cron(null, 5, $now)[0] === 'fail');
check('cron recent', H::cron('2026-11-30 11:59:10', 5, $now)[0] === 'ok');
check('cron stale', H::cron('2026-11-30 11:30:00', 5, $now)[0] === 'fail' && str_contains(H::cron('2026-11-30 11:30:00', 5, $now)[1], '30 min'));
check('cron hours wording', str_contains(H::cron('2026-11-30 06:00:00', 5, $now)[1], '6 h'));

$good = [
    'php_version' => '8.3.1', 'php_id' => 80301, 'extensions' => ['mysqli' => true, 'mbstring' => true, 'openssl' => true, 'fileinfo' => true, 'json' => true],
    'writable' => ['storage/logs' => true, 'storage/uploads' => true], 'https' => true, 'base_url' => 'https://mail.example.com', 'host' => 'mail.example.com',
    'debug' => false, 'upload_max' => 8388608, 'post_max' => 20971520, 'memory' => 268435456, 'installer_locked' => true,
    'cron' => ['send_queue' => ['ok', ''], 'fetch_mail' => ['ok', ''], 'autoresponders' => ['ok', '']],
];
$rows = H::evaluate($good);
check('healthy server: all ok', H::summary($rows)['fail'] === 0 && H::summary($rows)['warn'] === 0 && count($rows) >= 14);
$bad = ['php_id' => 80100, 'php_version' => '8.1.0', 'https' => false, 'debug' => true, 'base_url' => '', 'installer_locked' => false, 'upload_max' => 2097152,
    'extensions' => ['fileinfo' => false] + $good['extensions'], 'writable' => ['storage/uploads' => false] + $good['writable'],
    'cron' => ['send_queue' => H::cron(null, 5, $now)] + $good['cron']] + $good;
$s = H::summary(H::evaluate($bad));
check('broken server: reports failures and warnings', $s['fail'] >= 6 && $s['warn'] >= 2);
$mism = H::evaluate(['base_url' => 'http://other.com', 'host' => 'mail.example.com'] + $good);
check('base_url mismatch warns', (array_values(array_filter($mism, fn($r) => $r['label'] === 'Site address'))[0]['status'] ?? '') === 'warn');
$www = H::evaluate(['base_url' => 'https://www.example.com', 'host' => 'example.com'] + $good);
check('www vs bare domain is fine', (array_values(array_filter($www, fn($r) => $r['label'] === 'Site address'))[0]['status'] ?? '') === 'ok');

// ---- domain helpers
check('domainOf', D::domainOf('Ada@Example.COM') === 'example.com' && D::domainOf('nope') === '');
check('validDomain', D::validDomain('mail.example.co.uk') && !D::validDomain('localhost') && !D::validDomain('a b.com') && !D::validDomain('x.com/../') && !D::validDomain('-a.com'));
check('validSelector', D::validSelector('google') && D::validSelector('s1._x') && !D::validSelector('a b') && !D::validSelector("a\nb") && !D::validSelector('../x'));

// ---- SPF
check('spf missing', D::spf(['google-site-verification=abc'])['status'] === 'fail');
check('spf good', D::spf(['v=spf1 include:_spf.google.com ~all'])['status'] === 'ok');
check('spf -all good', D::spf(['v=spf1 a mx include:sendgrid.net -all'])['status'] === 'ok');
check('spf +all is dangerous', D::spf(['v=spf1 +all'])['status'] === 'fail');
check('spf ?all weak', D::spf(['v=spf1 include:x.com ?all'])['status'] === 'warn');
check('spf without all', D::spf(['v=spf1 include:x.com'])['status'] === 'warn');
check('two spf records', D::spf(['v=spf1 -all', 'v=spf1 include:a.com -all'])['status'] === 'fail');
$many = 'v=spf1 ' . implode(' ', array_map(fn($i) => "include:s{$i}.example.com", range(1, 11))) . ' ~all';
check('spf over 10 lookups', D::spf([$many])['status'] === 'fail');
$nine = 'v=spf1 ' . implode(' ', array_map(fn($i) => "include:s{$i}.example.com", range(1, 9))) . ' ~all';
check('spf near 10 lookups warns', D::spf([$nine])['status'] === 'warn');
check('spf case-insensitive', D::spf(['V=SPF1 INCLUDE:X.COM ~ALL'])['status'] === 'ok');

// ---- DMARC
check('dmarc missing is a warning', D::dmarc([])['status'] === 'warn');
check('dmarc none ok', D::dmarc(['v=DMARC1; p=none; rua=mailto:a@b.co'])['status'] === 'ok' && D::dmarc(['v=DMARC1; p=none'])['policy'] === 'none');
check('dmarc reject ok', D::dmarc(['v=DMARC1;p=reject'])['policy'] === 'reject');
check('dmarc without policy fails', D::dmarc(['v=DMARC1; rua=mailto:a@b.co'])['status'] === 'fail');
check('dmarc invalid policy fails', D::dmarc(['v=DMARC1; p=banana'])['status'] === 'fail');
check('dmarc duplicates fail', D::dmarc(['v=DMARC1; p=none', 'v=DMARC1; p=reject'])['status'] === 'fail');

// ---- DKIM
check('dkim missing', D::dkim([])['status'] === 'fail');
check('dkim good', D::dkim(['v=DKIM1; k=rsa; p=MIGfMA0GCSqGSIb3DQEBAQUAA4GN'])['status'] === 'ok');
check('dkim revoked', D::dkim(['v=DKIM1; k=rsa; p='])['status'] === 'fail');
check('dkim long key shortened', mb_strlen((string) D::dkim(['v=DKIM1; p=' . str_repeat('A', 500)])['record']) <= 165);

// ---- checkAll with a fake resolver
$fake = fn(string $name): array => match ($name) {
    'example.com' => ['ok' => true, 'txt' => ['v=spf1 include:_spf.google.com ~all']],
    '_dmarc.example.com' => ['ok' => true, 'txt' => ['v=DMARC1; p=quarantine']],
    'google._domainkey.example.com' => ['ok' => true, 'txt' => ['v=DKIM1; p=ABC']],
    default => ['ok' => true, 'txt' => []],
};
$r = D::checkAll('example.com', 'google', $fake);
check('checkAll: all pass', $r['spf']['status'] === 'ok' && $r['dmarc']['policy'] === 'quarantine' && $r['dkim']['status'] === 'ok' && !$r['lookupFailed']);
check('checkAll: no selector skips DKIM', D::checkAll('example.com', '', $fake)['dkim'] === null);
check('checkAll: wrong selector fails DKIM', D::checkAll('example.com', 'nope', $fake)['dkim']['status'] === 'fail');
$down = fn(string $n): array => ['ok' => false, 'txt' => []];
check('checkAll: resolver down is flagged', D::checkAll('example.com', '', $down)['lookupFailed'] === true);
check('lookup refuses junk names', D::lookup("evil\nname")['ok'] === false && D::lookup('')['ok'] === false);

echo $fail === 0 ? "\nAll final-pass tests OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
