<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Mailbox;
use App\Models\SmtpAccount;
use App\Services\Account;
use App\Services\Auth;
use App\Services\Team;
use App\Services\TeamRules;

/** Settings → Team: the account owner adds people, sets their role and which sending accounts and mailboxes they may use. */
final class TeamController extends Controller
{
    public function index(): void
    {
        $me = $this->owner();
        $oid = (int) $me['id'];
        [$max, $members, $pending] = Team::seats($oid, $me);
        $this->view('team/index', [
            'title' => 'Team', 'tab' => 'team', 'me' => $me,
            'members' => Team::members($oid), 'invites' => Team::pending($oid),
            'seats' => ['max' => $max, 'members' => $members, 'pending' => $pending],
            'smtp' => SmtpAccount::forAccount($oid), 'boxes' => Mailbox::forAccount($oid),
            'newLink' => Session::flashed('invite_link'),
        ]);
    }

    public function invite(): void
    {
        $me = $this->owner();
        $oid = (int) $me['id'];
        [$who, $err] = TeamRules::parseInvite(Request::str('name', 120), Request::str('email', 190), Request::str('role', 10));
        if ($who === null) {
            flash('danger', (string) $err);
            $this->back('settings/team', ['name' => Request::str('name', 120), 'email' => Request::str('email', 190), 'role' => Request::str('role', 10)]);
        }
        $own = Team::ownerResources($oid);
        $smtp = TeamRules::cleanIds(Request::post('smtp'), $own['smtp']);
        $boxes = TeamRules::cleanIds(Request::post('mailbox'), $own['mailbox']);
        [$raw, $err] = Team::invite($me, $who, $smtp, $boxes);
        if ($raw === null) {
            flash('danger', (string) $err);
            $this->back('settings/team', ['name' => $who['name'], 'email' => $who['email'], 'role' => $who['role']]);
        }
        $link = site_base() . '/invite/' . $raw;
        ActivityLog::log($oid, 'team.invite', 'user', null, $who['email']);
        $note = null;
        if (Request::post('send_email')) {
            $mailErr = Team::emailInvite($me, $who['email'], $who['name'], $link);
            $note = $mailErr ?? 'We also emailed the link to ' . $who['email'] . '.';
        }
        Session::flashNext('invite_link', ['link' => $link, 'name' => $who['name'], 'email' => $who['email'], 'note' => $note]);
        redirect('settings/team');
    }

    public function revoke(int $id): void
    {
        $me = $this->owner();
        Database::conn()->run('DELETE FROM team_invites WHERE id = ? AND owner_id = ? AND accepted_at IS NULL', [$id, (int) $me['id']]);
        flash('success', 'Invitation cancelled. The link no longer works.');
        redirect('settings/team');
    }

    public function edit(int $id): void
    {
        $me = $this->owner();
        $m = Team::member($id, (int) $me['id']) ?? $this->abort(404, 'That team member was not found.');
        $this->view('team/edit', [
            'title' => $m['name'], 'tab' => 'team', 'me' => $me, 'm' => $m,
            'smtp' => SmtpAccount::forAccount((int) $me['id']), 'boxes' => Mailbox::forAccount((int) $me['id']),
            'access' => Team::accessOf($id),
        ]);
    }

    public function update(int $id): void
    {
        $me = $this->owner();
        $oid = (int) $me['id'];
        $m = Team::member($id, $oid) ?? $this->abort(404, 'That team member was not found.');
        $role = Request::str('role', 10);
        if (!isset(TeamRules::ROLES[$role])) {
            flash('danger', 'Choose a role.');
            redirect('settings/team/' . $id);
        }
        $own = Team::ownerResources($oid);
        Database::conn()->run('UPDATE users SET team_role = ? WHERE id = ?', [$role, $id]);
        Team::setAccess($id, TeamRules::cleanIds(Request::post('smtp'), $own['smtp']), TeamRules::cleanIds(Request::post('mailbox'), $own['mailbox']));
        ActivityLog::log($oid, 'team.update', 'user', $id, $m['email']);
        flash('success', t('Saved. The change applies the next time :name opens a page.', ['name' => $m['name']]));
        redirect('settings/team');
    }

    public function toggle(int $id): void
    {
        $me = $this->owner();
        $m = Team::member($id, (int) $me['id']) ?? $this->abort(404, 'That team member was not found.');
        $to = $m['status'] === 'active' ? 'suspended' : 'active';
        Database::conn()->run('UPDATE users SET status = ? WHERE id = ?', [$to, $id]);
        ActivityLog::log((int) $me['id'], 'team.' . ($to === 'active' ? 'activate' : 'suspend'), 'user', $id, $m['email']);
        flash('success', $to === 'active' ? t(':name can sign in again.', ['name' => $m['name']]) : t(':name is suspended and signed out at the next page load.', ['name' => $m['name']]));
        redirect('settings/team');
    }

    public function destroy(int $id): void
    {
        $me = $this->owner();
        $m = Team::member($id, (int) $me['id']) ?? $this->abort(404, 'That team member was not found.');
        Database::conn()->run('DELETE FROM users WHERE id = ? AND owner_id = ?', [$id, (int) $me['id']]);
        ActivityLog::log((int) $me['id'], 'team.remove', 'user', null, $m['email']);
        flash('success', t(':name was removed. Everything they created stays in your account.', ['name' => $m['name']]));
        redirect('settings/team');
    }

    /** Only the account owner (not a member, not the vendor admin) manages the team. */
    private function owner(): array
    {
        $u = Auth::user();
        if ($u === null || $u['owner_id'] !== null || $u['role'] !== 'owner') {
            $this->abort(403, 'Only the account owner can manage the team.');
        }
        return $u;
    }
}
