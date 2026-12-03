<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Request;

final class ActivityLog
{
    public static function log(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $detail = null): void
    {
        try {
            Database::conn()->run(
                'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, ip_address, detail) VALUES (?, ?, ?, ?, ?, ?)',
                [$userId, $action, $entityType, $entityId, Request::ip(), $detail !== null ? mb_substr($detail, 0, 500) : null]
            );
        } catch (\Throwable) {
            // Logging must never break the request.
        }
    }
}
