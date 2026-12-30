<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenes */
$almacenes = isset($almacenes) && is_array($almacenes) ? $almacenes : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.editar') : false;
$puedeConfirmar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.confirmar') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.anular') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.eliminar') : false;
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.ordenes.exportar') : false;

$permisosUi = [
    'crear'     => $puedeCrear,
    'editar'    => $puedeEditar,
    'confirmar' => $puedeConfirmar,
    'anular'    => $puedeAnular,
    'eliminar'  => $puedeEliminar,
    'exportar'  => $puedeExportar,
];
?>

<div
    id="erpOrdenesProdApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-almacen-default-id="<?= (int) ($almacenDefaultId ?? 0) ?>"
    data-almacenes="<?= htmlspecialchars((string) json_encode(array_map(static fn (array $a): array => [
        'id'     => (int) $a['id'],
        'codigo' => (string) ($a['codigo'] ?? ''),
        'nombre' => (string) ($a['nombre'] ?? ''),
    ], $almacenes), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['produccion'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Órdenes de Producción
            </h1>
            <p class="small text-secondary mb-0">
                Programa lotes con horario, consumos reales multi-almacén por lote, llenado de envases retornables e ingreso automático a Kardex.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaOrdenProd">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva orden</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total órdenes</div>
                <div class="erp-alm-kpi-value" id="kpiOpTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['produccion'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Borradores</div>
                <div class="erp-alm-kpi-value" id="kpiOpBorradores">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['borrador'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Confirmadas</div>
                <div class="erp-alm-kpi-value" id="kpiOpConfirmadas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Anuladas</div>
                <div class="erp-alm-kpi-value" id="kpiOpAnuladas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-danger" aria-hidden="true">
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
                    <input type="search" class="form-control" id="opSearch" placeholder="Código, producto, receta o lote..." autocomplete="off">
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="opFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="BORRADOR">Borradores</option>
                    <option value="CONFIRMADA">Confirmadas</option>
                    <option value="ANULADA">Anuladas</option>
                </select>

                <input type="date" class="form-control form-control-sm erp-alm-filter-select" id="opFilterDesde" aria-label="Fecha desde">
                <input type="date" class="form-control form-control-sm erp-alm-filter-select" id="opFilterHasta" aria-label="Fecha hasta">

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="opClearFilters">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Producto / Receta</th>
                        <th>Fecha y horario</th>
                        <th class="text-end">Lotes / Cant. PT</th>
                        <th class="text-end">Costo Unit. PT</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="opTableBody"></tbody>
            </table>
        </div>

        <div id="opTableState" class="erp-table-state d-none"></div>

        <div class="erp-table-footer">
            <div class="small text-secondary" id="opPaginationInfo">Mostrando 0–0 de 0 registros</div>
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="opPerPage" aria-label="Registros por página">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <div class="btn-group btn-group-sm" id="opPaginationControls"></div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_orden.php'; ?>
<?php require __DIR__ . '/partials/_modal_confirmar_orden.php'; ?>
<?php require __DIR__ . '/partials/_modal_orden_detalle.php'; ?>
