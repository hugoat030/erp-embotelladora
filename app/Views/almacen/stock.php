<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposItem */
$tiposItem = isset($tiposItem) && is_array($tiposItem) ? $tiposItem : [];

/** @var callable(string): bool $tienePermiso */
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.stock.exportar') : false;
$puedeKardex = isset($tienePermiso) ? (bool) $tienePermiso('almacen.kardex.ver') : false;
?>

<div id="erpStockApp">
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['stock'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Stock en Tiempo Real y Lotes (FEFO)
            </h1>
            <p class="small text-secondary mb-0">
                Saldos por almacén calculados exclusivamente desde Kardex confirmado, con trazabilidad de lotes, caducidad FEFO y valorización por costo promedio.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeKardex): ?>
                <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/almacen/kardex', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Ir al Kardex</span>
                </a>
            <?php endif; ?>
            <?php if ($puedeExportar): ?>
                <button type="button" class="btn btn-outline-success d-inline-flex align-items-center gap-1" id="btnExportStockExcel">
                    <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Excel</span>
                </button>
                <button type="button" class="btn btn-outline-danger d-inline-flex align-items-center gap-1" id="btnExportStockPdf">
                    <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>PDF</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Ítems con saldo</div>
                <div class="erp-alm-kpi-value" id="kpiStockConStock">—</div>
                <div class="erp-alm-kpi-sub" id="kpiStockRegistros">0 registros totales</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['stock'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Alerta mínimo</div>
                <div class="erp-alm-kpi-value text-warning" id="kpiStockMinimo">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['alerta_stock'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Agotados (0)</div>
                <div class="erp-alm-kpi-value text-danger" id="kpiStockAgotados">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['inactivo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Valorización / Peso</div>
                <div class="erp-alm-kpi-value" id="kpiStockValor">S/ 0.00</div>
                <div class="erp-alm-kpi-sub erp-mono" id="kpiStockToneladas">0.000 t (0.00 kg)</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small" id="stockLotesResumenBar">
        <span class="text-secondary fw-semibold me-1">
            <i class="<?= htmlspecialchars($icons['lote'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
            Caducidad FEFO:
        </span>
        <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" data-quick-nivel="CON_LOTES" title="Filtrar ítems con lotes activos">
            <span class="erp-alm-pill-flag">Lotes activos: <strong class="erp-mono" id="kpiLotesActivos">0</strong></span>
        </button>
        <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" data-quick-nivel="LOTE_VENCIDO" title="Filtrar saldos con lotes vencidos">
            <span class="badge erp-badge-danger">Vencidos: <strong class="erp-mono" id="kpiLotesVencidos">0</strong></span>
        </button>
        <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" data-quick-nivel="LOTE_POR_VENCER" title="Filtrar saldos con lotes por vencer en 30 días o menos">
            <span class="badge erp-badge-warning">Por vencer (≤ 30d): <strong class="erp-mono" id="kpiLotesPorVencer">0</strong></span>
        </button>
        <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" data-quick-nivel="LOTE_VIGENTE" title="Filtrar saldos con lotes vigentes">
            <span class="badge erp-badge-success">Vigentes: <strong class="erp-mono" id="kpiLotesVigentes">0</strong></span>
        </button>
        <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" data-quick-nivel="CUARENTENA" title="Filtrar almacenes en cuarentena">
            <span class="badge erp-badge-info">Cuarentena: <strong class="erp-mono" id="kpiLotesCuarentena">0</strong></span>
        </button>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-alm-filters">
                <div class="input-group input-group-sm erp-alm-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="stockSearch"
                        placeholder="Buscar por SKU, ítem, lote o almacén..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="stockFilterAlmacen" aria-label="Filtrar por almacén">
                    <option value="">Todos los almacenes permitidos</option>
                    <?php foreach ($almacenesPermitidos as $alm): ?>
                        <option value="<?= (int) $alm['id'] ?>">
                            <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="stockFilterTipo" aria-label="Filtrar por tipo de ítem">
                    <option value="">Todos los tipos de ítem</option>
                    <?php foreach ($tiposItem as $clave => $meta): ?>
                        <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="stockFilterNivel" aria-label="Filtrar por nivel o caducidad">
                    <option value="">Todos los niveles</option>
                    <optgroup label="Niveles de stock">
                        <option value="ALERTA">En alerta (con umbral activo)</option>
                        <option value="MINIMO">Solo stock mínimo</option>
                        <option value="AGOTADO">Solo agotados (con umbral)</option>
                        <option value="SALUDABLE">Solo saludables</option>
                        <option value="SIN_UMBRAL">Sin umbral configurado</option>
                        <option value="CUARENTENA">En cuarentena</option>
                    </optgroup>
                    <optgroup label="Lotes y caducidad (FEFO)">
                        <option value="LOTE_ALERTA">Caducidad en alerta (Vencidos + ≤ 30d)</option>
                        <option value="LOTE_VENCIDO">Con lotes vencidos</option>
                        <option value="LOTE_POR_VENCER">Con lotes por vencer (≤ 30d)</option>
                        <option value="LOTE_VIGENTE">Con lotes vigentes</option>
                        <option value="CON_LOTES">Solo ítems con lotes activos</option>
                    </optgroup>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosStock">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="stockPerPage" class="mb-0">Mostrar</label>
                <select id="stockPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="stockTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="stockTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Almacén</th>
                        <th>SKU</th>
                        <th>Ítem</th>
                        <th>Lotes / Caducidad (FEFO)</th>
                        <th class="text-end">Stock actual</th>
                        <th class="text-end">Stock mínimo</th>
                        <th class="text-end">Costo prom.</th>
                        <th class="text-end">Valor total</th>
                        <th class="text-center">Nivel</th>
                        <th>Últ. movimiento</th>
                    </tr>
                </thead>
                <tbody id="stockTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="stockSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de stock">
                <ul class="pagination pagination-sm mb-0" id="stockPagination"></ul>
            </nav>
        </div>
    </div>
</div>
