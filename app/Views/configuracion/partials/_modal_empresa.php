<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalEmpresa" tabindex="-1" aria-labelledby="modalEmpresaTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalEmpresaTitle">
                    <i class="<?= htmlspecialchars($icons['empresas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalEmpresaTitleText">Nueva empresa</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formEmpresa" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="emp_id" name="id" value="">

                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <label for="emp_ruc" class="form-label small fw-semibold">
                                RUC <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="emp_ruc"
                                name="ruc"
                                maxlength="11"
                                placeholder="20600000001"
                                required
                            >
                            <div class="form-text small" id="empRucHelp">RUC peruano de 11 dígitos. Editable únicamente mientras no tenga sucursales, almacenes ni usuarios vinculados.</div>
                            <div class="invalid-feedback" data-error-for="ruc"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="emp_moneda" class="form-label small fw-semibold">Moneda base</label>
                            <select class="form-select" id="emp_moneda" name="moneda_base">
                                <option value="PEN" selected>PEN (S/ Sol Peruano)</option>
                                <option value="USD">USD ($ Dólar Americano)</option>
                            </select>
                            <div class="invalid-feedback" data-error-for="moneda_base"></div>
                        </div>

                        <div class="col-12 col-md-12">
                            <label for="emp_razon_social" class="form-label small fw-semibold">
                                Razón social <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="emp_razon_social"
                                name="razon_social"
                                maxlength="150"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="razon_social"></div>
                        </div>

                        <div class="col-12 col-md-12">
                            <label for="emp_nombre_comercial" class="form-label small fw-semibold">
                                Nombre comercial <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="emp_nombre_comercial"
                                name="nombre_comercial"
                                maxlength="120"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombre_comercial"></div>
                        </div>

                        <div class="col-12">
                            <label for="emp_direccion" class="form-label small fw-semibold">Dirección fiscal</label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="emp_direccion"
                                name="direccion_fiscal"
                                maxlength="255"
                                placeholder="Av. Industrial 1250, Lima"
                            >
                            <div class="invalid-feedback" data-error-for="direccion_fiscal"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="emp_telefono" class="form-label small fw-semibold">Teléfono</label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="emp_telefono"
                                name="telefono"
                                maxlength="25"
                                placeholder="+51999999999"
                            >
                            <div class="invalid-feedback" data-error-for="telefono"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="emp_correo" class="form-label small fw-semibold">Correo corporativo</label>
                            <input
                                type="email"
                                class="form-control"
                                id="emp_correo"
                                name="correo"
                                maxlength="120"
                                placeholder="contacto@empresa.pe"
                            >
                            <div class="invalid-feedback" data-error-for="correo"></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarEmpresa">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar empresa</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
