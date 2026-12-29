<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('TEmailBox requires PHP 8.2 or newer.');
}

// PSR-4 style autoloader: App\Core\Router => app/Core/Router.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = ROOT_PATH . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
        return;
    }
    // Self-hosted copies do not ship some core classes; they arrive through the license API.
    if (isset(\App\Services\CoreModule::PROVIDED[$class])) {
        \App\Services\CoreModule::load($class);
    }
});

require ROOT_PATH . '/app/helpers.php';

// All timestamps are stored and handled in UTC; converted only for display.
date_default_timezone_set('UTC');

App\Core\Config::load(ROOT_PATH . '/config/config.php', ROOT_PATH . '/.env');

$debug = (bool) App\Core\Config::get('debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/storage/logs/php-error.log');

set_exception_handler(static function (Throwable $e) use ($debug): void {
    App\Core\App::logException($e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo App\Core\View::render('errors/error', [
        'title'   => 'Something went wrong',
        'code'    => 500,
        'message' => $debug ? $e->getMessage() : t('An unexpected error occurred. Please try again.'),
    ], 'layouts/auth');
});
