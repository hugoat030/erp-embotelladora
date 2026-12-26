<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, array{etiqueta: string, badge: string, prefijo: string, icono: string}> $tiposOperacion */
$tiposOperacion = isset($tiposOperacion) && is_array($tiposOperacion) ? $tiposOperacion : [];
/** @var array<string, string> $subtiposSugeridos */
$subtiposSugeridos = isset($subtiposSugeridos) && is_array($subtiposSugeridos) ? $subtiposSugeridos : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('almacen.kardex.crear') : false;
$puedeAjustar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.kardex.ajustar') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('almacen.kardex.anular') : false;
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.kardex.exportar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'ajustar'  => $puedeAjustar,
    'anular'   => $puedeAnular,
    'exportar' => $puedeExportar,
];
?>

<div
    id="erpKardexApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Kardex de Almacén
            </h1>
            <p class="small text-secondary mb-0">
                Historial de entradas, salidas, transferencias y ajustes de inventario.
            </p>
        </div>

        <div class="erp-alm-header-actions flex-nowrap">
            <?php if ($puedeExportar): ?>
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Reportes</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li>
                            <button type="button" class="dropdown-item d-flex align-items-center gap-2" id="btnExportKardexExcel">
                                <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                                <span>Exportar Excel</span>
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item d-flex align-items-center gap-2" id="btnExportKardexPdf">
                                <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                                <span>Exportar PDF</span>
                            </button>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/almacen/reportes', ENT_QUOTES, 'UTF-8') ?>" class="dropdown-item d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Centro de Reportes</span>
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if ($puedeCrear || $puedeAjustar): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoKardex">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Registrar movimiento</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Movimientos hoy</div>
                <div class="erp-alm-kpi-value" id="kpiKardexHoy">—</div>
                <div class="erp-alm-kpi-sub" id="kpiKardexTotal">0 documentos totales</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Entradas (mes)</div>
                <div class="erp-alm-kpi-value text-success" id="kpiKardexEntradas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['entrada'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Salidas (mes)</div>
                <div class="erp-alm-kpi-value text-danger" id="kpiKardexSalidas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['salida'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Documentos anulados</div>
                <div class="erp-alm-kpi-value" id="kpiKardexAnulados">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['anular'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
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
                        id="kardexSearch"
                        placeholder="Buscar por código, referencia, motivo o tercero..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="kardexFilterTipo" aria-label="Tipo de operación">
                    <option value="">Todos los tipos</option>
                    <?php foreach ($tiposOperacion as $clave => $meta): ?>
                        <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="kardexFilterAlmacen" aria-label="Almacén">
                    <option value="">Todos los almacenes</option>
                    <?php foreach ($almacenesPermitidos as $alm): ?>
                        <option value="<?= (int) $alm['id'] ?>">
                            <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm" id="kardexFilterItem" aria-label="Filtrar por ítem"></select>

                <input type="date" class="form-control form-control-sm w-auto" id="kardexFilterDesde" aria-label="Fecha desde" title="Desde">
                <input type="date" class="form-control form-control-sm w-auto" id="kardexFilterHasta" aria-label="Fecha hasta" title="Hasta">

                <select class="form-select form-select-sm w-auto" id="kardexFilterEstado" aria-label="Estado">
                    <option value="">Todos estados</option>
                    <option value="CONFIRMADO">Confirmados</option>
                    <option value="ANULADO">Anulados</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosKardex">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="kardexPerPage" class="mb-0">Mostrar</label>
                <select id="kardexPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="kardexTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="kardexTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Fecha</th>
                        <th>Operación</th>
                        <th>Almacén(es)</th>
                        <th>Motivo / Tercero</th>
                        <th class="text-center">Ítems</th>
                        <th class="text-end">Valorizado</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="kardexTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="kardexSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de Kardex">
                <ul class="pagination pagination-sm mb-0" id="kardexPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_kardex_nuevo.php'; ?>
<?php require __DIR__ . '/partials/_modal_kardex_detalle.php'; ?>
