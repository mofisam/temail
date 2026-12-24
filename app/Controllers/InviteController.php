<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Services\Auth;
use App\Services\Team;
use App\Services\TeamRules;

/** Public: a team member opens the link the owner sent and chooses a password. */
final class InviteController extends Controller
{
    public function show(string $token): void
    {
        header('Cache-Control: no-store');
        $inv = Team::inviteByToken($token);
        $this->view('team/invite', ['title' => 'Join ' . app_name(), 'inv' => $inv, 'token' => $token], 'layouts/auth');
    }

    public function accept(string $token): void
    {
        $inv = Team::inviteByToken($token);
        if (!$inv) {
            flash('danger', 'This invitation has expired or was already used. Ask the account owner for a new one.');
            redirect('invite/' . $token);
        }
        $name = Request::str('name', 120);
        $pw = (string) Request::post('password', '');
        if ($pw !== (string) Request::post('password_confirm', '')) {
            flash('danger', 'The passwords do not match.');
            $this->back('invite/' . $token, ['name' => $name]);
        }
        if (($err = Auth::passwordError($pw)) !== null) {
            flash('danger', $err);
            $this->back('invite/' . $token, ['name' => $name]);
        }
        [$uid, $err] = Team::accept($token, $name, $pw);
        if ($uid === null) {
            flash('danger', (string) $err);
            redirect('invite/' . $token);
        }
        ActivityLog::log($uid, 'team.join', 'user', $uid, $inv['email']);
        Auth::login($uid);
        flash('success', t("Welcome to :owner's :app account.", ['owner' => $inv['owner_name'], 'app' => app_name()]));
        redirect('dashboard');
    }
}
