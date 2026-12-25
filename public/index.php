<?php

declare(strict_types=1);

// PHP's built-in server (local use) asks this file about every path. Let it serve real files.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Core\Http;
use Hub\Core\HttpError;
use Hub\Core\Router;
use Hub\Core\Session;

Http::securityHeaders();
ob_start();

try {
    Session::start();
    $router = new Router();
    (require ROOT . '/app/routes.php')($router);
    $router->run($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (HttpError $error) {
    ob_clean();
    Http::view('error', ['title' => t('Something went wrong'), 'status' => $error->status], $error->status);
} catch (Throwable $error) {
    error_log((string) $error);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    // Plain file: the layout needs the database, which may be what failed.
    readfile(ROOT . '/views/error-500.html');
}
