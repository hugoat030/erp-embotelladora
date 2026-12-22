<?php

declare(strict_types=1);

use App\Controllers\Ventas\VentaController;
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
        '/ventas' => [
            'handler'    => [VentaController::class, 'index'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/listar' => [
            'handler'    => [VentaController::class, 'listar'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/detalle' => [
            'handler'    => [VentaController::class, 'detalle'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/pdf' => [
            'handler'    => [VentaController::class, 'pdf'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/imprimir' => [
            'handler'    => [VentaController::class, 'imprimir'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/despacho' => [
            'handler'    => [VentaController::class, 'despacho'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/excel' => [
            'handler'    => [VentaController::class, 'excel'],
            'middleware' => $guardGet('ventas.ordenes.exportar'),
        ],
    ],
    'POST' => [
        '/ventas/crear' => [
            'handler'    => [VentaController::class, 'crear'],
            'middleware' => $guardPost('ventas.ordenes.crear'),
        ],
        '/ventas/editar' => [
            'handler'    => [VentaController::class, 'editar'],
            'middleware' => $guardPost('ventas.ordenes.editar'),
        ],
        '/ventas/confirmar' => [
            'handler'    => [VentaController::class, 'confirmar'],
            'middleware' => $guardPost('ventas.ordenes.confirmar'),
        ],
        '/ventas/anular' => [
            'handler'    => [VentaController::class, 'anular'],
            'middleware' => $guardPost('ventas.ordenes.anular'),
        ],
        '/ventas/eliminar' => [
            'handler'    => [VentaController::class, 'eliminar'],
            'middleware' => $guardPost('ventas.ordenes.eliminar'),
        ],
        '/ventas/revalidar-proforma' => [
            'handler'    => [VentaController::class, 'revalidarProforma'],
            'middleware' => $guardPost('ventas.proformas.gestionar'),
        ],
        '/ventas/rechazar-proforma' => [
            'handler'    => [VentaController::class, 'rechazarProforma'],
            'middleware' => $guardPost('ventas.proformas.gestionar'),
        ],
        '/ventas/convertir-proforma' => [
            'handler'    => [VentaController::class, 'convertirProforma'],
            'middleware' => $guardPost('ventas.proformas.gestionar'),
        ],
    ],
];