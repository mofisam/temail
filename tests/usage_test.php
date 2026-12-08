<?php
declare(strict_types=1);

// Run: php tests/usage_test.php  (when an account counts as near or at a plan limit)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\UsageWarnings as U;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
check('well under is quiet', U::level(50, 100) === null && U::level(0, 100) === null);
check('79 of 100 is quiet, 80 is near', U::level(79, 100) === null && U::level(80, 100) === 'near');
check('at or over the limit is full', U::level(100, 100) === 'full' && U::level(130, 100) === 'full');
check('a zero or negative limit means no warning', U::level(5, 0) === null && U::level(5, -1) === null);
check('small limits round the right way', U::level(4, 5) === 'near' && U::level(3, 5) === null);
$w = U::assess([['emails', 85, 100, 'Paused.'], ['contacts', 10, 10, 'No more.'], ['x', 1, 100, 'n']]);
check('only warned meters appear, full first', count($w) === 2 && $w[0]['level'] === 'full' && $w[1]['level'] === 'near');
check('wording has numbers and consequence', str_contains($w[1]['text'], '85 of 100') && str_contains($w[1]['text'], '85%') && str_contains($w[0]['text'], 'reached') && str_contains($w[0]['text'], 'No more.'));
check('big numbers are formatted', str_contains(U::assess([['emails', 5000, 5000, '.']])[0]['text'], '5,000 of 5,000'));
check('nothing to say for no meters', U::assess([]) === []);
echo $fail === 0 ? "\nAll usage tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
