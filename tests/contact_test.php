<?php
declare(strict_types=1);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\ContactRules as C;
use App\Services\StaffRules;

$fail = 0;
function cc(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL: $m\n"; } }
$key = str_repeat('k', 40);
$now = 1800000000;

$tok = C::formToken($now, $key);
cc(C::formAge($tok, $now + 10, $key) === 10, 'token age');
cc(C::formAge($tok, $now + 10, 'other-key-other-key-other-key-1234') === null, 'token from another key refused');
cc(C::formAge('1800000000.' . str_repeat('a', 64), $now, $key) === null, 'forged token refused');
cc(C::formAge('', $now, $key) === null && C::formAge('junk', $now, $key) === null, 'missing token refused');

$good = ['name' => '  Ada   Lovelace ', 'email' => ' ADA@Example.com ', 'topic' => 'sales', 'message' => "Hello, I want to buy the self-hosted plan.\r\nThanks", 'website' => ''];
[$d, $e, $s] = C::parse($good, 30, 'fr');
cc($d !== null && $e === null && !$s, 'good message accepted');
cc($d['name'] === 'Ada Lovelace' && $d['email'] === 'ada@example.com' && $d['lang'] === 'fr' && !str_contains($d['message'], "\r"), 'cleaned');
cc(C::parse(['website' => 'http://spam'] + $good, 30, 'en')[2] === true, 'honeypot is silent');
cc(C::parse($good, 1, 'en')[2] === true, 'too fast is silent');
cc(C::parse($good, null, 'en')[2] === true, 'no token is silent');
cc(C::parse($good, 99999, 'en')[1] !== null, 'stale form asks to resend');
cc(C::parse(['name' => ''] + $good, 30, 'en')[1] !== null, 'name required');
cc(C::parse(['email' => 'nope'] + $good, 30, 'en')[1] !== null, 'email checked');
cc(C::parse(['email' => "a@b.com\nBcc: x@y.com"] + $good, 30, 'en')[1] !== null, 'header injection in email refused');
cc(C::parse(['message' => 'short'] + $good, 30, 'en')[1] !== null, 'message too short');
cc(C::parse(['message' => str_repeat('http://a.b ', 5)] + $good, 30, 'en')[1] !== null, 'link spam refused');
cc(C::parse(['topic' => 'hack'] + $good, 30, 'en')[0]['topic'] === 'other', 'unknown topic becomes other');
cc(mb_strlen(C::parse(['message' => str_repeat('é', 9000)] + $good, 30, 'en')[0]['message']) === 4000, 'message capped');
cc(C::parse(['name' => ['x']] + $good, 30, 'en')[1] !== null, 'array input does not crash');
cc(C::parse($good, 30, '<script>')[0]['lang'] === '', 'bad language code dropped');
cc(C::throttled(4, 2) === null && C::throttled(5, 0) !== null && C::throttled(0, 3) !== null, 'throttle limits');
cc(C::replyError('') !== null && C::replyError('Thanks!') === null && C::replyError(str_repeat('a', 8001)) !== null, 'reply rules');
cc(!str_contains(C::subjectFor("x\nBcc: a"), "\n") && C::subjectFor('billing') === 'TEmailBox: Payments and invoices', 'subject is fixed text, never visitor text');

// admin permission for the messages pages
cc(StaffRules::permissionFor('GET', '/admin/messages') === 'messages' && StaffRules::permissionFor('POST', '/admin/messages/5/reply') === 'messages', 'messages need their own permission');
cc(StaffRules::allows(['messages'], 'messages') && !StaffRules::allows(['payments'], 'messages'), 'role without messages cannot open them');
cc(in_array('messages', StaffRules::DEFAULT_ROLES['Support'], true), 'Support role can answer messages');

echo $fail ? "$fail failure(s)\n" : "Contact OK\n";
exit($fail ? 1 : 0);
