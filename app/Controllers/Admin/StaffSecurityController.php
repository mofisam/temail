<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Request;
use App\Core\Session;
use App\Models\Staff;
use App\Models\StaffLog;
use App\Services\Crypto;
use App\Services\StaffAuth;
use App\Services\StaffRules;
use App\Services\Totp;

/** HOSTED EDITION ONLY. A staff member's own password and two-step sign-in. */
final class StaffSecurityController extends AdminController
{
    public function index(): void
    {
        $s = $this->staff();
        $pending = (string) Session::get('staff_totp_pending', '');
        $this->view('admin/security/index', [
            'title' => 'My security', 's' => $s, 'on' => !empty($s['totp_secret_enc']),
            'left' => count((array) json_decode((string) ($s['recovery_codes_json'] ?? '[]'), true)),
            'secret' => $pending, 'uri' => $pending !== '' ? Totp::uri($pending, (string) $s['email'], app_name() . ' staff') : '',
            'codes' => Session::flashed('recovery_codes', null),
        ]);
    }

    public function password(): void
    {
        $s = $this->staff();
        $new = (string) Request::post('new_password', '');
        if (!password_verify((string) Request::post('current_password', ''), $s['password_hash'])) {
            flash('danger', 'Your current password is not right.');
            redirect('admin/security');
        }
        $err = StaffRules::passwordError($new);
        if ($err === null && $new !== (string) Request::post('confirm_password', '')) {
            $err = 'The two new passwords are different.';
        }
        if ($err === null && password_verify($new, $s['password_hash'])) {
            $err = 'Choose a password you have not used here.';
        }
        if ($err !== null) {
            flash('danger', $err);
            redirect('admin/security');
        }
        Staff::update((int) $s['id'], ['password_hash' => \App\Services\Auth::hashPassword($new), 'must_change_password' => 0]);
        StaffAuth::revokeAll((int) $s['id']);
        StaffLog::log($s, 'staff.password_changed', 'staff', (int) $s['id']);
        flash('success', 'Password changed. Please sign in again.');
        StaffAuth::logout();
        redirect('admin/login');
    }

    public function start(): void
    {
        if (!empty($this->staff()['totp_secret_enc'])) {
            redirect('admin/security');
        }
        Session::set('staff_totp_pending', Totp::newSecret());
        redirect('admin/security');
    }

    public function enable(): void
    {
        $s = $this->staff();
        $secret = (string) Session::get('staff_totp_pending', '');
        $step = $secret !== '' ? Totp::verify($secret, Request::str('code', 20), time()) : null;
        if ($step === null) {
            flash('danger', 'That code did not match. Make sure the time on your phone is automatic, then try the newest code.');
            redirect('admin/security');
        }
        $codes = Totp::recoveryCodes();
        Staff::update((int) $s['id'], ['totp_secret_enc' => Crypto::encrypt($secret), 'totp_last_step' => $step, 'recovery_codes_json' => json_encode(array_map([Totp::class, 'hashRecovery'], $codes))]);
        Session::forget('staff_totp_pending');
        StaffLog::log($s, 'staff.2fa_on', 'staff', (int) $s['id']);
        Session::flashNext('recovery_codes', $codes);
        flash('success', 'Two-step sign-in is on.');
        redirect('admin/security');
    }

    public function signOutOthers(): void
    {
        $s = $this->staff();
        StaffAuth::revokeAll((int) $s['id']);
        StaffLog::log($s, 'staff.signout_everywhere', 'staff', (int) $s['id']);
        flash('success', 'You were signed out everywhere, this browser included. Sign in again.');
        StaffAuth::logout();
        redirect('admin/login');
    }
}
