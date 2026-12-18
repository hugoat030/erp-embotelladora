<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, string> $sunatSugeridos */
$sunatSugeridos = isset($sunatSugeridos) && is_array($sunatSugeridos) ? $sunatSugeridos : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];
?>

<div
    id="erpUnidadesApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['unidades'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Unidades de Medida
            </h1>
            <p class="small text-secondary mb-0">
                Catálogo estandarizado con códigos SUNAT (NIU, KGM, LTR, BX, ZZ) para control de ítems, conversiones y Kardex.
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaUnidad">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nueva unidad</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total unidades</div>
                <div class="erp-alm-kpi-value" id="kpiUndTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['unidades'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Activas</div>
                <div class="erp-alm-kpi-value" id="kpiUndActivas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Base del sistema</div>
                <div class="erp-alm-kpi-value" id="kpiUndSistema">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Inactivas</div>
                <div class="erp-alm-kpi-value" id="kpiUndInactivas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['inactivo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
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
                        id="unidadesSearch"
                        placeholder="Buscar por código, SUNAT, nombre o abreviatura..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="unidadesFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activas</option>
                    <option value="INACTIVO">Inactivas</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosUnidades">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="unidadesPerPage" class="mb-0">Mostrar</label>
                <select id="unidadesPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="unidadesTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="unidadesTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>SUNAT</th>
                        <th>Nombre</th>
                        <th>Abreviatura</th>
                        <th class="text-center">Decimales</th>
                        <th class="text-center">Referencias</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="unidadesTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="unidadesSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de unidades">
                <ul class="pagination pagination-sm mb-0" id="unidadesPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_unidad.php'; ?>
