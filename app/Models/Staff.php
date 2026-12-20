<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

/** HOSTED EDITION ONLY. A member of the vendor's staff. Not the same thing as a customer account (User). */
final class Staff extends Model
{
    protected static string $table = 'staff';

    public static function findByEmail(string $email): ?array
    {
        return Database::conn()->one('SELECT * FROM staff WHERE email = ? LIMIT 1', [strtolower(trim($email))]);
    }

    /** Every staff row with the role's name and founder flag. */
    public static function withRoles(): array
    {
        return Database::conn()->all('SELECT s.id, s.name, s.email, s.status, s.last_login_at, s.totp_secret_enc IS NOT NULL AS has_2fa, s.must_change_password, s.role_id, r.name AS role_name, r.is_founder FROM staff s JOIN staff_roles r ON r.id = s.role_id ORDER BY s.id');
    }
}
