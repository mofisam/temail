<?php
declare(strict_types=1);

// Cron entry point for RECEIVING mail (inbox + bounce reports). Run every 5 minutes:
//
//     */5 * * * * /usr/bin/php /full/path/to/temailbox/cron/fetch_mail.php >> /dev/null 2>&1
//
// Optional argument: max seconds per run (default 50). Safe to overlap: only one run works at a time.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\MailSync;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}

$budget = isset($argv[1]) ? max(5, (int) $argv[1]) : 50;
$db = Database::conn();
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['fetch_mail', now()]);
$runId = $db->insertId();

$r = MailSync::syncAll($budget);

if ($r['locked']) {
    $db->run('DELETE FROM cron_runs WHERE id = ?', [$runId]);
    exit(0);
}
$db->run(
    'UPDATE cron_runs SET finished_at = ?, processed = ?, errors = ?, note = ? WHERE id = ?',
    [now(), $r['stored'] + $r['bounces'], $r['errors'], sprintf('mailboxes %d, stored %d, bounces %d', $r['mailboxes'], $r['stored'], $r['bounces']), $runId]
);
echo json_encode($r) . PHP_EOL;
