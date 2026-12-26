<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Segment extends Model
{
    protected static string $table = 'segments';

    public static function owned(int $id, int $accountId): ?array
    {
        $r = static::firstWhere(['id' => $id, 'user_id' => $accountId]);
        return $r === null ? null : self::decode($r);
    }

    /** @return array<int,array<string,mixed>> */
    public static function forAccount(int $accountId): array
    {
        return array_map([self::class, 'decode'], static::where(['user_id' => $accountId], 'name ASC'));
    }

    /** @param array<string,mixed> $r */
    private static function decode(array $r): array
    {
        $c = json_decode((string) ($r['conditions'] ?? '[]'), true);
        $r['conditions'] = is_array($c) ? $c : [];
        return $r;
    }
}
