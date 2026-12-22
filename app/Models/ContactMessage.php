<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

/** HOSTED EDITION ONLY. Messages from the public contact page. */
final class ContactMessage extends Model
{
    protected static string $table = 'contact_messages';

    public static function recentFrom(string $ip, string $email): array
    {
        $db = Database::conn();
        return [
            (int) $db->value('SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at > ?', [$ip, gmdate('Y-m-d H:i:s', time() - 3600)]),
            (int) $db->value('SELECT COUNT(*) FROM contact_messages WHERE email = ? AND created_at > ?', [$email, gmdate('Y-m-d H:i:s', time() - 86400)]),
        ];
    }

    public static function list(string $status, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        return in_array($status, ['new', 'answered', 'closed'], true)
            ? Database::conn()->all("SELECT * FROM contact_messages WHERE status = ? ORDER BY id DESC LIMIT $limit", [$status])
            : Database::conn()->all("SELECT * FROM contact_messages ORDER BY (status = 'new') DESC, id DESC LIMIT $limit");
    }

    /** @return array<string,int> */
    public static function counts(): array
    {
        $out = ['new' => 0, 'answered' => 0, 'closed' => 0];
        foreach (Database::conn()->all('SELECT status, COUNT(*) AS n FROM contact_messages GROUP BY status') as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
