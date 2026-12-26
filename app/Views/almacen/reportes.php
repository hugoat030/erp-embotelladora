<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposItem */
$tiposItem = isset($tiposItem) && is_array($tiposItem) ? $tiposItem : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposOperacion */
$tiposOperacion = isset($tiposOperacion) && is_array($tiposOperacion) ? $tiposOperacion : [];

/** @var callable(string): bool $tienePermiso */
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.reportes.exportar') : false;

$catalogoReportes = [
    // ALMACÉN (Activos)
    [
        'key'         => 'stock',
        'modulo'      => 'almacen',
        'modulo_lbl'  => 'Almacén',
        'titulo'      => 'Stock Valorizado y Alertas',
        'descripcion' => 'Existencias actuales por almacén, stock mínimo, costo promedio y valorización total en PEN.',
        'icono'       => $icons['stock'] ?? '',
        'icono_cls'   => 'is-success',
        'activo'      => true,
    ],
    [
        'key'         => 'kardex',
        'modulo'      => 'almacen',
        'modulo_lbl'  => 'Almacén',
        'titulo'      => 'Kardex Detallado por Periodo',
        'descripcion' => 'Historial línea por línea con saldo anterior, saldo posterior, costo unitario y documento de respaldo.',
        'icono'       => $icons['kardex'] ?? '',
        'icono_cls'   => 'is-primary',
        'activo'      => true,
    ],
    [
        'key'         => 'envases',
        'modulo'      => 'almacen',
        'modulo_lbl'  => 'Almacén',
        'titulo'      => 'Envases Retornables y Terceros',
        'descripcion' => 'Consolidado de bidones llenos, vacíos, por lavar, dañados y saldos en poder de terceros.',
        'icono'       => $icons['envases'] ?? '',
        'icono_cls'   => 'is-info',
        'activo'      => true,
    ],
    // VENTAS (Próximamente)
    [
        'key'         => 'ventas_periodo',
        'modulo'      => 'ventas',
        'modulo_lbl'  => 'Ventas',
        'titulo'      => 'Ventas por Periodo',
        'descripcion' => 'Consolidado comercial de comprobantes emitidos, montos netos, IGV y totales del periodo.',
        'icono'       => $icons['ventas'] ?? '',
        'icono_cls'   => 'is-primary',
        'activo'      => false,
    ],
    [
        'key'         => 'ventas_cliente',
        'modulo'      => 'ventas',
        'modulo_lbl'  => 'Ventas',
        'titulo'      => 'Ventas por Cliente / Distribuidor',
        'descripcion' => 'Ranking y detalle de facturación acumulada por cliente o distribuidor en el rango elegido.',
        'icono'       => $icons['cliente'] ?? '',
        'icono_cls'   => 'is-success',
        'activo'      => false,
    ],
    [
        'key'         => 'resumen_despachos',
        'modulo'      => 'ventas',
        'modulo_lbl'  => 'Ventas',
        'titulo'      => 'Resumen de Despachos',
        'descripcion' => 'Consolidado de órdenes despachadas, cantidades físicas, bonificaciones y peso total (kg).',
        'icono'       => $icons['despacho'] ?? '',
        'icono_cls'   => 'is-info',
        'activo'      => false,
    ],
    // COMPRAS (Próximamente)
    [
        'key'         => 'compras_periodo',
        'modulo'      => 'compras',
        'modulo_lbl'  => 'Compras',
        'titulo'      => 'Compras por Periodo',
        'descripcion' => 'Registro consolidado de compras e ingresos de almacén con impuestos y totales en PEN.',
        'icono'       => $icons['compras'] ?? '',
        'icono_cls'   => 'is-warning',
        'activo'      => false,
    ],
    [
        'key'         => 'compras_proveedor',
        'modulo'      => 'compras',
        'modulo_lbl'  => 'Compras',
        'titulo'      => 'Compras por Proveedor',
        'descripcion' => 'Volumen de adquisición, frecuencia de compra y montos acumulados por proveedor.',
        'icono'       => $icons['proveedor'] ?? '',
        'icono_cls'   => 'is-info',
        'activo'      => false,
    ],
    // TESORERÍA (Próximamente)
    [
        'key'         => 'tesoreria_flujo',
        'modulo'      => 'tesoreria',
        'modulo_lbl'  => 'Tesorería',
        'titulo'      => 'Flujo de Caja y Movimientos',
        'descripcion' => 'Ingresos, egresos y saldo neto acumulado por caja o cuenta bancaria en el periodo.',
        'icono'       => $icons['bancos'] ?? '',
        'icono_cls'   => 'is-success',
        'activo'      => false,
    ],
    [
        'key'         => 'tesoreria_cxc',
        'modulo'      => 'tesoreria',
        'modulo_lbl'  => 'Tesorería',
        'titulo'      => 'Cuentas por Cobrar',
        'descripcion' => 'Estado de saldos pendientes, pagos parciales y documentos vencidos por cliente.',
        'icono'       => $icons['cxc'] ?? '',
        'icono_cls'   => 'is-warning',
        'activo'      => false,
    ],
];
?>

<div id="erpReportesAlmacenApp">
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Centro de Reportes
            </h1>
            <p class="small text-secondary mb-0">
                Selecciona un reporte del catálogo para configurar sus filtros y exportarlo en Excel (.xlsx) o PDF.
            </p>
        </div>
    </div>

    <!-- Barra superior de filtrado -->
    <div class="erp-rep-toolbar mb-3">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="repCatalogSearch"
                        placeholder="Buscar reporte por nombre o descripción..."
                        autocomplete="off"
                    >
                </div>
            </div>
            <div class="col-12 col-lg-7">
                <ul class="nav nav-pills erp-rep-pills flex-wrap gap-1 justify-content-lg-end" id="repModulePills" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link active" data-rep-filter-mod="todos" role="tab" aria-selected="true">Todos</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-rep-filter-mod="almacen" role="tab" aria-selected="false">Almacén</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-rep-filter-mod="ventas" role="tab" aria-selected="false">Ventas</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-rep-filter-mod="compras" role="tab" aria-selected="false">Compras</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-rep-filter-mod="tesoreria" role="tab" aria-selected="false">Tesorería</button>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Catálogo compacto de tarjetas -->
    <div class="erp-rep-catalog-grid" id="repCatalogGrid">
        <?php foreach ($catalogoReportes as $rep): ?>
            <?php
            $searchText = mb_strtolower($rep['titulo'] . ' ' . $rep['descripcion'] . ' ' . $rep['modulo_lbl'], 'UTF-8');
            ?>
            <div
                data-rep-item
                data-rep-modulo="<?= htmlspecialchars($rep['modulo'], ENT_QUOTES, 'UTF-8') ?>"
                data-rep-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>"
            >
                <?php if ($rep['activo']): ?>
                    <button
                        type="button"
                        class="erp-rep-catalog-card"
                        data-rep-open="<?= htmlspecialchars($rep['key'], ENT_QUOTES, 'UTF-8') ?>"
                        data-rep-title="<?= htmlspecialchars($rep['titulo'], ENT_QUOTES, 'UTF-8') ?>"
                        data-rep-desc="<?= htmlspecialchars($rep['descripcion'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <div class="erp-rep-card-top">
                            <span class="erp-alm-kpi-icon erp-rep-card-icon <?= htmlspecialchars($rep['icono_cls'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                                <i class="<?= htmlspecialchars($rep['icono'], ENT_QUOTES, 'UTF-8') ?>"></i>
                            </span>
                            <h2 class="erp-rep-card-title fw-bold text-dark mb-0"><?= htmlspecialchars($rep['titulo'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <span class="badge bg-primary-subtle text-primary border erp-rep-card-badge"><?= htmlspecialchars($rep['modulo_lbl'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <p class="small mb-0 erp-rep-card-desc"><?= htmlspecialchars($rep['descripcion'], ENT_QUOTES, 'UTF-8') ?></p>
                    </button>
                <?php else: ?>
                    <div class="erp-rep-catalog-card is-disabled" aria-disabled="true">
                        <div class="erp-rep-card-top">
                            <span class="erp-alm-kpi-icon erp-rep-card-icon <?= htmlspecialchars($rep['icono_cls'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                                <i class="<?= htmlspecialchars($rep['icono'], ENT_QUOTES, 'UTF-8') ?>"></i>
                            </span>
                            <h2 class="erp-rep-card-title fw-bold text-secondary mb-0"><?= htmlspecialchars($rep['titulo'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <span class="badge bg-secondary-subtle text-secondary border erp-rep-card-badge">Próximamente</span>
                        </div>
                        <p class="small mb-0 erp-rep-card-desc"><?= htmlspecialchars($rep['descripcion'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="text-center py-5 d-none" id="repCatalogEmpty">
        <i class="<?= htmlspecialchars($icons['vacio'] ?? '', ENT_QUOTES, 'UTF-8') ?> fs-2 text-secondary d-block mb-2" aria-hidden="true"></i>
        <p class="small text-secondary mb-0">No se encontraron reportes que coincidan con tu búsqueda.</p>
    </div>
</div>

<!-- Modal único de filtros y exportación -->
<div class="modal fade" id="modalGenerarReporte" tabindex="-1" aria-labelledby="modalGenerarReporteTitle" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h6 fw-bold mb-1" id="modalGenerarReporteTitle">Generar reporte</h2>
                    <p class="small text-secondary mb-0" id="modalGenerarReporteDesc"></p>
                </div>
                <button type="button" class="btn-close align-self-start" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <!-- Filtros: Stock Valorizado y Alertas -->
                <div class="d-none" data-rep-pane="stock">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repStockAlmacen">Almacén</label>
                            <select class="form-select form-select-sm" id="repStockAlmacen">
                                <option value="">Todos los almacenes permitidos</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>"><?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repStockTipo">Tipo de ítem</label>
                            <select class="form-select form-select-sm" id="repStockTipo">
                                <option value="">Todos</option>
                                <?php foreach ($tiposItem as $clave => $meta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repStockNivel">Nivel</label>
                            <select class="form-select form-select-sm" id="repStockNivel">
                                <option value="">Todos</option>
                                <option value="ALERTA">Solo alertas</option>
                                <option value="MINIMO">En mínimo</option>
                                <option value="AGOTADO">Agotados</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Filtros: Kardex Detallado por Periodo -->
                <div class="d-none" data-rep-pane="kardex">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repKxAlmacen">Almacén</label>
                            <select class="form-select form-select-sm" id="repKxAlmacen">
                                <option value="">Todos los almacenes permitidos</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>"><?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repKxItem">Ítem (opcional)</label>
                            <select class="form-select form-select-sm" id="repKxItem"></select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repKxDesde">Desde</label>
                            <input type="date" class="form-control form-control-sm" id="repKxDesde" value="<?= date('Y-m-01') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repKxHasta">Hasta</label>
                            <input type="date" class="form-control form-control-sm" id="repKxHasta" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repKxTipo">Operación</label>
                            <select class="form-select form-select-sm" id="repKxTipo">
                                <option value="">Todas</option>
                                <?php foreach ($tiposOperacion as $clave => $meta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Filtros: Envases Retornables y Terceros -->
                <div class="d-none" data-rep-pane="envases">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repEnvAlmacen">Almacén (para hoja de planta)</label>
                            <select class="form-select form-select-sm" id="repEnvAlmacen">
                                <option value="">Todos los almacenes permitidos</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>"><?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <?php if ($puedeExportar): ?>
                    <div class="d-flex gap-2 flex-fill flex-sm-grow-0">
                        <button type="button" class="btn btn-outline-success flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-1" id="btnRepModalExcel">
                            <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Excel (.xlsx)</span>
                        </button>
                        <button type="button" class="btn btn-outline-danger flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-1" id="btnRepModalPdf">
                            <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>PDF</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
