<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Auth;
use App\Core\Edition;
use App\Services\LicenseService;
use App\Services\RemoteLicense;

final class LicenseController extends Controller
{
    public function show(): void
    {
        $user = Auth::user();
        $this->view('license/index', [
            'title' => 'License',
            'lic'   => LicenseService::current($user),
            'user'  => $user,
            'selfHosted' => Edition::selfHosted(),
            'lastCheck'  => Edition::selfHosted() ? RemoteLicense::lastCheckAt() : null,
            'lastError'  => Edition::selfHosted() ? RemoteLicense::lastError() : null,
            'renewUrl'   => Edition::selfHosted() ? (RemoteLicense::renewUrl() !== '' ? RemoteLicense::renewUrl() . '/find' : '') : url('license/renew'),
            'renewToken' => Edition::selfHosted() && $user['owner_id'] === null ? RemoteLicense::renewToken() : null,
        ]);
    }

    public function activate(): void
    {
        $user = Auth::user();
        $token = Request::str('token', 60);

        [$ok, $message] = LicenseService::activate((int) $user['id'], $token);
        if (!$ok) {
            flash('danger', $message);
            $this->back('license', ['token' => $token]);
        }
        flash('success', $message);
        redirect('dashboard');
    }

    /** POST /license/check (self-hosted): ask the vendor again right now. */
    public function checkNow(): void
    {
        $this->owner();
        [$ok, $msg] = RemoteLicense::verify();
        flash($ok ? 'success' : 'danger', $msg);
        redirect('license');
    }

    /** POST /license/release (self-hosted): free the token so it can be used on another domain. */
    public function release(): void
    {
        $this->owner();
        [$ok, $msg] = RemoteLicense::release();
        flash($ok ? 'success' : 'danger', $msg);
        redirect('license');
    }

    private function owner(): void
    {
        if (Auth::user()['owner_id'] !== null) {
            $this->abort(403, 'Only the account owner can do this.');
        }
    }
}
