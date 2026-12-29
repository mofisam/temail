<?php
declare(strict_types=1);

namespace App\Services;

/**
 * VENDOR ONLY (build time). The customer's database is not a copy of ours: plans, payments, license tokens, coupons,
 * releases and the staff table exist only on the vendor's site. This makes the customer's schema.sql and migrations
 * from the full ones. Pure: it works on text.
 *
 * Rules: a statement that creates/alters/fills a vendor table is dropped; so is any statement that mentions
 * license_token_id or super_admin. In schema.sql a line that ends with "-- @vendor" is dropped too (for the vendor-only
 * column and key inside the shared users table).
 */
final class SchemaSplit
{
    public const VENDOR_TABLES = [
        'plans', 'plan_terms', 'license_tokens', 'license_activations', 'license_reminders', 'license_api_hits',
        'coupons', 'payments', 'releases', 'staff_roles', 'staff', 'staff_log', 'installations', 'contact_messages',
    ];

    public static function isVendorStatement(string $sql): bool
    {
        $s = ltrim((string) preg_replace('/^(\s*(--[^\n]*\n|\/\*.*?\*\/))*/s', '', $sql));
        if (stripos($s, 'license_token_id') !== false || stripos($s, 'super_admin') !== false) {
            return true;
        }
        if (preg_match('/^(?:CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|ALTER\s+TABLE|DROP\s+TABLE(?:\s+IF\s+EXISTS)?|TRUNCATE(?:\s+TABLE)?|INSERT(?:\s+IGNORE)?(?:\s+INTO)?|REPLACE(?:\s+INTO)?|UPDATE|DELETE\s+FROM|CREATE\s+(?:UNIQUE\s+)?INDEX\s+\S+\s+ON)\s+`?([A-Za-z0-9_]+)`?/i', $s, $m)) {
            return in_array(strtolower($m[1]), self::VENDOR_TABLES, true);
        }
        return false;
    }

    /** schema.sql as a customer gets it. */
    public static function customerSchema(string $schema): string
    {
        $lines = array_filter(explode("\n", $schema), static fn($l) => !preg_match('/--\s*@vendor\s*$/', $l));
        $out = [];
        foreach (Migrator::splitStatements(implode("\n", $lines)) as $st) {
            if (!self::isVendorStatement($st)) {
                $out[] = $st . ';';
            }
        }
        return "-- TEmailBox database schema (self-hosted edition).\n" . implode("\n\n", $out) . "\n";
    }

    /** A migration as a customer gets it. Never empty: a file with nothing for them keeps a harmless statement so numbering stays the same. */
    public static function customerMigration(string $sql): string
    {
        $out = [];
        foreach (Migrator::splitStatements($sql) as $st) {
            if (!self::isVendorStatement($st)) {
                $out[] = $st . ';';
            }
        }
        return $out ? implode("\n", $out) . "\n" : "-- Nothing in this change applies to a self-hosted copy.\nALTER TABLE schema_migrations COMMENT = 'applied migrations';\n";
    }
}
