<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Per-account do-not-email list. Campaign sending (next module) always checks it. */
final class Suppression
{
    public const STATUS_FOR_REASON = [
        'unsubscribed' => 'unsubscribed', 'hard_bounce' => 'bounced', 'complaint' => 'complained', 'manual' => 'blocked',
    ];

    public static function add(int $accountId, string $email, string $reason): void
    {
        Database::conn()->run(
            // Never downgrade: a bounce or complaint must not be overwritten by a later "unsubscribed"/"manual".
            "INSERT INTO suppression_list (user_id, email, reason) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE reason = IF(reason IN ('hard_bounce','complaint'), reason, VALUES(reason))",
            [$accountId, strtolower($email), $reason]
        );
    }

    /** Only lifts entries a person could have created by choice, never bounces or complaints. */
    public static function lift(int $accountId, string $email): void
    {
        Database::conn()->run(
            "DELETE FROM suppression_list WHERE user_id = ? AND email = ? AND reason IN ('unsubscribed','manual')",
            [$accountId, strtolower($email)]
        );
    }

    /**
     * @param string[] $emails
     * @return array<string,string> email => reason
     */
    public static function lookup(int $accountId, array $emails): array
    {
        if (!$emails) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($emails), '?'));
        $rows = Database::conn()->all(
            'SELECT email, reason FROM suppression_list WHERE user_id = ? AND email IN (' . $marks . ')',
            array_merge([$accountId], array_values($emails))
        );
        $out = [];
        foreach ($rows as $r) {
            $out[$r['email']] = $r['reason'];
        }
        return $out;
    }
}
