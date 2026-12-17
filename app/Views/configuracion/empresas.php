<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.empresas.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.empresas.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.empresas.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.empresas.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];
?>

<div
    id="erpEmpresasApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-org-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['empresas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Empresas (Razones Sociales)
            </h1>
            <p class="small text-secondary mb-0">
                Administra la razón social principal y futuras subempresas o unidades de negocio del grupo embotellador.
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaEmpresa">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nueva empresa</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="erp-org-kpi-grid">
        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Total empresas</div>
                <div class="erp-org-kpi-value" id="kpiEmpresasTotal">—</div>
            </div>
            <span class="erp-org-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['empresas'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Activas</div>
                <div class="erp-org-kpi-value" id="kpiEmpresasActivas">—</div>
            </div>
            <span class="erp-org-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Inactivas</div>
                <div class="erp-org-kpi-value" id="kpiEmpresasInactivas">—</div>
            </div>
            <span class="erp-org-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['inactivo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-org-filters">
                <div class="input-group input-group-sm erp-org-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="empresasSearch"
                        placeholder="Buscar por RUC, razón social o nombre comercial..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-org-filter-select" id="empresasFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activas</option>
                    <option value="INACTIVO">Inactivas</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosEmpresas">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="empresasPerPage" class="mb-0">Mostrar</label>
                <select id="empresasPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="empresasTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="empresasTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>RUC</th>
                        <th>Razón social / Comercial</th>
                        <th>Dirección y contacto</th>
                        <th class="text-center">Moneda</th>
                        <th class="text-center">Estructura</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="empresasTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="empresasSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de empresas">
                <ul class="pagination pagination-sm mb-0" id="empresasPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_empresa.php'; ?>
