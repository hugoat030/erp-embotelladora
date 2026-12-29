<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cuentas */
$cuentas = isset($cuentas) && is_array($cuentas) ? $cuentas : [];

/** @var callable(string): bool $tienePermiso */
$puedePagar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cxp.pagar') : false;
$permisosUi = ['pagar' => $puedePagar];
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
                Controla los saldos pendientes de compras confirmadas y registra pagos parciales o múltiples.
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedePagar): ?>
                <button type="button" class="btn btn-primary d-none d-inline-flex align-items-center gap-2" id="btnPagarSeleccionados">
                    <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Pagar seleccionados (<span id="cxpSelCount">0</span>)</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Por Pagar Soles (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-primary mb-0" id="kpiCxpPen">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Por Pagar Dólares (USD)</div>
                    <div class="h4 fw-bold erp-mono text-info mb-0" id="kpiCxpUsd">US$ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldo Vencido (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-danger mb-0" id="kpiCxpVencido">S/ 0.00</div>
                </div>
            </div>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="row g-2 align-items-center w-100">
                <div class="col-12 col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="cxpSearch" placeholder="Código compra, comprobante o proveedor...">
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="cxpFilterProveedor"></select>
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="cxpFilterEstado">
                        <option value="PENDIENTES" selected>Pendientes y Parciales</option>
                        <option value="PENDIENTE">Solo PENDIENTE</option>
                        <option value="PARCIAL">Solo PARCIAL</option>
                        <option value="PAGADO">Solo PAGADO</option>
                        <option value="TODOS">Todos</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCxp">
                        <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>Limpiar
                    </button>
                </div>
            </div>
        </div>

        <div id="cxpTableState" class="erp-table-state d-none"></div>
        <div class="table-responsive" id="cxpTableWrapper">
            <table class="table erp-table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 36px;"><input type="checkbox" class="form-check-input" id="cxpCheckAll" aria-label="Seleccionar todos"></th>
                        <th>Compra / Comprobante</th>
                        <th>Proveedor</th>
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

<!-- Modal Registrar Pago -->
<div class="modal fade" id="modalPagoCxp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="formPagoCxp" novalidate>
            <input type="hidden" name="idempotency_key" id="cxp_idempotency_key" value="">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['cxp'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                    <span>Registrar Pago a Proveedor</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold" for="cxp_cuenta_id">Cuenta Origen *</label>
                        <select class="form-select" id="cxp_cuenta_id" name="cuenta_id" required></select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cxp_metodo">Método *</label>
                        <select class="form-select" id="cxp_metodo" name="metodo_pago" required>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="DEPOSITO">DEPÓSITO</option>
                            <option value="YAPE_PLIN">YAPE / PLIN</option>
                            <option value="CHEQUE">CHEQUE</option>
                            <option value="TARJETA">TARJETA</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cxp_fecha">Fecha y Hora *</label>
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

                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Documento</th>
                                <th>Proveedor</th>
                                <th class="text-end">Saldo Pendiente</th>
                                <th class="text-end" style="width: 160px;">Monto a Pagar</th>
                            </tr>
                        </thead>
                        <tbody id="cxpModalDocsBody"></tbody>
                        <tfoot>
                            <tr class="table-light fw-bold">
                                <td colspan="3" class="text-end">Total a Pagar:</td>
                                <td class="text-end erp-mono" id="cxpModalTotal">0.00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnConfirmarPago">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar pago</span>
                </button>
            </div>
        </form>
    </div>
</div>
