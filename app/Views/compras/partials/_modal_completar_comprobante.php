<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, string> $tiposComprobante */
$tiposComprobante = isset($tiposComprobante) && is_array($tiposComprobante) ? $tiposComprobante : [];
?>
<div class="modal fade" id="modalCompletarComprobante" tabindex="-1" aria-labelledby="modalCompletarCompTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formCompletarComprobante" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalCompletarCompTitle">
                    <i class="<?= htmlspecialchars($icons['comprobante'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="cmpCompTitulo">Completar Comprobante</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="cmp_comp_id" name="id" value="">

                <div class="alert alert-info small py-2 mb-3">
                    Actualiza los datos del comprobante o guía sin modificar montos ni el ingreso ya registrado en Kardex.
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label for="cmp_comp_tipo" class="form-label small fw-semibold">Tipo de comprobante</label>
                        <select class="form-select" id="cmp_comp_tipo" name="tipo_comprobante">
                            <option value="">Sin comprobante aún (Pendiente)</option>
                            <?php foreach ($tiposComprobante as $cod => $etq): ?>
                                <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="tipo_comprobante"></div>
                    </div>

                    <div class="col-5">
                        <label for="cmp_comp_serie" class="form-label small fw-semibold">Serie</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_comp_serie" name="serie_comprobante" maxlength="10" placeholder="F001">
                        <div class="invalid-feedback" data-error-for="serie_comprobante"></div>
                    </div>

                    <div class="col-7">
                        <label for="cmp_comp_numero" class="form-label small fw-semibold">Número</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_comp_numero" name="numero_comprobante" maxlength="20" placeholder="000142">
                        <div class="invalid-feedback" data-error-for="numero_comprobante"></div>
                    </div>

                    <div class="col-12">
                        <label for="cmp_comp_guia" class="form-label small fw-semibold">Nro. Guía de Remisión (ref. SUNAT)</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_comp_guia" name="nro_guia_referencia" maxlength="40" placeholder="T001-000245">
                        <div class="invalid-feedback" data-error-for="nro_guia_referencia"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-2" id="btnGuardarCompletarComp">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar datos</span>
                </button>
            </div>
        </form>
    </div>
</div>
