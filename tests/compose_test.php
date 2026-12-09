<?php
declare(strict_types=1);

// Run: php tests/compose_test.php  (Compose rules, the Schedule/Calendar date logic, and a personal message without bulk-mail parts)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\CalendarRules as K;
use App\Services\ComposeRules as C;
use App\Services\MessageBuilder;
use App\Services\TeamRules as T;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

// ---- recipients
[$ok, $bad] = C::parseRecipients("Ada@Example.com, Bob Ray <bob@y.co>;\ncarol@z.org  ada@example.com");
check('addresses split on commas, semicolons, spaces and lines; lower-cased; no repeats', $ok === ['ada@example.com', 'bob@y.co', 'carol@z.org'] && $bad === []);
[$ok2, $bad2] = C::parseRecipients('ada@example.com, not-an-email@, hello');
check('broken addresses are reported, plain words ignored', $ok2 === ['ada@example.com'] && $bad2 === ['not-an-email@']);
check('empty input gives nothing', C::parseRecipients('  ') === [[], []]);
check('line breaks never end up inside an address (each person is a separate message)', C::parseRecipients("a@b.co\r\nBcc: x@y.co")[0] === ['a@b.co', 'x@y.co']);
check('validation: ok', C::validate(['a@b.co'], [], 'Hi', 'Hello') === null);
check('validation: needs people, subject, body; refuses bad addresses and crowds',
    C::validate([], [], 'Hi', 'x') !== null && C::validate(['a@b.co'], [], ' ', 'x') !== null && C::validate(['a@b.co'], [], 'Hi', " \n") !== null
    && C::validate(['a@b.co'], ['zz@'], 'Hi', 'x') !== null && C::validate(array_map(static fn($i) => "u$i@b.co", range(1, 21)), [], 'Hi', 'x') !== null
    && C::validate(array_map(static fn($i) => "u$i@b.co", range(1, 20)), [], 'Hi', 'x') === null);
check('title names the first person and how many more', C::title(['a@b.co'], 'Hello') === 'To a@b.co: Hello' && C::title(['a@b.co', 'c@d.co', 'e@f.co'], 'Hello') === 'To a@b.co +2: Hello'
    && mb_strlen(C::title(['a@b.co'], str_repeat('x', 400))) === 150);

// ---- text to HTML
$h = C::toHtml("Hi {{first_name}} & <team>\nSecond line\n\nSee https://example.com/a?x=1&y=2, thanks.");
check('text is escaped; merge tags survive', str_contains($h, 'Hi {{first_name}} &amp; &lt;team&gt;') && !str_contains($h, '<team>'));
check('paragraphs and line breaks', substr_count($h, '<p ') === 2 && str_contains($h, "<br>\nSecond line") || str_contains($h, '<br>Second line'));
check('web address becomes a link and the trailing comma stays outside', str_contains($h, '<a href="https://example.com/a?x=1&amp;y=2">https://example.com/a?x=1&amp;y=2</a>, thanks.'));
check('a script tag cannot get through', !str_contains(C::toHtml('<script>alert(1)</script>'), '<script>'));

// ---- a personal message has no unsubscribe footer and no bulk headers
$acct = ['from_email' => 'me@example.com', 'from_name' => 'Ada Co', 'reply_to' => ''];
$row = ['email' => 'bob@x.co', 'first_name' => 'Bob', 'last_name' => '', 'company' => '', 'phone' => null, 'custom_fields' => null];
$base = ['subject' => 'Hello {{first_name}}', 'html_body' => C::toHtml('Hi {{first_name}}, lunch?'), 'text_body' => 'Hi {{first_name}}, lunch?', 'track_opens' => 0, 'track_clicks' => 0];
[, $personal] = MessageBuilder::build($base + ['kind' => 'direct'], $acct, $row, str_repeat('cd', 16), [], 'https://app.test');
[, $bulk] = MessageBuilder::build($base + ['kind' => 'bulk'], $acct, $row, str_repeat('cd', 16), [], 'https://app.test');
$pd = quoted_printable_decode($personal);
check('direct: merge tags still filled', str_contains($pd, 'Hi Bob, lunch?') && str_contains($personal, 'Subject: Hello Bob'));
check('direct: no List-Unsubscribe, no Precedence, no unsubscribe footer', !str_contains($personal, 'List-Unsubscribe') && !str_contains($personal, 'Precedence') && !str_contains($pd, 'Unsubscribe'));
check('bulk: unchanged (footer and headers present)', str_contains($bulk, 'List-Unsubscribe:') && str_contains($bulk, 'Precedence: bulk') && str_contains(quoted_printable_decode($bulk), 'Unsubscribe'));

// ---- calendar
check('month: valid, junk and far-away values', K::parseMonth('2027-02', '2026-12-08') === [2027, 2] && K::parseMonth('nope', '2026-12-08') === [2026, 12]
    && K::parseMonth('2026-13', '2026-12-08') === [2026, 12] && K::parseMonth('2099-01', '2026-12-08') === [2026, 12] && K::parseMonth(null, '2026-12-08') === [2026, 12]);
check('previous and next month wrap the year', K::neighbours(2026, 1) === ['2025-12', '2026-02'] && K::neighbours(2026, 12) === ['2026-11', '2027-01']);
$g = K::grid(2026, 12); // 1 Dec 2026 is a Tuesday
check('grid starts on the Monday before the 1st and ends on a Sunday', $g[0][0]['date'] === '2026-11-30' && !$g[0][0]['inMonth'] && $g[0][1]['date'] === '2026-12-01' && $g[0][1]['inMonth']
    && end($g)[6]['date'] === '2027-01-03' && count($g) === 5);
check('a month that fits in four weeks gives four rows', count(K::grid(2027, 2)) === 4 && K::grid(2027, 2)[0][0]['date'] === '2027-02-01');
check('every row has seven days', count(array_filter(K::grid(2026, 8), static fn($w) => count($w) !== 7)) === 0);
[$f, $t] = K::utcRange(2026, 12, 'Africa/Lagos');
check('UTC range covers the grid in the local zone (Lagos is UTC+1)', $f === '2026-11-29 23:00:00' && $t === '2027-01-03 23:00:00');
check('local day follows the time zone', K::localDay('2026-12-08 23:30:00', 'Africa/Lagos') === '2026-12-09' && K::localDay('2026-12-08 23:30:00', 'UTC') === '2026-12-08');
check('labels: today, tomorrow, later this year, another year', K::dayLabel('2026-12-08', '2026-12-08') === 'Today' && K::dayLabel('2026-12-09', '2026-12-08') === 'Tomorrow'
    && K::dayLabel('2026-12-24', '2026-12-08') === 'Thu 24 Dec' && K::dayLabel('2027-01-04', '2026-12-08') === 'Mon 4 Jan 2027');
check('day picked on the calendar becomes 09:00 local, as UTC', K::dayToUtc('2026-12-10', 'Africa/Lagos') === '2026-12-10 08:00:00' && K::dayToUtc('junk', 'UTC') === null && K::dayToUtc('2026-02-31', 'UTC') === null);

$weekly = ['id' => 5, 'name' => 'Weekly tips', 'kind' => 'bulk', 'status' => 'scheduled', 'scheduled_at' => '2026-12-07 08:00:00', 'started_at' => null, 'timezone' => 'Africa/Lagos', 'repeat_rule' => 'weekly', 'repeat_until' => null];
$proj = K::projectRepeats($weekly, '2027-01-04 00:00:00');
check('repeats are shown ahead, up to the end of the view', $proj === ['2026-12-14 08:00:00', '2026-12-21 08:00:00', '2026-12-28 08:00:00']);
check('repeat_until stops the projection', K::projectRepeats(['repeat_until' => '2026-12-15 00:00:00'] + $weekly, '2027-01-04 00:00:00') === ['2026-12-14 08:00:00']);
check('no repeat, or already finished: nothing projected', K::projectRepeats(['repeat_rule' => 'none'] + $weekly, '2027-01-04 00:00:00') === [] && K::projectRepeats(['status' => 'completed'] + $weekly, '2027-01-04 00:00:00') === []);
$done = ['id' => 6, 'name' => 'Sent one', 'kind' => 'direct', 'status' => 'completed', 'scheduled_at' => '2026-12-01 09:00:00', 'started_at' => '2026-12-01 09:01:00', 'timezone' => 'UTC', 'repeat_rule' => 'none', 'repeat_until' => null];
$placed = K::place([$weekly, $done], 'Africa/Lagos', '2027-01-04 00:00:00');
check('items land on their local day, in time order, projected ones marked', array_keys($placed) === ['2026-12-01', '2026-12-07', '2026-12-14', '2026-12-21', '2026-12-28']
    && $placed['2026-12-01'][0]['time'] === '10:01' && $placed['2026-12-01'][0]['kind'] === 'direct' && $placed['2026-12-07'][0]['projected'] === false && $placed['2026-12-14'][0]['projected'] === true);
check('a sent campaign is placed by when it started', K::whenOf($done) === '2026-12-01 09:01:00' && K::whenOf(['started_at' => null, 'scheduled_at' => '2026-12-05 10:00:00']) === '2026-12-05 10:00:00' && K::whenOf(['started_at' => null, 'scheduled_at' => null]) === null);

// ---- team permissions
check('editor can compose; viewer can look at Schedule and Calendar but not compose', T::allows('editor', 'POST', 'compose') && T::allows('viewer', 'GET', 'schedule') && T::allows('viewer', 'GET', 'calendar')
    && T::allows('viewer', 'GET', 'compose') && !T::allows('viewer', 'POST', 'compose'));

echo $fail === 0 ? "\nAll compose and calendar tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
