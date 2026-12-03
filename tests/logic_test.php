<?php
declare(strict_types=1);

// Run: php tests/logic_test.php   (pure logic behind templates and campaigns; no database needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\LinkTracker;
use App\Services\MergeTags;
use App\Services\StarterTemplates;

$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $extra === '' ? '' : "  [$extra]") . PHP_EOL;
    if (!$cond) { $fail++; }
}

echo "Merge tags\n";
$d = ['first_name' => 'Ada', 'last_name' => '', 'city' => 'Lagos', 'company' => '<b>Evil</b> & Co'];
check('simple tag', MergeTags::render('Hi {{first_name}}!', $d, true) === 'Hi Ada!');
check('spaces and case tolerated', MergeTags::render('{{ First_Name }}', $d, true) === 'Ada');
check('fallback used when empty', MergeTags::render('Hi {{last_name|friend}}', $d, true) === 'Hi friend');
check('fallback used when missing', MergeTags::render('Hi {{nickname|pal}}', $d, true) === 'Hi pal');
check('missing without fallback is blank', MergeTags::render('[{{nope}}]', $d, true) === '[]');
check('html values escaped in html', MergeTags::render('{{company}}', $d, true) === '&lt;b&gt;Evil&lt;/b&gt; &amp; Co');
check('plain text not escaped', MergeTags::render('{{company}}', $d, false) === '<b>Evil</b> & Co');
check('custom field works', MergeTags::render('From {{city}}', $d, true) === 'From Lagos');
check('non-tags untouched', MergeTags::render('{ {x} } {{1bad}} {single}', $d, true) === '{ {x} } {{1bad}} {single}');
$row = ['first_name' => 'Bob', 'last_name' => 'Ray', 'email' => 'b@x.co', 'custom_fields' => '{"city":"Abuja","email":"hacker@evil","unsubscribe_url":"http://evil"}'];
$data = MergeTags::dataFor($row, 'https://app/u/abc');
check('full_name built', $data['full_name'] === 'Bob Ray');
check('custom field cannot override built-ins', $data['email'] === 'b@x.co' && $data['unsubscribe_url'] === 'https://app/u/abc' && $data['city'] === 'Abuja');
check('missing contact fields give blanks', MergeTags::dataFor(['email' => 'a@b.co'], 'u')['first_name'] === '');
check('tagsIn finds distinct tags', MergeTags::tagsIn('{{a}} {{b|x}} {{A}}') === ['a', 'b']);

echo "Unsubscribe footer\n";
[$h, $t] = MergeTags::ensureUnsubscribe('<html><body><p>Hi</p></body></html>', 'Hi');
check('footer appended inside body when missing', str_contains($h, '{{unsubscribe_url}}') && strpos($h, '{{unsubscribe_url}}') < strpos($h, '</body>'));
check('text footer appended', str_contains($t, 'Unsubscribe: {{unsubscribe_url}}'));
[$h2] = MergeTags::ensureUnsubscribe('<p>Bye <a href="{{unsubscribe_url}}">stop</a></p>', '');
check('footer not duplicated when author included the link', substr_count($h2, 'unsubscribe_url') === 1);
[, $t2] = MergeTags::ensureUnsubscribe('<p>x</p>', '');
check('empty text part stays empty (auto-generated later)', $t2 === '');

echo "Link tracking\n";
$html = '<p><a href="https://a.com/x?y=1&amp;z=2">A</a> <a href=\'https://b.com\'>B</a> <a href="mailto:me@x.co">M</a> '
    . '<a href="tel:+234">T</a> <a href="#top">top</a> <a href="{{unsubscribe_url}}">U</a> <a href="https://c.com/{{city}}">C</a> '
    . '<a class="btn" href="https://a.com/x?y=1&amp;z=2">dup</a></p>';
$urls = LinkTracker::extract($html);
check('extracts only plain http(s) links, de-duplicated', $urls === ['https://a.com/x?y=1&z=2', 'https://b.com'], json_encode($urls));
$ids = ['https://a.com/x?y=1&z=2' => 11, 'https://b.com' => 12];
$out = LinkTracker::rewrite($html, $ids, 'deadbeef', 'https://app.test');
check('links rewritten to tracking URLs', substr_count($out, 'https://app.test/t/c/deadbeef/11') === 2 && str_contains($out, "/t/c/deadbeef/12"));
check('mailto/tel/anchor/merge links untouched', str_contains($out, 'mailto:me@x.co') && str_contains($out, 'tel:+234') && str_contains($out, '#top')
    && str_contains($out, '{{unsubscribe_url}}') && str_contains($out, 'https://c.com/{{city}}'));
check('original destinations no longer in markup', !str_contains($out, 'a.com') && !str_contains($out, 'b.com'));
check('attribute quoting preserved', str_contains($out, "href='https://app.test/t/c/deadbeef/12'"));
$px = LinkTracker::addPixel('<html><body>x</body></html>', 'deadbeef', 'https://app.test');
check('pixel placed before </body>', str_contains($px, '/t/o/deadbeef.gif') && strpos($px, '<img') < strpos($px, '</body>'));
check('pixel appended when no body tag', str_ends_with(LinkTracker::addPixel('<p>x</p>', 't', 'https://a'), '>') && str_contains(LinkTracker::addPixel('<p>x</p>', 't', 'https://a'), '/t/o/t.gif'));
check('javascript: and data: URLs are not trackable', !LinkTracker::trackable('javascript:alert(1)') && !LinkTracker::trackable('data:text/html,x'));

echo "Template sanitising\n";
$dirty = '<p onclick="x()">Hi</p><script>alert(1)</script><a href="javascript:evil()">x</a><iframe src="//e"></iframe><form action="//e"><input></form><img src=x onerror=alert(1)>';
$clean = StarterTemplates::sanitize($dirty);
check('script/iframe/form removed', !preg_match('/<script|<iframe|<form/i', $clean));
check('inline event handlers removed', !preg_match('/\son[a-z]+\s*=/i', $clean), $clean);
check('javascript: links neutralised', !str_contains(strtolower($clean), 'javascript:'));
check('normal content kept', str_contains($clean, '<p>Hi</p>') || str_contains($clean, 'Hi'));
foreach (StarterTemplates::all() as $key => $t) {
    if (!str_contains($t['html'], 'unsubscribe_url') && $key !== 'blank') { check("starter '$key' has unsubscribe link", false); }
}
check('4 starter templates, all sanitise to themselves', count(StarterTemplates::all()) === 4
    && array_reduce(StarterTemplates::all(), static fn($c, $t) => $c && StarterTemplates::sanitize($t['html']) === $t['html'], true));


echo "Campaign rules\n";
use App\Services\CampaignRules as R;
check('Lagos local -> UTC (UTC+1)', R::localToUtc('2026-12-01T09:30', 'Africa/Lagos') === '2026-12-01 08:30:00');
check('New York winter local -> UTC (UTC-5)', R::localToUtc('2026-12-01T09:30', 'America/New_York') === '2026-12-01 14:30:00');
check('New York summer local -> UTC (UTC-4, DST)', R::localToUtc('2026-07-01T09:30', 'America/New_York') === '2026-07-01 13:30:00');
check('garbage date rejected', R::localToUtc('tomorrow', 'Africa/Lagos') === null && R::localToUtc('2026-13-45T99:99', 'UTC') === null);
check('empty / bad timezone rejected', R::localToUtc('', 'UTC') === null && R::localToUtc('2026-12-01T09:30', 'Mars/Base') === null);
check('UTC -> datetime-local round trip', R::utcToLocalInput('2026-12-01 08:30:00', 'Africa/Lagos') === '2026-12-01T09:30');
check('null UTC gives empty input', R::utcToLocalInput(null, 'UTC') === '');
check('daily +1 day', R::nextRun('daily', '2026-12-01 08:30:00', 'Africa/Lagos') === '2026-12-02 08:30:00');
check('weekly +7 days', R::nextRun('weekly', '2026-12-01 08:30:00', 'Africa/Lagos') === '2026-12-08 08:30:00');
check('monthly keeps day', R::nextRun('monthly', '2026-12-15 08:30:00', 'Africa/Lagos') === '2027-01-15 08:30:00');
check('monthly Jan 31 -> Feb 28 (not Mar 3)', R::nextRun('monthly', '2027-01-31 08:30:00', 'UTC') === '2027-02-28 08:30:00');
check('monthly Jan 31 -> Feb 29 in a leap year', R::nextRun('monthly', '2028-01-31 08:30:00', 'UTC') === '2028-02-29 08:30:00');
check('monthly Dec -> Jan rolls the year', R::nextRun('monthly', '2026-12-31 23:00:00', 'UTC') === '2027-01-31 23:00:00');
check('daily keeps local wall-clock across a DST change',
    R::nextRun('daily', '2026-03-07 14:00:00', 'America/New_York') === '2026-03-08 13:00:00'); // 09:00 EST -> 09:00 EDT
check('unknown rule gives null', R::nextRun('none', '2026-12-01 08:30:00', 'UTC') === null);
check('retry delays grow 5/15/60', R::retryDelayMinutes(1) === 5 && R::retryDelayMinutes(2) === 15 && R::retryDelayMinutes(3) === 60 && R::retryDelayMinutes(9) === 60);
check('RCPT 550 5.1.1 user unknown -> hard bounce', R::classify('rcpt', 550, '550 5.1.1 The email account does not exist') === 'hard_bounce');
check('RCPT 550 "No such user" -> hard bounce', R::classify('rcpt', 550, '550 No such user here') === 'hard_bounce');
check('RCPT 554 5.7.1 relay denied -> permanent, NOT a bounce', R::classify('rcpt', 554, '554 5.7.1 Relay access denied') === 'permanent');
check('RCPT 550 blocked by policy -> permanent', R::classify('rcpt', 550, '550 5.7.1 Sender blocked by policy') === 'permanent');
check('DATA 554 spam rejection -> permanent', R::classify('data', 554, '554 5.7.1 Message looks like spam') === 'permanent');
check('mailbox-full style 5.1.1 only counts at RCPT stage', R::classify('data', 550, '550 5.1.1 user unknown') === 'permanent');
check('RCPT 452 mailbox full (4xx) -> temporary', R::classify('rcpt', 452, '452 4.2.2 Mailbox full') === 'temporary');
check('421 service unavailable -> temporary', R::classify(null, 421, '421 Too many connections') === 'temporary');
check('535 login refused -> auth (pause campaign)', R::classify(null, 535, '535 5.7.8 bad credentials') === 'auth');
check('530 auth required -> auth', R::classify('mail', 530, '530 Authentication required') === 'auth');
check('code 0 (dropped connection) -> connection', R::classify('data', 0, 'Connection to the mail server was lost.') === 'connection');
check('quota = smallest of batch, hourly left, daily left', R::quota(50, 100, 70, 500, 100) === 30 && R::quota(50, 100, 0, 500, 480) === 20 && R::quota(10, 100, 0, 500, 0) === 10);
check('quota never negative', R::quota(50, 100, 150, 500, 0) === 0);

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
