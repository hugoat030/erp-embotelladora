<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalConfirmarVenta" tabindex="-1" aria-labelledby="modalConfirmarVentaTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
        <form id="formConfirmarVenta" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2 mb-0" id="modalConfirmarVentaTitle">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                    <span id="confVentaTitleText">Confirmar Venta</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom small">
                    <div>
                        <strong id="confVentaCliente">—</strong>
                        <span class="text-secondary ms-2">Emisión: <span class="erp-mono" id="confVentaFechaEmision">—</span></span>
                    </div>
                    <div class="fw-bold erp-mono text-primary" id="confVentaTotal">S/ 0.00</div>
                </div>

                <div class="row g-3 mb-3 align-items-end">
                    <div class="col-12 col-sm-5 col-md-4">
                        <label for="conf_fecha_despacho" class="form-label small fw-semibold mb-1">
                            Fecha de despacho <span class="text-danger">*</span>
                        </label>
                        <input
                            type="date"
                            class="form-control form-control-sm erp-mono"
                            id="conf_fecha_despacho"
                            name="fecha_despacho"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="fecha_despacho"></div>
                    </div>
                    <div class="col-12 col-sm-7 col-md-8 d-none" id="confCobroSwitchWrap">
                        <div class="form-check form-switch mb-1">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                id="conf_registrar_cobro"
                                name="registrar_cobro"
                                value="1"
                            >
                            <label class="form-check-label small fw-semibold" for="conf_registrar_cobro">
                                ¿Registrar cobro ahora mismo?
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row g-2 mb-3 p-2 rounded border bg-light-subtle d-none" id="confCobroFieldsWrap">
                    <div class="col-12 col-md-5">
                        <label for="conf_cuenta_id" class="form-label small fw-semibold mb-1">
                            Cuenta destino <span class="text-danger">*</span>
                        </label>
                        <select class="form-select form-select-sm" id="conf_cuenta_id" name="cuenta_id">
                            <option value="">Selecciona cuenta...</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="cuenta_id"></div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="conf_metodo_pago" class="form-label small fw-semibold mb-1">
                            Método de pago <span class="text-danger">*</span>
                        </label>
                        <select class="form-select form-select-sm" id="conf_metodo_pago" name="metodo_pago">
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="YAPE_PLIN">YAPE / PLIN</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="DEPOSITO">DEPÓSITO</option>
                            <option value="TARJETA">TARJETA</option>
                            <option value="CHEQUE">CHEQUE</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="metodo_pago"></div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4">
                        <label for="conf_numero_operacion" class="form-label small fw-semibold mb-1">
                            N° de operación
                        </label>
                        <input
                            type="text"
                            class="form-control form-control-sm erp-mono text-uppercase"
                            id="conf_numero_operacion"
                            name="numero_operacion"
                            maxlength="60"
                            placeholder="Opcional"
                            autocomplete="off"
                        >
                        <div class="invalid-feedback" data-error-for="numero_operacion"></div>
                    </div>
                    <div class="col-12">
                        <label for="conf_voucher" class="form-label small fw-semibold mb-1">
                            Voucher / Comprobante <span id="conf_voucher_req" class="text-secondary fw-normal">(opcional)</span>
                        </label>
                        <input
                            type="file"
                            class="form-control form-control-sm"
                            id="conf_voucher"
                            name="voucher"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                        >
                        <div class="invalid-feedback" data-error-for="voucher"></div>
                    </div>
                </div>

                <div id="confStockAlert" class="alert alert-danger py-2 px-3 small d-none mb-2" role="alert">
                    <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    <span id="confStockAlertText">Hay ítems sin stock suficiente o con cantidades por ajustar.</span>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th class="text-center" style="width: 34px;">#</th>
                                <th>Producto</th>
                                <th class="text-end" style="width: 135px;">Cant. física</th>
                                <th style="width: 44%;">Almacén de salida</th>
                                <th style="width: 44px;"></th>
                            </tr>
                        </thead>
                        <tbody id="confLineasBody">
                            <tr>
                                <td colspan="5" class="text-center py-4 small text-secondary">Cargando disponibilidad...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-outline-primary d-none align-items-center justify-content-center gap-1 flex-fill flex-sm-grow-0" id="btnConfEditarBorrador">
                        <i class="<?= htmlspecialchars($icons['editar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Editar borrador</span>
                    </button>
                </div>
                <button type="submit" class="btn btn-success d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnEjecutarConfirmarVenta">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar y emitir salida</span>
                </button>
            </div>
        </form>
    </div>
</div>
