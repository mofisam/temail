<?php
declare(strict_types=1);

// Full backup from the command line (run it on the server, ideally from cron once a night):
//
//     php tools/backup.php                     writes storage/backups/temailbox-YYYYmmdd-HHMMSS.tar.gz
//     php tools/backup.php --keep=14           also deletes the oldest backups, keeping the newest 14 (default 14)
//     php tools/backup.php --dir=/home/me/bk   write somewhere else (a folder outside the web root is safest)
//
// The archive holds: database.sql (mysqldump), .env, config/config.php, config/installed.lock and storage/uploads.
// It contains your secrets (database password, Paystack key), so keep it private and copy it off the server.
// Restore steps are in docs/BACKUP.md.
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Env;

$keep = 14;
$dir = ROOT_PATH . '/storage/backups';
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--keep=(\d+)$/', $arg, $m)) { $keep = max(1, (int) $m[1]); }
    elseif (preg_match('/^--dir=(.+)$/', $arg, $m)) { $dir = rtrim($m[1], '/'); }
}

function fail(string $msg): never
{
    fwrite(STDERR, "Backup failed: $msg\n");
    exit(1);
}

if (!is_dir($dir) && !@mkdir($dir, 0750, true)) { fail("cannot create $dir"); }
@file_put_contents($dir . '/.htaccess', "Require all denied\n");

$work = $dir . '/.work-' . bin2hex(random_bytes(4));
mkdir($work, 0750);
$cleanup = static function () use ($work): void {
    foreach (glob($work . '/*') ?: [] as $f) { @unlink($f); }
    @rmdir($work);
};

// 1) database dump. The password goes through the environment, never on the command line.
$env = Env::read(ROOT_PATH . '/.env');
$host = (string) ($env['DB_HOST'] ?? 'localhost');
$port = (string) ($env['DB_PORT'] ?? '3306');
$name = (string) ($env['DB_NAME'] ?? '');
$user = (string) ($env['DB_USER'] ?? '');
if ($name === '') { $cleanup(); fail('DB_NAME is not set in .env'); }
$cmd = ['mysqldump', '--single-transaction', '--routines', '--default-character-set=utf8mb4', '-h', $host, '-P', $port, '-u', $user, '--result-file=' . $work . '/database.sql', $name];
$proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['MYSQL_PWD' => (string) ($env['DB_PASS'] ?? ''), 'PATH' => getenv('PATH') ?: '/usr/bin:/usr/local/bin']);
if (!is_resource($proc)) { $cleanup(); fail('could not start mysqldump (is it installed?)'); }
stream_get_contents($pipes[1]);
$err = trim((string) stream_get_contents($pipes[2]));
if (proc_close($proc) !== 0 || !is_file($work . '/database.sql') || filesize($work . '/database.sql') < 100) {
    $cleanup();
    fail('mysqldump did not finish. ' . $err);
}

// 2) files that are not in the code package
$stage = $work . '/files.list';
$list = [];
foreach (['.env', 'config/config.php', 'config/installed.lock', 'storage/uploads'] as $rel) {
    if (file_exists(ROOT_PATH . '/' . $rel)) { $list[] = $rel; }
}
$out = $dir . '/temailbox-' . date('Ymd-His') . '.tar.gz';
$args = ['tar', '-czf', $out, '-C', $work, 'database.sql'];
foreach ($list as $rel) { array_push($args, '-C', ROOT_PATH, $rel); }
$proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($proc)) { $cleanup(); fail('could not start tar'); }
stream_get_contents($pipes[1]);
$err = trim((string) stream_get_contents($pipes[2]));
$code = proc_close($proc);
$cleanup();
if ($code !== 0 || !is_file($out)) { @unlink($out); fail('tar failed. ' . $err); }
@chmod($out, 0600);
echo 'Backup written: ' . $out . ' (' . number_format((int) round(filesize($out) / 1024)) . " KB)\n";

// 3) keep only the newest backups
$all = glob($dir . '/temailbox-*.tar.gz') ?: [];
sort($all);
foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
    @unlink($old);
    echo 'Removed old backup: ' . basename($old) . "\n";
}
