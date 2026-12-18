<?php

declare(strict_types=1);

use App\Controllers\Seguridad\ActivacionController;
use App\Controllers\Seguridad\AuditController;
use App\Controllers\Seguridad\AuthController;
use App\Controllers\Seguridad\CargoController;
use App\Controllers\Seguridad\CuentaController;
use App\Controllers\Seguridad\UsuarioController;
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
        '/' => [
            'handler'    => [AuthController::class, 'showLogin'],
            'middleware' => [],
        ],
        '/login' => [
            'handler'    => [AuthController::class, 'showLogin'],
            'middleware' => [],
        ],
        '/activar-cuenta' => [
            'handler'    => [ActivacionController::class, 'mostrar'],
            'middleware' => [],
        ],
        '/mi-cuenta' => [
            'handler'    => [CuentaController::class, 'index'],
            'middleware' => [AuthMiddleware::class, SessionTimeoutMiddleware::class],
        ],
        // Verificación ligera de sesión y permisos en vivo (NO incluye SessionTimeoutMiddleware para no reiniciar inactividad)
        '/sesion/estado' => [
            'handler'    => [AuthController::class, 'estadoSesion'],
            'middleware' => [AuthMiddleware::class],
        ],

        // Cargos y Permisos (RBAC)
        '/seguridad/cargos' => [
            'handler'    => [CargoController::class, 'index'],
            'middleware' => $guardGet('seguridad.cargos.ver'),
        ],
        '/seguridad/cargos/listar' => [
            'handler'    => [CargoController::class, 'listar'],
            'middleware' => $guardGet('seguridad.cargos.ver'),
        ],
        '/seguridad/cargos/matriz' => [
            'handler'    => [CargoController::class, 'matriz'],
            'middleware' => $guardGet('seguridad.cargos.ver'),
        ],

        // Usuarios y Accesos
        '/seguridad/usuarios' => [
            'handler'    => [UsuarioController::class, 'index'],
            'middleware' => $guardGet('seguridad.usuarios.ver'),
        ],
        '/seguridad/usuarios/listar' => [
            'handler'    => [UsuarioController::class, 'listar'],
            'middleware' => $guardGet('seguridad.usuarios.ver'),
        ],
        '/seguridad/usuarios/homonimos' => [
            'handler'    => [UsuarioController::class, 'verificarHomonimos'],
            'middleware' => $guardGet('seguridad.usuarios.ver'),
        ],
        '/seguridad/usuarios/sugerir-usuario' => [
            'handler'    => [UsuarioController::class, 'sugerirUsuario'],
            'middleware' => $guardGet('seguridad.usuarios.ver'),
        ],
        '/seguridad/usuarios/buscar-terceros' => [
            'handler'    => [UsuarioController::class, 'buscarTerceros'],
            'middleware' => $guardGet('seguridad.usuarios.ver'),
        ],

        // Auditoría Forense (solo lectura + exportación)
        '/seguridad/auditoria' => [
            'handler'    => [AuditController::class, 'index'],
            'middleware' => $guardGet('seguridad.auditoria.ver'),
        ],
        '/seguridad/auditoria/listar' => [
            'handler'    => [AuditController::class, 'listar'],
            'middleware' => $guardGet('seguridad.auditoria.ver'),
        ],
        '/seguridad/auditoria/detalle' => [
            'handler'    => [AuditController::class, 'detalle'],
            'middleware' => $guardGet('seguridad.auditoria.ver'),
        ],
        '/seguridad/auditoria/usuarios' => [
            'handler'    => [AuditController::class, 'buscarUsuarios'],
            'middleware' => $guardGet('seguridad.auditoria.ver'),
        ],
        '/seguridad/auditoria/exportar' => [
            'handler'    => [AuditController::class, 'exportar'],
            'middleware' => $guardGet('seguridad.auditoria.exportar'),
        ],
    ],
    'POST' => [
        '/login' => [
            'handler'    => [AuthController::class, 'login'],
            'middleware' => [CsrfMiddleware::class],
        ],
        '/activar-cuenta' => [
            'handler'    => [ActivacionController::class, 'procesar'],
            'middleware' => [CsrfMiddleware::class],
        ],
        '/logout' => [
            'handler'    => [AuthController::class, 'logout'],
            'middleware' => [CsrfMiddleware::class],
        ],
        '/sesion/ping' => [
            'handler'    => [AuthController::class, 'ping'],
            'middleware' => [AuthMiddleware::class, CsrfMiddleware::class, SessionTimeoutMiddleware::class],
        ],
        '/mi-cuenta/cambiar-clave' => [
            'handler'    => [CuentaController::class, 'cambiarClave'],
            'middleware' => [AuthMiddleware::class, CsrfMiddleware::class, SessionTimeoutMiddleware::class],
        ],
        '/mi-cuenta/cerrar-dispositivos' => [
            'handler'    => [CuentaController::class, 'cerrarTodosLosDispositivos'],
            'middleware' => [AuthMiddleware::class, CsrfMiddleware::class, SessionTimeoutMiddleware::class],
        ],

        // Cargos y Permisos (RBAC)
        '/seguridad/cargos/crear' => [
            'handler'    => [CargoController::class, 'crear'],
            'middleware' => $guardPost('seguridad.cargos.crear'),
        ],
        '/seguridad/cargos/editar' => [
            'handler'    => [CargoController::class, 'editar'],
            'middleware' => $guardPost('seguridad.cargos.editar'),
        ],
        '/seguridad/cargos/permisos' => [
            'handler'    => [CargoController::class, 'guardarPermisos'],
            'middleware' => $guardPost('seguridad.cargos.permisos'),
        ],
        '/seguridad/cargos/estado' => [
            'handler'    => [CargoController::class, 'cambiarEstado'],
            'middleware' => $guardPost('seguridad.cargos.estado'),
        ],
        '/seguridad/cargos/eliminar' => [
            'handler'    => [CargoController::class, 'eliminar'],
            'middleware' => $guardPost('seguridad.cargos.eliminar'),
        ],

        // Usuarios y Accesos
        '/seguridad/usuarios/crear' => [
            'handler'    => [UsuarioController::class, 'crear'],
            'middleware' => $guardPost('seguridad.usuarios.crear'),
        ],
        '/seguridad/usuarios/editar' => [
            'handler'    => [UsuarioController::class, 'editar'],
            'middleware' => $guardPost('seguridad.usuarios.editar'),
        ],
        '/seguridad/usuarios/estado' => [
            'handler'    => [UsuarioController::class, 'cambiarEstado'],
            'middleware' => $guardPost('seguridad.usuarios.estado'),
        ],
        '/seguridad/usuarios/reset-clave' => [
            'handler'    => [UsuarioController::class, 'resetearClave'],
            'middleware' => $guardPost('seguridad.usuarios.reset_clave'),
        ],
        '/seguridad/usuarios/cerrar-sesiones' => [
            'handler'    => [UsuarioController::class, 'cerrarSesiones'],
            'middleware' => $guardPost('seguridad.usuarios.cerrar_sesiones'),
        ],
    ],
];
