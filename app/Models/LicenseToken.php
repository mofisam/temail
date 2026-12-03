<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class LicenseToken extends Model
{
    protected static string $table = 'license_tokens';

    /** Tokens for the admin list, with plan, holder and active domain info. */
    public static function listForAdmin(string $status = '', string $search = ''): array
    {
        $sql = 'SELECT t.*, p.name AS plan_name,
                       u.email AS holder_email,
                       (SELECT GROUP_CONCAT(a.domain SEPARATOR \', \') FROM license_activations a
                         WHERE a.token_id = t.id AND a.is_active = 1) AS domains,
                       (SELECT COUNT(*) FROM license_activations a
                         WHERE a.token_id = t.id AND a.is_active = 1) AS active_domains
                  FROM license_tokens t
                  JOIN plans p ON p.id = t.plan_id
             LEFT JOIN users u ON u.license_token_id = t.id AND u.owner_id IS NULL
                 WHERE 1 = 1';
        $params = [];
        if (in_array($status, ['unused', 'active', 'suspended', 'revoked', 'expired'], true)) {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= ' AND (t.issued_to LIKE ? OR t.token_hint LIKE ? OR t.payment_ref LIKE ? OR u.email LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY t.id DESC LIMIT 500';
        return static::db()->all($sql, $params);
    }

    /** Counts per status for the dashboard. */
    public static function statusCounts(): array
    {
        $out = ['unused' => 0, 'active' => 0, 'suspended' => 0, 'revoked' => 0, 'expired' => 0];
        foreach (static::db()->all('SELECT status, COUNT(*) AS c FROM license_tokens GROUP BY status') as $r) {
            $out[$r['status']] = (int) $r['c'];
        }
        return $out;
    }
}
