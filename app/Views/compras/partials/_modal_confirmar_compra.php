<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalConfirmarCompra" tabindex="-1" aria-labelledby="modalConfirmarCompraTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
        <form id="formConfirmarCompra" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2 mb-0" id="modalConfirmarCompraTitle">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                    <span id="confCompraTitleText">Confirmar Compra</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom small">
                    <div>
                        <strong id="confCompraProveedor">—</strong>
                        <span class="text-secondary ms-2">Emisión: <span class="erp-mono" id="confCompraFechaEmision">—</span></span>
                    </div>
                    <div class="fw-bold erp-mono text-primary" id="confCompraTotal">S/ 0.00</div>
                </div>

                <div class="row g-3 mb-3 align-items-end">
                    <div class="col-12 col-sm-5 col-md-4">
                        <label for="conf_cmp_fecha_recepcion" class="form-label small fw-semibold mb-1">
                            Fecha de recepción <span class="text-danger">*</span>
                        </label>
                        <input
                            type="date"
                            class="form-control form-control-sm erp-mono"
                            id="conf_cmp_fecha_recepcion"
                            name="fecha_recepcion"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="fecha_recepcion"></div>
                    </div>
                    <div class="col-12 col-sm-7 col-md-8 d-none" id="confCmpPagoSwitchWrap">
                        <div class="form-check form-switch mb-1">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                id="conf_cmp_registrar_pago"
                                name="registrar_pago"
                                value="1"
                            >
                            <label class="form-check-label small fw-semibold" for="conf_cmp_registrar_pago">
                                ¿Registrar pago ahora mismo?
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row g-2 mb-3 p-2 rounded border bg-light-subtle d-none" id="confCmpPagoFieldsWrap">
                    <div class="col-12 col-md-5">
                        <label for="conf_cmp_cuenta_id" class="form-label small fw-semibold mb-1">
                            Cuenta origen <span class="text-danger">*</span>
                        </label>
                        <select class="form-select form-select-sm" id="conf_cmp_cuenta_id" name="cuenta_id">
                            <option value="">Selecciona cuenta...</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="cuenta_id"></div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="conf_cmp_metodo_pago" class="form-label small fw-semibold mb-1">
                            Método de pago <span class="text-danger">*</span>
                        </label>
                        <select class="form-select form-select-sm" id="conf_cmp_metodo_pago" name="metodo_pago">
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
                        <label for="conf_cmp_numero_operacion" class="form-label small fw-semibold mb-1">
                            N° de operación
                        </label>
                        <input
                            type="text"
                            class="form-control form-control-sm erp-mono text-uppercase"
                            id="conf_cmp_numero_operacion"
                            name="numero_operacion"
                            maxlength="60"
                            placeholder="Opcional"
                            autocomplete="off"
                        >
                        <div class="invalid-feedback" data-error-for="numero_operacion"></div>
                    </div>
                    <div class="col-12">
                        <label for="conf_cmp_voucher" class="form-label small fw-semibold mb-1">
                            Voucher / Comprobante <span id="conf_cmp_voucher_req" class="text-secondary fw-normal">(opcional)</span>
                        </label>
                        <input
                            type="file"
                            class="form-control form-control-sm"
                            id="conf_cmp_voucher"
                            name="voucher"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                        >
                        <div class="invalid-feedback" data-error-for="voucher"></div>
                    </div>
                </div>

                <div id="confCmpAlert" class="alert alert-danger py-2 px-3 small d-none mb-2" role="alert">
                    <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    <span id="confCmpAlertText">Revisa los almacenes destino y cantidades asignadas.</span>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th class="text-center" style="width: 34px;">#</th>
                                <th>Producto</th>
                                <th class="text-end" style="width: 130px;">Cantidad</th>
                                <th style="width: 44%;">Almacén destino</th>
                                <th style="width: 44px;"></th>
                            </tr>
                        </thead>
                        <tbody id="confCmpLineasBody">
                            <tr>
                                <td colspan="5" class="text-center py-4 small text-secondary">Cargando líneas...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-outline-primary d-none align-items-center justify-content-center gap-1 flex-fill flex-sm-grow-0" id="btnConfCmpEditarBorrador">
                        <i class="<?= htmlspecialchars($icons['editar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Editar borrador</span>
                    </button>
                </div>
                <button type="submit" class="btn btn-success d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnEjecutarConfirmarCompra">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar e ingresar stock</span>
                </button>
            </div>
        </form>
    </div>
</div>
