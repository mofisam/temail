<?php
declare(strict_types=1);
define("ROOT_PATH", dirname(__DIR__));
require ROOT_PATH . "/app/bootstrap.php";
$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) { $fail++; }
}
use App\Services\SegmentRules as R;

$groups = [3, 4];
[$c, $e] = R::clean([['type' => 'opened', 'value' => '30'], ['type' => '', 'value' => ''], ['type' => 'in_group', 'value' => '3']], $groups);
check('valid rows are kept, blank spare rows skipped', $e === null && count($c) === 2 && $c[0] === ['type' => 'opened', 'value' => 30] && $c[1] === ['type' => 'in_group', 'value' => 3]);
check('no rows is an error', R::clean([], $groups)[1] !== null && R::clean([['type' => '', 'value' => '']], $groups)[1] !== null && R::clean('x', $groups)[1] !== null);
check('days must be 1-3650 whole numbers', R::clean([['type' => 'opened', 'value' => '0']], $groups)[1] !== null && R::clean([['type' => 'opened', 'value' => '4000']], $groups)[1] !== null && R::clean([['type' => 'opened', 'value' => '2.5']], $groups)[1] !== null && R::clean([['type' => 'opened', 'value' => 'abc']], $groups)[1] !== null);
check('a group the account does not own is refused', R::clean([['type' => 'in_group', 'value' => '99']], $groups)[1] !== null && R::clean([['type' => 'not_in_group', 'value' => 'x']], $groups)[1] !== null);
check('unknown condition type refused', R::clean([['type' => 'drop_table', 'value' => '1']], $groups)[1] !== null);
check('source must be known', R::clean([['type' => 'source', 'value' => 'hacked']], $groups)[1] !== null && R::clean([['type' => 'source', 'value' => 'form']], $groups)[1] === null);
[$c] = R::clean([['type' => 'email_domain', 'value' => '@Example.COM']], $groups);
check('email domain is lower-cased and the @ removed', $c[0]['value'] === 'example.com');
check('bad email domain refused', R::clean([['type' => 'email_domain', 'value' => 'no spaces here']], $groups)[1] !== null);
check('custom field needs a safe name and a value', R::clean([['type' => 'custom_equals', 'key' => 'city', 'value' => 'Lagos']], $groups)[1] === null
    && R::clean([['type' => 'custom_equals', 'key' => 'ci ty"]', 'value' => 'x']], $groups)[1] !== null
    && R::clean([['type' => 'custom_equals', 'key' => '', 'value' => 'x']], $groups)[1] !== null
    && R::clean([['type' => 'custom_equals', 'key' => 'city', 'value' => '']], $groups)[1] !== null);
$many = array_fill(0, 9, ['type' => 'opened', 'value' => '5']);
check('more than 8 conditions refused', R::clean($many, $groups)[1] !== null);

$now = strtotime('2027-02-01 00:00:00 UTC');
[$sql, $p] = R::toSql([['type' => 'opened', 'value' => 30]], 'all', $now);
check('opened: one cut-off date as a bound value', substr_count($sql, '?') === 1 && $p === ['2027-01-02 00:00:00'] && str_contains($sql, 'open_count > 0'));
[$sql, $p] = R::toSql([['type' => 'not_opened', 'value' => 10]], 'all', $now);
check('not opened: was sent something and opened none (placeholders match values)', substr_count($sql, '?') === 2 && count($p) === 2 && str_contains($sql, 'NOT EXISTS'));
[$sql, $p] = R::toSql([['type' => 'added_within', 'value' => 7], ['type' => 'source', 'value' => 'form']], 'all', $now);
check('all = AND, values in order', str_contains($sql, ' AND ') && $p === ['2027-01-25 00:00:00', 'form'] && substr_count($sql, '?') === 2);
[$sql] = R::toSql([['type' => 'added_within', 'value' => 7], ['type' => 'source', 'value' => 'form']], 'any', $now);
check('any = OR and wrapped in brackets', str_contains($sql, ' OR ') && $sql[0] === '(' && substr($sql, -1) === ')');
[$sql, $p] = R::toSql([['type' => 'company_contains', 'value' => '100%_off']], 'all', $now);
check('LIKE wildcards in the value are escaped and values never enter the SQL text', $p === ['%100\\%\\_off%'] && !str_contains($sql, '100'));
[$sql, $p] = R::toSql([['type' => 'email_domain', 'value' => 'example.com']], 'all', $now);
check('domain match', $p === ['%@example.com']);
[$sql, $p] = R::toSql([['type' => 'custom_equals', 'key' => 'city', 'value' => "Lagos'; DROP TABLE contacts;--"]], 'all', $now);
check('custom field: path and value are bound, nothing injected', $p === ['$.city', "Lagos'; DROP TABLE contacts;--"] && !str_contains($sql, 'DROP') && substr_count($sql, '?') === 2);
[$sql, $p] = R::toSql([['type' => 'in_group', 'value' => 3], ['type' => 'not_in_group', 'value' => 4]], 'all', $now);
check('group conditions', $p === [3, 4] && str_contains($sql, 'NOT EXISTS'));
check('an empty segment matches nobody', R::toSql([], 'all', $now) === ['1 = 0', []]);
check('an unknown type in saved data matches nobody, never everybody', R::toSql([['type' => 'zzz', 'value' => 1]], 'all', $now)[0] === '(1 = 0)');
$all = true;
foreach (R::TYPES as $type => [$label, $kind]) {
    $cond = ['type' => $type, 'value' => $kind === 'days' ? 5 : ($kind === 'group' ? 3 : ($kind === 'source' ? 'form' : 'abc.com')), 'key' => 'k'];
    [$sql, $p] = R::toSql([$cond], 'all', $now);
    if (substr_count($sql, '?') !== count($p)) { $all = false; echo "   mismatch for $type\n"; }
}
check('every condition type has as many ? as values', $all);

check('describe a days condition', R::describe(['type' => 'opened', 'value' => 30]) === 'Opened an email sent in the last 30 days');
check('describe a group condition uses the group name', R::describe(['type' => 'in_group', 'value' => 3], [3 => 'VIP']) === 'Is also in group: VIP');
check('describe a custom field', R::describe(['type' => 'custom_equals', 'key' => 'city', 'value' => 'Lagos']) === 'Custom field equals: city = Lagos');

[$sql, $p] = \App\Services\CampaignService::audienceSql(7, [3, 4], ['match_type' => 'all', 'conditions' => [['type' => 'opened', 'value' => 30], ['type' => 'source', 'value' => 'form']]]);
check('audience SQL: placeholders = values, account and groups first, segment values last', substr_count($sql, '?') === count($p) && array_slice($p, 0, 3) === [7, 3, 4] && end($p) === 'form' && str_contains($sql, "status = 'subscribed'") && str_contains($sql, 'suppression_list'));
[$sql, $p] = \App\Services\CampaignService::audienceSql(7, [3], null);
check('audience SQL without a segment is unchanged in shape', substr_count($sql, '?') === 2 && $p === [7, 3]);

echo $fail ? "\n$fail FAILED\n" : "\nAll segment checks passed\n";
exit($fail ? 1 : 0);
