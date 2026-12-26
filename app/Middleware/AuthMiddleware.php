<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\View;
use App\Services\Auth;
use App\Services\TeamRules;

final class AuthMiddleware
{
    public function handle(): void
    {
        if (!Auth::check()) {
            flash('warning', 'Please sign in to continue.');
            redirect('login');
        }
        // Team members: the owner decides what they may do (see TeamRules).
        $u = Auth::user();
        if ($u !== null && ($u['owner_id'] ?? null) !== null && !TeamRules::allows($u['team_role'] ?? null, Request::method(), Request::path())) {
            http_response_code(403);
            echo View::render('errors/error', [
                'title' => 'Access denied', 'code' => 403,
                'message' => ($u['team_role'] ?? '') === 'viewer'
                    ? t('Your role is Viewer: you can look but not change anything. Ask the account owner if you need more access.')
                    : t('This area is for the account owner. Ask the owner if you need something changed.'),
            ], 'layouts/app');
            exit;
        }
    }
}
