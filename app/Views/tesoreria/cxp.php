<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cuentas */
$cuentas = isset($cuentas) && is_array($cuentas) ? $cuentas : [];

/** @var callable(string): bool $tienePermiso */
$puedePagar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cxp.pagar') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.movimientos.anular') : false;
$permisosUi = ['pagar' => $puedePagar, 'anular' => $puedeAnular];
?>

<div
    id="erpTesCxpApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-cuentas="<?= htmlspecialchars((string) json_encode($cuentas, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['cxp'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                Cuentas por Pagar (Proveedores)
            </h1>
            <p class="small text-secondary mb-0">
                Registra vouchers únicos por proveedor y moneda con aplicación automática FIFO e historial centralizado de pagos.
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedePagar): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoVoucherCxp">
                    <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Registrar pago (FIFO)</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Por Pagar Soles (PEN)</div>
                    <div class="h5 fw-bold erp-mono text-primary mb-0" id="kpiCxpPen">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Por Pagar Dólares (USD)</div>
                    <div class="h5 fw-bold erp-mono text-info mb-0" id="kpiCxpUsd">US$ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldo Vencido (PEN)</div>
                    <div class="h5 fw-bold erp-mono text-danger mb-0" id="kpiCxpVencido">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldos a Favor (PEN)</div>
                    <div class="h5 fw-bold erp-mono text-success mb-0" id="kpiCxpAnticiposPen">S/ 0.00</div>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="cxpTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="tabCxpDocsBtn" data-bs-toggle="tab" data-bs-target="#tabCxpDocs" type="button" role="tab">
                Documentos pendientes
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tabCxpHistBtn" data-bs-toggle="tab" data-bs-target="#tabCxpHist" type="button" role="tab">
                Historial de pagos
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Documentos pendientes -->
        <div class="tab-pane fade show active" id="tabCxpDocs" role="tabpanel">
            <div class="erp-table-card">
                <div class="erp-table-toolbar">
                    <div class="row g-2 align-items-center w-100">
                        <div class="col-12 col-lg-3">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                                <input type="search" class="form-control" id="cxpSearch" placeholder="Código compra, comprobante o proveedor...">
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3">
                            <select class="form-select form-select-sm" id="cxpFilterProveedor" aria-label="Filtrar por proveedor"></select>
                        </div>
                        <div class="col-4 col-sm-2 col-lg-1">
                            <select class="form-select form-select-sm" id="cxpFilterMoneda" aria-label="Moneda">
                                <option value="">Todas</option>
                                <option value="PEN">PEN</option>
                                <option value="USD">USD</option>
                            </select>
                        </div>
                        <div class="col-4 col-sm-2 col-lg-2">
                            <select class="form-select form-select-sm" id="cxpFilterCondicion" aria-label="Condición">
                                <option value="">Todas las cond.</option>
                                <option value="CONTADO">Contado</option>
                                <option value="CREDITO">Crédito</option>
                            </select>
                        </div>
                        <div class="col-4 col-sm-2 col-lg-2">
                            <select class="form-select form-select-sm" id="cxpFilterEstado" aria-label="Estado de pago">
                                <option value="PENDIENTES" selected>Pendientes y Parciales</option>
                                <option value="PENDIENTE">Solo PENDIENTE</option>
                                <option value="PARCIAL">Solo PARCIAL</option>
                                <option value="PAGADO">Solo PAGADO</option>
                                <option value="TODOS">Todos</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-1 text-end">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCxp" title="Limpiar filtros">
                                <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="cxpTableState" class="erp-table-state d-none"></div>
                <div class="table-responsive" id="cxpTableWrapper">
                    <table class="table erp-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Compra / Comprobante</th>
                                <th>Proveedor</th>
                                <th class="text-center">Condición</th>
                                <th>Emisión / Venc.</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">Pagado</th>
                                <th class="text-end">Saldo</th>
                                <th class="text-center">Estado Pago</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cxpTableBody"></tbody>
                    </table>
                </div>

                <div class="erp-table-footer">
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm w-auto" id="cxpPerPage">
                            <option value="10">10</option>
                            <option value="25" selected>25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                        <span class="small text-secondary" id="cxpSummary">Mostrando 0–0 de 0 registros</span>
                    </div>
                    <nav aria-label="Paginación CxP">
                        <ul class="pagination pagination-sm mb-0" id="cxpPagination"></ul>
                    </nav>
                </div>
            </div>
        </div>

        <!-- Tab 2: Historial de pagos (1 fila por voucher) -->
        <div class="tab-pane fade" id="tabCxpHist" role="tabpanel">
            <div class="erp-table-card">
                <div class="erp-table-toolbar">
                    <div class="row g-2 align-items-center w-100">
                        <div class="col-12 col-lg-3">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                                <input type="search" class="form-control" id="cxpHistSearch" placeholder="Código voucher, N° op., proveedor...">
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3">
                            <select class="form-select form-select-sm" id="cxpHistProveedor" aria-label="Filtrar historial por proveedor"></select>
                        </div>
                        <div class="col-6 col-sm-3 col-lg-1">
                            <select class="form-select form-select-sm" id="cxpHistMoneda" aria-label="Moneda historial">
                                <option value="">Moneda</option>
                                <option value="PEN">PEN</option>
                                <option value="USD">USD</option>
                            </select>
                        </div>
                        <div class="col-6 col-sm-3 col-lg-2">
                            <select class="form-select form-select-sm" id="cxpHistEstado" aria-label="Estado voucher">
                                <option value="">Todos</option>
                                <option value="CONFIRMADO">CONFIRMADO</option>
                                <option value="ANULADO">ANULADO</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-3 d-flex gap-1 justify-content-end">
                            <input type="date" class="form-control form-control-sm" id="cxpHistDesde" title="Desde">
                            <input type="date" class="form-control form-control-sm" id="cxpHistHasta" title="Hasta">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCxpHist" title="Limpiar filtros">
                                <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="cxpHistState" class="erp-table-state d-none"></div>
                <div class="table-responsive" id="cxpHistWrapper">
                    <table class="table erp-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Voucher / Fecha</th>
                                <th>Proveedor</th>
                                <th>Cuenta / Método</th>
                                <th class="text-end">Monto Voucher</th>
                                <th>Desglose / Saldo a favor</th>
                                <th class="text-center">Estado</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cxpHistBody"></tbody>
                    </table>
                </div>

                <div class="erp-table-footer">
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm w-auto" id="cxpHistPerPage">
                            <option value="10">10</option>
                            <option value="25" selected>25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                        <span class="small text-secondary" id="cxpHistSummary">Mostrando 0–0 de 0 registros</span>
                    </div>
                    <nav aria-label="Paginación historial CxP">
                        <ul class="pagination pagination-sm mb-0" id="cxpHistPagination"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Registrar Voucher Único FIFO (CxP) -->
<div class="modal fade" id="modalPagoCxp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable">
        <form class="modal-content" id="formPagoCxp" novalidate>
            <input type="hidden" name="idempotency_key" id="cxp_idempotency_key" value="">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['cxp'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                    <span>Registrar Pago (Voucher único FIFO)</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="cxp_tercero_id">Proveedor *</label>
                        <select class="form-select" id="cxp_tercero_id" name="tercero_id" required></select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cxp_moneda">Moneda *</label>
                        <select class="form-select" id="cxp_moneda" name="moneda" required>
                            <option value="PEN">PEN (Soles)</option>
                            <option value="USD">USD (Dólares)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cxp_monto">Monto Voucher *</label>
                        <input type="number" step="0.01" min="0.01" class="form-control erp-mono text-end fw-semibold" id="cxp_monto" name="monto" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold" for="cxp_cuenta_id">Cuenta Origen *</label>
                        <select class="form-select" id="cxp_cuenta_id" name="cuenta_id" required></select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cxp_metodo">Método *</label>
                        <select class="form-select" id="cxp_metodo" name="metodo_pago" required></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cxp_fecha">Fecha real del pago *</label>
                        <input type="datetime-local" class="form-control" id="cxp_fecha" name="fecha_movimiento" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cxp_num_op">N° de Operación</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cxp_num_op" name="numero_operacion" maxlength="60">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold" for="cxp_voucher">
                            Voucher / Comprobante <span id="cxp_voucher_req" class="text-danger fw-normal">(obligatorio *)</span>
                        </label>
                        <input type="file" class="form-control" id="cxp_voucher" name="voucher" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="cxp_obs">Observaciones</label>
                        <input type="text" class="form-control" id="cxp_obs" name="observaciones">
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small fw-semibold">Distribución automática FIFO (deuda más antigua primero)</span>
                    <span class="small erp-mono" id="cxpPreviewResumen"></span>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Documento</th>
                                <th>Emisión / Venc.</th>
                                <th class="text-end">Saldo actual</th>
                                <th class="text-end">Aplicará</th>
                                <th class="text-end">Nuevo saldo</th>
                            </tr>
                        </thead>
                        <tbody id="cxpFifoPreviewBody">
                            <tr><td colspan="5" class="text-center text-secondary small py-3">Selecciona un proveedor e ingresa un monto para simular el reparto FIFO.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-success py-2 px-3 small mt-2 mb-0 d-none" id="cxpPreviewExcedente"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnConfirmarPago">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar pago</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detalle Voucher CxP -->
<div class="modal fade" id="modalCxpVoucherDetalle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalle de Voucher de Pago</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="cxpVoucherDetBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
