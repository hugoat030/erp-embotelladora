<?php

declare(strict_types=1);

use App\Controllers\Produccion\OrdenProduccionController;
use App\Controllers\Produccion\RecetaController;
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
        '/produccion/recetas' => [
            'handler'    => [RecetaController::class, 'index'],
            'middleware' => $guardGet('produccion.recetas.ver'),
        ],
        '/produccion/recetas/listar' => [
            'handler'    => [RecetaController::class, 'listar'],
            'middleware' => $guardGet('produccion.recetas.ver'),
        ],
        '/produccion/recetas/detalle' => [
            'handler'    => [RecetaController::class, 'detalle'],
            'middleware' => $guardGet('produccion.recetas.ver'),
        ],
        '/produccion/recetas/buscar' => [
            'handler'    => [RecetaController::class, 'buscar'],
            'middleware' => $guardGet('produccion.recetas.ver'),
        ],
        '/produccion/recetas/simular' => [
            'handler'    => [RecetaController::class, 'simular'],
            'middleware' => $guardGet('produccion.recetas.simular'),
        ],
        '/produccion/ordenes' => [
            'handler'    => [OrdenProduccionController::class, 'index'],
            'middleware' => $guardGet('produccion.ordenes.ver'),
        ],
        '/produccion/ordenes/listar' => [
            'handler'    => [OrdenProduccionController::class, 'listar'],
            'middleware' => $guardGet('produccion.ordenes.ver'),
        ],
        '/produccion/ordenes/detalle' => [
            'handler'    => [OrdenProduccionController::class, 'detalle'],
            'middleware' => $guardGet('produccion.ordenes.ver'),
        ],
        '/produccion/ordenes/imprimir' => [
            'handler'    => [OrdenProduccionController::class, 'imprimir'],
            'middleware' => $guardGet('produccion.ordenes.ver'),
        ],
        '/produccion/ordenes/pdf' => [
            'handler'    => [OrdenProduccionController::class, 'pdf'],
            'middleware' => $guardGet('produccion.ordenes.exportar'),
        ],
    ],
    'POST' => [
        '/produccion/recetas/crear' => [
            'handler'    => [RecetaController::class, 'crear'],
            'middleware' => $guardPost('produccion.recetas.crear'),
        ],
        '/produccion/recetas/ia/extraer' => [
            'handler'    => [RecetaController::class, 'extraerConIA'],
            'middleware' => $guardPost('produccion.recetas.crear'),
        ],
        '/produccion/recetas/editar' => [
            'handler'    => [RecetaController::class, 'editar'],
            'middleware' => $guardPost('produccion.recetas.editar'),
        ],
        '/produccion/recetas/clonar' => [
            'handler'    => [RecetaController::class, 'clonar'],
            'middleware' => $guardPost('produccion.recetas.crear'),
        ],
        '/produccion/recetas/cambiar-estado' => [
            'handler'    => [RecetaController::class, 'cambiarEstado'],
            'middleware' => $guardPost('produccion.recetas.estado'),
        ],
        '/produccion/recetas/eliminar' => [
            'handler'    => [RecetaController::class, 'eliminar'],
            'middleware' => $guardPost('produccion.recetas.eliminar'),
        ],
        '/produccion/recetas/simular' => [
            'handler'    => [RecetaController::class, 'simular'],
            'middleware' => $guardPost('produccion.recetas.simular'),
        ],
        '/produccion/ordenes/crear' => [
            'handler'    => [OrdenProduccionController::class, 'crear'],
            'middleware' => $guardPost('produccion.ordenes.crear'),
        ],
        '/produccion/ordenes/ia/extraer' => [
            'handler'    => [OrdenProduccionController::class, 'extraerConIA'],
            'middleware' => $guardPost('produccion.ordenes.crear'),
        ],
        '/produccion/ordenes/ia/resumen' => [
            'handler'    => [OrdenProduccionController::class, 'resumenIA'],
            'middleware' => $guardPost('produccion.ordenes.ver'),
        ],
        '/produccion/ordenes/editar' => [
            'handler'    => [OrdenProduccionController::class, 'editar'],
            'middleware' => $guardPost('produccion.ordenes.editar'),
        ],
        '/produccion/ordenes/confirmar' => [
            'handler'    => [OrdenProduccionController::class, 'confirmar'],
            'middleware' => $guardPost('produccion.ordenes.confirmar'),
        ],
        '/produccion/ordenes/anular' => [
            'handler'    => [OrdenProduccionController::class, 'anular'],
            'middleware' => $guardPost('produccion.ordenes.anular'),
        ],
        '/produccion/ordenes/eliminar' => [
            'handler'    => [OrdenProduccionController::class, 'eliminar'],
            'middleware' => $guardPost('produccion.ordenes.eliminar'),
        ],
    ],
];
