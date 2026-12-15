<?php

declare(strict_types=1);

use App\Controllers\Seguridad\AuthController;
use App\Controllers\Seguridad\CuentaController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

return [
    'GET' => [
        '/' => [
            'handler'    => [AuthController::class, 'showLogin'],
            'middleware' => [],
        ],
        '/login' => [
            'handler'    => [AuthController::class, 'showLogin'],
            'middleware' => [],
        ],
        '/mi-cuenta' => [
            'handler'    => [CuentaController::class, 'index'],
            'middleware' => [AuthMiddleware::class, SessionTimeoutMiddleware::class],
        ],
    ],
    'POST' => [
        '/login' => [
            'handler'    => [AuthController::class, 'login'],
            'middleware' => [CsrfMiddleware::class],
        ],
        '/logout' => [
            'handler'    => [AuthController::class, 'logout'],
            'middleware' => [CsrfMiddleware::class],
        ],
        '/sesion/ping' => [
            'handler'    => [AuthController::class, 'ping'],
            'middleware' => [CsrfMiddleware::class, AuthMiddleware::class, SessionTimeoutMiddleware::class],
        ],
        '/mi-cuenta/cambiar-clave' => [
            'handler'    => [CuentaController::class, 'cambiarClave'],
            'middleware' => [CsrfMiddleware::class, AuthMiddleware::class, SessionTimeoutMiddleware::class],
        ],
        '/mi-cuenta/cerrar-dispositivos' => [
            'handler'    => [CuentaController::class, 'cerrarTodosLosDispositivos'],
            'middleware' => [CsrfMiddleware::class, AuthMiddleware::class, SessionTimeoutMiddleware::class],
        ],
    ],
];
