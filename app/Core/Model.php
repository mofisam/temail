<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Minimal active-record helpers. Rows are plain associative arrays.
 * Column names in $data / $where keys must come from developer code, never from user input.
 */
abstract class Model
{
    protected static string $table = '';

    protected static function db(): Database
    {
        return Database::conn();
    }

    public static function find(int $id): ?array
    {
        return static::db()->one('SELECT * FROM `' . static::$table . '` WHERE id = ? LIMIT 1', [$id]);
    }

    /** @param string $orderBy trusted constant, e.g. "id DESC" */
    public static function all(string $orderBy = 'id DESC'): array
    {
        return static::db()->all('SELECT * FROM `' . static::$table . '` ORDER BY ' . $orderBy);
    }

    public static function where(array $where, string $orderBy = 'id DESC'): array
    {
        [$clause, $params] = self::clause($where);
        return static::db()->all('SELECT * FROM `' . static::$table . '`' . $clause . ' ORDER BY ' . $orderBy, $params);
    }

    public static function firstWhere(array $where): ?array
    {
        [$clause, $params] = self::clause($where);
        return static::db()->one('SELECT * FROM `' . static::$table . '`' . $clause . ' LIMIT 1', $params);
    }

    public static function count(array $where = []): int
    {
        [$clause, $params] = self::clause($where);
        return (int) static::db()->value('SELECT COUNT(*) FROM `' . static::$table . '`' . $clause, $params);
    }

    public static function insert(array $data): int
    {
        $cols = implode('`, `', array_keys($data));
        $marks = implode(', ', array_fill(0, count($data), '?'));
        static::db()->run('INSERT INTO `' . static::$table . '` (`' . $cols . '`) VALUES (' . $marks . ')', array_values($data));
        return static::db()->insertId();
    }

    public static function update(int $id, array $data): int
    {
        $set = implode(', ', array_map(static fn($c) => '`' . $c . '` = ?', array_keys($data)));
        $params = array_values($data);
        $params[] = $id;
        return static::db()->run('UPDATE `' . static::$table . '` SET ' . $set . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): int
    {
        return static::db()->run('DELETE FROM `' . static::$table . '` WHERE id = ?', [$id]);
    }

    private static function clause(array $where): array
    {
        if (!$where) {
            return ['', []];
        }
        $parts = [];
        $params = [];
        foreach ($where as $col => $val) {
            if ($val === null) {
                $parts[] = '`' . $col . '` IS NULL';
            } else {
                $parts[] = '`' . $col . '` = ?';
                $params[] = $val;
            }
        }
        return [' WHERE ' . implode(' AND ', $parts), $params];
    }
}
