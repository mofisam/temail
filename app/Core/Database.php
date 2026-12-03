<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Thin mysqli wrapper. Every query goes through prepared statements.
 * Never concatenate user input into $sql; pass it in $params.
 */
final class Database
{
    private static ?Database $instance = null;
    private \mysqli $db;
    private int $depth = 0;

    private function __construct()
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $c = Config::get('db', []);
        $this->db = new \mysqli(
            (string) ($c['host'] ?? 'localhost'),
            (string) ($c['user'] ?? ''),
            (string) ($c['pass'] ?? ''),
            (string) ($c['name'] ?? ''),
            (int) ($c['port'] ?? 3306)
        );
        $this->db->set_charset('utf8mb4');
        $this->db->query("SET time_zone = '+00:00'");
    }

    public static function conn(): self
    {
        return self::$instance ??= new self();
    }

    public function raw(): \mysqli
    {
        return $this->db;
    }

    private function prepare(string $sql, array $params): \mysqli_stmt
    {
        $stmt = $this->db->prepare($sql);
        if ($params) {
            $types = '';
            $values = [];
            foreach ($params as $p) {
                if (is_bool($p)) {
                    $p = (int) $p;
                }
                $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
                $values[] = $p;
            }
            $stmt->bind_param($types, ...$values);
        }
        $stmt->execute();
        return $stmt;
    }

    /** @return array<int, array<string, mixed>> */
    public function all(string $sql, array $params = []): array
    {
        $stmt = $this->prepare($sql, $params);
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function one(string $sql, array $params = []): ?array
    {
        $stmt = $this->prepare($sql, $params);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->one($sql, $params);
        return $row ? reset($row) : null;
    }

    /** Execute INSERT/UPDATE/DELETE. Returns affected rows. */
    public function run(string $sql, array $params = []): int
    {
        $stmt = $this->prepare($sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public function insertId(): int
    {
        return (int) $this->db->insert_id;
    }

    // Nestable transactions: only the outermost begin/commit touches MySQL.
    public function begin(): void
    {
        if ($this->depth++ === 0) {
            $this->db->begin_transaction();
        }
    }

    public function commit(): void
    {
        if ($this->depth > 0 && --$this->depth === 0) {
            $this->db->commit();
        }
    }

    public function rollback(): void
    {
        if ($this->depth > 0) {
            $this->depth = 0;
            $this->db->rollback();
        }
    }
}
