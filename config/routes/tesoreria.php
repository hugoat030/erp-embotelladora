<?php

declare(strict_types=1);

use App\Controllers\Tesoreria\TesoreriaController;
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
        '/tesoreria/cuentas' => [
            'handler'    => [TesoreriaController::class, 'cuentas'],
            'middleware' => $guardGet('tesoreria.cuentas.ver'),
        ],
        '/tesoreria/cuentas/listar' => [
            'handler'    => [TesoreriaController::class, 'listarCuentas'],
            'middleware' => $guardGet('tesoreria.cuentas.ver'),
        ],
        '/tesoreria/cuentas/obtener' => [
            'handler'    => [TesoreriaController::class, 'obtenerCuenta'],
            'middleware' => $guardGet('tesoreria.cuentas.ver'),
        ],
        '/tesoreria/conceptos' => [
            'handler'    => [TesoreriaController::class, 'conceptos'],
            'middleware' => $guardGet('tesoreria.conceptos.ver'),
        ],
        '/tesoreria/conceptos/listar' => [
            'handler'    => [TesoreriaController::class, 'listarConceptos'],
            'middleware' => $guardGet('tesoreria.conceptos.ver'),
        ],
        '/tesoreria/conceptos/obtener' => [
            'handler'    => [TesoreriaController::class, 'obtenerConcepto'],
            'middleware' => $guardGet('tesoreria.conceptos.ver'),
        ],
        '/tesoreria/movimientos' => [
            'handler'    => [TesoreriaController::class, 'movimientos'],
            'middleware' => $guardGet('tesoreria.movimientos.ver'),
        ],
        '/tesoreria/movimientos/listar' => [
            'handler'    => [TesoreriaController::class, 'listarMovimientos'],
            'middleware' => $guardGet('tesoreria.movimientos.ver'),
        ],
        '/tesoreria/movimientos/detalle' => [
            'handler'    => [TesoreriaController::class, 'detalleMovimiento'],
            'middleware' => $guardGet('tesoreria.movimientos.ver'),
        ],
        '/tesoreria/movimientos/voucher' => [
            'handler'    => [TesoreriaController::class, 'verVoucher'],
            'middleware' => $guardGet('tesoreria.movimientos.ver'),
        ],
        '/tesoreria/cxc' => [
            'handler'    => [TesoreriaController::class, 'cxc'],
            'middleware' => $guardGet('tesoreria.cxc.ver'),
        ],
        '/tesoreria/cxc/listar' => [
            'handler'    => [TesoreriaController::class, 'listarCxc'],
            'middleware' => $guardGet('tesoreria.cxc.ver'),
        ],
        '/tesoreria/cxc/historial' => [
            'handler'    => [TesoreriaController::class, 'listarHistorialCxc'],
            'middleware' => $guardGet('tesoreria.cxc.ver'),
        ],
        '/tesoreria/cxc/preview-fifo' => [
            'handler'    => [TesoreriaController::class, 'previewFifoCxc'],
            'middleware' => $guardGet('tesoreria.cxc.cobrar'),
        ],
        '/tesoreria/cxp' => [
            'handler'    => [TesoreriaController::class, 'cxp'],
            'middleware' => $guardGet('tesoreria.cxp.ver'),
        ],
        '/tesoreria/cxp/listar' => [
            'handler'    => [TesoreriaController::class, 'listarCxp'],
            'middleware' => $guardGet('tesoreria.cxp.ver'),
        ],
        '/tesoreria/cxp/historial' => [
            'handler'    => [TesoreriaController::class, 'listarHistorialCxp'],
            'middleware' => $guardGet('tesoreria.cxp.ver'),
        ],
        '/tesoreria/cxp/preview-fifo' => [
            'handler'    => [TesoreriaController::class, 'previewFifoCxp'],
            'middleware' => $guardGet('tesoreria.cxp.pagar'),
        ],
        '/tesoreria/documentos/vouchers' => [
            'handler'    => [TesoreriaController::class, 'vouchersPorDocumento'],
            'middleware' => [
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
            ],
        ],
        '/tesoreria/tipo-cambio/actual' => [
            'handler'    => [TesoreriaController::class, 'tipoCambioActual'],
            'middleware' => [
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
            ],
        ],
    ],
    'POST' => [
        '/tesoreria/tipo-cambio/guardar' => [
            'handler'    => [TesoreriaController::class, 'guardarTipoCambio'],
            'middleware' => $guardPost('tesoreria.tipo_cambio.editar'),
        ],
        '/tesoreria/cuentas/crear' => [
            'handler'    => [TesoreriaController::class, 'crearCuenta'],
            'middleware' => $guardPost('tesoreria.cuentas.crear'),
        ],
        '/tesoreria/cuentas/editar' => [
            'handler'    => [TesoreriaController::class, 'editarCuenta'],
            'middleware' => $guardPost('tesoreria.cuentas.editar'),
        ],
        '/tesoreria/cuentas/estado' => [
            'handler'    => [TesoreriaController::class, 'estadoCuenta'],
            'middleware' => $guardPost('tesoreria.cuentas.estado'),
        ],
        '/tesoreria/cuentas/eliminar' => [
            'handler'    => [TesoreriaController::class, 'eliminarCuenta'],
            'middleware' => $guardPost('tesoreria.cuentas.eliminar'),
        ],
        '/tesoreria/conceptos/crear' => [
            'handler'    => [TesoreriaController::class, 'crearConcepto'],
            'middleware' => $guardPost('tesoreria.conceptos.crear'),
        ],
        '/tesoreria/conceptos/editar' => [
            'handler'    => [TesoreriaController::class, 'editarConcepto'],
            'middleware' => $guardPost('tesoreria.conceptos.editar'),
        ],
        '/tesoreria/conceptos/estado' => [
            'handler'    => [TesoreriaController::class, 'estadoConcepto'],
            'middleware' => $guardPost('tesoreria.conceptos.estado'),
        ],
        '/tesoreria/conceptos/eliminar' => [
            'handler'    => [TesoreriaController::class, 'eliminarConcepto'],
            'middleware' => $guardPost('tesoreria.conceptos.eliminar'),
        ],
        '/tesoreria/movimientos/crear' => [
            'handler'    => [TesoreriaController::class, 'registrarMovimiento'],
            'middleware' => $guardPost('tesoreria.movimientos.crear'),
        ],
        '/tesoreria/movimientos/anular' => [
            'handler'    => [TesoreriaController::class, 'anularMovimiento'],
            'middleware' => $guardPost('tesoreria.movimientos.anular'),
        ],
        '/tesoreria/cxc/cobrar' => [
            'handler'    => [TesoreriaController::class, 'cobrarVenta'],
            'middleware' => $guardPost('tesoreria.cxc.cobrar'),
        ],
        '/tesoreria/cxc/cobrar-fifo' => [
            'handler'    => [TesoreriaController::class, 'cobrarFifoCxc'],
            'middleware' => $guardPost('tesoreria.cxc.cobrar'),
        ],
        '/tesoreria/cxp/pagar' => [
            'handler'    => [TesoreriaController::class, 'pagarCompra'],
            'middleware' => $guardPost('tesoreria.cxp.pagar'),
        ],
        '/tesoreria/cxp/pagar-fifo' => [
            'handler'    => [TesoreriaController::class, 'pagarFifoCxp'],
            'middleware' => $guardPost('tesoreria.cxp.pagar'),
        ],
    ],
];
