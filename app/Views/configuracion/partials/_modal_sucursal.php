<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, string> $tiposSucursal */
$tiposSucursal = isset($tiposSucursal) && is_array($tiposSucursal) ? $tiposSucursal : [];
?>
<div class="modal fade" id="modalSucursal" tabindex="-1" aria-labelledby="modalSucursalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalSucursalTitle">
                    <i class="<?= htmlspecialchars($icons['sucursales'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalSucursalTitleText">Nueva sucursal</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formSucursal" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="suc_id" name="id" value="">

                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <label for="suc_codigo" class="form-label small fw-semibold">
                                Código <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="suc_codigo"
                                name="codigo"
                                maxlength="30"
                                placeholder="PLANTA_02"
                                required
                            >
                            <div class="form-text small" id="sucCodigoHelp">Editable únicamente mientras no tenga almacenes vinculados.</div>
                            <div class="invalid-feedback" data-error-for="codigo"></div>
                        </div>

                        <div class="col-12 col-md-7">
                            <label for="suc_tipo" class="form-label small fw-semibold">
                                Tipo de sede <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="suc_tipo" name="tipo" required>
                                <?php foreach ($tiposSucursal as $clave => $etiqueta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo"></div>
                        </div>

                        <div class="col-12">
                            <label for="suc_nombre" class="form-label small fw-semibold">
                                Nombre de la sucursal / planta <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="suc_nombre"
                                name="nombre"
                                maxlength="120"
                                placeholder="Ej. Planta Embotelladora Norte"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombre"></div>
                        </div>

                        <div class="col-12">
                            <label for="suc_direccion" class="form-label small fw-semibold">Dirección</label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="suc_direccion"
                                name="direccion"
                                maxlength="255"
                                placeholder="Dirección física de la sede"
                            >
                            <div class="invalid-feedback" data-error-for="direccion"></div>
                        </div>

                        <div class="col-12">
                            <label for="suc_telefono" class="form-label small fw-semibold">Teléfono</label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="suc_telefono"
                                name="telefono"
                                maxlength="25"
                                placeholder="+51999999999"
                            >
                            <div class="invalid-feedback" data-error-for="telefono"></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarSucursal">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar sucursal</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
