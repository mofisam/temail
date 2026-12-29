<?php
declare(strict_types=1);

// Cron entry point for AUTORESPONDERS (welcome series). Run every 5 minutes (or every minute):
//
//     */5 * * * * /usr/bin/php /full/path/to/temailbox/cron/autoresponders.php >> /dev/null 2>&1
//
// It enrols new group members and queues the emails that are due. The actual sending is done by cron/send_queue.php,
// so that job must run too. Safe to overlap: only one run works at a time.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\AutoresponderService;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}

$db = Database::conn();
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['autoresponders', now()]);
$runId = $db->insertId();

$r = AutoresponderService::run();

if ($r['locked']) {
    $db->run('DELETE FROM cron_runs WHERE id = ?', [$runId]);
    exit(0);
}
$db->run(
    'UPDATE cron_runs SET finished_at = ?, processed = ?, errors = 0, note = ? WHERE id = ?',
    [now(), $r['queued'], sprintf('enrolled %d, queued %d, stopped %d, completed %d', $r['enrolled'], $r['queued'], $r['stopped'], $r['completed']), $runId]
);
echo json_encode($r) . PHP_EOL;
