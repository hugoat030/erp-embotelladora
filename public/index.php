<?php

declare(strict_types=1);

use App\Core\Response;
use App\Core\View;
use App\Middleware\MiddlewareInterface;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$appConfig = require dirname(__DIR__) . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);

$sessionSavePath = (string) ($appConfig['session']['save_path'] ?? '');
if ($sessionSavePath !== '') {
    if (!is_dir($sessionSavePath)) {
        @mkdir($sessionSavePath, 0775, true);
    }
    if (is_dir($sessionSavePath) && is_writable($sessionSavePath)) {
        session_save_path($sessionSavePath);
    }
}

session_set_cookie_params([
    'path'     => '/',
    'httponly' => (bool) $appConfig['session']['cookie_httponly'],
    'samesite' => (string) $appConfig['session']['cookie_samesite'],
    'secure'   => (bool) $appConfig['session']['cookie_secure'],
]);
session_start();

$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
define('BASE_URL', $basePath);

$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
if ($basePath !== '' && stripos($requestUri, $basePath) === 0) {
    $routePath = substr($requestUri, strlen($basePath));
} else {
    $routePath = $requestUri;
}
$route = '/' . ltrim($routePath, '/');
if ($route !== '/' && str_ends_with($route, '/')) {
    $route = rtrim($route, '/');
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$routes = require dirname(__DIR__) . '/config/routes/web.php';

try {
    if (isset($routes[$method][$route])) {
        $definition = $routes[$method][$route];

        if (isset($definition['handler'])) {
            $handler = $definition['handler'];
            $middlewares = is_array($definition['middleware'] ?? null) ? $definition['middleware'] : [];
            $options = is_array($definition['options'] ?? null) ? $definition['options'] : [];
        } else {
            $handler = $definition;
            $middlewares = [];
            $options = [];
        }

        foreach ($middlewares as $middlewareEntry) {
            $middlewareClass = is_array($middlewareEntry) ? (string) $middlewareEntry[0] : (string) $middlewareEntry;
            $middlewareOptions = is_array($middlewareEntry) && isset($middlewareEntry[1]) && is_array($middlewareEntry[1])
                ? array_merge($options, $middlewareEntry[1])
                : $options;

            $middleware = new $middlewareClass();
            if ($middleware instanceof MiddlewareInterface) {
                $middleware->handle($route, $method, $middlewareOptions);
            }
        }

        [$controllerClass, $action] = $handler;
        $controller = new $controllerClass();
        $controller->$action();
        exit;
    }

    if (Response::isJsonRequest()) {
        Response::json(false, 'Recurso no encontrado.', [], [], null, 404);
    }

    View::renderError(404);
} catch (Throwable $e) {
    $logDir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $entry = sprintf(
        '[%s] [HTTP] %s %s — %s (%s:%d)%s',
        date('Y-m-d H:i:s'),
        $method,
        $route,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        PHP_EOL
    );
    @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);

    if (Response::isJsonRequest()) {
        Response::json(false, 'Ocurrió un error interno en el servidor.', [], [], null, 500);
    }

    View::renderError(500);
}
