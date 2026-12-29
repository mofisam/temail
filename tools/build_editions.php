<?php
declare(strict_types=1);

// Run on the VENDOR (hosted) site, from the command line, to make the two packages:
//
//     php tools/build_editions.php --server=https://your-site.com [--out=/path/to/folder]
//
//   temailbox-hosted.zip      your own site (everything, including the license server and vendor admin)
//   temailbox-selfhosted.zip  what customers get: no vendor admin, no token or plan code, no license server, no tests;
//                             it holds your server address and PUBLIC key only (never the private key)
//
// The public key is read from config/config.php ('license.public_key'); make it first with tools/make_license_keys.php.
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
$opts = getopt('', ['server:', 'out::']);
$server = rtrim((string) ($opts['server'] ?? ''), '/');
$out = rtrim((string) ($opts['out'] ?? $root . '/dist'), '/');
if (!preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._/-]*)?$#i', $server)) {
    fwrite(STDERR, "Give your site's address: --server=https://your-site.com (https is required)\n");
    exit(1);
}
$cfgFile = $root . '/config/config.php';
$cfg = is_file($cfgFile) ? require $cfgFile : [];
// Secrets live in .env (see app/Core/Env.php); they are merged over config.php exactly as the app does at run time.
require_once $root . '/app/Core/Env.php';
foreach (\App\Core\Env::overrides(\App\Core\Env::read($root . '/.env')) as $dotted => $val) {
    $ref = &$cfg;
    foreach (explode('.', $dotted) as $seg) {
        if (!isset($ref[$seg]) || !is_array($ref[$seg])) {
            $ref[$seg] = [];
        }
        $ref = &$ref[$seg];
    }
    $ref = $val;
    unset($ref);
}
$public = (string) ($cfg['license']['public_key'] ?? '');
if ($public === '') {
    fwrite(STDERR, "No license public key found. Run: php tools/make_license_keys.php --write\n");
    exit(1);
}

/** Files and folders that exist only on the vendor's site. */
const VENDOR_ONLY = [
    'app/Controllers/Admin', 'app/Views/admin', 'app/Middleware/StaffMiddleware.php', 'app/Controllers/StaffAuthController.php', 'app/Core/AdminController.php', 'app/Services/StaffRules.php', 'app/Services/StaffAuth.php', 'app/Services/SchemaSplit.php', 'app/Models/Staff.php', 'app/Models/StaffRole.php', 'app/Models/StaffLog.php', 'app/Views/layouts/admin.php', 'app/Services/CampaignSender.php', 'app/Services/ContactRules.php', 'app/Models/ContactMessage.php', 'app/Controllers/ContactPageController.php', 'app/Views/contact',
    'app/Controllers/LicenseServerController.php', 'app/Services/LicenseServer.php', 'app/Services/InstallationRules.php', 'app/Services/HostedLicense.php',
    'app/Models/LicenseToken.php', 'app/Models/Plan.php',
    'app/Controllers/BuyController.php', 'app/Controllers/RenewController.php', 'app/Controllers/PaystackWebhookController.php', 'app/Views/buy',
    'app/Services/PaymentService.php', 'app/Services/VendorMail.php', 'app/Services/LicenseNotices.php', 'cron/renewal_reminders.php', 'app/Services/PaymentRules.php', 'app/Services/PlatformStatus.php', 'app/Services/CouponRules.php', 'app/Models/Coupon.php', 'app/Services/PaystackClient.php',
    'tools', 'tests', 'dist', '.env', 'config/config.php', 'config/installed.lock', 'config/config.php.bak', 'storage/logs', 'storage/uploads',
    'app/Services/PlanTerms.php', 'app/Models/PlanTerm.php', 'app/Services/ReleaseRules.php', 'app/Models/Release.php', 'app/Controllers/DownloadController.php', 'storage/releases',
];

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "The PHP zip extension is required.\n");
    exit(1);
}
@mkdir($out, 0775, true);

/** @return string[] relative paths of all files */
function listFiles(string $root): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $files[] = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        }
    }
    sort($files);
    return $files;
}
function vendorOnly(string $rel): bool
{
    foreach (VENDOR_ONLY as $v) {
        if ($rel === $v || str_starts_with($rel, $v . '/')) {
            return true;
        }
    }
    return false;
}
function neverShip(string $rel): bool
{
    foreach (['.env', 'config/config.php', 'config/installed.lock', 'config/config.php.bak', 'storage/logs/', 'storage/uploads/', 'storage/releases/', 'dist/'] as $v) {
        if ($rel === rtrim($v, '/') || str_starts_with($rel, $v)) {
            return true;
        }
    }
    return false;
}

$files = listFiles($root);
require_once $root . '/app/Services/Migrator.php';
require_once $root . '/app/Services/SchemaSplit.php';
use App\Services\SchemaSplit;
$generatedSql = [];

// ---- hosted package
$hosted = $out . '/temailbox-hosted.zip';
@unlink($hosted);
$z = new ZipArchive();
$z->open($hosted, ZipArchive::CREATE);
foreach ($files as $rel) {
    if (!neverShip($rel)) {
        $z->addFile($root . '/' . $rel, 'temailbox/' . $rel);
    }
}
$z->close();

// ---- self-hosted package
$self = $out . '/temailbox-selfhosted.zip';
@unlink($self);
$z = new ZipArchive();
$z->open($self, ZipArchive::CREATE);
$n = 0;
foreach ($files as $rel) {
    if (vendorOnly($rel) || neverShip($rel) || $rel === 'app/edition.php') {
        continue;
    }
    if ($rel === 'database/schema.sql' || preg_match('#^database/migrations/[^/]+\.sql$#', $rel)) {
        // The customer's database is not the vendor's: no plans, payments, tokens or staff tables.
        $sql = $rel === 'database/schema.sql' ? SchemaSplit::customerSchema((string) file_get_contents($root . '/' . $rel)) : SchemaSplit::customerMigration((string) file_get_contents($root . '/' . $rel));
        $generatedSql[$rel] = $sql;
        $z->addFromString('temailbox/' . $rel, $sql);
    } else {
        $z->addFile($root . '/' . $rel, 'temailbox/' . $rel);
    }
    $n++;
}
$editionPhp = "<?php\nreturn 'selfhosted';\n";
$z->addFromString('temailbox/app/edition.php', $editionPhp);
// Server address and public key are written into program code, so changing them is a file change the integrity check reports.
$anchorPhp = "<?php\n// Do not edit: this is where the license is checked. Changing it is reported to the vendor.\nreturn " . var_export(['server' => $server, 'public_key' => $public], true) . ";\n";
$z->addFromString('temailbox/app/license_anchor.php', $anchorPhp);
$licServerPhp = "<?php\n// Where this copy checks its license. Do not edit.\nreturn " . var_export(['server' => $server, 'public_key' => $public], true) . ";\n";
$z->addFromString('temailbox/config/license_server.php', $licServerPhp);
$z->addEmptyDir('temailbox/storage/logs');
$z->addEmptyDir('temailbox/storage/uploads');

// Signed list of every program file (see IntegrityService). Built from the exact bytes going into the zip.
require_once $root . '/app/Services/LicenseSigner.php';
require_once $root . '/app/Services/IntegrityService.php';
$hashes = [];
$generated = ['app/edition.php', 'app/license_anchor.php', 'config/license_server.php'];
foreach ($files as $rel) { // the files added from disk, hashed from disk (a zip being written cannot be read back)
    if (vendorOnly($rel) || neverShip($rel) || in_array($rel, $generated, true) || !\App\Services\IntegrityService::counts($rel)) {
        continue;
    }
    foreach (\App\Services\IntegrityService::ROOTS as $rt) {
        if ($rel === $rt || str_starts_with($rel, $rt . '/')) {
            $hashes[$rel] = isset($generatedSql[$rel]) ? hash('sha256', $generatedSql[$rel]) : hash_file('sha256', $root . '/' . $rel);
            break;
        }
    }
}
$hashes['app/edition.php'] = hash('sha256', $editionPhp);
$hashes['app/license_anchor.php'] = hash('sha256', $anchorPhp);
$hashes['config/license_server.php'] = hash('sha256', $licServerPhp);
ksort($hashes);
$version = (string) (require $root . '/app/version.php');
$z->addFromString('temailbox/' . \App\Services\IntegrityService::MANIFEST, \App\Services\IntegrityService::buildManifest($hashes, $version, (string) ($cfg['license']['private_key'] ?? '')));
$z->close();

// ---- safety check: nothing secret or vendor-only may be in the customer package
$secretValues = [];
foreach (['license private key' => $cfg['license']['private_key'] ?? '', 'app key' => $cfg['app_key'] ?? '', 'database password' => $cfg['db']['pass'] ?? '', 'Paystack key' => $cfg['paystack']['secret_key'] ?? ''] as $label => $val) {
    if (is_string($val) && strlen($val) >= 8) {
        $secretValues[$label] = $val;
    }
}
$bad = [];
$zz = new ZipArchive();
$zz->open($self);
for ($i = 0; $i < $zz->numFiles; $i++) {
    $name = (string) $zz->getNameIndex($i);
    $rel = substr($name, strlen('temailbox/'));
    if (vendorOnly($rel) && !str_ends_with($name, '/')) {
        $bad[] = $name;
    }
    if (!str_ends_with($name, '/') && $name !== 'temailbox/config/config.sample.php') {
        $c = (string) $zz->getFromIndex($i);
        if (str_ends_with($name, '.sql')) {
            foreach (SchemaSplit::VENDOR_TABLES as $t) {
                if (preg_match('/\b(CREATE|ALTER|INSERT\s+(IGNORE\s+)?INTO|DROP)\s+(TABLE\s+)?(IF\s+(NOT\s+)?EXISTS\s+)?`?' . $t . '`?\b/i', $c) || str_contains($c, 'license_token_id')) {
                    $bad[] = $name . " (touches the vendor table {$t})";
                }
            }
        }
        foreach ($secretValues as $label => $val) {
            if (str_contains($c, $val)) {
                $bad[] = $name . " (contains your {$label})";
            }
        }
    }
}
$zz->close();
if ($bad) {
    @unlink($self);
    fwrite(STDERR, "Build stopped; the customer package would contain:\n  " . implode("\n  ", $bad) . "\n");
    exit(1);
}
echo "Built:\n  {$hosted}\n  {$self}  ({$n} files; license server {$server})\n";
