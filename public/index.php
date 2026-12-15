<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$appConfig = require dirname(__DIR__) . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);

session_set_cookie_params([
    'httponly' => (bool) $appConfig['session']['cookie_httponly'],
    'samesite' => (string) $appConfig['session']['cookie_samesite'],
    'secure'   => (bool) $appConfig['session']['cookie_secure'],
]);
session_start();

$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
define('BASE_URL', $basePath);

$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$route = '/' . ltrim(substr($requestUri, strlen($basePath)), '/');
if ($route !== '/' && str_ends_with($route, '/')) {
    $route = rtrim($route, '/');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$routes = require dirname(__DIR__) . '/config/routes/web.php';

if (isset($routes[$method][$route])) {
    [$controllerClass, $action] = $routes[$method][$route];
    $controller = new $controllerClass();
    $controller->$action();
    exit;
}

http_response_code(404);
echo '404 - Página no encontrada';
