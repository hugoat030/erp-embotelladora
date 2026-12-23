<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 2) . '/config/ui_icons.php';

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('ventas.listas_precios.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.listas_precios.editar') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.listas_precios.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'eliminar' => $puedeEliminar,
];
?>

<div
    id="erpListasPreciosApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Listas de Precios (Tarifas)
            </h1>
            <p class="small text-secondary mb-0">
                Define tarifas grupales (ej. Distribuidor, Mayorista, Bodega) y asígnalas a tus clientes. Los precios especiales por cliente tienen prioridad sobre la lista.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaListaPrecio">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva lista</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="lpTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="tab-listas-btn" data-bs-toggle="tab" data-bs-target="#tabListasPane" type="button" role="tab" aria-controls="tabListasPane" aria-selected="true">
                <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>Listas de Precios
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tab-excepciones-btn" data-bs-toggle="tab" data-bs-target="#tabExcepcionesPane" type="button" role="tab" aria-controls="tabExcepcionesPane" aria-selected="false">
                <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>Excepciones por Cliente
            </button>
        </li>
    </ul>

    <div class="tab-content" id="lpTabsContent">
        <div class="tab-pane fade show active" id="tabListasPane" role="tabpanel" aria-labelledby="tab-listas-btn">
    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-alm-filters">
                <div class="input-group input-group-sm erp-alm-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input type="search" class="form-control" id="lpSearch" placeholder="Buscar por código o nombre..." autocomplete="off">
                </div>

                <select class="form-select form-select-sm w-auto" id="lpFilterEstado" aria-label="Estado">
                    <option value="">Todos los estados</option>
                    <option value="ACTIVO">Activas</option>
                    <option value="INACTIVO">Inactivas</option>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarLp">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="lpPerPage" class="mb-0">Mostrar</label>
                <select id="lpPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="lpTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="lpTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th class="text-center">Ítems</th>
                        <th class="text-center">Clientes</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="lpTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="lpSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación">
                <ul class="pagination pagination-sm mb-0" id="lpPagination"></ul>
            </nav>
        </div>
    </div>
        </div>

        <div class="tab-pane fade" id="tabExcepcionesPane" role="tabpanel" aria-labelledby="tab-excepciones-btn">
            <div class="row g-3">
                <!-- Panel izquierdo: Sidebar de clientes (~30%) -->
                <div class="col-12 col-lg-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-3">
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text bg-white text-secondary">
                                    <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </span>
                                <input type="search" class="form-control" id="excClientesSearch" placeholder="Buscar cliente en la lista..." autocomplete="off">
                            </div>

                            <?php if ($puedeEditar): ?>
                                <div class="mb-2">
                                    <label for="excAddClienteSelect" class="form-label small fw-semibold text-primary mb-1">+ Agregar cliente</label>
                                    <select class="form-select form-select-sm" id="excAddClienteSelect"></select>
                                </div>
                            <?php endif; ?>

                            <div class="list-group list-group-flush border-top mt-2" id="excClientesList" style="max-height: 460px; overflow-y: auto;">
                                <div class="text-center small text-muted py-4">Cargando clientes...</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Panel derecho: Detalle del cliente seleccionado (~70%) -->
                <div class="col-12 col-lg-8">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-3 d-flex align-items-center justify-content-center text-center text-muted" id="excDetalleEmpty" style="min-height: 300px;">
                            <div>
                                <i class="<?= htmlspecialchars($icons['cliente'] ?? '', ENT_QUOTES, 'UTF-8') ?> fs-2 d-block mb-2 opacity-50" aria-hidden="true"></i>
                                <div class="fw-semibold">Selecciona un cliente en el panel izquierdo</div>
                                <div class="small">O usa <strong>+ Agregar cliente</strong> para configurar su primer precio especial.</div>
                            </div>
                        </div>

                        <div class="card-body p-3 d-none" id="excDetallePane">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
                                <div>
                                    <h2 class="h6 fw-bold mb-0" id="excCliActivoNombre">—</h2>
                                    <div class="small text-muted erp-mono" id="excCliActivoDoc">—</div>
                                </div>
                                <span class="badge bg-primary-subtle text-primary border erp-mono" id="excCliActivoBadge">0 ítems</span>
                            </div>

                            <?php if ($puedeEditar): ?>
                                <div class="row g-2 align-items-end mb-3">
                                    <div class="col-12 col-md-6">
                                        <label for="exc_item_id" class="form-label small fw-semibold mb-1">Ítem vendible <span class="text-danger">*</span></label>
                                        <select class="form-select form-select-sm" id="exc_item_id"></select>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label for="exc_precio" class="form-label small fw-semibold mb-1">Precio pactado (S/) <span class="text-danger">*</span></label>
                                        <input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" id="exc_precio" placeholder="0.00">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <button type="button" class="btn btn-sm btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-1" id="btnGuardarExcepcion">
                                            <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                            <span>Guardar precio</span>
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle erp-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Ítem vendible</th>
                                            <th class="text-end">Catálogo</th>
                                            <th class="text-end" style="width: 150px;">Precio pactado</th>
                                            <th class="text-end" style="width: 100px;">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody id="excTableBody">
                                        <tr><td colspan="4" class="text-center small text-muted py-3">Sin precios especiales registrados.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Crear / Editar Lista -->
<div class="modal fade" id="modalListaPrecio" tabindex="-1" aria-labelledby="modalListaPrecioTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formListaPrecio" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="modalListaPrecioTitle">Nueva Lista de Precios</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="lp_id" name="id" value="">
                <div class="mb-3">
                    <label for="lp_codigo" class="form-label small fw-semibold">Código <span class="text-danger">*</span></label>
                    <input type="text" class="form-control erp-mono text-uppercase" id="lp_codigo" name="codigo" maxlength="30" placeholder="Ej. DIST-01" required>
                    <div class="form-text small" id="lp_codigo_help">Editable mientras no tenga clientes asignados.</div>
                    <div class="invalid-feedback" data-error-for="codigo"></div>
                </div>
                <div class="mb-3">
                    <label for="lp_nombre" class="form-label small fw-semibold">Nombre <span class="text-danger">*</span></label>
                    <input type="text" class="form-control text-uppercase" id="lp_nombre" name="nombre" maxlength="120" placeholder="Ej. Tarifa Distribuidores" required>
                    <div class="invalid-feedback" data-error-for="nombre"></div>
                </div>
                <div class="mb-0">
                    <label for="lp_descripcion" class="form-label small fw-semibold">Descripción (opcional)</label>
                    <input type="text" class="form-control" id="lp_descripcion" name="descripcion" maxlength="255" placeholder="Canal mayorista o condición de aplicación">
                    <div class="invalid-feedback" data-error-for="descripcion"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarLp">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tarifario de Ítems -->
<div class="modal fade" id="modalListaItems" tabindex="-1" aria-labelledby="modalListaItemsTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="modalListaItemsTitle">Tarifario de Ítems</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="lpi_lista_id" value="">
                <?php if ($puedeEditar): ?>
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-12 col-md-7">
                            <label for="lpi_item_id" class="form-label small fw-semibold">Ítem vendible</label>
                            <select class="form-select form-select-sm" id="lpi_item_id"></select>
                        </div>
                        <div class="col-7 col-md-3">
                            <label for="lpi_precio" class="form-label small fw-semibold">Precio (S/)</label>
                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" id="lpi_precio" placeholder="0.00">
                        </div>
                        <div class="col-5 col-md-2">
                            <button type="button" class="btn btn-sm btn-primary w-100" id="btnAgregarItemLista">
                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Guardar</span>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Ítem</th>
                                <th class="text-end">Catálogo</th>
                                <th class="text-end" style="width: 150px;">Precio Lista (S/)</th>
                                <th class="text-end" style="width: 100px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="lpiBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
