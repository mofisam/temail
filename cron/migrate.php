<?php
declare(strict_types=1);

// Command line: bring the database up to date after uploading a new version of the files.
//
//     php cron/migrate.php
//
// Safe to run more than once. Back up the database first.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\Migrator;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}
$res = Migrator::run();
if ($res['error'] !== null) {
    fwrite(STDERR, 'Update stopped: ' . $res['error'] . PHP_EOL);
    exit(1);
}
echo $res['done'] ? 'Applied: ' . implode(', ', $res['done']) . PHP_EOL : "Already up to date.\n";
echo 'Version ' . Migrator::appVersion() . PHP_EOL;
