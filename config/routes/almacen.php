<?php

declare(strict_types=1);

use App\Controllers\Almacen\EnvaseRetornableController;
use App\Controllers\Almacen\ItemCategoriaController;
use App\Controllers\Almacen\ItemController;
use App\Controllers\Almacen\KardexController;
use App\Controllers\Almacen\ReporteAlmacenController;
use App\Controllers\Almacen\StockController;
use App\Controllers\Almacen\UnidadMedidaController;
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
        // Unidades de Medida
        '/almacen/unidades' => [
            'handler'    => [UnidadMedidaController::class, 'index'],
            'middleware' => $guardGet('almacen.unidades.ver'),
        ],
        '/almacen/unidades/listar' => [
            'handler'    => [UnidadMedidaController::class, 'listar'],
            'middleware' => $guardGet('almacen.unidades.ver'),
        ],

        // Categorías de Ítems
        '/almacen/categorias/listar' => [
            'handler'    => [ItemCategoriaController::class, 'listar'],
            'middleware' => $guardGet('almacen.items.ver'),
        ],

        // Catálogo de Ítems
        '/almacen/items' => [
            'handler'    => [ItemController::class, 'index'],
            'middleware' => $guardGet('almacen.items.ver'),
        ],
        '/almacen/items/listar' => [
            'handler'    => [ItemController::class, 'listar'],
            'middleware' => $guardGet('almacen.items.ver'),
        ],
        '/almacen/items/detalle' => [
            'handler'    => [ItemController::class, 'detalle'],
            'middleware' => $guardGet('almacen.items.ver'),
        ],
        '/almacen/items/historial-compras' => [
            'handler'    => [ItemController::class, 'historialCompras'],
            'middleware' => $guardGet('almacen.items.ver'),
        ],
        // Selector remoto ligero accesible para cualquier usuario autenticado que opere Stock/Kardex/Envases/Reportes
        '/almacen/items/buscar' => [
            'handler'    => [ItemController::class, 'buscar'],
            'middleware' => $guardAuthGet,
        ],

        // Stock en Tiempo Real
        '/almacen/stock' => [
            'handler'    => [StockController::class, 'index'],
            'middleware' => $guardGet('almacen.stock.ver'),
        ],
        '/almacen/stock/listar' => [
            'handler'    => [StockController::class, 'listar'],
            'middleware' => $guardGet('almacen.stock.ver'),
        ],
        '/almacen/stock/lotes' => [
            'handler'    => [StockController::class, 'lotes'],
            'middleware' => $guardGet('almacen.stock.ver'),
        ],
        '/almacen/stock/lotes-item' => [
            'handler'    => [StockController::class, 'lotesItem'],
            'middleware' => $guardGet('almacen.kardex.ver'),
        ],
        '/almacen/stock/saldo' => [
            'handler'    => [StockController::class, 'saldoPuntual'],
            'middleware' => $guardGet('almacen.kardex.ver'),
        ],

        // Kardex Transaccional
        '/almacen/kardex' => [
            'handler'    => [KardexController::class, 'index'],
            'middleware' => $guardGet('almacen.kardex.ver'),
        ],
        '/almacen/kardex/listar' => [
            'handler'    => [KardexController::class, 'listar'],
            'middleware' => $guardGet('almacen.kardex.ver'),
        ],
        '/almacen/kardex/detalle' => [
            'handler'    => [KardexController::class, 'detalle'],
            'middleware' => $guardGet('almacen.kardex.ver'),
        ],

        // Envases Retornables
        '/almacen/envases' => [
            'handler'    => [EnvaseRetornableController::class, 'index'],
            'middleware' => $guardGet('almacen.envases.ver'),
        ],
        '/almacen/envases/listar-almacen' => [
            'handler'    => [EnvaseRetornableController::class, 'listarAlmacen'],
            'middleware' => $guardGet('almacen.envases.ver'),
        ],
        '/almacen/envases/listar-terceros' => [
            'handler'    => [EnvaseRetornableController::class, 'listarTerceros'],
            'middleware' => $guardGet('almacen.envases.ver'),
        ],
        '/almacen/envases/listar-movimientos' => [
            'handler'    => [EnvaseRetornableController::class, 'listarMovimientos'],
            'middleware' => $guardGet('almacen.envases.ver'),
        ],

        // Centro de Reportes PDF / Excel
        '/almacen/reportes' => [
            'handler'    => [ReporteAlmacenController::class, 'index'],
            'middleware' => $guardGet('almacen.reportes.ver'),
        ],
        '/almacen/reportes/stock/excel' => [
            'handler'    => [ReporteAlmacenController::class, 'stockExcel'],
            'middleware' => $guardGet('almacen.stock.exportar'),
        ],
        '/almacen/reportes/stock/pdf' => [
            'handler'    => [ReporteAlmacenController::class, 'stockPdf'],
            'middleware' => $guardGet('almacen.stock.exportar'),
        ],
        '/almacen/reportes/kardex/excel' => [
            'handler'    => [ReporteAlmacenController::class, 'kardexExcel'],
            'middleware' => $guardGet('almacen.kardex.exportar'),
        ],
        '/almacen/reportes/kardex/pdf' => [
            'handler'    => [ReporteAlmacenController::class, 'kardexPdf'],
            'middleware' => $guardGet('almacen.kardex.exportar'),
        ],
        '/almacen/reportes/envases/excel' => [
            'handler'    => [ReporteAlmacenController::class, 'envasesExcel'],
            'middleware' => $guardGet('almacen.reportes.exportar'),
        ],
        '/almacen/reportes/envases/pdf' => [
            'handler'    => [ReporteAlmacenController::class, 'envasesPdf'],
            'middleware' => $guardGet('almacen.reportes.exportar'),
        ],
        '/almacen/reportes/toma-fisica' => [
            'handler'    => [ReporteAlmacenController::class, 'tomaFisicaImprimir'],
            'middleware' => $guardGet('almacen.stock.exportar'),
        ],
        '/almacen/reportes/toma-fisica/excel' => [
            'handler'    => [ReporteAlmacenController::class, 'tomaFisicaExcel'],
            'middleware' => $guardGet('almacen.stock.exportar'),
        ],
    ],
    'POST' => [
        // Unidades de Medida
        '/almacen/unidades/crear' => [
            'handler'    => [UnidadMedidaController::class, 'crear'],
            'middleware' => $guardPost('almacen.unidades.crear'),
        ],
        '/almacen/unidades/editar' => [
            'handler'    => [UnidadMedidaController::class, 'editar'],
            'middleware' => $guardPost('almacen.unidades.editar'),
        ],
        '/almacen/unidades/estado' => [
            'handler'    => [UnidadMedidaController::class, 'cambiarEstado'],
            'middleware' => $guardPost('almacen.unidades.estado'),
        ],
        '/almacen/unidades/eliminar' => [
            'handler'    => [UnidadMedidaController::class, 'eliminar'],
            'middleware' => $guardPost('almacen.unidades.eliminar'),
        ],

        // Categorías de Ítems
        '/almacen/categorias/crear' => [
            'handler'    => [ItemCategoriaController::class, 'crear'],
            'middleware' => $guardPost('almacen.items.crear'),
        ],
        '/almacen/categorias/editar' => [
            'handler'    => [ItemCategoriaController::class, 'editar'],
            'middleware' => $guardPost('almacen.items.editar'),
        ],
        '/almacen/categorias/eliminar' => [
            'handler'    => [ItemCategoriaController::class, 'eliminar'],
            'middleware' => $guardPost('almacen.items.eliminar'),
        ],

        // Catálogo de Ítems
        '/almacen/items/crear' => [
            'handler'    => [ItemController::class, 'crear'],
            'middleware' => $guardPost('almacen.items.crear'),
        ],
        '/almacen/items/editar' => [
            'handler'    => [ItemController::class, 'editar'],
            'middleware' => $guardPost('almacen.items.editar'),
        ],
        '/almacen/items/estado' => [
            'handler'    => [ItemController::class, 'cambiarEstado'],
            'middleware' => $guardPost('almacen.items.estado'),
        ],
        '/almacen/items/eliminar' => [
            'handler'    => [ItemController::class, 'eliminar'],
            'middleware' => $guardPost('almacen.items.eliminar'),
        ],

        // Kardex Transaccional (registrar valida en controlador crear vs ajustar según tipo_operacion)
        '/almacen/kardex/registrar' => [
            'handler'    => [KardexController::class, 'registrar'],
            'middleware' => $guardPost('almacen.kardex.ver'),
        ],
        '/almacen/kardex/anular' => [
            'handler'    => [KardexController::class, 'anular'],
            'middleware' => $guardPost('almacen.kardex.anular'),
        ],

        // Envases Retornables (registrar valida en controlador crear vs editar según tipo_evento)
        '/almacen/envases/registrar' => [
            'handler'    => [EnvaseRetornableController::class, 'registrar'],
            'middleware' => $guardPost('almacen.envases.ver'),
        ],
    ],
];
