<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<int, array<string, mixed>> $categoriasActivas */
$categoriasActivas = isset($categoriasActivas) && is_array($categoriasActivas) ? $categoriasActivas : [];
/** @var array<int, array<string, mixed>> $listasPreciosActivas */
$listasPreciosActivas = isset($listasPreciosActivas) && is_array($listasPreciosActivas) ? $listasPreciosActivas : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposItem */
$tiposItem = isset($tiposItem) && is_array($tiposItem) ? $tiposItem : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposOperacion */
$tiposOperacion = isset($tiposOperacion) && is_array($tiposOperacion) ? $tiposOperacion : [];

/** @var callable(string): bool $tienePermiso */
$puedeExportarAlmacen = isset($tienePermiso) ? (bool) $tienePermiso('almacen.reportes.exportar') : false;
$puedeExportarStock = isset($tienePermiso) ? ((bool) $tienePermiso('almacen.stock.exportar') || $puedeExportarAlmacen) : false;
$puedeExportarKardex = isset($tienePermiso) ? ((bool) $tienePermiso('almacen.kardex.exportar') || $puedeExportarAlmacen) : false;
$puedeExportarTarifario = isset($tienePermiso)
    ? ((bool) $tienePermiso('ventas.listas_precios.exportar') || (bool) $tienePermiso('ventas.ordenes.exportar') || $puedeExportarAlmacen)
    : false;
$puedeExportar = $puedeExportarAlmacen || $puedeExportarStock || $puedeExportarKardex || $puedeExportarTarifario;

$catalogoReportes = [
    // ALMACÉN (Activos)
    [
        'key'            => 'stock',
        'modulo'         => 'almacen',
        'modulo_lbl'     => 'Almacén',
        'titulo'         => 'Stock Valorizado y Alertas',
        'descripcion'    => 'Existencias actuales por almacén, stock mínimo, costo promedio y valorización total en PEN.',
        'icono'          => $icons['stock'] ?? '',
        'icono_cls'      => 'is-success',
        'activo'         => true,
        'puede_exportar' => $puedeExportarStock,
    ],
    [
        'key'            => 'toma_fisica',
        'modulo'         => 'almacen',
        'modulo_lbl'     => 'Almacén',
        'titulo'         => 'Toma Física de Inventario',
        'descripcion'    => 'Hoja imprimible para auditoría física agrupada por presentación, con espacio para conteo y diferencia.',
        'icono'          => $icons['proforma'] ?? '',
        'icono_cls'      => 'is-warning',
        'activo'         => true,
        'puede_exportar' => $puedeExportarStock,
    ],
    [
        'key'            => 'kardex',
        'modulo'         => 'almacen',
        'modulo_lbl'     => 'Almacén',
        'titulo'         => 'Kardex Detallado por Periodo',
        'descripcion'    => 'Historial línea por línea con saldo anterior, saldo posterior, costo unitario y documento de respaldo.',
        'icono'          => $icons['kardex'] ?? '',
        'icono_cls'      => 'is-primary',
        'activo'         => true,
        'puede_exportar' => $puedeExportarKardex,
    ],
    [
        'key'            => 'envases',
        'modulo'         => 'almacen',
        'modulo_lbl'     => 'Almacén',
        'titulo'         => 'Envases Retornables y Terceros',
        'descripcion'    => 'Consolidado de bidones llenos, vacíos, por lavar, dañados y saldos en poder de terceros.',
        'icono'          => $icons['envases'] ?? '',
        'icono_cls'      => 'is-info',
        'activo'         => true,
        'puede_exportar' => $puedeExportarAlmacen,
    ],
    // VENTAS
    [
        'key'            => 'listas_precios',
        'modulo'         => 'ventas',
        'modulo_lbl'     => 'Ventas',
        'titulo'         => 'Tarifario / Listas de Precios',
        'descripcion'    => 'Catálogo comercial de productos y escalas de precio por lista activa o tarifa efectiva por cliente.',
        'icono'          => $icons['categorias'] ?? '',
        'icono_cls'      => 'is-primary',
        'activo'         => true,
        'puede_exportar' => $puedeExportarTarifario,
    ],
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
                        data-rep-can-export="<?= !empty($rep['puede_exportar']) ? '1' : '0' ?>"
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

                <!-- Filtros: Toma Física de Inventario -->
                <div class="d-none" data-rep-pane="toma_fisica">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repTfAlmacen">Almacén</label>
                            <select class="form-select form-select-sm" id="repTfAlmacen">
                                <option value="">Todos los almacenes permitidos</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>"><?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repTfTipo">Tipo de ítem</label>
                            <select class="form-select form-select-sm" id="repTfTipo">
                                <option value="">Todos</option>
                                <?php foreach ($tiposItem as $clave => $meta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1" for="repTfCategoria">Categoría</label>
                            <select class="form-select form-select-sm" id="repTfCategoria">
                                <option value="">Todas</option>
                                <?php foreach ($categoriasActivas as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"><?= htmlspecialchars((string) $cat['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 pt-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="repTfIncluirCero">
                                <label class="form-check-label small" for="repTfIncluirCero">Incluir ítems con stock en cero</label>
                            </div>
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

                <!-- Filtros: Tarifario / Listas de Precios -->
                <div class="d-none" data-rep-pane="listas_precios">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1" for="repLpModo">Modo del reporte</label>
                            <select class="form-select form-select-sm" id="repLpModo">
                                <option value="LISTA" selected>Por Lista de Precios</option>
                                <option value="CLIENTE">Por Cliente específico (tarifa efectiva)</option>
                            </select>
                        </div>
                        <div class="col-12" id="repLpListaGroup">
                            <label class="form-label small fw-semibold mb-1" for="repLpListaId">Lista de precios</label>
                            <select class="form-select form-select-sm" id="repLpListaId">
                                <?php if (empty($listasPreciosActivas)): ?>
                                    <option value="">Sin listas de precios activas</option>
                                <?php else: ?>
                                    <?php foreach ($listasPreciosActivas as $lp): ?>
                                        <option
                                            value="<?= (int) $lp['id'] ?>"
                                            <?= !empty($lp['es_default']) ? 'selected' : '' ?>
                                        ><?= htmlspecialchars((string) $lp['nombre'] . (!empty($lp['es_default']) ? ' (Por defecto)' : ''), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-12 d-none" id="repLpClienteGroup">
                            <label class="form-label small fw-semibold mb-1" for="repLpTerceroId">Cliente</label>
                            <select class="form-select form-select-sm" id="repLpTerceroId"></select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <?php if ($puedeExportar): ?>
                    <div class="d-flex gap-2 flex-fill flex-sm-grow-0" id="repModalExportActions">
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
