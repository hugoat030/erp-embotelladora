<?php

declare(strict_types=1);

use App\Controllers\Configuracion\AlmacenController;
use App\Controllers\Configuracion\BrandingController;
use App\Controllers\Configuracion\EmpresaController;
use App\Controllers\Configuracion\SucursalController;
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
        '/media/branding' => [
            'handler'    => [BrandingController::class, 'servirMedia'],
            'middleware' => [],
        ],
        '/configuracion/branding' => [
            'handler'    => [BrandingController::class, 'index'],
            'middleware' => $guardGet('configuracion.branding.ver'),
        ],

        // Empresas
        '/configuracion/empresas' => [
            'handler'    => [EmpresaController::class, 'index'],
            'middleware' => $guardGet('configuracion.empresas.ver'),
        ],
        '/configuracion/empresas/listar' => [
            'handler'    => [EmpresaController::class, 'listar'],
            'middleware' => $guardGet('configuracion.empresas.ver'),
        ],

        // Sucursales
        '/configuracion/sucursales' => [
            'handler'    => [SucursalController::class, 'index'],
            'middleware' => $guardGet('configuracion.sucursales.ver'),
        ],
        '/configuracion/sucursales/listar' => [
            'handler'    => [SucursalController::class, 'listar'],
            'middleware' => $guardGet('configuracion.sucursales.ver'),
        ],

        // Almacenes
        '/configuracion/almacenes' => [
            'handler'    => [AlmacenController::class, 'index'],
            'middleware' => $guardGet('configuracion.almacenes.ver'),
        ],
        '/configuracion/almacenes/listar' => [
            'handler'    => [AlmacenController::class, 'listar'],
            'middleware' => $guardGet('configuracion.almacenes.ver'),
        ],
    ],
    'POST' => [
        '/configuracion/branding' => [
            'handler'    => [BrandingController::class, 'actualizar'],
            'middleware' => $guardPost('configuracion.branding.editar'),
        ],

        // Empresas
        '/configuracion/empresas/crear' => [
            'handler'    => [EmpresaController::class, 'crear'],
            'middleware' => $guardPost('configuracion.empresas.crear'),
        ],
        '/configuracion/empresas/editar' => [
            'handler'    => [EmpresaController::class, 'editar'],
            'middleware' => $guardPost('configuracion.empresas.editar'),
        ],
        '/configuracion/empresas/estado' => [
            'handler'    => [EmpresaController::class, 'cambiarEstado'],
            'middleware' => $guardPost('configuracion.empresas.estado'),
        ],
        '/configuracion/empresas/eliminar' => [
            'handler'    => [EmpresaController::class, 'eliminar'],
            'middleware' => $guardPost('configuracion.empresas.eliminar'),
        ],

        // Sucursales
        '/configuracion/sucursales/crear' => [
            'handler'    => [SucursalController::class, 'crear'],
            'middleware' => $guardPost('configuracion.sucursales.crear'),
        ],
        '/configuracion/sucursales/editar' => [
            'handler'    => [SucursalController::class, 'editar'],
            'middleware' => $guardPost('configuracion.sucursales.editar'),
        ],
        '/configuracion/sucursales/estado' => [
            'handler'    => [SucursalController::class, 'cambiarEstado'],
            'middleware' => $guardPost('configuracion.sucursales.estado'),
        ],
        '/configuracion/sucursales/eliminar' => [
            'handler'    => [SucursalController::class, 'eliminar'],
            'middleware' => $guardPost('configuracion.sucursales.eliminar'),
        ],

        // Almacenes
        '/configuracion/almacenes/crear' => [
            'handler'    => [AlmacenController::class, 'crear'],
            'middleware' => $guardPost('configuracion.almacenes.crear'),
        ],
        '/configuracion/almacenes/editar' => [
            'handler'    => [AlmacenController::class, 'editar'],
            'middleware' => $guardPost('configuracion.almacenes.editar'),
        ],
        '/configuracion/almacenes/estado' => [
            'handler'    => [AlmacenController::class, 'cambiarEstado'],
            'middleware' => $guardPost('configuracion.almacenes.estado'),
        ],
        '/configuracion/almacenes/eliminar' => [
            'handler'    => [AlmacenController::class, 'eliminar'],
            'middleware' => $guardPost('configuracion.almacenes.eliminar'),
        ],
    ],
];
