<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SmtpAccount extends Model
{
    protected static string $table = 'smtp_accounts';

    public static function forAccount(int $accountId): array
    {
        return static::where(['user_id' => $accountId], 'is_default DESC, id ASC');
    }

    /** Fetch by id only if it belongs to this account. */
    public static function owned(int $id, int $accountId): ?array
    {
        return static::firstWhere(['id' => $id, 'user_id' => $accountId]);
    }

    public static function clearDefault(int $accountId): void
    {
        static::db()->run('UPDATE smtp_accounts SET is_default = 0 WHERE user_id = ?', [$accountId]);
    }
}
