<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * "Account" = the paying owner. Team members work inside their owner's data,
 * so every data query is scoped by Account::id(), not by the logged-in user id.
 */
final class Account
{
    public static function id(?array $user = null): int
    {
        $user ??= Auth::user();
        return (int) ($user['owner_id'] ?? $user['id']);
    }

    /** Plan limits for the current user, or null for unlimited (super admin). */
    public static function plan(?array $user = null): ?array
    {
        $user ??= Auth::user();
        $lic = LicenseService::current($user);
        return $lic['admin'] ? null : $lic['plan'];
    }

    /**
     * @param string $key plan column, e.g. max_contacts, max_smtp_accounts
     * @return int|null null = unlimited
     */
    public static function limit(string $key): ?int
    {
        $plan = self::plan();
        return $plan === null ? null : (int) $plan[$key];
    }

    /** How many more rows may be added given the current count. null = unlimited. */
    public static function room(string $key, int $currentCount): ?int
    {
        $limit = self::limit($key);
        return $limit === null ? null : max(0, $limit - $currentCount);
    }

    public static function count(string $table): int
    {
        // $table is always a literal from our own code.
        return (int) Database::conn()->value('SELECT COUNT(*) FROM `' . $table . '` WHERE user_id = ?', [self::id()]);
    }
}
