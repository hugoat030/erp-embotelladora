<?php

declare(strict_types=1);

use App\Controllers\Compras\CompraController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\ForcePasswordChangeMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

$guardGet = static fn (string $permission): array => [
    AuthMiddleware::class,
    SessionTimeoutMiddleware::class,
    ForcePasswordChangeMiddleware::class,
    [PermissionMiddleware::class, ['permission' => $permission]],
];

$guardPost = static fn (string $permission): array => [
    AuthMiddleware::class,
    CsrfMiddleware::class,
    SessionTimeoutMiddleware::class,
    ForcePasswordChangeMiddleware::class,
    [PermissionMiddleware::class, ['permission' => $permission]],
];

return [
    'GET' => [
        '/compras' => [
            'handler'    => [CompraController::class, 'index'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/listar' => [
            'handler'    => [CompraController::class, 'listar'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/detalle' => [
            'handler'    => [CompraController::class, 'detalle'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/ultimos-precios-proveedor' => [
            'handler'    => [CompraController::class, 'ultimosPreciosProveedor'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/contexto-confirmacion' => [
            'handler'    => [CompraController::class, 'contextoConfirmacion'],
            'middleware' => $guardGet('compras.ordenes.confirmar'),
        ],
        '/compras/pdf' => [
            'handler'    => [CompraController::class, 'pdf'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/imprimir' => [
            'handler'    => [CompraController::class, 'imprimir'],
            'middleware' => $guardGet('compras.ordenes.ver'),
        ],
        '/compras/excel' => [
            'handler'    => [CompraController::class, 'excel'],
            'middleware' => $guardGet('compras.ordenes.exportar'),
        ],
    ],
    'POST' => [
        '/compras/crear' => [
            'handler'    => [CompraController::class, 'crear'],
            'middleware' => $guardPost('compras.ordenes.crear'),
        ],
        '/compras/ia/extraer' => [
            'handler'    => [CompraController::class, 'extraerConIA'],
            'middleware' => $guardPost('compras.ordenes.crear'),
        ],
        '/compras/editar' => [
            'handler'    => [CompraController::class, 'editar'],
            'middleware' => $guardPost('compras.ordenes.editar'),
        ],
        '/compras/confirmar' => [
            'handler'    => [CompraController::class, 'confirmar'],
            'middleware' => $guardPost('compras.ordenes.confirmar'),
        ],
        '/compras/anular' => [
            'handler'    => [CompraController::class, 'anular'],
            'middleware' => $guardPost('compras.ordenes.anular'),
        ],
        '/compras/eliminar' => [
            'handler'    => [CompraController::class, 'eliminar'],
            'middleware' => $guardPost('compras.ordenes.eliminar'),
        ],
        '/compras/completar-comprobante' => [
            'handler'    => [CompraController::class, 'completarComprobante'],
            'middleware' => $guardPost('compras.ordenes.completar_comprobante'),
        ],
    ],
];
