<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Where attachment files live on disk: storage/uploads/{campaigns|inbox}/{accountId}/{32 hex}.
 * Names on disk are random, so a file name can never be used to reach another path. storage/ is not web-accessible.
 */
final class AttachmentStore
{
    public const KINDS = ['campaigns', 'inbox'];
    /** Tests point this somewhere else. */
    public static ?string $root = null;

    private static function base(): string
    {
        return self::$root ?? (defined('ROOT_PATH') ? ROOT_PATH . '/storage/uploads' : dirname(__DIR__, 2) . '/storage/uploads');
    }

    public static function validStoredName(string $s): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $s);
    }

    /** @return ?string absolute path (the file may not exist yet), null for a bad kind or name */
    public static function path(string $kind, int $accountId, string $stored): ?string
    {
        if (!in_array($kind, self::KINDS, true) || $accountId <= 0 || !self::validStoredName($stored)) {
            return null;
        }
        return self::base() . '/' . $kind . '/' . $accountId . '/' . $stored;
    }

    private static function prepare(string $kind, int $accountId): ?string
    {
        if (!in_array($kind, self::KINDS, true) || $accountId <= 0) {
            return null;
        }
        $dir = self::base() . '/' . $kind . '/' . $accountId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        return $dir;
    }

    /** Move a file PHP just received. @return ?string stored name */
    public static function storeUploaded(string $kind, int $accountId, string $tmp): ?string
    {
        $dir = self::prepare($kind, $accountId);
        if ($dir === null || !is_uploaded_file($tmp)) {
            return null;
        }
        $stored = bin2hex(random_bytes(16));
        return @move_uploaded_file($tmp, $dir . '/' . $stored) ? $stored : null;
    }

    /** @return ?string stored name */
    public static function storeBytes(string $kind, int $accountId, string $data): ?string
    {
        $dir = self::prepare($kind, $accountId);
        if ($dir === null) {
            return null;
        }
        $stored = bin2hex(random_bytes(16));
        return @file_put_contents($dir . '/' . $stored, $data, LOCK_EX) === strlen($data) ? $stored : null;
    }

    /** Copy an existing stored file under a new name (used when duplicating a campaign). */
    public static function copy(string $kind, int $accountId, string $stored): ?string
    {
        $from = self::path($kind, $accountId, $stored);
        $dir = self::prepare($kind, $accountId);
        if ($from === null || $dir === null || !is_file($from)) {
            return null;
        }
        $new = bin2hex(random_bytes(16));
        return @copy($from, $dir . '/' . $new) ? $new : null;
    }

    public static function delete(string $kind, int $accountId, string $stored): void
    {
        $p = self::path($kind, $accountId, $stored);
        if ($p !== null && is_file($p)) {
            @unlink($p);
        }
    }

    /** What the file really is, judged from its bytes, never from what the browser claimed. */
    public static function detectMime(string $path, string $name): string
    {
        $mime = '';
        if (function_exists('finfo_open') && ($fi = @finfo_open(FILEINFO_MIME_TYPE))) {
            $mime = (string) @finfo_file($fi, $path);
            finfo_close($fi);
        }
        return preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $mime) ? strtolower($mime) : 'application/octet-stream';
    }
}
