<?php

declare(strict_types=1);

use App\Controllers\DashboardController;
use App\Middleware\AuthMiddleware;
use App\Middleware\ForcePasswordChangeMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

$seguridadRoutes = require __DIR__ . '/seguridad.php';
$configuracionRoutes = require __DIR__ . '/configuracion.php';

$webRoutes = [
    'GET' => [
        '/dashboard' => [
            'handler'    => [DashboardController::class, 'index'],
            'middleware' => [
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
            ],
        ],
    ],
    'POST' => [],
];

return [
    'GET'  => array_merge(
        $seguridadRoutes['GET'] ?? [],
        $configuracionRoutes['GET'] ?? [],
        $webRoutes['GET']
    ),
    'POST' => array_merge(
        $seguridadRoutes['POST'] ?? [],
        $configuracionRoutes['POST'] ?? [],
        $webRoutes['POST']
    ),
];
