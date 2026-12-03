<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Services\Auth;

final class AuthMiddleware
{
    public function handle(): void
    {
        if (!Auth::check()) {
            flash('warning', 'Please sign in to continue.');
            redirect('login');
        }
    }
}
