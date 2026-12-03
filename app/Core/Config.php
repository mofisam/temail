<?php
declare(strict_types=1);

namespace App\Core;

final class Config
{
    private static array $items = [];

    /** config/config.php first, then .env and real environment variables on top of it (secrets belong there). */
    public static function load(string $file, ?string $envFile = null): void
    {
        if (is_file($file)) {
            $data = require $file;
            self::$items = is_array($data) ? $data : [];
        }
        foreach (Env::overrides(Env::read($envFile)) as $key => $value) {
            self::set($key, $value);
        }
    }

    /** Dotted lookup: Config::get('db.host', 'localhost') */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    /** Runtime override (used by tests and CLI scripts). Not persisted. */
    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    public static function installed(): bool
    {
        return is_file(ROOT_PATH . '/config/installed.lock');
    }
}
