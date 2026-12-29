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
use App\Services\ReleaseRules as R;

check('versions', R::validVersion('1.0.0') && R::validVersion('2.10.3-beta1') && !R::validVersion('1.0') && !R::validVersion('v1.0.0') && !R::validVersion('1.0.0; rm'));
$good = ['temailbox/app/Services/LicenseService.php', 'temailbox/public/index.php', 'temailbox/docs/CUSTOMER_INSTALL.md'];
check('customer package accepted', R::entriesError($good) === null);
check('hosted package refused', R::entriesError(array_merge($good, ['temailbox/app/Services/PaymentService.php'])) !== null);
check('admin code refused', R::entriesError(array_merge($good, ['temailbox/app/Controllers/Admin/PlanController.php'])) !== null);
check('.env refused', R::entriesError(array_merge($good, ['temailbox/.env'])) !== null);
check('config refused', R::entriesError(array_merge($good, ['temailbox/config/config.php'])) !== null);
check('empty storage/logs folder entry is fine, a log file is not', R::entriesError(array_merge($good, ['temailbox/storage/logs/'])) === null && R::entriesError(array_merge($good, ['temailbox/storage/logs/app.log'])) !== null);
check('not a TEmailBox zip refused', R::entriesError(['a.txt']) !== null);
check('path traversal refused', R::entriesError(array_merge($good, ['temailbox/../x.php'])) !== null);
check('file label is safe', R::fileLabel('1.0.0') === 'temailbox-1.0.0.zip' && R::fileLabel('1.0/../x') === 'temailbox-1.0..x.zip');
$k = 'secret-key';
$t = R::makeLink(7, 1000, $k);
check('link verifies', R::verifyLink($t, $k, 1000 + 3600) === 7);
check('link expires', R::verifyLink($t, $k, 1000 + 8 * 86400) === null);
check('link from another key is refused', R::verifyLink($t, 'other', 1000) === null);
check('edited link is refused', R::verifyLink(substr($t, 0, 4) . 'AAAA' . substr($t, 8), $k, 1000) === null);
$p = ['status' => 'paid', 'edition' => 'selfhosted', 'renews_token_id' => null, 'upgrade_token_id' => null, 'downloads' => 0];
check('paid self-hosted may download', R::paymentError($p, true) === null);
check('unpaid may not', R::paymentError($p, false) !== null);
check('hosted edition has nothing to download', R::paymentError(['edition' => 'hosted'] + $p, true) !== null);
check('renewal receipt may not', R::paymentError(['renews_token_id' => 4] + $p, true) !== null);
check('refunded may not', R::paymentError(['status' => 'refunded'] + $p, true) !== null);
check('cap reached', R::paymentError(['downloads' => R::MAX_DOWNLOADS] + $p, true) !== null);
echo $fail === 0 ? "\nReleases OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
