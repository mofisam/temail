<?php
declare(strict_types=1);

// Cron entry point for WEBHOOKS. Run every minute:
//
//     * * * * * /usr/bin/php /full/path/to/temailbox/cron/webhooks.php >> /dev/null 2>&1
//
// Sends new email events (sent, opened, clicked, bounced, unsubscribed...) to each account's webhook addresses.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\WebhookService;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}

$db = Database::conn();
$lock = $db->value("SELECT GET_LOCK('temailbox_webhooks', 0)");
if ((int) $lock !== 1) {
    exit(0); // another run is working
}
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['webhooks', now()]);
$runId = $db->insertId();
$r = WebhookService::run();
$db->run('UPDATE cron_runs SET finished_at = ?, processed = ?, errors = ?, note = ? WHERE id = ?',
    [now(), $r['sent'], $r['failed'], sprintf('webhooks %d, sent %d, failed %d, turned off %d', $r['webhooks'], $r['sent'], $r['failed'], $r['disabled']), $runId]);
$db->run("SELECT RELEASE_LOCK('temailbox_webhooks')");
echo json_encode($r) . PHP_EOL;
