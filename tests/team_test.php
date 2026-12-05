<?php
declare(strict_types=1);

// Run: php tests/team_test.php  (member permissions, seats, invites, sender access rules, license renewal rules)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\PaymentRules as P;
use App\Services\TeamRules as T;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

// ---- what each role may do
check('editor can create a campaign', T::allows('editor', 'POST', '/campaigns'));
check('editor can send now', T::allows('editor', 'POST', 'campaigns/12/send-now'));
check('editor can use the inbox and contacts', T::allows('editor', 'GET', 'inbox') && T::allows('editor', 'POST', 'contacts/import'));
check('viewer can read lists and reports', T::allows('viewer', 'GET', 'campaigns') && T::allows('viewer', 'GET', 'reports') && T::allows('viewer', 'GET', 'contacts/export'));
check('viewer cannot change anything', !T::allows('viewer', 'POST', 'campaigns') && !T::allows('viewer', 'POST', 'campaigns/3/send-now') && !T::allows('viewer', 'POST', 'contacts/bulk') && !T::allows('viewer', 'POST', 'inbox/send'));
foreach (['editor', 'viewer'] as $role) {
    check("$role cannot open SMTP, mailboxes, API keys, updates", !T::allows($role, 'GET', 'settings/smtp') && !T::allows($role, 'GET', 'settings/mailboxes') && !T::allows($role, 'GET', 'settings/api') && !T::allows($role, 'POST', 'settings/updates/run'));
    check("$role cannot open the team page or change the license", !T::allows($role, 'GET', 'settings/team') && !T::allows($role, 'POST', 'settings/team/invite') && !T::allows($role, 'POST', 'license/activate') && !T::allows($role, 'POST', 'license/renew'));
    check("$role can still change own profile and password and sign out", T::allows($role, 'POST', 'settings/profile') && T::allows($role, 'POST', 'settings/password') && T::allows($role, 'POST', 'logout'));
    check("$role is kept out of vendor admin", !T::allows($role, 'GET', 'admin/users'));
}
check('unknown role is treated as viewer', T::allows(null, 'GET', 'campaigns') && !T::allows(null, 'POST', 'campaigns'));
check('trailing slashes and case of method do not matter', !T::allows('viewer', 'post', '/campaigns/') && T::allows('viewer', 'get', '/campaigns/'));
check('path tricks do not reach settings', !T::allows('editor', 'GET', 'settings/smtp/') && !T::allows('editor', 'GET', '/settings/team/5'));

// ---- seats (owner is one seat; pending invitations hold a seat)
check('one-seat plan has no room', T::seatsLeft(1, 0, 0) === 0);
check('3-seat plan, owner + 1 member + 1 pending = full', T::seatsLeft(3, 1, 1) === 0 && T::seatsLeft(3, 1, 0) === 1);
check('never negative', T::seatsLeft(2, 5, 5) === 0);

// ---- invite form
[$w, $e] = T::parseInvite('  Ada   Obi ', ' ADA@Example.com ', 'editor');
check('invite parsed', $e === null && $w === ['name' => 'Ada Obi', 'email' => 'ada@example.com', 'role' => 'editor']);
check('invite rejects bad email, empty name, unknown role (no "owner" role can be granted)', T::parseInvite('A', 'x', 'editor')[0] === null && T::parseInvite(' ', 'a@b.co', 'editor')[0] === null && T::parseInvite('A', 'a@b.co', 'owner')[0] === null && T::parseInvite('A', 'a@b.co', 'super_admin')[0] === null);
check('posted ids are cut down to what the owner owns', T::cleanIds(['1', '2', '999', 'x', '2'], [1, 2, 3]) === [1, 2]);
check('non-array posted ids give none', T::cleanIds('1', [1]) === [] && T::cleanIds(null, [1]) === []);
$tok = T::newToken();
check('token is 40 hex, hash differs and is stable', T::looksLikeToken($tok) && T::hashToken($tok) !== $tok && T::hashToken($tok) === T::hashToken($tok) && strlen(T::hashToken($tok)) === 64);
check('bad tokens rejected', !T::looksLikeToken('abc') && !T::looksLikeToken(str_repeat('g', 40)) && !T::looksLikeToken(strtoupper($tok)));
check('access json decoded safely', T::decodeAccess('{"smtp":[1,"2"],"mailbox":"x"}') === ['smtp' => [1, 2], 'mailbox' => []] && T::decodeAccess('garbage') === ['smtp' => [], 'mailbox' => []]);

// ---- license renewal
$now = strtotime('2026-12-05 10:00:00 UTC');
check('renew early: days are added after the current end date', P::renewedExpiry('2027-01-01 00:00:00', 30, $now) === '2027-01-31 00:00:00');
check('renew after expiry: counted from today', P::renewedExpiry('2026-11-01 00:00:00', 30, $now) === '2027-01-04 10:00:00');
check('renewing never gives zero days', P::renewedExpiry('2026-12-06 00:00:00', 0, $now) === '2026-12-07 00:00:00');
check('active and expired licenses can be renewed', P::renewable(['status' => 'active', 'expires_at' => '2027-01-01 00:00:00'])[0] && P::renewable(['status' => 'expired', 'expires_at' => '2026-01-01 00:00:00'])[0]);
check('lifetime license cannot be renewed', !P::renewable(['status' => 'active', 'expires_at' => null])[0]);
check('unused, suspended, revoked cannot be renewed (support decides)', !P::renewable(['status' => 'unused', 'expires_at' => null])[0] && !P::renewable(['status' => 'suspended', 'expires_at' => '2027-01-01 00:00:00'])[0] && !P::renewable(['status' => 'revoked', 'expires_at' => '2027-01-01 00:00:00'])[0]);
check('missing license cannot be renewed', !P::renewable(null)[0]);

echo $fail === 0 ? "\nAll team and renewal tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
