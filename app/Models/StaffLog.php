<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Request;

/** HOSTED EDITION ONLY. What staff did: one line per action, kept even after the person is removed. */
final class StaffLog
{
    public static function log(?array $staff, string $action, ?string $target = null, ?int $targetId = null, ?string $detail = null): void
    {
        try {
            Database::conn()->run(
                'INSERT INTO staff_log (staff_id, staff_name, action, target, target_id, detail, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$staff['id'] ?? null, isset($staff['name']) ? mb_substr((string) $staff['name'], 0, 120) : null, $action, $target, $targetId, $detail !== null ? mb_substr($detail, 0, 500) : null, Request::ip()]
            );
        } catch (\Throwable) {
            // Logging must never break the request.
        }
    }

    public static function recent(int $limit = 100, ?int $staffId = null): array
    {
        $limit = max(1, min(500, $limit));
        return $staffId === null
            ? Database::conn()->all("SELECT * FROM staff_log ORDER BY id DESC LIMIT $limit")
            : Database::conn()->all("SELECT * FROM staff_log WHERE staff_id = ? ORDER BY id DESC LIMIT $limit", [$staffId]);
    }
}
