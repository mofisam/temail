<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;

/**
 * Applies the numbered files in database/migrations/ once each, in order, and remembers which are done (table
 * schema_migrations). Safe to run on installs that applied some files by hand: "already exists" errors count as done.
 * The splitting and ordering rules are pure and tested; the database part has not been run against real MySQL.
 */
final class Migrator
{
    /** MySQL/MariaDB errors that mean "this change is already in the database". */
    private const ALREADY = [1050 /* table exists */, 1060 /* duplicate column */, 1061 /* duplicate key name */, 1068 /* multiple primary key */, 1826 /* duplicate foreign key name */];

    public static function appVersion(): string
    {
        $f = dirname(__DIR__) . '/version.php';
        $v = is_file($f) ? require $f : '0.0.0';
        return is_string($v) && preg_match('/^\d+\.\d+\.\d+$/', $v) ? $v : '0.0.0';
    }

    public static function dir(): string
    {
        return (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/database/migrations';
    }

    /** @return string[] file names such as "004_inbox.sql", in order */
    public static function files(?string $dir = null): array
    {
        $out = [];
        foreach (glob(($dir ?? self::dir()) . '/*.sql') ?: [] as $p) {
            $n = basename($p);
            if (preg_match('/^\d{3}_[a-z0-9_]+\.sql$/', $n)) {
                $out[] = $n;
            }
        }
        sort($out, SORT_STRING);
        return $out;
    }

    /** @param string[] $files @param string[] $applied @return string[] */
    public static function pending(array $files, array $applied): array
    {
        return array_values(array_diff($files, $applied));
    }

    public static function isAlreadyApplied(int $errno): bool
    {
        return in_array($errno, self::ALREADY, true);
    }

    /**
     * Split a SQL file into statements. Understands quotes, backticks and comments, so a ";" or "--" inside a string
     * is left alone. @return string[]
     */
    public static function splitStatements(string $sql): array
    {
        $out = [];
        $cur = '';
        $n = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $n; $i++) {
            $c = $sql[$i];
            $next = $i + 1 < $n ? $sql[$i + 1] : '';
            if ($quote !== null) {
                $cur .= $c;
                if ($c === '\\' && $quote !== '`' && $i + 1 < $n) {
                    $cur .= $sql[++$i];
                } elseif ($c === $quote) {
                    if ($next === $quote) { // doubled quote inside a string
                        $cur .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $cur .= $c;
            } elseif (($c === '-' && $next === '-' && ($i + 2 >= $n || ctype_space($sql[$i + 2]))) || $c === '#') {
                while ($i < $n && $sql[$i] !== "\n") {
                    $i++;
                }
                $cur .= "\n";
            } elseif ($c === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $n : $end + 1;
                $cur .= ' ';
            } elseif ($c === ';') {
                if (trim($cur) !== '') {
                    $out[] = trim($cur);
                }
                $cur = '';
            } else {
                $cur .= $c;
            }
        }
        if (trim($cur) !== '') {
            $out[] = trim($cur);
        }
        return $out;
    }

    // ------------------------------------------------------------------ database side

    public static function ensureTable(): void
    {
        Database::conn()->raw()->query(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                filename   VARCHAR(100) NOT NULL PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );
    }

    /** @return string[] */
    public static function applied(): array
    {
        self::ensureTable();
        return array_map(static fn($r) => (string) $r['filename'], Database::conn()->all('SELECT filename FROM schema_migrations'));
    }

    /** @return string[] */
    public static function pendingNow(): array
    {
        return self::pending(self::files(), self::applied());
    }

    /** True when the files on disk are newer than what the database has recorded (cheap: no query besides the cached settings). */
    public static function updateNeeded(): bool
    {
        $files = self::files();
        return $files !== [] && end($files) > (string) Setting::get('schema_version', '');
    }

    /** @return array{done:string[],skipped:int,error:?string} */
    public static function run(): array
    {
        $res = ['done' => [], 'skipped' => 0, 'error' => null];
        $db = Database::conn();
        $raw = $db->raw();
        self::ensureTable();
        $lock = $db->value("SELECT GET_LOCK('temailbox_migrate', 0)");
        if ((int) $lock !== 1) {
            $res['error'] = 'Another update is already running. Wait a minute and try again.';
            return $res;
        }
        try {
            foreach (self::pending(self::files(), self::applied()) as $file) {
                $sql = (string) file_get_contents(self::dir() . '/' . $file);
                foreach (self::splitStatements($sql) as $stmt) {
                    try {
                        $raw->query($stmt);
                    } catch (\mysqli_sql_exception $e) {
                        if (self::isAlreadyApplied((int) $e->getCode())) {
                            $res['skipped']++;
                            continue;
                        }
                        $res['error'] = $file . ': ' . $e->getMessage();
                        return $res;
                    }
                }
                $db->run('INSERT IGNORE INTO schema_migrations (filename) VALUES (?)', [$file]);
                $res['done'][] = $file;
            }
            $files = self::files();
            if ($files) {
                Setting::set('schema_version', end($files));
            }
        } finally {
            $db->value("SELECT RELEASE_LOCK('temailbox_migrate')");
        }
        return $res;
    }

    /** Used by the installer: a fresh database already has every change, so mark all files as applied. */
    public static function recordAll(\mysqli $db): void
    {
        $db->query('CREATE TABLE IF NOT EXISTS schema_migrations (filename VARCHAR(100) NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $files = self::files();
        $ins = $db->prepare('INSERT IGNORE INTO schema_migrations (filename) VALUES (?)');
        foreach ($files as $f) {
            $ins->bind_param('s', $f);
            $ins->execute();
        }
        $ins->close();
        if ($files) {
            $v = end($files);
            $set = $db->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (\'schema_version\', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            $set->bind_param('s', $v);
            $set->execute();
            $set->close();
        }
    }
}
