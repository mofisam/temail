<?php
declare(strict_types=1);

namespace App\Services;

/** Limits and checks for files people attach to campaigns and outgoing messages. Pure: no database, no disk writes. */
final class AttachmentRules
{
    public const MAX_FILES = 5;
    public const MAX_FILE_BYTES = 5 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 10 * 1024 * 1024;
    /** Received attachments larger than this are listed but not kept. */
    public const MAX_INBOUND_BYTES = 10 * 1024 * 1024;
    public const MAX_INBOUND_TOTAL = 25 * 1024 * 1024;

    /** Mail providers reject these, and they are the usual way malware travels. */
    private const BLOCKED = [
        'exe', 'bat', 'cmd', 'com', 'scr', 'pif', 'msi', 'msp', 'js', 'jse', 'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'psm1',
        'jar', 'dll', 'lnk', 'hta', 'cpl', 'reg', 'apk', 'app', 'sh', 'bin', 'gadget', 'inf', 'scf', 'chm', 'iso', 'vhd',
    ];
    /** Shown with a warning when received. */
    private const RISKY = ['exe', 'bat', 'cmd', 'com', 'scr', 'pif', 'msi', 'js', 'jse', 'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'jar', 'dll', 'lnk', 'hta', 'cpl', 'reg', 'apk', 'sh', 'docm', 'xlsm', 'pptm', 'iso', 'html', 'htm', 'svg'];

    /**
     * Turn PHP's $_FILES entry for a multiple-file input into a plain list, dropping empty slots.
     * @param mixed $f $_FILES['attachments'] (or null)
     * @return array<int,array{name:string,tmp:string,error:int,size:int}>
     */
    public static function normalize(mixed $f): array
    {
        if (!is_array($f) || !isset($f['name'])) {
            return [];
        }
        $out = [];
        if (is_array($f['name'])) {
            foreach ($f['name'] as $i => $name) {
                $out[] = ['name' => (string) $name, 'tmp' => (string) ($f['tmp_name'][$i] ?? ''), 'error' => (int) ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE), 'size' => (int) ($f['size'][$i] ?? 0)];
            }
        } else {
            $out[] = ['name' => (string) $f['name'], 'tmp' => (string) ($f['tmp_name'] ?? ''), 'error' => (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE), 'size' => (int) ($f['size'] ?? 0)];
        }
        return array_values(array_filter($out, static fn($x) => $x['error'] !== UPLOAD_ERR_NO_FILE));
    }

    /** A safe display/download file name: no paths, quotes or control characters, at most 120 characters. */
    public static function cleanName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]+/u', '', $name) ?? '';
        $name = trim($name, " .\t");
        if ($name === '') {
            return 'file';
        }
        if (mb_strlen($name) > 120) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $ext = $ext !== '' && strlen($ext) <= 10 ? '.' . $ext : '';
            $name = mb_substr($name, 0, 120 - strlen($ext)) . $ext;
        }
        return $name;
    }

    public static function extension(string $name): string
    {
        return strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function isBlocked(string $name): bool
    {
        return in_array(self::extension($name), self::BLOCKED, true);
    }

    public static function isRisky(string $name): bool
    {
        return in_array(self::extension($name), self::RISKY, true) || self::isBlocked($name);
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB';
        }
        if ($bytes >= 1024) {
            return (int) round($bytes / 1024) . ' KB';
        }
        return $bytes . ' B';
    }

    public static function uploadError(int $code, string $name): ?string
    {
        return match ($code) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "\"{$name}\" is bigger than this server allows. The limit is " . self::humanSize(self::MAX_FILE_BYTES) . ' per file; your host\'s upload_max_filesize may be lower.',
            UPLOAD_ERR_PARTIAL => "\"{$name}\" was only partly uploaded. Try again.",
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => "The server could not save \"{$name}\". Ask your host to check the PHP upload settings.",
            default => "\"{$name}\" could not be uploaded.",
        };
    }

    /**
     * Check a batch of new uploads against the limits.
     * @param array<int,array{name:string,tmp:string,error:int,size:int}> $files from normalize()
     * @param int $haveCount files already attached, $haveBytes their total size
     * @return ?string an error message for the person, or null when everything is fine
     */
    public static function validate(array $files, int $haveCount = 0, int $haveBytes = 0): ?string
    {
        if ($haveCount + count($files) > self::MAX_FILES) {
            return 'You can attach at most ' . self::MAX_FILES . ' files.';
        }
        $total = $haveBytes;
        foreach ($files as $f) {
            $name = self::cleanName($f['name']);
            if (($e = self::uploadError($f['error'], $name)) !== null) {
                return $e;
            }
            if ($f['size'] <= 0) {
                return "\"{$name}\" is empty.";
            }
            if ($f['size'] > self::MAX_FILE_BYTES) {
                return "\"{$name}\" is " . self::humanSize($f['size']) . '. Each file can be at most ' . self::humanSize(self::MAX_FILE_BYTES) . '.';
            }
            if (self::isBlocked($name)) {
                return "\"{$name}\" is a type of file that mail providers block (." . self::extension($name) . '). Put it in a .zip, or share a download link instead.';
            }
            $total += $f['size'];
        }
        if ($total > self::MAX_TOTAL_BYTES) {
            return 'Attachments together can be at most ' . self::humanSize(self::MAX_TOTAL_BYTES) . '. Share large files as a download link instead.';
        }
        return null;
    }

    /** Content-Disposition value that forces a download and survives non-ASCII names. */
    public static function disposition(string $name): string
    {
        $name = self::cleanName($name);
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: 'file';
        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }
}
