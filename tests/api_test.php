<?php
declare(strict_types=1);

// Run: php tests/api_test.php  (pure logic: key format, header parsing, input validation)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\ApiInput;
use App\Services\ApiKeys;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
}

$k = ApiKeys::generate();
check('key format', ApiKeys::looksValid($k) && strlen($k) === 43);
check('keys are unique', $k !== ApiKeys::generate());
check('rejects bad keys', !ApiKeys::looksValid('mf_xyz') && !ApiKeys::looksValid(strtoupper($k)) && !ApiKeys::looksValid($k . 'a') && !ApiKeys::looksValid(''));
check('hash is sha256 hex', strlen(ApiKeys::hash($k)) === 64 && ApiKeys::hash($k) !== $k);
check('hint = last 5', ApiKeys::hint($k) === substr($k, -5));
check('Bearer header', ApiKeys::fromServer(['HTTP_AUTHORIZATION' => "Bearer $k"]) === $k);
check('bearer case-insensitive', ApiKeys::fromServer(['HTTP_AUTHORIZATION' => "bearer $k"]) === $k);
check('redirect header', ApiKeys::fromServer(['REDIRECT_HTTP_AUTHORIZATION' => "Bearer $k"]) === $k);
check('X-API-Key', ApiKeys::fromServer(['HTTP_X_API_KEY' => " $k "]) === $k);
check('Basic auth ignored', ApiKeys::fromServer(['HTTP_AUTHORIZATION' => 'Basic abc']) === null);
check('no header', ApiKeys::fromServer([]) === null);

[$c, $e] = ApiInput::contact(['email' => '  Ada@Example.COM ', 'first_name' => ' Ada ', 'phone' => '', 'groups' => [3, 'VIP', 3],
    'custom_fields' => ['City' => 'Lagos', 'vip' => true, 'age' => 30, 'old' => null]]);
check('valid contact', $e === null && $c['email'] === 'ada@example.com');
check('trim + empty to null', $c['fields']['first_name'] === 'Ada' && $c['fields']['phone'] === null && !array_key_exists('last_name', $c['fields']));
check('custom lowercased, scalars stringified, null kept as remove', $c['custom'] === ['city' => 'Lagos', 'vip' => 'true', 'age' => '30', 'old' => null]);
check('groups de-duplicated', $c['groups'] === [3, 'VIP']);

$bad = [
    'missing email'      => [[], '"email"'],
    'bad email'          => [['email' => 'nope'], 'not valid'],
    'email wrong type'   => [['email' => ['a@b.co']], 'required'],
    'unknown field'      => [['email' => 'a@b.co', 'status' => 'subscribed'], 'Unknown field'],
    'name wrong type'    => [['email' => 'a@b.co', 'first_name' => 5], 'must be text'],
    'name too long'      => [['email' => 'a@b.co', 'first_name' => str_repeat('x', 101)], 'too long'],
    'control chars'      => [['email' => 'a@b.co', 'company' => "A\nB"], 'control'],
    'custom is list'     => [['email' => 'a@b.co', 'custom_fields' => ['a', 'b']], 'object'],
    'custom reserved'    => [['email' => 'a@b.co', 'custom_fields' => ['first_name' => 'x']], 'not allowed'],
    'custom bad name'    => [['email' => 'a@b.co', 'custom_fields' => ['bad key' => 'x']], 'not allowed'],
    'custom nested'      => [['email' => 'a@b.co', 'custom_fields' => ['a' => ['x']]], 'must be text'],
    'custom too many'    => [['email' => 'a@b.co', 'custom_fields' => array_combine(array_map(fn($i) => "k$i", range(1, 21)), range(1, 21))], 'At most 20'],
    'groups not list'    => [['email' => 'a@b.co', 'groups' => 'VIP'], 'list'],
    'groups bad item'    => [['email' => 'a@b.co', 'groups' => [[1]]], 'only contain'],
    'groups too many'    => [['email' => 'a@b.co', 'groups' => range(1, 21)], 'At most 20'],
    'top-level list'     => [[['email' => 'a@b.co']], 'not a list'],
];
foreach ($bad as $name => [$in, $needle]) {
    [$r, $err] = ApiInput::contact($in);
    check("rejects: $name", $r === null && is_string($err) && str_contains($err, $needle));
}

check('iso date', ApiInput::iso('2026-11-26 09:00:00') === '2026-11-26T09:00:00Z' && ApiInput::iso(null) === null);

// Structural: every public endpoint must authenticate first.
$src = file_get_contents(ROOT_PATH . '/app/Controllers/ApiController.php');
preg_match_all('/public function (\w+)\([^)]*\): void\s*\{\s*\$this->authenticate\(\);/', $src, $m);
preg_match_all('/public function (\w+)\(/', $src, $all);
check('every public API method authenticates first (' . count($m[1]) . '/' . count($all[1]) . ')', count($m[1]) === count($all[1]) && count($all[1]) >= 7);

echo $fail === 0 ? "\nAll API tests OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
