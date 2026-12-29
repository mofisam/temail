<?php
declare(strict_types=1);

/**
 * Cron entry point. Run EVERY MINUTE:
 *
 *     * * * * * /usr/bin/php /full/path/to/temailbox/cron/send_queue.php >> /dev/null 2>&1
 *
 * Optional argument: max seconds to spend per run (default 50), e.g.  php send_queue.php 40
 * It starts due campaigns and sends the next batch of each running campaign. Safe to overlap: only one run works at a time.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\CampaignSender;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}

$budget = isset($argv[1]) ? max(5, (int) $argv[1]) : 50;
$db = Database::conn();
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['send_queue', now()]);
$runId = $db->insertId();

$r = CampaignSender::run($budget);

if ($r['locked']) {
    // Another run is still working; just record nothing and leave quietly.
    $db->run('DELETE FROM cron_runs WHERE id = ?', [$runId]);
    exit(0);
}
$db->run(
    'UPDATE cron_runs SET finished_at = ?, processed = ?, errors = ?, note = ? WHERE id = ?',
    [now(), $r['sent'], $r['failed'] + $r['bounced'], sprintf('started %d, completed %d, skipped %d', $r['started'], $r['completed'], $r['skipped']), $runId]
);
// Keep the log small
if (random_int(1, 100) === 1) {
    $db->run('DELETE FROM cron_runs WHERE started_at < ?', [gmdate('Y-m-d H:i:s', time() - 14 * 86400)]);
}
echo json_encode($r) . PHP_EOL;
