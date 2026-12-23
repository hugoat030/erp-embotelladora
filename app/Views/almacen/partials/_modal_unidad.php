<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, string> $sunatSugeridos */
$sunatSugeridos = isset($sunatSugeridos) && is_array($sunatSugeridos) ? $sunatSugeridos : [];
?>
<div class="modal fade" id="modalUnidad" tabindex="-1" aria-labelledby="modalUnidadTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalUnidadTitle">
                    <i class="<?= htmlspecialchars($icons['unidades'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalUnidadTitleText">Nueva unidad de medida</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formUnidad" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="und_id" name="id" value="">

                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="und_codigo" class="form-label small fw-semibold">
                                Código interno <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="und_codigo"
                                name="codigo"
                                maxlength="20"
                                placeholder="Ej. PAQ"
                                required
                            >
                            <div class="form-text small" id="undCodigoHelp">Editable solo mientras no sea unidad de sistema ni tenga referencias.</div>
                            <div class="invalid-feedback" data-error-for="codigo"></div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="und_codigo_sunat" class="form-label small fw-semibold">
                                Código SUNAT <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="und_codigo_sunat"
                                name="codigo_sunat"
                                maxlength="10"
                                list="sunatUnidadesDatalist"
                                placeholder="Ej. NIU, KGM, LTR"
                                required
                            >
                            <datalist id="sunatUnidadesDatalist">
                                <?php foreach ($sunatSugeridos as $cod => $desc): ?>
                                    <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </datalist>
                            <div class="invalid-feedback" data-error-for="codigo_sunat"></div>
                        </div>

                        <div class="col-12 col-sm-8">
                            <label for="und_nombre" class="form-label small fw-semibold">
                                Nombre <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="und_nombre"
                                name="nombre"
                                maxlength="80"
                                placeholder="Ej. Paquete / Plancha"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombre"></div>
                        </div>

                        <div class="col-12 col-sm-4">
                            <label for="und_abreviatura" class="form-label small fw-semibold">
                                Abreviatura <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="und_abreviatura"
                                name="abreviatura"
                                maxlength="15"
                                placeholder="Ej. paq"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="abreviatura"></div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="und_permite_decimales" name="permite_decimales" value="1">
                                <label class="form-check-label small text-secondary" for="und_permite_decimales">
                                    Permite cantidades decimales (ej. kilogramos, litros, millares)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarUnidad">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar unidad</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
