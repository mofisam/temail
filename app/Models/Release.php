<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

/** VENDOR ONLY. Versions of the self-hosted package that buyers can download. */
final class Release extends Model
{
    protected static string $table = 'releases';

    public static function dir(): string
    {
        return (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/storage/releases';
    }

    public static function current(): ?array
    {
        return Database::conn()->one('SELECT * FROM releases WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
    }

    public static function all_(): array
    {
        return Database::conn()->all('SELECT * FROM releases ORDER BY id DESC');
    }

    public static function makeCurrent(int $id): void
    {
        $db = Database::conn();
        $db->run('UPDATE releases SET is_current = 0');
        $db->run('UPDATE releases SET is_current = 1 WHERE id = ?', [$id]);
    }

    public static function path(array $r): ?string
    {
        $n = (string) $r['file_name'];
        return preg_match('/^[a-f0-9]{32}\.zip$/', $n) ? self::dir() . '/' . $n : null;
    }
}
