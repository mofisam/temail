<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\View;
use App\Services\StaffAuth;
use App\Services\StaffRules;

/** HOSTED EDITION ONLY. Vendor admin area: signed-in staff whose role allows the page. Unknown pages are denied. */
final class StaffMiddleware
{
    public function handle(): void
    {
        $s = StaffAuth::user();
        if ($s === null) {
            flash('warning', 'Please sign in to continue.');
            redirect('admin/login');
        }
        $path = trim(Request::path(), '/');
        // Everyone must have two-step sign-in and a password of their own before they can use anything else.
        $gate = $path === 'admin/security' || str_starts_with($path, 'admin/security/') || $path === 'admin/logout';
        if (!$gate && (empty($s['totp_secret_enc']) || (int) $s['must_change_password'] === 1)) {
            flash('warning', (int) $s['must_change_password'] === 1 ? 'Choose your own password first.' : 'Set up two-step sign-in to continue. It is required for staff.');
            redirect('admin/security');
        }
        if (!StaffRules::allows($s['perms'], StaffRules::permissionFor(Request::method(), Request::path()))) {
            http_response_code(403);
            echo View::render('errors/error', ['title' => 'Access denied', 'code' => 403, 'message' => t('Your role (:role) does not include this page. Ask a Founder if you need it.', ['role' => $s['role_name']])], 'layouts/admin');
            exit;
        }
    }
}
