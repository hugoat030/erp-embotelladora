<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenes */
$almacenes = isset($almacenes) && is_array($almacenes) ? $almacenes : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('produccion.recetas.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.recetas.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('produccion.recetas.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('produccion.recetas.eliminar') : false;
$puedeSimular = isset($tienePermiso) ? (bool) $tienePermiso('produccion.recetas.simular') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
    'simular'  => $puedeSimular,
];
?>

<div
    id="erpRecetasApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['recetas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Recetas (BOM)
            </h1>
            <p class="small text-secondary mb-0">
                Gestiona listas de materiales, versiones, rendimiento por lote y simulación de explosión de insumos sin afectar stock.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeSimular): ?>
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" id="btnAbrirSimuladorBom">
                    <i class="<?= htmlspecialchars($icons['simulador'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Simular explosión</span>
                </button>
            <?php endif; ?>
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaReceta">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva receta</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total recetas</div>
                <div class="erp-alm-kpi-value" id="kpiRecetasTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['recetas'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Activas</div>
                <div class="erp-alm-kpi-value" id="kpiRecetasActivas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Vigentes</div>
                <div class="erp-alm-kpi-value" id="kpiRecetasVigentes">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Sin insumos</div>
                <div class="erp-alm-kpi-value" id="kpiRecetasSinInsumos">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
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
                        id="recetasSearch"
                        placeholder="Buscar por código, nombre o producto..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="recetasFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activas</option>
                    <option value="INACTIVO">Inactivas</option>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="recetasFilterVigente" aria-label="Filtrar por vigencia">
                    <option value="">Todas las versiones</option>
                    <option value="1">Solo vigentes</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="recetasClearFilters">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 erp-table" id="recetasTable">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Receta / Producto</th>
                        <th class="text-center">Versión</th>
                        <th class="text-end">Rendimiento / Lote</th>
                        <th class="text-center">Insumos</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="recetasTableBody"></tbody>
            </table>
        </div>

        <div id="recetasTableState" class="erp-table-state d-none"></div>

        <div class="erp-table-footer" id="recetasTableFooter">
            <div class="small text-secondary" id="recetasPaginationInfo">Mostrando 0–0 de 0 registros</div>
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="recetasPerPage" aria-label="Registros por página">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <div class="btn-group btn-group-sm" id="recetasPaginationControls"></div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_receta.php'; ?>
<?php require __DIR__ . '/partials/_modal_simulador_bom.php'; ?>
