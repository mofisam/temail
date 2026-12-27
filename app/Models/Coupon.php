<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

final class Coupon extends Model
{
    protected static string $table = 'coupons';

    public static function byCode(string $code): ?array
    {
        return Database::conn()->one('SELECT * FROM coupons WHERE code = ?', [$code]);
    }

    public static function paidUses(int $id): int
    {
        return (int) Database::conn()->value("SELECT COUNT(*) FROM payments WHERE coupon_id = ? AND status IN ('paid')", [$id]);
    }

    /** Coupons with how often each was paid for. */
    public static function withUses(): array
    {
        return Database::conn()->all(
            "SELECT c.*, p.name AS plan_name, (SELECT COUNT(*) FROM payments y WHERE y.coupon_id = c.id AND y.status = 'paid') AS uses,
                    (SELECT COALESCE(SUM(y.amount_minor), 0) FROM payments y WHERE y.coupon_id = c.id AND y.status = 'paid') AS revenue_minor
             FROM coupons c LEFT JOIN plans p ON p.id = c.plan_id ORDER BY c.id DESC"
        );
    }
}
