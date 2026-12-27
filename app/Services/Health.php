<?php
declare(strict_types=1);

namespace App\Services;

/** "Setup check": turns facts about the server into a list of ok / warn / fail lines. The facts are passed in, so this is pure. */
final class Health
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    /** "8M" / "512K" / "1G" / "-1" -> bytes (-1 = unlimited, returned as PHP_INT_MAX). */
    public static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return PHP_INT_MAX;
        }
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
    }

    /** @return array{0:string,1:string} [status, detail] for a cron job's last finished run */
    public static function cron(?string $lastFinishedUtc, int $maxAgeMinutes, int $now): array
    {
        if ($lastFinishedUtc === null || ($t = strtotime($lastFinishedUtc . ' UTC')) === false) {
            return [self::FAIL, t('Has never run. Add it to cron (see the install checklist).')];
        }
        $ago = max(0, intdiv($now - $t, 60));
        $when = $ago < 1 ? t('just now') : ($ago < 120 ? t(':n min ago', ['n' => $ago]) : t(':n h ago', ['n' => intdiv($ago, 60)]));
        if ($ago > $maxAgeMinutes) {
            return [self::FAIL, t('Last ran :when, which is too long ago. Check that the cron job still exists and the PHP path is right.', ['when' => $when])];
        }
        return [self::OK, t('Last ran :when.', ['when' => $when])];
    }

    /**
     * @param array{
     *   php_version:string, php_id:int, extensions:array<string,bool>, writable:array<string,bool>, https:bool,
     *   base_url:string, host:string, debug:bool, upload_max:int, post_max:int, memory:int,
     *   cron:array<string,array{0:string,1:string}>, installer_locked:bool
     * } $e
     * @return array<int,array{group:string,label:string,status:string,detail:string}>
     */
    public static function evaluate(array $e): array
    {
        $rows = [];
        $add = static function (string $group, string $label, string $status, string $detail) use (&$rows): void {
            $rows[] = ['group' => $group, 'label' => $label, 'status' => $status, 'detail' => $detail];
        };

        $add(t('Server'), t('PHP version'), $e['php_id'] >= 80200 ? self::OK : self::FAIL, $e['php_version'] . ($e['php_id'] >= 80200 ? '' : t(': 8.2 or newer is required.')));
        foreach (['mysqli' => t('database'), 'mbstring' => t('text handling'), 'openssl' => t('encryption and secure mail connections'), 'fileinfo' => t('attachment type detection'), 'json' => t('data format')] as $ext => $why) {
            $loaded = $e['extensions'][$ext] ?? false;
            $add(t('Server'), t('PHP extension: :ext', ['ext' => $ext]), $loaded ? self::OK : self::FAIL, $loaded ? t('Loaded.') : t('Missing. Needed for :why; enable it in your hosting panel.', ['why' => $why]));
        }
        foreach ($e['writable'] as $path => $ok) {
            $add(t('Server'), t('Writable: :path', ['path' => $path]), $ok ? self::OK : self::FAIL, $ok ? t('Yes.') : t('The web server cannot write here. Set the folder permissions to 775 (or 755 owned by the PHP user).'));
        }
        $m = $e['memory'];
        $add(t('Server'), t('PHP memory limit'), $m >= 128 * 1048576 ? self::OK : self::WARN, $m === PHP_INT_MAX ? t('Unlimited.') : AttachmentRules::humanSize($m) . ($m >= 128 * 1048576 ? '' : t(': 128 MB or more is better when receiving mail with attachments.')));
        $up = $e['upload_max'];
        $post = $e['post_max'];
        $need = AttachmentRules::MAX_FILE_BYTES;
        $okUp = $up >= $need && $post >= AttachmentRules::MAX_TOTAL_BYTES + 1048576;
        $add(t('Server'), t('Upload limits'), $okUp ? self::OK : self::WARN,
            'upload_max_filesize ' . AttachmentRules::humanSize(min($up, PHP_INT_MAX)) . ', post_max_size ' . AttachmentRules::humanSize(min($post, PHP_INT_MAX))
            . ($okUp ? '.' : t('. Raise them (8M and 20M) so 5 MB attachments work.')));

        $add(t('Security'), t('HTTPS'), $e['https'] ? self::OK : self::FAIL, $e['https'] ? t('This page was loaded over HTTPS.') : t('You are on plain HTTP. Logins, tokens and API keys would travel unencrypted. Install an SSL certificate and use https:// only.'));
        $add(t('Security'), t('Errors hidden from visitors'), !$e['debug'] ? self::OK : self::WARN, !$e['debug'] ? t('Debug mode is off.') : t('Debug mode is on. Turn it off in config/config.php before going live.'));
        $add(t('Security'), t('Installer locked'), $e['installer_locked'] ? self::OK : self::FAIL, $e['installer_locked'] ? t('The installer cannot be run again.') : t('config/installed.lock is missing, so the installer could be run again.'));

        if (isset($e['secrets'])) {
            $sx = $e['secrets']; // from HealthController: where the passwords live
            if (!$sx['env_file']) {
                $add(t('Security'), t('Secrets in .env'), self::WARN, t('There is no .env file, so your database password and keys are stored in config/config.php. Move them to a .env file in the project folder (see .env.example).'));
            } elseif ($sx['in_config']) {
                $add(t('Security'), t('Secrets in .env'), self::WARN, t('A .env file exists, but config/config.php still holds a password or key. Delete those lines from config.php so there is one place to protect.'));
            } elseif ($sx['world_readable']) {
                $add(t('Security'), t('Secrets in .env'), self::WARN, t('The .env file can be read by every user on this server. Set its permissions to 640 (or 600).'));
            } else {
                $add(t('Security'), t('Secrets in .env'), self::OK, t('Passwords and keys are in .env, outside the web folder.'));
            }
        }

        $base = rtrim($e['base_url'], '/');
        if ($base === '') {
            $add(t('Links'), t('Site address'), self::FAIL, t('Not saved. Tracking and unsubscribe links need it.'));
        } else {
            $host = strtolower((string) parse_url($base, PHP_URL_HOST));
            $matches = $host === '' || strcasecmp(preg_replace('/^www\./i', '', $host) ?? '', preg_replace('/^www\./i', '', $e['host']) ?? '') === 0;
            $isHttps = str_starts_with(strtolower($base), 'https://');
            if (!$matches) {
                $add(t('Links'), t('Site address'), self::WARN, t('Saved as :base, but you are visiting :host. Links in emails will point to the saved address.', ['base' => $base, 'host' => $e['host']]));
            } elseif (!$isHttps) {
                $add(t('Links'), t('Site address'), self::WARN, t(':base is not https. Links in emails (unsubscribe, tracking) should be https so mail apps do not warn.', ['base' => $base]));
            } else {
                $add(t('Links'), t('Site address'), self::OK, $base);
            }
        }

        $labels = ['send_queue' => t('Cron: sending queue (every minute)'), 'fetch_mail' => t('Cron: receiving mail (every 5 minutes)'), 'autoresponders' => t('Cron: autoresponders (every 5 minutes)'), 'license_check' => t('Cron: license check (every 6 hours)')];
        foreach ($labels as $job => $label) {
            if ($job === 'license_check' && !isset($e['cron'][$job])) {
                continue; // only the self-hosted edition has this job
            }
            [$st, $detail] = $e['cron'][$job] ?? [self::FAIL, t('No information.')];
            $add(t('Cron jobs'), $label, $st, $detail);
        }
        return $rows;
    }

    /** @param array<int,array{status:string}> $rows @return array{ok:int,warn:int,fail:int} */
    public static function summary(array $rows): array
    {
        $s = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($rows as $r) {
            $s[$r['status']]++;
        }
        return $s;
    }
}
