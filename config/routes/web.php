<?php

declare(strict_types=1);

use App\Controllers\Almacen\ReporteAlmacenController;
use App\Controllers\DashboardController;
use App\Middleware\AuthMiddleware;
use App\Middleware\ForcePasswordChangeMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

$seguridadRoutes = require __DIR__ . '/seguridad.php';
$configuracionRoutes = require __DIR__ . '/configuracion.php';
$tercerosRoutes = require __DIR__ . '/terceros.php';
$almacenRoutes = require __DIR__ . '/almacen.php';
$produccionRoutes = require __DIR__ . '/produccion.php';
$comprasRoutes = require __DIR__ . '/compras.php';
$ventasRoutes  = require __DIR__ . '/ventas.php';
$tesoreriaRoutes = require __DIR__ . '/tesoreria.php';
$adjuntosRoutes = require __DIR__ . '/adjuntos.php';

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
        '/reportes' => [
            'handler'    => [ReporteAlmacenController::class, 'index'],
            'middleware' => [
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
                [PermissionMiddleware::class, ['permission' => 'almacen.reportes.ver']],
            ],
        ],
    ],
    'POST' => [],
];

return [
    'GET'  => array_merge(
        $seguridadRoutes['GET'] ?? [],
        $configuracionRoutes['GET'] ?? [],
        $tercerosRoutes['GET'] ?? [],
        $almacenRoutes['GET'] ?? [],
        $produccionRoutes['GET'] ?? [],
        $comprasRoutes['GET'] ?? [],
        $ventasRoutes['GET'] ?? [],
        $tesoreriaRoutes['GET'] ?? [],
        $adjuntosRoutes['GET'] ?? [],
        $webRoutes['GET']
        
    ),
    'POST' => array_merge(
        $seguridadRoutes['POST'] ?? [],
        $configuracionRoutes['POST'] ?? [],
        $tercerosRoutes['POST'] ?? [],
        $almacenRoutes['POST'] ?? [],
        $produccionRoutes['POST'] ?? [],
        $comprasRoutes['POST'] ?? [],
        $ventasRoutes['POST'] ?? [],
        $tesoreriaRoutes['POST'] ?? [],
        $adjuntosRoutes['POST'] ?? [],
        $webRoutes['POST']
    ),
];
