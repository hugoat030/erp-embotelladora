<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.conceptos.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.conceptos.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.conceptos.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.conceptos.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];
?>

<div
    id="erpTesConceptosApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Conceptos de Tesorería
            </h1>
            <p class="small text-secondary mb-0">
                Catálogo único de conceptos para ingresos, egresos de caja chica y gastos/servicios a crédito (CxP).
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoConcepto">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nuevo concepto</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="row g-2 align-items-center w-100">
                <div class="col-12 col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="conSearch" placeholder="Buscar por código o nombre...">
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="conFilterFlujo">
                        <option value="">Todos los flujos</option>
                        <option value="EGRESO">EGRESO (Gastos)</option>
                        <option value="INGRESO">INGRESO</option>
                        <option value="AMBOS">AMBOS</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="conFilterEstado">
                        <option value="">Todos los estados</option>
                        <option value="ACTIVO">ACTIVO</option>
                        <option value="INACTIVO">INACTIVO</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex justify-content-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarConceptos">
                        <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Limpiar</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="conTableState" class="erp-table-state d-none"></div>
        <div class="table-responsive" id="conTableWrapper">
            <table class="table erp-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Nombre</th>
                        <th>Tipo de Flujo</th>
                        <th class="text-center">Uso</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="conTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="conPerPage">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <span class="small text-secondary" id="conSummary">Mostrando 0–0 de 0 registros</span>
            </div>
            <nav aria-label="Paginación de conceptos">
                <ul class="pagination pagination-sm mb-0" id="conPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Modal Crear / Editar Concepto -->
<div class="modal fade" id="modalConcepto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form class="modal-content" id="formConcepto" novalidate>
            <input type="hidden" id="con_id" name="id" value="">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2" id="modalConceptoTitle">
                    <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalConceptoTitleText">Nuevo Concepto</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="con_codigo">Código *</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="con_codigo" name="codigo" maxlength="40" placeholder="Ej. FLETE_LOCAL" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="con_nombre">Nombre *</label>
                        <input type="text" class="form-control" id="con_nombre" name="nombre" maxlength="120" placeholder="Ej. Flete y Transporte Local" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="con_tipo_flujo">Tipo de Flujo *</label>
                        <select class="form-select" id="con_tipo_flujo" name="tipo_flujo" required>
                            <option value="EGRESO" selected>EGRESO (Gastos / Pagos)</option>
                            <option value="INGRESO">INGRESO (Cobros / Otros ingresos)</option>
                            <option value="AMBOS">AMBOS</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnGuardarConcepto">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar</span>
                </button>
            </div>
        </form>
    </div>
</div>
