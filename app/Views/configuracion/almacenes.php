<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sucursalesActivas */
$sucursalesActivas = isset($sucursalesActivas) && is_array($sucursalesActivas) ? $sucursalesActivas : [];
/** @var array<int, array<string, mixed>> $sucursalesTodas */
$sucursalesTodas = isset($sucursalesTodas) && is_array($sucursalesTodas) ? $sucursalesTodas : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposIndustriales */
$tiposIndustriales = isset($tiposIndustriales) && is_array($tiposIndustriales) ? $tiposIndustriales : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.almacenes.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.almacenes.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.almacenes.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('configuracion.almacenes.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];
?>

<div
    id="erpAlmacenesApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-org-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['almacenes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Almacenes Físicos
            </h1>
            <p class="small text-secondary mb-0">
                Define almacenes físicos por planta y tipo industrial (materia prima, soplado, producto terminado y bidones retornables).
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoAlmacen">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nuevo almacén</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="erp-org-kpi-grid">
        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Total almacenes</div>
                <div class="erp-org-kpi-value" id="kpiAlmacenesTotal">—</div>
            </div>
            <span class="erp-org-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['almacenes'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Activos</div>
                <div class="erp-org-kpi-value" id="kpiAlmacenesActivos">—</div>
            </div>
            <span class="erp-org-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Habilitados despacho</div>
                <div class="erp-org-kpi-value" id="kpiAlmacenesDespacho">—</div>
            </div>
            <span class="erp-org-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['salida'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Inactivos</div>
                <div class="erp-org-kpi-value" id="kpiAlmacenesInactivos">—</div>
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
                        id="almacenesSearch"
                        placeholder="Buscar por código, nombre, responsable o ubicación..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-org-filter-select" id="almacenesFilterSucursal" aria-label="Filtrar por sucursal">
                    <option value="">Todas las sucursales</option>
                    <?php foreach ($sucursalesTodas as $suc): ?>
                        <option value="<?= (int) $suc['id'] ?>">
                            <?= htmlspecialchars((string) $suc['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-org-filter-select" id="almacenesFilterTipo" aria-label="Filtrar por tipo industrial">
                    <option value="">Todos los tipos</option>
                    <?php foreach ($tiposIndustriales as $clave => $meta): ?>
                        <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-org-filter-select" id="almacenesFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activos</option>
                    <option value="INACTIVO">Inactivos</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosAlmacenes">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="almacenesPerPage" class="mb-0">Mostrar</label>
                <select id="almacenesPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="almacenesTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="almacenesTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Almacén / Ubicación</th>
                        <th>Sucursal</th>
                        <th>Tipo industrial</th>
                        <th>Responsable</th>
                        <th class="text-center">Despacho</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="almacenesTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="almacenesSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de almacenes">
                <ul class="pagination pagination-sm mb-0" id="almacenesPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_almacen.php'; ?>
