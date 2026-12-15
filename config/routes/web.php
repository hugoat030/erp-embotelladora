<?php

declare(strict_types=1);

use App\Controllers\DashboardController;

$seguridadRoutes = require __DIR__ . '/seguridad.php';

$webRoutes = [
    'GET' => [
        '/dashboard' => [DashboardController::class, 'index'],
    ],
    'POST' => [],
];

return [
    'GET'  => array_merge($seguridadRoutes['GET'] ?? [], $webRoutes['GET']),
    'POST' => array_merge($seguridadRoutes['POST'] ?? [], $webRoutes['POST']),
];
