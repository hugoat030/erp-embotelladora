<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cuentas */
$cuentas = isset($cuentas) && is_array($cuentas) ? $cuentas : [];

/** @var callable(string): bool $tienePermiso */
$puedeCobrar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cxc.cobrar') : false;
$permisosUi = ['cobrar' => $puedeCobrar];
?>

<div
    id="erpTesCxcApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-cuentas="<?= htmlspecialchars((string) json_encode($cuentas, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['cxc'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                Cuentas por Cobrar (Clientes)
            </h1>
            <p class="small text-secondary mb-0">
                Controla los saldos pendientes de ventas confirmadas y registra cobros parciales o múltiples.
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedeCobrar): ?>
                <button type="button" class="btn btn-success d-none align-items-center gap-2" id="btnCobrarSeleccionados">
                    <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Cobrar seleccionados (<span id="cxcSelCount">0</span>)</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Cobranza Contado (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-primary mb-0" id="kpiCxcContadoPen">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Cartera Crédito (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-info mb-0" id="kpiCxcCreditoPen">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldo Vencido (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-danger mb-0" id="kpiCxcVencido">S/ 0.00</div>
                </div>
            </div>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="row g-2 align-items-center w-100">
                <div class="col-12 col-lg-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="cxcSearch" placeholder="Código venta, comprobante o cliente...">
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <select class="form-select form-select-sm" id="cxcFilterCliente" aria-label="Filtrar por cliente"></select>
                </div>
                <div class="col-6 col-sm-3 col-lg-2">
                    <select class="form-select form-select-sm" id="cxcFilterCondicion" aria-label="Filtrar por condición de pago">
                        <option value="">Todas las condiciones</option>
                        <option value="CONTADO">Contado</option>
                        <option value="CREDITO">Crédito</option>
                    </select>
                </div>
                <div class="col-6 col-sm-3 col-lg-2">
                    <select class="form-select form-select-sm" id="cxcFilterEstado" aria-label="Filtrar por estado de pago">
                        <option value="PENDIENTES" selected>Pendientes y Parciales</option>
                        <option value="PENDIENTE">Solo PENDIENTE</option>
                        <option value="PARCIAL">Solo PARCIAL</option>
                        <option value="PAGADO">Solo PAGADO</option>
                        <option value="TODOS">Todos</option>
                    </select>
                </div>
                <div class="col-12 col-lg-2 text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCxc">
                        <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>Limpiar
                    </button>
                </div>
            </div>
        </div>

        <div id="cxcTableState" class="erp-table-state d-none"></div>
        <div class="table-responsive" id="cxcTableWrapper">
            <table class="table erp-table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 36px;"><input type="checkbox" class="form-check-input" id="cxcCheckAll" aria-label="Seleccionar todos"></th>
                        <th>Venta / Comprobante</th>
                        <th>Cliente</th>
                        <th class="text-center">Condición</th>
                        <th>Emisión / Venc.</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Pagado</th>
                        <th class="text-end">Saldo</th>
                        <th class="text-center">Estado Pago</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="cxcTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="cxcPerPage">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <span class="small text-secondary" id="cxcSummary">Mostrando 0–0 de 0 registros</span>
            </div>
            <nav aria-label="Paginación CxC">
                <ul class="pagination pagination-sm mb-0" id="cxcPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Modal Registrar Cobro -->
<div class="modal fade" id="modalCobroCxc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <form class="modal-content" id="formCobroCxc" novalidate>
            <input type="hidden" name="idempotency_key" id="cxc_idempotency_key" value="">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['cxc'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                    <span>Registrar Cobro de Venta(s)</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold" for="cxc_cuenta_id">Cuenta Destino *</label>
                        <select class="form-select" id="cxc_cuenta_id" name="cuenta_id" required></select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cxc_metodo">Método *</label>
                        <select class="form-select" id="cxc_metodo" name="metodo_pago" required>
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="YAPE_PLIN">YAPE / PLIN</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="DEPOSITO">DEPÓSITO</option>
                            <option value="TARJETA">TARJETA</option>
                            <option value="CHEQUE">CHEQUE</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cxc_fecha">Fecha y Hora *</label>
                        <input type="datetime-local" class="form-control" id="cxc_fecha" name="fecha_movimiento" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cxc_num_op">N° de Operación</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cxc_num_op" name="numero_operacion" maxlength="60">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold" for="cxc_voucher">
                            Voucher / Comprobante <span id="cxc_voucher_req" class="text-secondary fw-normal">(opcional)</span>
                        </label>
                        <input type="file" class="form-control" id="cxc_voucher" name="voucher" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="cxc_obs">Observaciones</label>
                        <input type="text" class="form-control" id="cxc_obs" name="observaciones">
                    </div>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Documento</th>
                                <th>Cliente</th>
                                <th class="text-end">Saldo Pendiente</th>
                                <th class="text-end" style="width: 160px;">Monto a Cobrar</th>
                            </tr>
                        </thead>
                        <tbody id="cxcModalDocsBody"></tbody>
                        <tfoot>
                            <tr class="table-light fw-bold">
                                <td colspan="3" class="text-end">Total a Cobrar:</td>
                                <td class="text-end erp-mono" id="cxcModalTotal">0.00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnConfirmarCobro">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar cobro</span>
                </button>
            </div>
        </form>
    </div>
</div>
