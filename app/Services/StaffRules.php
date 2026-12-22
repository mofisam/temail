<?php
declare(strict_types=1);

namespace App\Services;

/**
 * HOSTED EDITION ONLY. What each member of the vendor's staff may do. Pure: no database.
 * A role is a list of permission keys. "*" (Founder) means everything. Anything not mapped to a permission is denied.
 */
final class StaffRules
{
    public const PERMISSIONS = [
        'tokens'        => ['License tokens', 'Create, suspend, revoke and extend license tokens'],
        'installations' => ['Installations', 'See self-hosted installations and who owns them'],
        'payments'      => ['Payments', 'See payments and receipts'],
        'refunds'       => ['Refunds', 'Refund a payment'],
        'users'         => ['Customer accounts', 'See customers and suspend or reactivate them'],
        'messages'      => ['Contact messages', 'Read and answer messages from the public contact page'],
        'plans'         => ['Plans and prices', 'Edit plans, prices, lengths and which plans may be self-hosted'],
        'coupons'       => ['Coupons', 'Create and delete discount coupons'],
        'releases'      => ['Releases', 'Upload the self-hosted package and make download links'],
        'status'        => ['Platform status', 'See the health of the platform'],
        'audit'         => ['Activity log', 'Read what staff did'],
    ];

    /** Roles created with the database. Founder is locked. */
    public const DEFAULT_ROLES = [
        'Founder' => ['*'],
        'Finance' => ['payments', 'refunds', 'coupons', 'plans', 'status'],
        'Support' => ['users', 'messages', 'tokens', 'installations', 'status'],
        'Release manager' => ['releases', 'installations', 'status'],
    ];

    /** Pages every signed-in staff member may open, whatever their role. */
    private const OPEN = ['admin', 'admin/security', 'admin/security/password', 'admin/security/2fa/start', 'admin/security/2fa/enable', 'admin/security/signout-others', 'admin/logout'];

    /** The permission a request needs. null = any signed-in staff member; '!' = nobody (unknown page, denied). */
    public static function permissionFor(string $method, string $path): ?string
    {
        $p = trim($path, '/');
        if (!preg_match('#^[A-Za-z0-9/_\-]+$#', $p) || str_contains($p, '//')) {
            return '!'; // dots, encoded tricks, empty segments: never trust
        }
        if (in_array($p, self::OPEN, true)) {
            return null;
        }
        if (preg_match('#^admin/payments/\d+/refund$#', $p) && $method === 'POST') {
            return 'refunds';
        }
        foreach (['tokens', 'installations', 'payments', 'users', 'messages', 'plans', 'coupons', 'releases', 'status', 'audit'] as $k) {
            if ($p === 'admin/' . $k || str_starts_with($p, 'admin/' . $k . '/')) {
                return $k;
            }
        }
        if ($p === 'admin/staff' || str_starts_with($p, 'admin/staff/') || $p === 'admin/roles' || str_starts_with($p, 'admin/roles/')) {
            return 'founder'; // staff and roles are Founder-only: a role that could edit roles could give itself everything
        }
        return '!';
    }

    /** @param string[] $granted */
    public static function allows(array $granted, ?string $needed): bool
    {
        if ($needed === null) {
            return true;
        }
        if ($needed === '!') {
            return false;
        }
        if (in_array('*', $granted, true)) {
            return true;
        }
        return $needed !== 'founder' && in_array($needed, $granted, true);
    }

    /** @return string[] permissions in a role row (bad JSON gives none, so it fails closed) */
    public static function granted(?array $role): array
    {
        $a = $role ? json_decode((string) ($role['permissions'] ?? '[]'), true) : [];
        return is_array($a) ? array_values(array_filter($a, 'is_string')) : [];
    }

    /** Clean the permission checkboxes from a form: only known keys, no "*". @return string[] */
    public static function cleanPermissions(array $posted): array
    {
        return array_values(array_intersect(array_keys(self::PERMISSIONS), array_map('strval', $posted)));
    }

    public static function roleNameError(string $name): ?string
    {
        $n = trim($name);
        if ($n === '' || mb_strlen($n) > 60) {
            return 'Give the role a name of up to 60 characters.';
        }
        return null;
    }

    /** Staff passwords are stricter than customer ones. */
    public static function passwordError(string $plain): ?string
    {
        if (mb_strlen($plain) < 12) {
            return 'Staff passwords need at least 12 characters.';
        }
        if (strlen($plain) > 200) {
            return 'Password is too long.';
        }
        if (!preg_match('/[A-Za-z]/', $plain) || !preg_match('/\d/', $plain)) {
            return 'Use at least one letter and one number.';
        }
        return null;
    }

    /** A one-time password to give a new staff member: 16 characters, easy to read out, no look-alikes. */
    public static function temporaryPassword(): string
    {
        $abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 16; $i++) {
            $out .= $abc[random_int(0, strlen($abc) - 1)];
            if ($i === 7) {
                $out .= '-';
            }
        }
        return $out . '7'; // always has a digit
    }

    /**
     * Would this change leave the platform without an active Founder? Checked before demoting, suspending or deleting.
     * @param array<int,array{id:int,is_founder:int|bool,status:string}> $staff every staff row with its role's founder flag
     */
    public static function leavesNoFounder(array $staff, int $changingId, bool $staysFounderAndActive): bool
    {
        $left = 0;
        foreach ($staff as $s) {
            $isF = (int) $s['is_founder'] === 1 && $s['status'] === 'active';
            if ((int) $s['id'] === $changingId) {
                $isF = $staysFounderAndActive;
            }
            $left += $isF ? 1 : 0;
        }
        return $left === 0;
    }
}
