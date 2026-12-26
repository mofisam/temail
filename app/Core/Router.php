<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:array, middleware:array, csrf:bool}> */
    private array $routes = [];

    public function get(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware, false);
    }

    /** POST routes verify the CSRF token unless $csrf is false (e.g. public embeddable forms). */
    public function post(string $pattern, array $handler, array $middleware = [], bool $csrf = true): void
    {
        $this->add('POST', $pattern, $handler, $middleware, $csrf);
    }

    private function add(string $method, string $pattern, array $handler, array $middleware, bool $csrf): void
    {
        // "/admin/tokens/{id}/revoke" => named group matching digits; "{slug:s}" => any non-slash text
        $regex = preg_replace_callback('/\{(\w+)(?::(s))?\}/', static function (array $m): string {
            return '(?P<' . $m[1] . '>' . (($m[2] ?? '') === 's' ? '[^/]+' : '\d+') . ')';
        }, $pattern);
        $this->routes[] = [
            'method'     => $method,
            'regex'      => '#^' . $regex . '$#',
            'handler'    => $handler,
            'middleware' => $middleware,
            'csrf'       => $csrf,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method || !preg_match($route['regex'], $path, $m)) {
                continue;
            }

            if ($route['csrf'] && !Csrf::valid()) {
                // A file bigger than post_max_size makes PHP throw away the whole form, so the token "disappears".
                $tooBig = $_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
                http_response_code($tooBig ? 413 : 419);
                echo View::render('errors/error', [
                    'title'   => $tooBig ? 'Upload too large' : 'Session expired',
                    'code'    => $tooBig ? 413 : 419,
                    'message' => $tooBig
                        ? t('The files you sent are bigger than this server accepts. Use smaller files (at most 5 MB each, 10 MB together), or ask your host to raise post_max_size and upload_max_filesize.')
                        : t('Your session expired or the form was invalid. Go back, refresh the page and try again.'),
                ], 'layouts/auth');
                return;
            }

            foreach ($route['middleware'] as $mw) {
                (new $mw())->handle(); // redirects/aborts on failure
            }

            $params = [];
            foreach ($m as $key => $val) {
                if (is_string($key)) {
                    $params[$key] = ctype_digit($val) ? (int) $val : $val;
                }
            }
            [$class, $action] = $route['handler'];
            (new $class())->$action(...$params);
            return;
        }

        http_response_code(404);
        echo View::render('errors/error', [
            'title'   => 'Page not found',
            'code'    => 404,
            'message' => t('The page you are looking for does not exist.'),
        ], 'layouts/auth');
    }
}
