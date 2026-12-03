<?php
declare(strict_types=1);

// Run: php tests/edition_test.php  (license protocol, signatures, server rules, and the self-hosted client against an in-memory fake server)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Edition;
use App\Models\Setting;
use App\Services\HostedLicense;
use App\Services\LicenseProtocol as P;
use App\Services\LicenseService;
use App\Services\LicenseSigner as S;
use App\Services\RemoteLicense;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
}

// ---------------------------------------------------------------- signatures
$kp = S::generateKeyPair();
$other = S::generateKeyPair();
$signed = S::sign(['a' => 1, 'msg' => 'héllo/world'], $kp['secret']);
check('sign + open round trip', S::open($signed['payload'], $signed['signature'], $kp['public']) === ['a' => 1, 'msg' => 'héllo/world']);
check('tampered payload rejected', S::open(str_replace('1', '2', $signed['payload']), $signed['signature'], $kp['public']) === null);
check('wrong key rejected', S::open($signed['payload'], $signed['signature'], $other['public']) === null);
check('garbage signature rejected', S::open($signed['payload'], 'abc', $kp['public']) === null && S::open($signed['payload'], '', $kp['public']) === null);
check('bad public key rejected', S::open($signed['payload'], $signed['signature'], 'nope') === null);
$threw = false;
try { S::sign(['a' => 1], 'bad'); } catch (RuntimeException) { $threw = true; }
check('bad private key throws', $threw);

// ---------------------------------------------------------------- request parsing
$tok = HostedLicense::generateRaw();
$inst = bin2hex(random_bytes(16));
$nonce = bin2hex(random_bytes(16));
[$req, $err] = P::parseRequest(['token' => strtolower($tok), 'domain' => 'Mail.Example.com', 'instance_id' => $inst, 'nonce' => $nonce, 'app_version' => '1.0 <x>']);
check('valid request parsed + normalised', $req !== null && $req['token'] === $tok && $req['domain'] === 'mail.example.com' && $req['app_version'] === '1.0x' && $req['token_hash'] === LicenseService::hash($tok));
foreach ([
    'bad token' => ['token' => 'nope', 'domain' => 'a.com', 'instance_id' => $inst, 'nonce' => $nonce],
    'bad domain' => ['token' => $tok, 'domain' => 'a b.com', 'instance_id' => $inst, 'nonce' => $nonce],
    'empty domain' => ['token' => $tok, 'domain' => '', 'instance_id' => $inst, 'nonce' => $nonce],
    'bad instance' => ['token' => $tok, 'domain' => 'a.com', 'instance_id' => 'zz', 'nonce' => $nonce],
    'bad nonce' => ['token' => $tok, 'domain' => 'a.com', 'instance_id' => $inst, 'nonce' => ''],
] as $name => $in) {
    check("rejects $name", P::parseRequest($in)[0] === null);
}

// ---------------------------------------------------------------- server decisions
$now = strtotime('2026-12-01 10:00:00 UTC');
$t = fn(array $o = []) => $o + ['status' => 'unused', 'expires_at' => null, 'max_activations' => 1, 'edition' => 'selfhosted'];
$act = fn(string $d) => ['domain' => $d, 'instance_id' => null];
check('unknown token', P::decide('activate', 'a.com', null, [], $now)['status'] === 'invalid');
check('hosted token refused', P::decide('activate', 'a.com', $t(['edition' => 'hosted']), [], $now)['status'] === 'invalid');
$d = P::decide('activate', 'a.com', $t(), [], $now);
check('first activation binds and starts the license', $d['status'] === 'active' && $d['bind'] && $d['start']);
$d = P::decide('activate', 'a.com', $t(['status' => 'active']), [$act('a.com')], $now);
check('re-activation on same domain is fine', $d['status'] === 'active' && !$d['bind'] && $d['touch'] && !$d['start']);
check('second domain refused at the limit', P::decide('activate', 'b.com', $t(['status' => 'active']), [$act('a.com')], $now)['status'] === 'limit');
check('second domain allowed when max is 2', P::decide('activate', 'b.com', $t(['status' => 'active', 'max_activations' => 2]), [$act('a.com')], $now)['bind'] === true);
check('revoked', P::decide('activate', 'a.com', $t(['status' => 'revoked']), [], $now)['status'] === 'revoked');
check('suspended blocks verify', P::decide('verify', 'a.com', $t(['status' => 'suspended']), [$act('a.com')], $now)['status'] === 'suspended');
$d = P::decide('verify', 'a.com', $t(['status' => 'active', 'expires_at' => '2026-11-01 00:00:00']), [$act('a.com')], $now);
check('expired by date (and marked)', $d['status'] === 'expired' && $d['expire']);
check('extended date revives an expired token', P::decide('verify', 'a.com', $t(['status' => 'expired', 'expires_at' => '2027-01-01 00:00:00']), [$act('a.com')], $now)['status'] === 'active');
check('verify on an unbound domain', P::decide('verify', 'evil.com', $t(['status' => 'active']), [$act('a.com')], $now)['status'] === 'domain_mismatch');
check('verify touches', P::decide('verify', 'a.com', $t(['status' => 'active']), [$act('a.com')], $now)['touch'] === true);
$d = P::decide('deactivate', 'a.com', $t(['status' => 'active']), [$act('a.com')], $now);
check('deactivate releases', $d['status'] === 'released' && $d['release']);
check('deactivate of unknown domain releases nothing', P::decide('deactivate', 'z.com', $t(['status' => 'active']), [$act('a.com')], $now)['release'] === false);

// ---------------------------------------------------------------- payload + client acceptance
$plan = ['name' => 'Pro', 'max_contacts' => 5000, 'max_emails_month' => 20000, 'max_smtp_accounts' => 3, 'max_team_members' => 4, 'price' => '99'];
$tokRow = ['token_hint' => 'ABCDE', 'expires_at' => null];
$reqOk = ['token' => $tok, 'token_hash' => LicenseService::hash($tok), 'domain' => 'a.com', 'instance_id' => $inst, 'nonce' => $nonce, 'app_version' => '1.0'];
$p = P::payload('active', 'License active.', $reqOk, $plan, $tokRow, $now);
check('payload carries only the plan limits', array_keys($p['plan']) === P::PLAN_KEYS && !isset($p['plan']['price']) && $p['plan']['max_contacts'] === 5000);
check('payload lifetime = 3 days', $p['valid_until'] - $p['issued_at'] === 259200);
$pExp = P::payload('active', '', $reqOk, $plan, ['token_hint' => 'X', 'expires_at' => '2026-12-02 00:00:00'], $now);
check('valid_until never beyond the license expiry', $pExp['valid_until'] === strtotime('2026-12-02 00:00:00 UTC'));
check('non-active payload has no plan', !isset(P::payload('revoked', 'x', $reqOk, $plan, $tokRow, $now)['plan']));

$answer = S::sign($p, $kp['secret']);
$reqForClient = ['token_hash' => $reqOk['token_hash'], 'domain' => 'a.com', 'instance_id' => $inst, 'nonce' => $nonce];
check('client accepts a good answer', P::acceptAnswer($answer, $reqForClient, $kp['public'], $now + 30)[1] === null);
check('wrong signing key rejected', P::acceptAnswer($answer, $reqForClient, $other['public'], $now)[0] === null);
check('replayed answer (other nonce) rejected', P::acceptAnswer($answer, ['nonce' => bin2hex(random_bytes(16))] + $reqForClient, $kp['public'], $now)[0] === null);
check('answer for another domain rejected', P::acceptAnswer($answer, ['domain' => 'b.com'] + $reqForClient, $kp['public'], $now)[0] === null);
check('answer for another token rejected', P::acceptAnswer($answer, ['token_hash' => str_repeat('a', 64)] + $reqForClient, $kp['public'], $now)[0] === null);
check('old answer rejected (clock check)', P::acceptAnswer($answer, $reqForClient, $kp['public'], $now + 7200)[0] === null);
check('missing fields rejected', P::acceptAnswer(['payload' => 'x'], $reqForClient, $kp['public'], $now)[0] === null);

$ev = fn(array $pl, string $dom = 'a.com', ?string $i = null, ?int $at = null) => P::evaluate($pl, $dom, $i ?? $inst, $at ?? $now);
check('evaluate: valid', $ev($p)['valid']);
check('evaluate: still valid after 2 days offline', $ev($p, 'a.com', null, $now + 2 * 86400)['valid']);
check('evaluate: invalid after 3 days offline, with a helpful reason', !$ev($p, 'a.com', null, $now + 3 * 86400 + 1)['valid'] && str_contains($ev($p, 'a.com', null, $now + 3 * 86400 + 1)['reason'], 'cron'));
check('evaluate: wrong domain', !$ev($p, 'other.com')['valid']);
check('evaluate: wrong installation', !$ev($p, 'a.com', bin2hex(random_bytes(16)))['valid']);
check('evaluate: revoked shows the vendor message', $ev(P::payload('revoked', 'This license has been revoked.', $reqOk, null, null, $now))['reason'] === 'This license has been revoked.');
check('evaluate: clock set back is caught', str_contains($ev($p, 'a.com', null, $now - 86400)['reason'], 'clock'));
check('evaluate: expiry wording', str_contains($ev($pExp, 'a.com', null, $now + 86400 + 100000)['reason'], 'expired'));

// ---------------------------------------------------------------- the self-hosted client against a fake vendor server
Setting::useMemory();
Config::set('app_key', 'base64:' . base64_encode(random_bytes(32)));
Config::set('license.server', 'https://vendor.test');
Config::set('license.public_key', $kp['public']);
Config::set('license.domain', 'customer.example.com');
Edition::force('selfhosted');

// A tiny vendor: one token, in memory, using the real decision rules and signer.
$vendor = ['token' => $t(['status' => 'unused']), 'plan' => $plan, 'active' => [], 'calls' => 0, 'down' => false, 'clock' => time()];
$hash = LicenseService::hash($tok);
RemoteLicense::$transport = function (string $url, string $json) use (&$vendor, $kp, $hash): ?array {
    $vendor['calls']++;
    if ($vendor['down']) {
        return null;
    }
    preg_match('#/api/license/v1/(\w+)$#', $url, $m);
    [$r, $err] = P::parseRequest(json_decode($json, true));
    if ($r === null) {
        return ['status' => 400, 'body' => json_encode(['error' => ['code' => 'bad_request', 'message' => $err]])];
    }
    $tokenRow = $r['token_hash'] === $hash ? $vendor['token'] + ['token_hint' => 'ABCDE'] : null;
    $d = P::decide($m[1], $r['domain'], $tokenRow, $vendor['active'], $vendor['clock']);
    if ($d['start']) { $vendor['token']['status'] = 'active'; $tokenRow['status'] = 'active'; }
    if ($d['bind']) { $vendor['active'][] = ['domain' => $r['domain'], 'instance_id' => $r['instance_id']]; }
    if ($d['release']) { $vendor['active'] = array_values(array_filter($vendor['active'], fn($a) => $a['domain'] !== $r['domain'])); }
    $payload = P::payload($d['status'], $d['message'], $r, $d['status'] === 'active' ? $vendor['plan'] : null, $tokenRow, $vendor['clock']);
    return ['status' => 200, 'body' => json_encode(S::sign($payload, $kp['secret']))];
};

check('before activation: not valid', !RemoteLicense::check()['valid'] && str_contains(RemoteLicense::check()['reason'], 'No license'));
[$ok, $msg] = RemoteLicense::activate('garbage');
check('bad token never reaches the network', !$ok && $vendor['calls'] === 0);
[$ok, $msg] = RemoteLicense::activate('MF-AAAAA-BBBBB-CCCCC-DDDDD');
check('unknown token refused', !$ok && str_contains($msg, 'not valid') && !RemoteLicense::check()['valid']);
[$ok, $msg] = RemoteLicense::activate(strtolower($tok));
check('activation succeeds', $ok && str_contains($msg, 'customer.example.com'));
$c = RemoteLicense::check();
check('license valid, plan limits come from the vendor', $c['valid'] && $c['plan']['max_contacts'] === 5000 && $c['token']['token_hint'] === 'ABCDE' && $c['domain'] === 'customer.example.com' && !$c['admin']);
check('LicenseService delegates to the remote client on self-hosted', LicenseService::check(['role' => 'owner', 'owner_id' => null])['valid'] === true);
check('no secrets in the stored state', !str_contains((string) Setting::get('license_state'), $tok) && str_contains((string) Setting::get('license_state'), 'token_enc'));

$calls = $vendor['calls'];
[$ok] = RemoteLicense::verify();
check('verify works and re-stores', $ok && $vendor['calls'] === $calls + 1 && RemoteLicense::lastCheckAt() !== null);

// vendor offline: the license keeps working from the last signed answer
$vendor['down'] = true;
[$ok, $msg] = RemoteLicense::verify();
check('offline: verify reports the problem', !$ok && str_contains($msg, 'Could not reach') && RemoteLicense::lastError() !== null);
check('offline: license still valid (grace period)', RemoteLicense::check()['valid']);
$vendor['down'] = false;

// editing the stored state does not help
$state = json_decode((string) Setting::get('license_state'), true);
$forged = $state;
$forged['payload'] = str_replace('"max_contacts":5000', '"max_contacts":999999', $state['payload']);
Setting::set('license_state', json_encode($forged));
check('edited license data is rejected', !RemoteLicense::check()['valid'] && str_contains(RemoteLicense::check()['reason'], 'could not be verified'));
Setting::set('license_state', json_encode($state));
check('restoring the genuine data works again', RemoteLicense::check()['valid']);

// signed by someone else (a customer running their own fake server)
$fake = S::generateKeyPair();
$fakeAnswerTransport = RemoteLicense::$transport;
RemoteLicense::$transport = function (string $url, string $json) use ($fake, $now): ?array {
    [$r] = P::parseRequest(json_decode($json, true));
    $pl = P::payload('active', 'ok', $r, ['name' => 'Free', 'max_contacts' => 9999999, 'max_emails_month' => 9999999, 'max_smtp_accounts' => 99, 'max_team_members' => 99], ['token_hint' => 'FAKE', 'expires_at' => null], time());
    return ['status' => 200, 'body' => json_encode(S::sign($pl, $fake['secret']))];
};
[$ok, $msg] = RemoteLicense::verify();
check('answer signed with the wrong key is refused', !$ok && str_contains($msg, 'wrong signature') && RemoteLicense::check()['plan']['max_contacts'] === 5000);
RemoteLicense::$transport = $fakeAnswerTransport;

// vendor revokes -> the copy stops at the next check
$vendor['token']['status'] = 'revoked';
[$ok, $msg] = RemoteLicense::verify();
$c = RemoteLicense::check();
check('revocation reaches the copy', !$ok && !$c['valid'] && str_contains($c['reason'], 'revoked'));
$vendor['token']['status'] = 'active';
[$ok] = RemoteLicense::verify();
check('reinstated license works again', $ok && RemoteLicense::check()['valid']);

// moving the site to another domain
Config::set('license.domain', 'new-domain.example.org');
check('different domain: not valid until activated again', !RemoteLicense::check()['valid'] && str_contains(RemoteLicense::check()['reason'], 'customer.example.com'));
[$ok, $msg] = RemoteLicense::activate($tok);
check('token is still tied to the old domain', !$ok && str_contains($msg, 'another domain'));
Config::set('license.domain', 'customer.example.com');
[$ok] = RemoteLicense::release();
check('release frees the token and clears the copy', $ok && !RemoteLicense::check()['valid'] && $vendor['active'] === []);
Config::set('license.domain', 'new-domain.example.org');
[$ok] = RemoteLicense::activate($tok);
check('after release the token works on the new domain', $ok && RemoteLicense::check()['valid']);

// configuration problems
Config::set('license.server', 'http://vendor.test');
check('plain http server address refused', str_contains(RemoteLicense::activate($tok)[1], 'https://'));
Config::set('license.server', '');
check('missing server address explained', str_contains(RemoteLicense::activate($tok)[1], 'not configured'));
Config::set('license.server', 'https://vendor.test');
RemoteLicense::$transport = fn() => ['status' => 429, 'body' => json_encode(['error' => ['code' => 'rate_limited', 'message' => 'Too many requests.']])];
check('server error messages are passed on', RemoteLicense::activate($tok)[1] === 'Too many requests.');
RemoteLicense::$transport = fn() => ['status' => 200, 'body' => 'not json'];
check('unreadable answer handled', !RemoteLicense::activate($tok)[0]);

// ---------------------------------------------------------------- vendor installation dashboard
use App\Services\InstallationRules as I;
$h = fn(?string $last, int $act = 1, string $st = 'active') => I::health($last, $act, $st, $now)['state'];
check('installation: online', $h('2026-12-01 09:00:00') === 'online');
check('installation: quiet after 12h', $h('2026-11-30 20:00:00') === 'quiet');
check('installation: locked after 3 days', $h('2026-11-27 09:00:00') === 'lapsed');
check('installation: never checked', $h(null) === 'never');
check('installation: released wins', $h('2026-12-01 09:00:00', 0) === 'released');
check('installation: revoked token is blocked', $h('2026-12-01 09:00:00', 1, 'revoked') === 'blocked');
check('installation counts', I::counts([I::health('2026-12-01 09:00:00', 1, 'active', $now), I::health(null, 1, 'active', $now)])['online'] === 1);

// ---------------------------------------------------------------- editions
Edition::force('hosted');
check('hosted is the default edition', Edition::name() === 'hosted' && !Edition::selfHosted());
Edition::force(null);
check('app/edition.php says hosted in the source tree', Edition::name() === 'hosted');

echo $fail === 0 ? "\nAll edition tests OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
