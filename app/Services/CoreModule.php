<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Core code that self-hosted copies do not ship with. The vendor's license server seals it (signed, then encrypted with a
 * key that only exists for a license bound to this domain and install) and the customer copy downloads it after each
 * accepted license answer. Without a valid license the code is simply not there, so the program cannot send campaigns.
 */
final class CoreModule
{
    /** class => file, relative to the project root. These files are left out of the customer package. */
    public const PROVIDED = ['App\Services\CampaignSender' => 'app/Services/CampaignSender.php'];

    /** Key for one licensed install. @param string $secretB64 vendor private key */
    public static function deriveKey(string $secretB64, string $tokenHash, string $domain, string $instanceId): string
    {
        return base64_encode(hash_hmac('sha256', 'module-key|' . $tokenHash . '|' . strtolower($domain) . '|' . $instanceId, $secretB64, true));
    }

    /** Version of the module the vendor currently serves. */
    public static function version(string $root): string
    {
        $h = [];
        foreach (self::PROVIDED as $f) {
            $h[] = is_file($root . '/' . $f) ? hash_file('sha256', $root . '/' . $f) : '';
        }
        return substr(hash('sha256', implode('|', $h)), 0, 16);
    }

    /** @param array<string,string> $files path => php source @return string base64 blob */
    public static function seal(array $files, string $version, string $licensee, string $secretB64, string $keyB64): string
    {
        $signed = LicenseSigner::sign(['version' => $version, 'licensee' => $licensee, 'files' => $files], $secretB64);
        $key = base64_decode($keyB64, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('Bad module key.');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox(json_encode($signed, JSON_UNESCAPED_SLASHES), $nonce, $key));
    }

    /** @return ?array{version:string,licensee:string,files:array<string,string>} null on a wrong key, tampering, or a bad signature */
    public static function open(string $blob, string $keyB64, string $publicB64): ?array
    {
        $raw = base64_decode($blob, true);
        $key = base64_decode($keyB64, true);
        if ($raw === false || $key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        $env = $plain === false ? null : json_decode($plain, true);
        if (!is_array($env) || !isset($env['payload'], $env['signature'])) {
            return null;
        }
        $d = LicenseSigner::open((string) $env['payload'], (string) $env['signature'], $publicB64);
        return is_array($d) && isset($d['files']) && is_array($d['files']) ? $d : null;
    }

    public static function cachePath(): string
    {
        return (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/storage/core/module.bin';
    }

    /** Autoloader fallback: define a provided class from the cached module. Needs a currently valid license. */
    public static function load(string $class): bool
    {
        if (!isset(self::PROVIDED[$class]) || !is_file(self::cachePath())) {
            return false;
        }
        $key = RemoteLicense::moduleKey();
        if ($key === null) {
            return false;
        }
        $m = self::open((string) file_get_contents(self::cachePath()), $key, RemoteLicense::trustedPublicKey());
        $src = $m['files'][self::PROVIDED[$class]] ?? null;
        if (!is_string($src) || !str_starts_with($src, '<?php')) {
            return false;
        }
        eval('?>' . $src);
        return class_exists($class, false);
    }

    /** Save a freshly downloaded blob if it opens with our key. */
    public static function store(string $blob, string $keyB64, string $publicB64): bool
    {
        if (self::open($blob, $keyB64, $publicB64) === null) {
            return false;
        }
        $f = self::cachePath();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        return @file_put_contents($f, $blob, LOCK_EX) !== false;
    }
}
