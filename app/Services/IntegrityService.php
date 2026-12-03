<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * SELF-HOSTED EDITION. The vendor signs a list of every program file (SHA-256) when the customer package is built.
 * This service re-hashes the files on the customer's server and reports which ones differ. The report travels to the
 * vendor with every license check, so tampering is visible to you even though PHP source can never be made tamper-proof.
 */
final class IntegrityService
{
    public const MANIFEST = 'app/integrity.json';
    /** Folders that are hashed. Uploads, logs and config/config.php change on the customer's side by design. */
    public const ROOTS = ['app', 'public', 'cron', 'database', 'config/config.sample.php', 'config/license_server.php'];
    public const SKIP = ['app/integrity.json'];
    /** Only program files are hashed. Server settings customers may legitimately tune (.htaccess, .user.ini) are not. */
    public const EXT = ['php', 'js', 'css', 'sql'];

    public static function counts(string $rel): bool
    {
        return in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), self::EXT, true) && !in_array($rel, self::SKIP, true);
    }

    // ------------------------------------------------------------------ pure rules (tested)

    /**
     * @param array<string,string> $expected path => sha256 from the signed manifest
     * @param array<string,string> $actual   path => sha256 found on disk
     * @return array{status:string,modified:string[],missing:string[],added:string[]}
     */
    public static function compare(array $expected, array $actual): array
    {
        $modified = $missing = $added = [];
        foreach ($expected as $path => $hash) {
            if (!isset($actual[$path])) {
                $missing[] = $path;
            } elseif (!hash_equals($hash, $actual[$path])) {
                $modified[] = $path;
            }
        }
        foreach ($actual as $path => $_) {
            if (!isset($expected[$path]) && str_ends_with($path, '.php')) {
                $added[] = $path;
            }
        }
        sort($modified);
        sort($missing);
        sort($added);
        return ['status' => ($modified || $missing || $added) ? 'modified' : 'ok', 'modified' => $modified, 'missing' => $missing, 'added' => $added];
    }

    /** Short text for the license request and the vendor's Installations page. */
    public static function summary(array $result): array
    {
        $files = array_merge($result['modified'] ?? [], $result['missing'] ?? [], $result['added'] ?? []);
        return [
            'status' => (string) ($result['status'] ?? 'unreported'),
            'count'  => count($files),
            'files'  => array_slice(array_map(static fn($f) => substr((string) $f, 0, 80), $files), 0, 8),
        ];
    }

    // ------------------------------------------------------------------ disk work

    /** @return array<string,string> path => sha256 for every file under the hashed roots */
    public static function hashTree(string $root): array
    {
        $out = [];
        foreach (self::ROOTS as $r) {
            $p = $root . '/' . $r;
            if (is_file($p)) {
                if (self::counts($r)) {
                    $out[$r] = hash_file('sha256', $p);
                }
                continue;
            }
            if (!is_dir($p)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
                    if (self::counts($rel)) {
                        $out[$rel] = hash_file('sha256', $f->getPathname());
                    }
                }
            }
        }
        ksort($out);
        return $out;
    }

    /** Build step (vendor side): the signed manifest text to put in app/integrity.json. */
    public static function buildManifest(array $hashes, string $version, string $secretB64): string
    {
        $signed = LicenseSigner::sign(['v' => 1, 'version' => $version, 'built_at' => gmdate('c'), 'files' => $hashes], $secretB64);
        return json_encode($signed, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** Scan this installation against its signed manifest. Never throws. @return array{status:string,modified:string[],missing:string[],added:string[]} */
    public static function scan(?string $root = null, ?string $publicKey = null): array
    {
        $root ??= defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $none = ['modified' => [], 'missing' => [], 'added' => []];
        try {
            $raw = @file_get_contents($root . '/' . self::MANIFEST);
            $m = $raw !== false ? json_decode($raw, true) : null;
            if (!is_array($m) || !isset($m['payload'], $m['signature'])) {
                return ['status' => 'no_manifest'] + $none;
            }
            $pub = $publicKey ?? RemoteLicense::trustedPublicKey();
            $p = LicenseSigner::open((string) $m['payload'], (string) $m['signature'], $pub);
            if ($p === null || !is_array($p['files'] ?? null)) {
                return ['status' => 'bad_signature'] + $none;
            }
            return self::compare($p['files'], self::hashTree($root));
        } catch (\Throwable $e) {
            return ['status' => 'unreadable'] + $none;
        }
    }
}
