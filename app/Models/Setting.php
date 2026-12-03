<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

final class Setting
{
    private static ?array $cache = null;
    /** Tests only: keep settings in memory instead of the database. */
    private static ?array $memory = null;

    public static function useMemory(bool $on = true): void
    {
        self::$memory = $on ? [] : null;
    }

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            if (Config::installed()) {
                try {
                    foreach (Database::conn()->all('SELECT setting_key, setting_value FROM system_settings') as $r) {
                        self::$cache[$r['setting_key']] = $r['setting_value'];
                    }
                } catch (\Throwable) {
                    // DB unreachable: fall back to defaults so error pages can still render.
                }
            }
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (self::$memory !== null) {
            return self::$memory[$key] ?? $default;
        }
        $all = self::load();
        return $all[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        if (self::$memory !== null) {
            self::$memory[$key] = $value;
            return;
        }
        Database::conn()->run(
            'INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$key, $value]
        );
        self::$cache = null;
    }
}
