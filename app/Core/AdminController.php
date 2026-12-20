<?php
declare(strict_types=1);

namespace App\Core;

/** HOSTED EDITION ONLY. Base for the vendor admin screens: they use the admin layout. */
abstract class AdminController extends Controller
{
    protected function view(string $view, array $data = [], string $layout = 'layouts/admin'): void
    {
        echo View::render($view, $data + ['me' => \App\Services\StaffAuth::user()], $layout);
    }

    protected function staff(): array
    {
        return \App\Services\StaffAuth::user() ?? $this->abort(403, 'Sign in first.');
    }
}
