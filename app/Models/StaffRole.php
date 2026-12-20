<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

/** HOSTED EDITION ONLY. */
final class StaffRole extends Model
{
    protected static string $table = 'staff_roles';

    public static function withCounts(): array
    {
        return Database::conn()->all('SELECT r.*, (SELECT COUNT(*) FROM staff s WHERE s.role_id = r.id) AS members FROM staff_roles r ORDER BY r.is_founder DESC, r.name');
    }

    public static function founderId(): ?int
    {
        $v = Database::conn()->value('SELECT id FROM staff_roles WHERE is_founder = 1 LIMIT 1');
        return $v !== null ? (int) $v : null;
    }
}
