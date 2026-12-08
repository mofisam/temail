<?php
declare(strict_types=1);

namespace App\Services;

/** Pure rules for team members (no database), so they can be tested. */
final class TeamRules
{
    public const ROLES = [
        'editor' => ['Editor', 'Works in the account: campaigns, contacts, groups, templates, forms, autoresponders, inbox. Cannot change settings, team or license.'],
        'viewer' => ['Viewer', 'Can look at everything but cannot change or send anything.'],
    ];
    public const INVITE_DAYS = 7;

    /** Pages every signed-in member may use, whatever the role (own profile and password, sign out, license notice). */
    private const ALWAYS = ['settings', 'settings/profile', 'settings/password', 'settings/security', 'settings/security/start', 'settings/security/enable', 'settings/security/disable', 'settings/security/signout-others', 'logout', 'license', 'dashboard'];

    /** Paths only the account owner may use. A member is refused even for a plain GET. */
    private const OWNER_ONLY = ['settings/', 'team', 'license/'];

    /**
     * May a member with this role make this request?
     * @param string $path relative path without leading slash, e.g. "campaigns/12/send-now"
     */
    public static function allows(?string $teamRole, string $method, string $path): bool
    {
        $path = trim($path, '/');
        $method = strtoupper($method);
        if (in_array($path, self::ALWAYS, true)) {
            return true;
        }
        foreach (self::OWNER_ONLY as $p) {
            if ($path === rtrim($p, '/') || str_starts_with($path, $p)) {
                return false;
            }
        }
        if (str_starts_with($path, 'admin')) {
            return false;
        }
        if ($teamRole === 'editor') {
            return true;
        }
        // viewer (and any unknown role): look, never change
        return $method === 'GET' || $method === 'HEAD';
    }

    /** Seats: the owner counts as one. Pending invitations hold a seat so the limit cannot be passed by inviting many at once. */
    public static function seatsLeft(int $planMaxSeats, int $members, int $pendingInvites): int
    {
        return max(0, $planMaxSeats - 1 - $members - $pendingInvites);
    }

    /** @return array{0:?array{name:string,email:string,role:string},1:?string} */
    public static function parseInvite(string $name, string $email, string $role): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $email = strtolower(trim($email));
        if ($name === '' || mb_strlen($name) > 120) {
            return [null, 'Enter the person\'s name.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return [null, 'Enter a valid email address.'];
        }
        if (!isset(self::ROLES[$role])) {
            return [null, 'Choose a role.'];
        }
        return [['name' => $name, 'email' => $email, 'role' => $role], null];
    }

    /**
     * Keep only ids the owner really owns. @param mixed $posted raw POST value @param int[] $ownedIds
     * @return int[]
     */
    public static function cleanIds(mixed $posted, array $ownedIds): array
    {
        $ids = array_map('intval', is_array($posted) ? $posted : []);
        return array_values(array_unique(array_intersect($ids, array_map('intval', $ownedIds))));
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(20));
    }

    public static function hashToken(string $raw): string
    {
        return hash('sha256', $raw);
    }

    public static function looksLikeToken(string $raw): bool
    {
        return (bool) preg_match('/^[a-f0-9]{40}$/', $raw);
    }

    /** @return array{smtp:int[],mailbox:int[]} */
    public static function decodeAccess(?string $json): array
    {
        $d = json_decode((string) $json, true);
        return [
            'smtp' => array_map('intval', is_array($d['smtp'] ?? null) ? $d['smtp'] : []),
            'mailbox' => array_map('intval', is_array($d['mailbox'] ?? null) ? $d['mailbox'] : []),
        ];
    }
}
