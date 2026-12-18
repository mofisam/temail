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
use App\Services\SignupFields as F;

[$d, $e] = F::parseEditor([
    ['label' => 'Company', 'type' => 'text', 'required' => '1'],
    ['label' => '', 'type' => 'text'],
    ['label' => 'How did you hear about us?', 'type' => 'select', 'options' => "Friend, Google\nTwitter"],
]);
check('blank rows skipped', $e === null && count($d) === 2);
check('key made from label', $d[0]['key'] === 'company' || $d[0]['key'] === 'company_2');
check('reserved key is not used', !in_array($d[0]['key'], ['email', 'first_name', 'last_name'], true));
check('long label becomes a safe key', preg_match('/^[a-z][a-z0-9_]{0,39}$/', $d[1]['key']) === 1);
check('options split on commas and lines', $d[1]['options'] === ['Friend', 'Google', 'Twitter']);
check('select with one option is an error', F::parseEditor([['label' => 'X', 'type' => 'select', 'options' => 'one']])[1] !== null);
check('long label is an error', F::parseEditor([['label' => str_repeat('a', 61)]])[1] !== null);
check('too many questions is an error', F::parseEditor(array_map(static fn($i) => ['label' => 'Q' . $i], range(1, 11)))[1] !== null);
$dup = F::parseEditor([['label' => 'City'], ['label' => 'City']])[0];
check('same label twice gets two keys', $dup[0]['key'] !== $dup[1]['key']);
$res = F::parseEditor([['label' => 'Email']])[0];
check('a question named Email cannot take the email key', $res[0]['key'] !== 'email');
$kept = F::parseEditor([['label' => 'Renamed', 'key' => 'role']])[0];
check('existing key is kept when the label changes', $kept[0]['key'] === 'role');
check('slug of non-letters', F::slug('123 go') === 'q_123_go' && F::slug('!!!') !== '');

$defs = [['key' => 'company', 'label' => 'Company', 'type' => 'text', 'required' => true, 'options' => []],
         ['key' => 'src', 'label' => 'Source', 'type' => 'select', 'required' => false, 'options' => ['Friend', 'Google']]];
check('required answer missing', F::collect($defs, [])[1] !== null);
[$v, $err] = F::collect($defs, ['x_company' => '  Green Agric ', 'x_src' => 'Google']);
check('answers collected and trimmed', $err === null && $v === ['company' => 'Green Agric', 'src' => 'Google']);
check('choice outside the list is refused', F::collect($defs, ['x_company' => 'A', 'x_src' => 'Hack'])[1] !== null);
check('empty optional answer is skipped', F::collect($defs, ['x_company' => 'A', 'x_src' => ''])[0] === ['company' => 'A']);
check('array input is ignored not crashed', F::collect($defs, ['x_company' => ['a'], 'x_src' => ''])[1] !== null);
check('answers are capped at 255', strlen(F::collect($defs, ['x_company' => str_repeat('a', 400)])[0]['company']) === 255);
$h = F::embedHtml($defs);
check('embed code has both inputs', str_contains($h, 'name="x_company" placeholder="Company" required') && str_contains($h, '<select name="x_src">'));
check('embed escapes labels', str_contains(F::embedHtml([['key' => 'a', 'label' => '"><script>', 'type' => 'text', 'required' => false, 'options' => []]]), '&quot;&gt;&lt;script&gt;'));
check('merge fills blanks only', F::mergeKeepingExisting('{"city":"Abuja"}', ['city' => 'Lagos', 'plan' => 'Gold']) === '{"city":"Abuja","plan":"Gold"}');
check('decode survives junk', F::decode('not json') === [] && count(F::decode(json_encode($d))) === 2);
echo $fail === 0 ? "\nSign-up fields OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
