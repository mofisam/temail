<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class ApiKey extends Model
{
    protected static string $table = 'api_keys';
    public const MAX_PER_ACCOUNT = 10;

    public static function forAccount(int $accountId): array
    {
        return static::where(['user_id' => $accountId], 'id ASC');
    }

    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }
}
