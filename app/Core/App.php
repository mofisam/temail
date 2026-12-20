<?php
declare(strict_types=1);

namespace App\Core;

final class App
{
    public static function run(): void
    {
        $path = Request::path();

        self::securityHeaders($path);

        if (!Config::installed() && !str_starts_with($path, '/install')) {
            redirect('install');
        }

        // Recipients' mail apps (/t/, /u/), website visitors (/f/) and API clients (/api/): no cookies, no session.
        if (!str_starts_with($path, '/t/') && !str_starts_with($path, '/u/') && !str_starts_with($path, '/f/') && !str_starts_with($path, '/api/')) {
            Session::start();
        }

        $router = new Router();
        (require ROOT_PATH . '/app/routes.php')($router);
        $router->dispatch(Request::method(), $path);
    }

    private static function securityHeaders(string $path): void
    {
        // Sign-up forms are meant to be embedded in the customer's own website; everything else may not be framed.
        if (!str_starts_with($path, '/f/')) {
            header('X-Frame-Options: SAMEORIGIN');
            header("Content-Security-Policy: frame-ancestors 'self'");
        }
        if ($path === '/admin' || str_starts_with($path, '/admin/')) { // vendor admin pages are never cached or kept in history
            header('Cache-Control: no-store');
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function logException(\Throwable $e): void
    {
        $dir = ROOT_PATH . '/storage/logs';
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }
        $line = sprintf(
            "[%s] %s: %s in %s:%d\n%s\n\n",
            gmdate('Y-m-d H:i:s'), get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()
        );
        @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
