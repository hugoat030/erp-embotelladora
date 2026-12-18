<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cargosActivos */
$cargosActivos = isset($cargosActivos) && is_array($cargosActivos) ? $cargosActivos : [];
/** @var array<int, array<string, mixed>> $cargosTodos */
$cargosTodos = isset($cargosTodos) && is_array($cargosTodos) ? $cargosTodos : [];
/** @var array<string, mixed> $usuarioActual */
$usuarioActualId = (int) ($usuarioActual['id'] ?? ($_SESSION['user_id'] ?? 0));

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.usuarios.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.usuarios.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.usuarios.estado') : false;
$puedeReset = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.usuarios.reset_clave') : false;
$puedeCerrarSesiones = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.usuarios.cerrar_sesiones') : false;
$puedeVerTerceros = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.ver') : false;
$puedeCrearTercero = isset($tienePermiso) ? (bool) $tienePermiso('directorio.terceros.crear') : false;
$puedeVerFicha = isset($tienePermiso) ? (bool) $tienePermiso('directorio.ficha_empleado.ver') : false;
$puedeEditarFicha = isset($tienePermiso) ? (bool) $tienePermiso('directorio.ficha_empleado.editar') : false;

$permisosUi = [
    'crear'           => $puedeCrear,
    'editar'          => $puedeEditar,
    'estado'          => $puedeEstado,
    'reset_clave'     => $puedeReset,
    'cerrar_sesiones' => $puedeCerrarSesiones,
    'terceros_ver'    => $puedeVerTerceros,
    'terceros_crear'  => $puedeCrearTercero,
    'ficha_ver'       => $puedeVerFicha,
    'ficha_editar'    => $puedeEditarFicha,
];
?>

<div
    id="erpUsuariosApp"
    data-current-user-id="<?= $usuarioActualId ?>"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-seg-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['usuarios'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Usuarios y Accesos
            </h1>
            <p class="small text-secondary mb-0">
                Administra cuentas del personal, asigna su cargo/rol RBAC y controla sesiones activas.
            </p>
        </div>

        <?php if ($puedeCrear): ?>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoUsuario">
                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Nuevo usuario</span>
            </button>
        <?php endif; ?>
    </div>

    <!-- Indicadores rápidos -->
    <div class="erp-seg-kpi-grid">
        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Total usuarios</div>
                <div class="erp-seg-kpi-value" id="kpiUsuariosTotal">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['usuarios'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Activos</div>
                <div class="erp-seg-kpi-value" id="kpiUsuariosActivos">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Inactivos</div>
                <div class="erp-seg-kpi-value" id="kpiUsuariosInactivos">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['inactivo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Sesiones activas</div>
                <div class="erp-seg-kpi-value" id="kpiUsuariosSesiones">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['dispositivos'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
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
                        id="usuariosSearch"
                        placeholder="Buscar por nombre, usuario, DNI, correo o celular..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-seg-filter-select" id="usuariosFilterCargo" aria-label="Filtrar por cargo">
                    <option value="">Todos los cargos</option>
                    <?php foreach ($cargosTodos as $cargo): ?>
                        <option value="<?= (int) $cargo['id'] ?>">
                            <?= htmlspecialchars((string) $cargo['nombre'], ENT_QUOTES, 'UTF-8') ?>
                            <?= ((string) ($cargo['estado'] ?? '') === 'INACTIVO') ? ' (Inactivo)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-seg-filter-select" id="usuariosFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activos</option>
                    <option value="INACTIVO">Inactivos</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosUsuarios">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="usuariosPerPage" class="mb-0">Mostrar</label>
                <select id="usuariosPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="usuariosTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="usuariosTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Usuario / Personal</th>
                        <th>Cargo y alcance</th>
                        <th>Contacto</th>
                        <th>Último acceso</th>
                        <th class="text-center">Sesiones</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="usuariosTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="usuariosSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de usuarios">
                <ul class="pagination pagination-sm mb-0" id="usuariosPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_usuario.php'; ?>
<?php if ($puedeCrear && $puedeCrearTercero): ?>
    <?php require __DIR__ . '/partials/_modal_tercero_rapido.php'; ?>
<?php endif; ?>
<?php require __DIR__ . '/partials/_modal_reset_clave.php'; ?>
<?php require __DIR__ . '/partials/_modal_enlace_activacion.php'; ?>
<?php if ($puedeVerFicha): ?>
    <?php require dirname(__DIR__) . '/terceros/partials/_modal_ficha_empleado.php'; ?>
<?php endif; ?>
