<?php
declare(strict_types=1);

// Run: php tests/env_test.php  (.env parsing, overriding config, writing, and that build leak check sees secrets)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Env;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

$p = Env::parse("# comment\n\nDB_HOST=localhost\nDB_PASS=\"p@ss \\\"w#rd\\\" \\\\ x\"\nexport APP_DEBUG=true\nPAYSTACK_SECRET_KEY='sk_test_abc'\nDB_NAME=temailbox # trailing note\nBROKEN LINE\nDB_USER =root\nEMPTY=\n");
check('plain value', $p['DB_HOST'] === 'localhost');
check('double quotes keep # and escapes', $p['DB_PASS'] === 'p@ss "w#rd" \\ x');
check('export prefix', $p['APP_DEBUG'] === 'true');
check('single quotes', $p['PAYSTACK_SECRET_KEY'] === 'sk_test_abc');
check('unquoted trailing comment stripped', $p['DB_NAME'] === 'temailbox');
check('spaces around = allowed, junk lines skipped', $p['DB_USER'] === 'root' && !isset($p['BROKEN LINE']));

$o = Env::overrides(['DB_PORT' => '3307', 'APP_DEBUG' => 'yes', 'PAYSTACK_SECRET_KEY' => 'sk_live_x', 'DB_HOST' => '', 'UNKNOWN' => 'z']);
check('overrides: port int, debug bool, empty and unknown ignored', $o === ['debug' => true, 'db.port' => 3307, 'paystack.secret_key' => 'sk_live_x']);

// round trip through a real file, then merged over config
$f = sys_get_temp_dir() . '/temailbox_env_' . bin2hex(random_bytes(4));
$vals = ['APP_KEY' => 'base64:AAAA', 'DB_PASS' => "we\"ird\\pass\nline2", 'PAYSTACK_SECRET_KEY' => 'sk_test_zzzzzzzz'];
check('write ok', Env::write($f, $vals));
check('file is not world-readable', (fileperms($f) & 0004) === 0);
check('round trip exact (quotes, backslash, newline)', Env::parse((string) file_get_contents($f)) === $vals);
Env::set($f, ['DB_NAME' => 'x']);
check('set() keeps other keys', Env::parse((string) file_get_contents($f)) === $vals + ['DB_NAME' => 'x']);

$cfgFile = $f . '.php';
file_put_contents($cfgFile, "<?php return ['debug' => false, 'db' => ['host' => 'fromconfig', 'name' => 'cfgname', 'pass' => 'cfgpass'], 'paystack' => ['currency' => 'GHS']];");
Config::load($cfgFile, $f);
check('.env overrides config.php', Config::get('db.pass') === "we\"ird\\pass\nline2" && Config::get('db.name') === 'x' && Config::get('app_key') === 'base64:AAAA');
check('config.php values without an override remain', Config::get('db.host') === 'fromconfig' && Config::get('paystack.currency') === 'GHS');
check('paystack secret reaches the client', Config::get('paystack.secret_key') === 'sk_test_zzzzzzzz' && \App\Services\PaystackClient::configured());

putenv('DB_HOST=realenv');
Config::load($cfgFile, $f);
check('real environment variable beats the file', Config::get('db.host') === 'realenv');
putenv('DB_HOST');
Config::load($cfgFile, null);
check('no .env: config.php alone still works', Config::get('db.host') === 'fromconfig' && Config::get('db.pass') === 'cfgpass');
unlink($f); unlink($cfgFile);

// setup-check wording
$base = ['php_version' => '8.3', 'php_id' => 80300, 'extensions' => [], 'writable' => [], 'https' => true, 'base_url' => 'https://x.co', 'host' => 'x.co', 'debug' => false, 'upload_max' => 1 << 40, 'post_max' => 1 << 40, 'memory' => PHP_INT_MAX, 'cron' => [], 'installer_locked' => true];
$find = static function (array $secrets) use ($base): ?array {
    foreach (\App\Services\Health::evaluate($base + ['secrets' => $secrets]) as $r) { if ($r['label'] === 'Secrets in .env') { return $r; } }
    return null;
};
check('health: ok when secrets only in .env', $find(['env_file' => true, 'in_config' => false, 'world_readable' => false])['status'] === 'ok');
check('health: warns when no .env', $find(['env_file' => false, 'in_config' => true, 'world_readable' => false])['status'] === 'warn');
check('health: warns when config.php still holds secrets', $find(['env_file' => true, 'in_config' => true, 'world_readable' => false])['status'] === 'warn');
check('health: warns when .env is world-readable', $find(['env_file' => true, 'in_config' => false, 'world_readable' => true])['status'] === 'warn');

echo $fail === 0 ? "\nAll env tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
