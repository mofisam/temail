<?php
declare(strict_types=1);

// Cron entry point for the SELF-HOSTED edition: re-confirms the license with the vendor's server. Run every 6 hours:
//
//     0 */6 * * * /usr/bin/php /full/path/to/temailbox/cron/license_check.php >> /dev/null 2>&1
//
// A confirmation stays valid for 3 days, so a short outage of the vendor's server or of this server's internet
// connection does not stop anything. If the vendor revokes or suspends the license, it stops at the next check.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Edition;
use App\Services\RemoteLicense;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}
if (!Edition::selfHosted()) {
    echo "Not needed: this is the hosted edition.\n";
    exit(0);
}

$db = Database::conn();
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['license_check', now()]);
$runId = $db->insertId();
[$ok, $msg] = RemoteLicense::verify();
$db->run('UPDATE cron_runs SET finished_at = ?, processed = ?, errors = ?, note = ? WHERE id = ?', [now(), $ok ? 1 : 0, $ok ? 0 : 1, mb_substr($msg, 0, 250), $runId]);
echo ($ok ? 'OK: ' : 'PROBLEM: ') . $msg . PHP_EOL;
