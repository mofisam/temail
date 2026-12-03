<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\View;
use App\Services\Auth;

/** Vendor/admin area: super admins only. */
final class AdminMiddleware
{
    public function handle(): void
    {
        $user = Auth::user();
        if ($user === null) {
            redirect('login');
        }
        if ($user['role'] !== 'super_admin') {
            http_response_code(403);
            echo View::render('errors/error', [
                'title'   => 'Access denied',
                'code'    => 403,
                'message' => 'You do not have permission to view this page.',
            ], 'layouts/auth');
            exit;
        }
    }
}
