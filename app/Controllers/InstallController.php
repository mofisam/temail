<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Edition;
use App\Core\Env;
use App\Core\Request;
use App\Services\LicenseSigner;
use App\Services\Migrator;
use App\Services\Auth;

/** One-time web installer. Disabled (route not registered) once config/installed.lock exists. */
final class InstallController extends Controller
{
    public function show(): void
    {
        $this->view('install/index', [
            'title'  => 'Install',
            'checks' => $this->requirements(),
            'host'   => Request::host(),
            'selfHosted' => Edition::selfHosted(),
        ], 'layouts/auth');
    }

    public function run(): void
    {
        $f = [
            'db_host' => Request::str('db_host', 190) ?: 'localhost',
            'db_port' => (int) (Request::str('db_port', 6) ?: 3306),
            'db_name' => Request::str('db_name', 64),
            'db_user' => Request::str('db_user', 64),
            'db_pass' => (string) Request::post('db_pass', ''),
            'admin_name'  => Request::str('admin_name', 120),
            'admin_email' => strtolower(Request::str('admin_email', 190)),
            'timezone'    => Request::str('timezone', 64) ?: 'Africa/Lagos',
        ];
        $adminPass = (string) Request::post('admin_pass', '');
        $keep = $f;
        unset($keep['db_pass']);

        $fail = function (string $msg) use ($keep): never {
            flash('danger', $msg);
            $this->back('install', $keep);
        };

        foreach ($this->requirements() as $c) {
            if (!$c['ok'] && $c['required']) {
                $fail(t('Fix the failed requirement first: :item', ['item' => t($c['label'])]));
            }
        }
        if ($f['db_name'] === '' || $f['db_user'] === '') {
            $fail('Database name and user are required.');
        }
        if (mb_strlen($f['admin_name']) < 2 || !filter_var($f['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $fail('Enter the admin\'s name and a valid email address.');
        }
        if (($pe = Edition::selfHosted() ? Auth::passwordError($adminPass) : \App\Services\StaffRules::passwordError($adminPass)) !== null) {
            $fail($pe);
        }
        if (!in_array($f['timezone'], timezone_identifiers_list(), true)) {
            $fail('Unknown timezone.');
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $db = new \mysqli($f['db_host'], $f['db_user'], $f['db_pass'], '', $f['db_port']);
            $db->set_charset('utf8mb4');
            $safeName = '`' . str_replace('`', '', $f['db_name']) . '`';
            try {
                $db->query("CREATE DATABASE IF NOT EXISTS {$safeName} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (\mysqli_sql_exception) {
                // Shared hosting often forbids this; the database may already exist.
            }
            $db->select_db($f['db_name']);

            if ($db->query("SHOW TABLES LIKE 'users'")->num_rows > 0) {
                $fail('This database already contains TEmailBox tables. Use an empty database.');
            }

            $sql = (string) file_get_contents(ROOT_PATH . '/database/schema.sql');
            $sql = (string) preg_replace('/^\s*CREATE DATABASE[^;]*;/mi', '', $sql);
            $sql = (string) preg_replace('/^\s*USE\s+[^;]*;/mi', '', $sql);
            $db->multi_query($sql);
            do {
                if ($res = $db->store_result()) {
                    $res->free();
                }
            } while ($db->more_results() && $db->next_result());

            $hash = Auth::hashPassword($adminPass);
            if (Edition::selfHosted()) {
                // A customer's copy has one owner account (the person who installed it).
                $stmt = $db->prepare(
                    'INSERT INTO users (name, company, email, password_hash, role, status, timezone, email_verified_at)
                     VALUES (?, ?, ?, ?, \'owner\', \'active\', ?, UTC_TIMESTAMP())'
                );
                $company = mb_substr(trim((string) ($_POST['admin_company'] ?? '')), 0, 120) ?: null;
                $stmt->bind_param('sssss', $f['admin_name'], $company, $f['admin_email'], $hash, $f['timezone']);
            } else {
                // The vendor's site: the first person is a Founder in the staff table, never in the customer table.
                $stmt = $db->prepare(
                    'INSERT INTO staff (name, email, password_hash, role_id, status, must_change_password)
                     VALUES (?, ?, ?, (SELECT id FROM staff_roles WHERE is_founder = 1 LIMIT 1), \'active\', 0)'
                );
                $stmt->bind_param('sss', $f['admin_name'], $f['admin_email'], $hash);
            }
            $stmt->execute();
            $stmt->close();

            Migrator::recordAll($db); // a fresh database already contains every change in database/migrations

            $baseUrl = (Request::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . Request::base();
            $set = $db->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach (['base_url' => $baseUrl, 'registration_open' => Edition::selfHosted() ? '0' : '1', 'default_timezone' => $f['timezone']] as $k => $v) {
                $set->bind_param('ss', $k, $v);
                $set->execute();
            }
            $set->close();
            $db->close();
        } catch (\mysqli_sql_exception $e) {
            $fail(t('Database error: :error', ['error' => $e->getMessage()]));
        }

        // Secrets go in .env (project folder, above the web root). config/config.php keeps only non-secret settings.
        $secrets = [
            'APP_KEY' => 'base64:' . base64_encode(random_bytes(32)), // encrypts SMTP/IMAP passwords later; never change it after data exists
            'DB_HOST' => $f['db_host'], 'DB_PORT' => (string) $f['db_port'], 'DB_NAME' => $f['db_name'],
            'DB_USER' => $f['db_user'], 'DB_PASS' => $f['db_pass'],
        ];
        $config = ['debug' => false, 'license' => ['domain' => '']]; // empty domain = bind to the Host header
        if (Edition::selfHosted()) {
            // The vendor's server address and public key are baked into the customer package by tools/build_editions.php.
            $baked = is_file(ROOT_PATH . '/config/license_server.php') ? require ROOT_PATH . '/config/license_server.php' : [];
            $config['license']['server'] = (string) ($baked['server'] ?? '');
            $config['license']['public_key'] = (string) ($baked['public_key'] ?? '');
        } else {
            // This is the vendor's site: make the key pair that signs license answers. The private key is a secret.
            $kp = LicenseSigner::generateKeyPair();
            $secrets['LICENSE_PRIVATE_KEY'] = $kp['secret'];
            $config['license']['public_key'] = $kp['public'];
            $secrets['PAYSTACK_SECRET_KEY'] = '';
        }
        $envFile = ROOT_PATH . '/.env';
        if (!Env::write($envFile, $secrets, "TEmailBox secrets. Keep this file out of the web root, out of backups you share, and out of git.\nWritten by the installer " . gmdate('c'))) {
            // Cannot write next to the app: fall back to config.php so the install still works (the setup check will warn).
            $config['app_key'] = $secrets['APP_KEY'];
            $config['db'] = ['host' => $f['db_host'], 'port' => $f['db_port'], 'name' => $f['db_name'], 'user' => $f['db_user'], 'pass' => $f['db_pass']];
            if (isset($secrets['LICENSE_PRIVATE_KEY'])) {
                $config['license']['private_key'] = $secrets['LICENSE_PRIVATE_KEY'];
            }
        }
        $written = @file_put_contents(
            ROOT_PATH . '/config/config.php',
            "<?php\nreturn " . var_export($config, true) . ";\n"
        );
        if ($written === false) {
            $fail('Database installed, but config/config.php could not be written. Make /config writable and run the installer again on a fresh database.');
        }
        @chmod(ROOT_PATH . '/config/config.php', 0640);
        file_put_contents(ROOT_PATH . '/config/installed.lock', gmdate('c'));

        flash('success', 'Installation complete. Sign in with the admin account you just created.');
        redirect(Edition::selfHosted() ? 'login' : 'admin/login');
    }

    /** @return array<int, array{label:string, ok:bool, required:bool}> */
    private function requirements(): array
    {
        return [
            ['label' => t('PHP 8.2 or newer (found :v)', ['v' => PHP_VERSION]), 'ok' => PHP_VERSION_ID >= 80200, 'required' => true],
            ['label' => t('mysqli extension'), 'ok' => extension_loaded('mysqli'), 'required' => true],
            ['label' => t('mbstring extension'), 'ok' => extension_loaded('mbstring'), 'required' => true],
            ['label' => t('openssl extension (encrypts mail passwords)'), 'ok' => extension_loaded('openssl'), 'required' => true],
            ['label' => t('imap extension (needed later for the inbox)'), 'ok' => extension_loaded('imap'), 'required' => false],
            ['label' => t('config/ folder is writable'), 'ok' => is_writable(ROOT_PATH . '/config'), 'required' => true],
            ['label' => t('Project folder is writable (the installer saves your passwords in a .env file there)'), 'ok' => is_writable(ROOT_PATH), 'required' => false],
            ['label' => t('storage/ folder is writable'), 'ok' => is_writable(ROOT_PATH . '/storage'), 'required' => true],
        ];
    }
}
