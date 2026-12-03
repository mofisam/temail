<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SignupForm extends Model
{
    protected static string $table = 'signup_forms';

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    public static function byKey(string $key): ?array
    {
        return preg_match('/^[a-f0-9]{32}$/', $key) ? static::firstWhere(['public_key' => $key]) : null;
    }

    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** Forms with their group name and how many people joined through them. */
    public static function listFor(int $accountId): array
    {
        return static::db()->all(
            "SELECT f.*, g.name AS group_name,
                    (SELECT COUNT(*) FROM contacts c JOIN contact_group_members m ON m.contact_id = c.id
                      WHERE m.group_id = f.group_id AND c.source = 'form' AND c.status = 'subscribed') AS joined,
                    (SELECT COUNT(*) FROM contacts c WHERE c.user_id = f.user_id AND c.status = 'pending' AND c.source = 'form') AS waiting
               FROM signup_forms f JOIN contact_groups g ON g.id = f.group_id
              WHERE f.user_id = ? ORDER BY f.created_at DESC",
            [$accountId]
        );
    }
}
