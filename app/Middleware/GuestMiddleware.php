<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Services\Auth;

/** Pages for logged-out visitors only (login, register). */
final class GuestMiddleware
{
    public function handle(): void
    {
        if (Auth::check()) {
            redirect('dashboard');
        }
    }
}
