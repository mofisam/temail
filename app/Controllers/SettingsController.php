<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth;

/** Profile and password. SMTP and mailboxes live in their own controllers. */
final class SettingsController extends Controller
{
    public function index(): void
    {
        $this->view('settings/profile', [
            'title' => 'Settings',
            'tab'   => 'profile',
            'user'  => Auth::user(),
            'zones' => timezone_identifiers_list(),
        ]);
    }

    public function updateProfile(): void
    {
        $u = Auth::user();
        $name = Request::str('name', 120);
        $tz = Request::str('timezone', 64);
        if (mb_strlen($name) < 2) {
            flash('danger', 'Please enter your name.');
            redirect('settings');
        }
        if (!in_array($tz, timezone_identifiers_list(), true)) {
            flash('danger', 'Unknown timezone.');
            redirect('settings');
        }
        $upd = ['name' => $name, 'timezone' => $tz];
        if ($u['owner_id'] === null) { // team members take their company from the owner
            $company = Request::str('company', 120);
            $upd['company'] = $company !== '' ? $company : null;
        }
        User::update((int) $u['id'], $upd);
        flash('success', 'Profile saved.');
        redirect('settings');
    }

    public function updatePassword(): void
    {
        $u = Auth::user();
        $current = (string) Request::post('current_password', '');
        $new = (string) Request::post('new_password', '');
        $confirm = (string) Request::post('new_password_confirm', '');

        if (!password_verify($current, $u['password_hash'])) {
            flash('danger', 'Your current password is incorrect.');
        } elseif ($new !== $confirm) {
            flash('danger', 'The new passwords do not match.');
        } elseif (($err = Auth::passwordError($new)) !== null) {
            flash('danger', $err);
        } else {
            User::update((int) $u['id'], ['password_hash' => Auth::hashPassword($new)]);
            \App\Core\Session::regenerate();
            Auth::revokeOthers((int) $u['id']); // a changed password signs out every other device
            ActivityLog::log((int) $u['id'], 'auth.password_change', 'user', (int) $u['id']);
            flash('success', 'Password changed.');
        }
        redirect('settings');
    }
}
