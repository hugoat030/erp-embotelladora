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
?>

<div id="erpReportesAlmacenApp">
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Centro de Reportes de Almacén
            </h1>
            <p class="small text-secondary mb-0">
                Emite reportes gerenciales en PDF y Excel (.xlsx sanitizado) respetando tu alcance de almacenes asignados.
            </p>
        </div>
    </div>

    <div class="row g-3">
        <!-- REPORTE 1: STOCK VALORIZADO -->
        <div class="col-12 col-lg-4">
            <div class="erp-alm-report-card">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h2 class="h6 fw-bold mb-0">Stock Valorizado y Alertas</h2>
                        <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                            <i class="<?= htmlspecialchars($icons['stock'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                        </span>
                    </div>
                    <p class="small text-secondary mb-3">
                        Existencias actuales por almacén, stock mínimo, costo promedio ponderado y valorización total en soles (PEN).
                    </p>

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

                <?php if ($puedeExportar): ?>
                    <div class="d-flex gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-sm btn-outline-success flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepStockExcel">
                            <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Excel (.xlsx)</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepStockPdf">
                            <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>PDF</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- REPORTE 2: KARDEX DETALLADO -->
        <div class="col-12 col-lg-4">
            <div class="erp-alm-report-card">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h2 class="h6 fw-bold mb-0">Kardex Detallado por Periodo</h2>
                        <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                            <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                        </span>
                    </div>
                    <p class="small text-secondary mb-3">
                        Historial línea por línea con saldo anterior, saldo posterior, costo unitario, lote y documento de respaldo.
                    </p>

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

                <?php if ($puedeExportar): ?>
                    <div class="d-flex gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-sm btn-outline-success flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepKxExcel">
                            <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Excel (.xlsx)</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepKxPdf">
                            <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>PDF</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- REPORTE 3: ENVASES RETORNABLES -->
        <div class="col-12 col-lg-4">
            <div class="erp-alm-report-card">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h2 class="h6 fw-bold mb-0">Envases Retornables y Terceros</h2>
                        <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                            <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                        </span>
                    </div>
                    <p class="small text-secondary mb-3">
                        Consolidado de bidones llenos, vacíos disponibles, por lavar, dañados en almacén y cuenta corriente en poder de clientes y distribuidores.
                    </p>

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

                <?php if ($puedeExportar): ?>
                    <div class="d-flex gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-sm btn-outline-success flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepEnvExcel">
                            <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Excel (.xlsx)</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger flex-fill d-inline-flex align-items-center justify-content-center gap-1" id="btnRepEnvPdf">
                            <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>PDF</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
