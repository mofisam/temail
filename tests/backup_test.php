<?php
declare(strict_types=1);

// Run: php tests/backup_test.php  (reading a templates backup safely)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\BackupRules as B;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
$good = json_encode(['format' => 'temailbox-templates', 'version' => 1, 'templates' => [
    ['name' => ' Welcome ', 'subject' => "Hi\r\nthere", 'html_body' => '<p>Hi</p>', 'text_body' => '', 'category' => 'Onboarding'],
    ['name' => 'No subject', 'subject' => '', 'html_body' => '<p>x</p>'],
    ['name' => '', 'subject' => 's', 'html_body' => '<p>x</p>'],
    'not an array',
    ['name' => 'Plain', 'subject' => 'S', 'html_body' => '<p>y</p>', 'text_body' => 'y'],
]]);
[$t, $e] = B::parseTemplates($good);
check('good templates are read, bad rows skipped', $e === null && count($t) === 2 && $t[0]['name'] === 'Welcome' && $t[1]['name'] === 'Plain');
check('line breaks in a subject become spaces; empty text becomes null', $t[0]['subject'] === 'Hi  there' && $t[0]['text_body'] === null && $t[1]['text_body'] === 'y' && $t[0]['category'] === 'Onboarding');
check('not JSON is refused', B::parseTemplates('hello')[1] !== null);
check('another kind of JSON is refused', B::parseTemplates('{"format":"other","templates":[]}')[1] !== null && B::parseTemplates('[1,2]')[1] !== null);
check('a file with no usable templates is refused', str_contains((string) B::parseTemplates(json_encode(['format' => 'temailbox-templates', 'templates' => [['name' => 'x']]]))[1], 'No usable'));
check('too many templates refused', B::parseTemplates(json_encode(['format' => 'temailbox-templates', 'templates' => array_fill(0, 201, ['name' => 'a', 'subject' => 'b', 'html_body' => 'c'])]))[1] !== null);
check('too large a file is refused', B::parseTemplates(str_repeat('a', B::MAX_BYTES + 1))[1] !== null);
check('names stay when free, get "(restored)" when taken', B::uniqueName('Welcome', ['other']) === 'Welcome' && B::uniqueName('Welcome', ['welcome']) === 'Welcome (restored)');
check('and a number when that is taken too', B::uniqueName('Welcome', ['welcome', 'welcome (restored)']) === 'Welcome (restored) 2');
echo $fail === 0 ? "\nAll backup tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
