<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.eliminar') : false;
$puedeRegularizarDoc = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.regularizar_doc') : false;
$puedeVerFicha = isset($tienePermiso) ? (bool) $tienePermiso('directorio.ficha_empleado.ver') : false;
$puedeEditarFicha = isset($tienePermiso) ? (bool) $tienePermiso('directorio.ficha_empleado.editar') : false;

$permisosUi = [
    'crear'           => $puedeCrear,
    'editar'          => $puedeEditar,
    'estado'          => $puedeEstado,
    'eliminar'        => $puedeEliminar,
    'regularizar_doc' => $puedeRegularizarDoc,
    'ficha_ver'       => $puedeVerFicha,
    'ficha_editar'    => $puedeEditarFicha,
];
$tieneMultiplesSucursales = isset($sucursales) && is_array($sucursales) && count($sucursales) >= 2;
?>

<div
    id="erpTercerosApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-multiple-sucursales="<?= $tieneMultiplesSucursales ? '1' : '0' ?>"
>
    <div class="erp-org-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Directorio de Terceros
            </h1>
            <p class="small text-secondary mb-0">
                Ficha única de clientes, proveedores, distribuidores y empleados con roles múltiples no excluyentes.
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoTercero">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nuevo tercero</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="erp-terceros-kpi-grid mb-3">
        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Terceros activos</div>
                <div class="erp-org-kpi-value" id="kpiTercerosActivos">—</div>
            </div>
            <span class="erp-org-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Clientes</div>
                <div class="erp-org-kpi-value" id="kpiTercerosClientes">—</div>
            </div>
            <span class="erp-org-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['cliente'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Proveedores</div>
                <div class="erp-org-kpi-value" id="kpiTercerosProveedores">—</div>
            </div>
            <span class="erp-org-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['proveedor'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Distribuidores</div>
                <div class="erp-org-kpi-value" id="kpiTercerosDistribuidores">—</div>
            </div>
            <span class="erp-org-kpi-icon is-secondary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['distribuidor'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-org-kpi">
            <div>
                <div class="erp-org-kpi-label">Empleados</div>
                <div class="erp-org-kpi-value" id="kpiTercerosEmpleados">—</div>
            </div>
            <span class="erp-org-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['empleado'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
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
                        id="tercerosSearch"
                        placeholder="Buscar por DNI/RUC, nombre, comercial, teléfono..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-terceros-filter-select" id="tercerosFilterRol" aria-label="Filtrar por rol">
                    <option value="">Todos los roles</option>
                    <option value="CLIENTE">Clientes</option>
                    <option value="PROVEEDOR">Proveedores</option>
                    <option value="DISTRIBUIDOR">Distribuidores</option>
                    <option value="EMPLEADO">Empleados</option>
                </select>

                <select class="form-select form-select-sm erp-terceros-filter-select" id="tercerosFilterTipoPersona" aria-label="Filtrar por tipo de persona">
                    <option value="">Todas las personas</option>
                    <option value="NATURAL">Persona natural</option>
                    <option value="JURIDICA">Persona jurídica</option>
                </select>

                <select class="form-select form-select-sm erp-terceros-filter-select" id="tercerosFilterTipoDoc" aria-label="Filtrar por documento">
                    <option value="">Todos los doc.</option>
                    <option value="SIN_DOC">Sin RUC/DNI</option>
                </select>

                <select class="form-select form-select-sm erp-terceros-filter-select" id="tercerosFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activos</option>
                    <option value="INACTIVO">Inactivos</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosTerceros">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="tercerosPerPage" class="mb-0">Mostrar</label>
                <select id="tercerosPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="tercerosTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="tercerosTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Nombre / Razón social</th>
                        <th>Roles activos</th>
                        <th>Contacto y ubicación</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tercerosTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="tercerosSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de terceros">
                <ul class="pagination pagination-sm mb-0" id="tercerosPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_tercero.php'; ?>
<?php if ($puedeVerFicha): ?>
    <?php require __DIR__ . '/partials/_modal_ficha_empleado.php'; ?>
<?php endif; ?>
