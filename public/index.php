<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

require ROOT_PATH . '/app/bootstrap.php';

App\Core\App::run();
