<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Edition;
use App\Core\Request;
use App\Models\Setting;
use App\Services\Health;

/** Settings → Setup check: is the server ready to send and receive mail? Owner only. */
final class HealthController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $db = Database::conn();
        $now = time();
        $cron = [];
        $jobs = ['send_queue' => 5, 'fetch_mail' => 15, 'autoresponders' => 15];
        if (Edition::selfHosted()) {
            $jobs['license_check'] = 720; // runs every 6 hours
        }
        foreach ($jobs as $job => $maxMin) {
            $last = $db->value('SELECT MAX(finished_at) FROM cron_runs WHERE job = ? AND finished_at IS NOT NULL', [$job]);
            $cron[$job] = Health::cron($last !== null && $last !== false ? (string) $last : null, $maxMin, $now);
        }
        $env = [
            'php_version' => PHP_VERSION, 'php_id' => PHP_VERSION_ID,
            'extensions'  => array_fill_keys(['mysqli', 'mbstring', 'openssl', 'fileinfo', 'json'], false),
            'writable'    => [
                'storage/logs' => is_dir(ROOT_PATH . '/storage/logs') && is_writable(ROOT_PATH . '/storage/logs'),
                'storage/uploads' => is_dir(ROOT_PATH . '/storage/uploads') && is_writable(ROOT_PATH . '/storage/uploads'),
            ],
            'https'       => Request::isHttps(),
            'base_url'    => (string) Setting::get('base_url', ''),
            'host'        => strtolower((string) preg_replace('/:\d+$/', '', Request::host())),
            'debug'       => (bool) Config::get('debug', false),
            'upload_max'  => Health::iniBytes((string) ini_get('upload_max_filesize')),
            'post_max'    => Health::iniBytes((string) ini_get('post_max_size')),
            'memory'      => Health::iniBytes((string) ini_get('memory_limit')),
            'cron'        => $cron,
            'installer_locked' => Config::installed(),
            'secrets' => self::secretsState(),
        ];
        foreach (array_keys($env['extensions']) as $x) {
            $env['extensions'][$x] = extension_loaded($x);
        }
        $rows = Health::evaluate($env);
        $this->view('settings/health', [
            'title' => 'Settings', 'tab' => 'health', 'rows' => $rows, 'summary' => Health::summary($rows),
            'cronLines' => array_merge([
                '* * * * * /usr/bin/php ' . ROOT_PATH . '/cron/send_queue.php >/dev/null 2>&1',
                '*/5 * * * * /usr/bin/php ' . ROOT_PATH . '/cron/fetch_mail.php >/dev/null 2>&1',
                '*/5 * * * * /usr/bin/php ' . ROOT_PATH . '/cron/autoresponders.php >/dev/null 2>&1',
                '* * * * * /usr/bin/php ' . ROOT_PATH . '/cron/webhooks.php >/dev/null 2>&1',
            ], Edition::selfHosted() ? ['0 */6 * * * /usr/bin/php ' . ROOT_PATH . '/cron/license_check.php >/dev/null 2>&1'] : []),
        ]);
    }

    /** @return array{env_file:bool,in_config:bool,world_readable:bool} */
    private static function secretsState(): array
    {
        $env = ROOT_PATH . '/.env';
        $cfg = is_file(ROOT_PATH . '/config/config.php') ? (array) require ROOT_PATH . '/config/config.php' : [];
        $inConfig = !empty($cfg['app_key']) || !empty($cfg['db']['pass']) || !empty($cfg['license']['private_key']) || !empty($cfg['paystack']['secret_key']);
        $perms = is_file($env) ? (int) (@fileperms($env) ?: 0) : 0;
        return ['env_file' => is_file($env), 'in_config' => $inConfig, 'world_readable' => ($perms & 0004) !== 0];
    }
}
