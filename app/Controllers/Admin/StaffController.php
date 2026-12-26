<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Request;
use App\Core\Session;
use App\Models\Staff;
use App\Models\StaffLog;
use App\Models\StaffRole;
use App\Services\Auth;
use App\Services\StaffAuth;
use App\Services\StaffRules;

/** HOSTED EDITION ONLY. Founders add staff and give them roles. Other roles never reach these pages (see StaffRules). */
final class StaffController extends AdminController
{
    public function index(): void
    {
        $this->view('admin/staff/index', [
            'title' => 'Staff and roles', 'staff' => Staff::withRoles(), 'roles' => StaffRole::withCounts(),
            'perms' => StaffRules::PERMISSIONS, 'recent' => StaffLog::recent(15),
            'created' => Session::flashed('new_staff', null),
        ]);
    }

    public function store(): void
    {
        $me = $this->staff();
        $name = Request::str('name', 120);
        $email = strtolower(Request::str('email', 190));
        $role = StaffRole::find((int) Request::post('role_id', 0));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$role) {
            flash('danger', 'Enter a name, a valid email and choose a role.');
            $this->back('admin/staff', ['name' => $name, 'email' => $email]);
        }
        if (Staff::findByEmail($email)) {
            flash('danger', 'There is already a staff member with that email.');
            $this->back('admin/staff', ['name' => $name, 'email' => $email]);
        }
        $pw = StaffRules::temporaryPassword();
        $id = Staff::insert([
            'name' => $name, 'email' => $email, 'password_hash' => Auth::hashPassword($pw), 'role_id' => (int) $role['id'],
            'status' => 'active', 'must_change_password' => 1, 'created_by' => (int) $me['id'],
        ]);
        StaffLog::log($me, 'staff.create', 'staff', $id, $email . ' as ' . $role['name']);
        Session::flashNext('new_staff', ['email' => $email, 'password' => $pw]);
        flash('success', t(':name was added. Give them the one-time password below; they must change it and set up two-step sign-in at first sign-in.', ['name' => $name]));
        redirect('admin/staff');
    }

    public function update(int $id): void
    {
        $me = $this->staff();
        $t = Staff::find($id) ?? $this->abort(404, 'Staff member not found.');
        if ($id === (int) $me['id']) {
            flash('warning', 'You cannot change your own role or status. Ask another Founder.');
            redirect('admin/staff');
        }
        $role = StaffRole::find((int) Request::post('role_id', 0));
        $status = Request::post('status', 'active') === 'suspended' ? 'suspended' : 'active';
        if (!$role) {
            flash('danger', 'Choose a role.');
            redirect('admin/staff');
        }
        $stays = (int) $role['is_founder'] === 1 && $status === 'active';
        if (StaffRules::leavesNoFounder(Staff::withRoles(), $id, $stays)) {
            flash('danger', 'There must always be at least one active Founder.');
            redirect('admin/staff');
        }
        Staff::update($id, ['role_id' => (int) $role['id'], 'status' => $status]);
        StaffAuth::revokeAll($id); // new powers start from a fresh sign-in
        StaffLog::log($me, 'staff.update', 'staff', $id, $t['email'] . ' → ' . $role['name'] . ', ' . $status);
        flash('success', t(':name updated. They were signed out and must sign in again.', ['name' => $t['name']]));
        redirect('admin/staff');
    }

    public function resetPassword(int $id): void
    {
        $me = $this->staff();
        $t = Staff::find($id) ?? $this->abort(404, 'Staff member not found.');
        if ($id === (int) $me['id']) {
            flash('warning', 'Change your own password under Security.');
            redirect('admin/staff');
        }
        $pw = StaffRules::temporaryPassword();
        Staff::update($id, ['password_hash' => Auth::hashPassword($pw), 'must_change_password' => 1, 'failed_logins' => 0, 'locked_until' => null]);
        StaffAuth::revokeAll($id);
        StaffLog::log($me, 'staff.password_reset', 'staff', $id, $t['email']);
        Session::flashNext('new_staff', ['email' => $t['email'], 'password' => $pw]);
        flash('success', 'Password reset. They must choose a new one at next sign-in.');
        redirect('admin/staff');
    }

    public function resetTwoFactor(int $id): void
    {
        $me = $this->staff();
        $t = Staff::find($id) ?? $this->abort(404, 'Staff member not found.');
        if ($id === (int) $me['id']) {
            flash('warning', 'You cannot reset your own two-step sign-in.');
            redirect('admin/staff');
        }
        Staff::update($id, ['totp_secret_enc' => null, 'totp_last_step' => null, 'recovery_codes_json' => null]);
        StaffAuth::revokeAll($id);
        StaffLog::log($me, 'staff.2fa_reset', 'staff', $id, $t['email']);
        flash('success', 'Two-step sign-in was reset. They must set it up again before using anything else.');
        redirect('admin/staff');
    }
}
