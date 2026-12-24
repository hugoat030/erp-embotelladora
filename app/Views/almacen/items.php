<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, array{etiqueta: string, badge: string}> $tiposItem */
$tiposItem = isset($tiposItem) && is_array($tiposItem) ? $tiposItem : [];
/** @var array<int, array<string, mixed>> $unidadesActivas */
$unidadesActivas = isset($unidadesActivas) && is_array($unidadesActivas) ? $unidadesActivas : [];
/** @var array<int, array<string, mixed>> $categoriasActivas */
$categoriasActivas = isset($categoriasActivas) && is_array($categoriasActivas) ? $categoriasActivas : [];
/** @var array<string, string> $sunatSugeridos */
$sunatSugeridos = isset($sunatSugeridos) && is_array($sunatSugeridos) ? $sunatSugeridos : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('almacen.items.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.items.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('almacen.items.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.items.eliminar') : false;

$puedeUndVer = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.ver') : false;
$puedeUndCrear = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.crear') : false;
$puedeUndEditar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.editar') : false;
$puedeUndEstado = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.estado') : false;
$puedeUndEliminar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.unidades.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];

$permisosUnidadesUi = [
    'ver'      => $puedeUndVer,
    'crear'    => $puedeUndCrear,
    'editar'   => $puedeUndEditar,
    'estado'   => $puedeUndEstado,
    'eliminar' => $puedeUndEliminar,
];
?>

<div
    id="erpItemsApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-unidades-permissions="<?= htmlspecialchars((string) json_encode($permisosUnidadesUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-unidades="<?= htmlspecialchars((string) json_encode($unidadesActivas, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Catálogo de Ítems Industriales
            </h1>
            <p class="small text-secondary mb-0">
                Administra materias primas, semielaborados, productos terminados, envases retornables, servicios y sus conversiones de unidad.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeCrear || $puedeEditar): ?>
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" id="btnGestionarCategorias">
                    <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Categorías</span>
                </button>
            <?php endif; ?>
            <?php if ($puedeUndVer): ?>
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" id="btnGestionarUnidades">
                    <i class="<?= htmlspecialchars($icons['unidades'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Unidades</span>
                </button>
            <?php endif; ?>
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoItem">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nuevo ítem</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total ítems</div>
                <div class="erp-alm-kpi-value" id="kpiItemsTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Activos</div>
                <div class="erp-alm-kpi-value" id="kpiItemsActivos">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Producto terminado</div>
                <div class="erp-alm-kpi-value" id="kpiItemsPT">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['almacen'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Envases retornables</div>
                <div class="erp-alm-kpi-value" id="kpiItemsRetornables">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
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
                        id="itemsSearch"
                        placeholder="Buscar por SKU o nombre..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-alm-filter-select" id="itemsFilterTipo" aria-label="Filtrar por tipo">
                    <option value="">Todos los tipos</option>
                    <?php foreach ($tiposItem as $clave => $meta): ?>
                        <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="itemsFilterCategoria" aria-label="Filtrar por categoría">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categoriasActivas as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>">
                            <?= htmlspecialchars((string) $cat['nombre'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="itemsFilterComportamiento" aria-label="Filtrar por comportamiento operativo">
                    <option value="">Todos los usos</option>
                    <option value="VENDIBLE">Vendibles</option>
                    <option value="COMPRABLE">Comprables</option>
                    <option value="PRODUCIDO">Producidos en planta</option>
                    <option value="CONTROLA_STOCK">Con control de stock</option>
                    <option value="RETORNABLE">Envases retornables</option>
                </select>

                <select class="form-select form-select-sm erp-alm-filter-select" id="itemsFilterEstado" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activos</option>
                    <option value="INACTIVO">Inactivos</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosItems">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="itemsPerPage" class="mb-0">Mostrar</label>
                <select id="itemsPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="itemsTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="itemsTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Ítem / Categoría</th>
                        <th>Tipo</th>
                        <th>Unidad base</th>
                        <th class="text-end">Stock total</th>
                        <th class="text-end">Mínimo</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="itemsTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="itemsSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de ítems">
                <ul class="pagination pagination-sm mb-0" id="itemsPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_item.php'; ?>
<?php require __DIR__ . '/partials/_modal_categorias.php'; ?>
<?php if ($puedeUndVer): ?>
    <?php require __DIR__ . '/partials/_modal_unidades.php'; ?>
<?php endif; ?>
