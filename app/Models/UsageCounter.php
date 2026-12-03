<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Emails sent per account per calendar month (UTC), used to enforce the plan's monthly limit. */
final class UsageCounter
{
    public static function period(): string
    {
        return gmdate('Y-m');
    }

    public static function used(int $accountId): int
    {
        return (int) Database::conn()->value('SELECT emails_sent FROM usage_counters WHERE user_id = ? AND period = ?', [$accountId, self::period()]);
    }

    /** Take one unit. False when the monthly limit is already used up. $limit null = unlimited. */
    public static function consume(int $accountId, ?int $limit): bool
    {
        $db = Database::conn();
        $db->run('INSERT IGNORE INTO usage_counters (user_id, period, emails_sent) VALUES (?, ?, 0)', [$accountId, self::period()]);
        if ($limit === null) {
            $db->run('UPDATE usage_counters SET emails_sent = emails_sent + 1 WHERE user_id = ? AND period = ?', [$accountId, self::period()]);
            return true;
        }
        return $db->run(
            'UPDATE usage_counters SET emails_sent = emails_sent + 1 WHERE user_id = ? AND period = ? AND emails_sent < ?',
            [$accountId, self::period(), $limit]
        ) === 1;
    }

    /** Give a unit back when the message was not actually sent. */
    public static function refund(int $accountId): void
    {
        Database::conn()->run('UPDATE usage_counters SET emails_sent = GREATEST(emails_sent, 1) - 1 WHERE user_id = ? AND period = ?', [$accountId, self::period()]);
    }
}
