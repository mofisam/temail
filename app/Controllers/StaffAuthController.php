<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\StaffAuth;

/** HOSTED EDITION ONLY. /admin/login: where the vendor's staff sign in. Customers sign in at /login and cannot get here. */
final class StaffAuthController extends Controller
{
    public function showLogin(): void
    {
        if (StaffAuth::user() !== null) {
            redirect('admin');
        }
        $this->view('admin/auth/login', ['title' => 'Staff sign-in'], 'layouts/auth');
    }

    public function login(): void
    {
        $email = Request::str('email', 190);
        [$ok, $message] = StaffAuth::attempt($email, (string) Request::post('password', ''));
        if (!$ok) {
            flash('danger', $message);
            $this->back('admin/login', ['email' => $email]);
        }
        redirect($message === 'mfa' ? 'admin/login/2fa' : 'admin');
    }

    public function showMfa(): void
    {
        if (!StaffAuth::mfaPending()) {
            redirect('admin/login');
        }
        $this->view('admin/auth/mfa', ['title' => 'Two-step sign-in'], 'layouts/auth');
    }

    public function mfa(): void
    {
        [$ok, $message] = StaffAuth::completeMfa(Request::str('code', 20));
        if ($ok) {
            redirect('admin');
        }
        if ($message === 'expired') {
            flash('warning', 'That sign-in attempt expired. Start again.');
            redirect('admin/login');
        }
        flash('danger', $message);
        redirect('admin/login/2fa');
    }

    public function logout(): void
    {
        $s = StaffAuth::user();
        if ($s !== null) {
            \App\Models\StaffLog::log($s, 'auth.logout', 'staff', (int) $s['id']);
        }
        StaffAuth::logout();
        redirect('admin/login');
    }
}
