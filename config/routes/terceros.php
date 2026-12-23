<?php

declare(strict_types=1);

use App\Controllers\Terceros\EmpleadoPerfilController;
use App\Controllers\Terceros\TerceroController;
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
        '/directorio/terceros' => [
            'handler'    => [TerceroController::class, 'index'],
            'middleware' => $guardGet('directorio.terceros.ver'),
        ],
        '/directorio/terceros/listar' => [
            'handler'    => [TerceroController::class, 'listar'],
            'middleware' => $guardGet('directorio.terceros.ver'),
        ],
        '/directorio/terceros/detalle' => [
            'handler'    => [TerceroController::class, 'detalle'],
            'middleware' => $guardGet('directorio.terceros.ver'),
        ],
        '/directorio/terceros/buscar' => [
            'handler'    => [TerceroController::class, 'buscar'],
            'middleware' => $guardGet('directorio.terceros.ver'),
        ],
        '/directorio/terceros/precios' => [
            'handler'    => [TerceroController::class, 'listarPrecios'],
            'middleware' => $guardGet('directorio.terceros.ver'),
        ],
        '/directorio/empleados/ficha' => [
            'handler'    => [EmpleadoPerfilController::class, 'obtener'],
            'middleware' => $guardGet('directorio.ficha_empleado.ver'),
        ],
        '/directorio/empleados/cumpleanos-mes' => [
            'handler'    => [EmpleadoPerfilController::class, 'cumpleanosMes'],
            'middleware' => $guardGet('directorio.cumpleanos.ver'),
        ],
    ],
    'POST' => [
        '/directorio/terceros/consultar-documento' => [
            'handler'    => [TerceroController::class, 'consultarDocumento'],
            'middleware' => $guardPost('directorio.terceros.ver'),
        ],
        '/directorio/terceros/crear' => [
            'handler'    => [TerceroController::class, 'crear'],
            'middleware' => $guardPost('directorio.terceros.crear'),
        ],
        '/directorio/terceros/editar' => [
            'handler'    => [TerceroController::class, 'editar'],
            'middleware' => $guardPost('directorio.terceros.editar'),
        ],
        '/directorio/terceros/estado' => [
            'handler'    => [TerceroController::class, 'cambiarEstado'],
            'middleware' => $guardPost('directorio.terceros.estado'),
        ],
        '/directorio/terceros/eliminar' => [
            'handler'    => [TerceroController::class, 'eliminar'],
            'middleware' => $guardPost('directorio.terceros.eliminar'),
        ],
        '/directorio/empleados/ficha/guardar' => [
            'handler'    => [EmpleadoPerfilController::class, 'guardar'],
            'middleware' => $guardPost('directorio.ficha_empleado.editar'),
        ],
    ],
];
