<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class User extends Model
{
    protected static string $table = 'users';

    public static function findByEmail(string $email): ?array
    {
        return static::db()->one('SELECT * FROM users WHERE email = ? LIMIT 1', [strtolower($email)]);
    }

    /** Users list for the admin screen, with their license summary. */
    public static function listWithLicense(): array
    {
        return static::db()->all(
            'SELECT u.id, u.name, u.email, u.company, u.role, u.status, u.owner_id, u.last_login_at, u.created_at,
                    o.name AS owner_name, o.email AS owner_email, o.company AS owner_company,
                    (SELECT COUNT(*) FROM users m WHERE m.owner_id = u.id) AS team_count,
                    t.token_hint, t.status AS token_status, t.expires_at, p.name AS plan_name
               FROM users u
          LEFT JOIN users o ON o.id = u.owner_id
          LEFT JOIN license_tokens t ON t.id = COALESCE(u.license_token_id, o.license_token_id)
          LEFT JOIN plans p ON p.id = t.plan_id
           ORDER BY u.id DESC'
        );
    }
}
