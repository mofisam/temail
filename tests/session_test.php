<?php
declare(strict_types=1);

// Run: php tests/session_test.php  ("sign out everywhere" stamp check and the new security wording)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\Auth;
use App\Services\SecurityEvents;
use App\Services\TeamRules;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}
check('a session with the current stamp is valid', Auth::epochOk(0, 0) && Auth::epochOk(7, 7));
check('after "sign out everywhere" older sessions are not', !Auth::epochOk(0, 1) && !Auth::epochOk(6, 7));
check('a stamp from the future is not valid either', !Auth::epochOk(8, 7));
check('the event has a plain label', SecurityEvents::describe('auth.signout_others')[0] === 'Signed out of all other devices' && in_array('auth.signout_others', SecurityEvents::actions(), true));
check('members may use the button too', TeamRules::allows('viewer', 'POST', 'settings/security/signout-others'));
check('but still not other settings', !TeamRules::allows('editor', 'POST', 'settings/smtp'));
echo $fail === 0 ? "\nAll session tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
