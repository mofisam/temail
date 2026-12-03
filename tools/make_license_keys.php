<?php
declare(strict_types=1);

// Run on the VENDOR (hosted) site, from the command line:
//
//     php tools/make_license_keys.php            show a new key pair (nothing is changed)
//     php tools/make_license_keys.php --write    make a pair if there is none: private key to .env, public key to config/config.php
//
// The PRIVATE key signs license answers and must never leave your server. The PUBLIC key is built into the customer
// package by tools/build_editions.php. Changing keys later locks out every installed customer copy, so make them once.
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Env;
use App\Services\LicenseSigner;

$write = in_array('--write', $argv, true);
$cfgFile = ROOT_PATH . '/config/config.php';

if ($write) {
    $envFile = ROOT_PATH . '/.env';
    if (!is_file($cfgFile)) {
        fwrite(STDERR, "config/config.php not found. Install first.\n");
        exit(1);
    }
    if (Config::get('license.private_key')) {
        fwrite(STDERR, "A license key pair already exists. Not changing it (that would lock out installed customers).\n");
        echo "Public key: " . Config::get('license.public_key', '(missing)') . "\n";
        exit(1);
    }
    $kp = LicenseSigner::generateKeyPair();
    // The private key is a secret: it goes in .env. The public key is not secret and goes in config/config.php.
    if (!Env::set($envFile, ['LICENSE_PRIVATE_KEY' => $kp['secret']])) {
        fwrite(STDERR, "Could not write .env in the project folder. Make it writable and run this again.\n");
        exit(1);
    }
    $cfg = require $cfgFile;
    $cfg['license'] = ($cfg['license'] ?? []);
    $cfg['license']['public_key'] = $kp['public'];
    copy($cfgFile, $cfgFile . '.bak');
    file_put_contents($cfgFile, "<?php\nreturn " . var_export($cfg, true) . ";\n");
    @chmod($cfgFile, 0640);
    echo "Private key saved to .env (LICENSE_PRIVATE_KEY). Public key saved to config/config.php.\nPublic key: {$kp['public']}\n";
    exit(0);
}
$kp = LicenseSigner::generateKeyPair();
echo "Add to .env on the hosted site:\n\n    LICENSE_PRIVATE_KEY=\"{$kp['secret']}\"\n\nand to the 'license' array in config/config.php:\n\n    'public_key' => '{$kp['public']}',\n";
