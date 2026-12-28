<?php

declare(strict_types=1);

use App\Controllers\Ventas\ListaPrecioController;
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

$guardAuthGet = [
    AuthMiddleware::class,
    SessionTimeoutMiddleware::class,
    ForcePasswordChangeMiddleware::class,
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
        '/ventas/prevalidar-proforma' => [
            'handler'    => [VentaController::class, 'prevalidarProforma'],
            'middleware' => $guardGet('ventas.proformas.gestionar'),
        ],
        '/ventas/contexto-confirmacion' => [
            'handler'    => [VentaController::class, 'contextoConfirmacion'],
            'middleware' => $guardGet('ventas.ordenes.confirmar'),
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
        '/ventas/listas-precios' => [
            'handler'    => [ListaPrecioController::class, 'index'],
            'middleware' => $guardGet('ventas.listas_precios.ver'),
        ],
        '/ventas/listas-precios/listar' => [
            'handler'    => [ListaPrecioController::class, 'listar'],
            'middleware' => $guardGet('ventas.listas_precios.ver'),
        ],
        '/ventas/listas-precios/detalle' => [
            'handler'    => [ListaPrecioController::class, 'detalle'],
            'middleware' => $guardGet('ventas.listas_precios.ver'),
        ],
        '/ventas/listas-precios/excepciones' => [
            'handler'    => [ListaPrecioController::class, 'listarExcepciones'],
            'middleware' => $guardGet('ventas.listas_precios.ver'),
        ],
        '/ventas/listas-precios/historial' => [
            'handler'    => [ListaPrecioController::class, 'historial'],
            'middleware' => $guardGet('ventas.listas_precios.ver'),
        ],
        '/ventas/listas-precios/default' => [
            'handler'    => [ListaPrecioController::class, 'listaDefault'],
            'middleware' => $guardGet('ventas.ordenes.ver'),
        ],
        '/ventas/listas-precios/reporte/pdf' => [
            'handler'    => [ListaPrecioController::class, 'reportePdf'],
            'middleware' => $guardAuthGet,
        ],
        '/ventas/listas-precios/reporte/excel' => [
            'handler'    => [ListaPrecioController::class, 'reporteExcel'],
            'middleware' => $guardAuthGet,
        ],
    ],
    'POST' => [
        '/ventas/crear' => [
            'handler'    => [VentaController::class, 'crear'],
            'middleware' => $guardPost('ventas.ordenes.crear'),
        ],
        '/ventas/ia/extraer' => [
            'handler'    => [VentaController::class, 'extraerConIA'],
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
        '/ventas/rechazar-proforma' => [
            'handler'    => [VentaController::class, 'rechazarProforma'],
            'middleware' => $guardPost('ventas.proformas.gestionar'),
        ],
        '/ventas/convertir-proforma' => [
            'handler'    => [VentaController::class, 'convertirProforma'],
            'middleware' => $guardPost('ventas.proformas.gestionar'),
        ],
        '/ventas/listas-precios/crear' => [
            'handler'    => [ListaPrecioController::class, 'crear'],
            'middleware' => $guardPost('ventas.listas_precios.crear'),
        ],
        '/ventas/listas-precios/editar' => [
            'handler'    => [ListaPrecioController::class, 'editar'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
        '/ventas/listas-precios/estado' => [
            'handler'    => [ListaPrecioController::class, 'cambiarEstado'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
        '/ventas/listas-precios/eliminar' => [
            'handler'    => [ListaPrecioController::class, 'eliminar'],
            'middleware' => $guardPost('ventas.listas_precios.eliminar'),
        ],
        '/ventas/listas-precios/item-guardar' => [
            'handler'    => [ListaPrecioController::class, 'guardarItem'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
        '/ventas/listas-precios/item-eliminar' => [
            'handler'    => [ListaPrecioController::class, 'eliminarItem'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
        '/ventas/listas-precios/excepciones/guardar' => [
            'handler'    => [ListaPrecioController::class, 'guardarExcepcion'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
        '/ventas/listas-precios/excepciones/eliminar' => [
            'handler'    => [ListaPrecioController::class, 'eliminarExcepcion'],
            'middleware' => $guardPost('ventas.listas_precios.editar'),
        ],
    ],
];