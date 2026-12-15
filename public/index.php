<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
define('BASE_URL', $basePath);

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$route = '/' . ltrim(substr($requestUri, strlen($basePath)), '/');
if ($route !== '/' && str_ends_with($route, '/')) {
    $route = rtrim($route, '/');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$routes = require dirname(__DIR__) . '/routes/web.php';

if (isset($routes[$method][$route])) {
    [$controllerClass, $action] = $routes[$method][$route];
    $controller = new $controllerClass();
    $controller->$action();
    exit;
}

http_response_code(404);
echo '404 - Página no encontrada';