<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.cargos.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.cargos.editar') : false;
$puedePermisos = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.cargos.permisos') : false;
$puedeDuplicar = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.cargos.duplicar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.cargos.estado') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'permisos' => $puedePermisos,
    'duplicar' => $puedeDuplicar,
    'estado'   => $puedeEstado,
];
?>

<div
    id="erpCargosApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-seg-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['cargos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Cargos y Permisos (RBAC)
            </h1>
            <p class="small text-secondary mb-0">
                Define perfiles operativos y delimita qué módulos del menú lateral y acciones puede ejecutar cada cargo.
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoCargo">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nuevo cargo</span>
            </button>
        <?php endif; ?>
    </div>

    <!-- Indicadores rápidos -->
    <div class="erp-seg-kpi-grid">
        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Total cargos</div>
                <div class="erp-seg-kpi-value" id="kpiCargosTotal">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['cargos'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Cargos activos</div>
                <div class="erp-seg-kpi-value" id="kpiCargosActivos">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Cargos inactivos</div>
                <div class="erp-seg-kpi-value" id="kpiCargosInactivos">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['inactivo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <!-- Tabla principal estándar -->
    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-seg-filters">
                <div class="input-group input-group-sm erp-seg-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="cargosSearch"
                        placeholder="Buscar por código, nombre o descripción..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-seg-filter-select" id="cargosFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activos</option>
                    <option value="INACTIVO">Inactivos</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosCargos">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="cargosPerPage" class="mb-0">Mostrar</label>
                <select id="cargosPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="cargosTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="cargosTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Cargo / Descripción</th>
                        <th class="text-center">Usuarios</th>
                        <th>Cobertura de permisos</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="cargosTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="cargosSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de cargos">
                <ul class="pagination pagination-sm mb-0" id="cargosPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_cargo.php'; ?>
<?php require __DIR__ . '/partials/_modal_permisos.php'; ?>
<?php require __DIR__ . '/partials/_modal_duplicar_cargo.php'; ?>
