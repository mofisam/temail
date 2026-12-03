<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Services\Auth;
use App\Services\LicenseService;

/** Blocks every app page unless the account holds a valid license for this domain. */
final class LicenseMiddleware
{
    public function handle(): void
    {
        $user = Auth::user();
        if ($user === null) {
            redirect('login');
        }
        $lic = LicenseService::current($user);
        if (!$lic['valid']) {
            flash('danger', $lic['reason']);
            redirect('license');
        }
    }
}
