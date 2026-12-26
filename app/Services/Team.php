<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\SmtpAccount;
use App\Models\User;

/** Team members, invitations and their sender access. Everything is scoped to the owner's account. */
final class Team
{
    /** @return array<int,array<string,mixed>> */
    public static function members(int $ownerId): array
    {
        return Database::conn()->all(
            "SELECT id, name, email, team_role, status, last_login_at, created_at FROM users WHERE owner_id = ? ORDER BY name",
            [$ownerId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public static function pending(int $ownerId): array
    {
        return Database::conn()->all(
            'SELECT id, name, email, team_role, expires_at, created_at FROM team_invites WHERE owner_id = ? AND accepted_at IS NULL AND expires_at > ? ORDER BY id DESC',
            [$ownerId, gmdate('Y-m-d H:i:s')]
        );
    }

    public static function member(int $id, int $ownerId): ?array
    {
        return Database::conn()->one('SELECT * FROM users WHERE id = ? AND owner_id = ?', [$id, $ownerId]);
    }

    /** @return array{smtp:int[],mailbox:int[]} */
    public static function accessOf(int $memberId): array
    {
        $out = ['smtp' => [], 'mailbox' => []];
        foreach (Database::conn()->all('SELECT kind, resource_id FROM member_access WHERE member_id = ?', [$memberId]) as $r) {
            $out[$r['kind']][] = (int) $r['resource_id'];
        }
        return $out;
    }

    /** Replace what a member may use. Ids must already be cleaned against the owner's own accounts. */
    public static function setAccess(int $memberId, array $smtpIds, array $mailboxIds): void
    {
        $db = Database::conn();
        $db->run('DELETE FROM member_access WHERE member_id = ?', [$memberId]);
        foreach (['smtp' => $smtpIds, 'mailbox' => $mailboxIds] as $kind => $ids) {
            foreach ($ids as $id) {
                $db->run('INSERT IGNORE INTO member_access (member_id, kind, resource_id) VALUES (?, ?, ?)', [$memberId, $kind, (int) $id]);
            }
        }
        Senders::forget();
    }

    /** Owner's ids for the checkboxes and for cleaning posted ids. @return array{smtp:int[],mailbox:int[]} */
    public static function ownerResources(int $ownerId): array
    {
        $db = Database::conn();
        return [
            'smtp' => array_map(static fn($r) => (int) $r['id'], $db->all('SELECT id FROM smtp_accounts WHERE user_id = ?', [$ownerId])),
            'mailbox' => array_map(static fn($r) => (int) $r['id'], $db->all('SELECT id FROM mailboxes WHERE user_id = ?', [$ownerId])),
        ];
    }

    /** @return array{0:int,1:int,2:int} [seats on the plan, members, pending invitations] */
    public static function seats(int $ownerId, ?array $owner = null): array
    {
        $plan = Account::plan($owner ?? User::find($ownerId));
        $max = $plan === null ? 255 : (int) ($plan['max_team_members'] ?? 1);
        return [$max, count(self::members($ownerId)), count(self::pending($ownerId))];
    }

    /**
     * @param array{name:string,email:string,role:string} $who
     * @return array{0:?string,1:?string} [raw token (shown once), error]
     */
    public static function invite(array $owner, array $who, array $smtpIds, array $mailboxIds): array
    {
        $db = Database::conn();
        $oid = (int) $owner['id'];
        if (User::findByEmail($who['email'])) {
            return [null, 'That email already has an account. Each person needs their own email address.'];
        }
        [$max, $members, $pending] = self::seats($oid, $owner);
        // re-inviting the same address replaces the old invitation, so it does not take a second seat
        $same = (int) $db->value('SELECT COUNT(*) FROM team_invites WHERE owner_id = ? AND email = ? AND accepted_at IS NULL AND expires_at > ?', [$oid, $who['email'], gmdate('Y-m-d H:i:s')]);
        if (TeamRules::seatsLeft($max, $members, $pending - $same) < 1) {
            return [null, $max <= 1
                ? 'Your plan has one seat (just you). Upgrade or renew on a plan with team seats to add people.'
                : "Your plan has {$max} seats and they are all in use (including pending invitations)."];
        }
        $db->run('DELETE FROM team_invites WHERE owner_id = ? AND email = ? AND accepted_at IS NULL', [$oid, $who['email']]);
        $raw = TeamRules::newToken();
        $db->run(
            'INSERT INTO team_invites (owner_id, email, name, team_role, access_json, token_hash, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$oid, $who['email'], $who['name'], $who['role'], json_encode(['smtp' => array_values($smtpIds), 'mailbox' => array_values($mailboxIds)]),
             TeamRules::hashToken($raw), gmdate('Y-m-d H:i:s', time() + TeamRules::INVITE_DAYS * 86400)]
        );
        return [$raw, null];
    }

    /** @return ?array<string,mixed> */
    public static function inviteByToken(string $raw): ?array
    {
        if (!TeamRules::looksLikeToken($raw)) {
            return null;
        }
        return Database::conn()->one(
            'SELECT i.*, o.name AS owner_name FROM team_invites i JOIN users o ON o.id = i.owner_id
              WHERE i.token_hash = ? AND i.accepted_at IS NULL AND i.expires_at > ? AND o.status = \'active\'',
            [TeamRules::hashToken($raw), gmdate('Y-m-d H:i:s')]
        );
    }

    /** @return array{0:?int,1:?string} [new user id, error] */
    public static function accept(string $raw, string $name, string $password): array
    {
        $inv = self::inviteByToken($raw);
        if (!$inv) {
            return [null, 'This invitation has expired or was already used. Ask the account owner for a new one.'];
        }
        $db = Database::conn();
        try {
            $db->begin();
            $claimed = $db->run('UPDATE team_invites SET accepted_at = ? WHERE id = ? AND accepted_at IS NULL', [gmdate('Y-m-d H:i:s'), $inv['id']]);
            if ($claimed !== 1) {
                $db->rollback();
                return [null, 'This invitation was already used.'];
            }
            $uid = User::insert([
                'name' => $name !== '' ? $name : $inv['name'], 'email' => $inv['email'], 'password_hash' => Auth::hashPassword($password),
                'role' => 'member', 'owner_id' => (int) $inv['owner_id'], 'team_role' => $inv['team_role'], 'status' => 'active',
                'timezone' => (string) ($db->value('SELECT timezone FROM users WHERE id = ?', [$inv['owner_id']]) ?: 'Africa/Lagos'),
                'email_verified_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $acc = TeamRules::decodeAccess($inv['access_json']);
            $own = self::ownerResources((int) $inv['owner_id']); // only what still exists and still belongs to the owner
            self::setAccess($uid, TeamRules::cleanIds($acc['smtp'], $own['smtp']), TeamRules::cleanIds($acc['mailbox'], $own['mailbox']));
            $db->commit();
            return [$uid, null];
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable) {}
            error_log('team accept: ' . $e->getMessage());
            return [null, 'Could not create the account. If you already have an account with this email, sign in instead.'];
        }
    }

    /** Email the invitation through one of the owner's own sending accounts. @return ?string error, null when sent */
    public static function emailInvite(array $owner, string $to, string $inviteeName, string $link): ?string
    {
        $acct = null;
        foreach (SmtpAccount::forAccount((int) $owner['id']) as $a) {
            if ((int) $a['is_verified'] === 1) { $acct = $a; break; }
            $acct ??= $a;
        }
        if (!$acct) {
            return 'No sending account is set up, so the email was not sent. Copy the link and send it yourself.';
        }
        try {
            $domain = substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1);
            // The owner is the one sending this from their screen, so it is written in the language they are using.
            $t = static fn(string $k): string => Lang::tr($k, ['name' => $inviteeName, 'owner' => (string) $owner['name'], 'app' => app_name(), 'days' => TeamRules::INVITE_DAYS]);
            [, $raw] = MimeMessage::build([
                'from_email' => $acct['from_email'], 'from_name' => $acct['from_name'], 'to' => $to, 'reply_to' => (string) ($acct['reply_to'] ?? ''),
                'subject' => $t(':owner invited you to :app'),
                'text' => $t('Hi :name,') . "\n\n" . $t(':owner invited you to join their :app account.') . "\n" . $t('Open this link to choose a password (valid :days days):') . "\n\n{$link}\n",
                'html' => '<p>' . e($t('Hi :name,')) . '</p><p>' . e($t(':owner invited you to join their :app account.')) . '</p><p><a href="' . e($link) . '">' . e($t('Choose your password and join')) . '</a><br>' . e($t('This link is valid for :days days.')) . '</p>',
                'message_id_domain' => $domain,
            ]);
            $c = Mailer::connect($acct);
            try { $c->send((string) $acct['from_email'], $to, $raw); } finally { $c->close(); }
            return null;
        } catch (SmtpException $e) {
            return 'The email could not be sent (' . $e->getMessage() . '). Copy the link and send it yourself.';
        }
    }
}
