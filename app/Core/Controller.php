<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $view, array $data = [], string $layout = 'layouts/app'): void
    {
        echo View::render($view, $data, $layout);
    }

    protected function abort(int $code, string $message = ''): never
    {
        $titles = [403 => 'Access denied', 404 => 'Page not found', 405 => 'Method not allowed', 419 => 'Session expired'];
        http_response_code($code);
        echo View::render('errors/error', [
            'title'   => $titles[$code] ?? 'Error',
            'code'    => $code,
            'message' => $message !== '' ? $message : ($titles[$code] ?? 'Error'),
        ], 'layouts/auth');
        exit;
    }

    /** Team members can use the app but not change account-level configuration. */
    protected function requireManager(): void
    {
        $u = \App\Services\Auth::user();
        if (!$u || !in_array($u['role'], ['owner', 'super_admin'], true)) {
            $this->abort(403, 'Only the account owner can change this.');
        }
    }

    /** Redirect back to a form, keeping what the user typed (never passwords/tokens). */
    protected function back(string $path, array $keep = []): never
    {
        Session::flashNext('old', $keep);
        redirect($path);
    }

    protected function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
