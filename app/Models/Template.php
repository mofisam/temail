<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Template extends Model
{
    protected static string $table = 'templates';

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    public static function forAccount(int $accountId, string $search = ''): array
    {
        if ($search === '') {
            return static::db()->all('SELECT id, name, subject, category, updated_at, html_body FROM templates WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 120', [$accountId]);
        }
        $like = '%' . addcslashes($search, '%_\\') . '%';
        return static::db()->all(
            'SELECT id, name, subject, category, updated_at, html_body FROM templates WHERE user_id = ? AND (name LIKE ? OR subject LIKE ? OR category LIKE ?)
              ORDER BY updated_at DESC, id DESC LIMIT 120',
            [$accountId, $like, $like, $like]
        );
    }

    /** Full rows for the campaign form's template picker. */
    public static function withBodies(int $accountId, int $limit = 50): array
    {
        return static::db()->all('SELECT id, name, subject, html_body, text_body FROM templates WHERE user_id = ? ORDER BY updated_at DESC LIMIT ?', [$accountId, $limit]);
    }
}
