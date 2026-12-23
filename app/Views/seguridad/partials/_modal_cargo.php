<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalCargo" tabindex="-1" aria-labelledby="modalCargoTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalCargoTitle">
                    <i class="<?= htmlspecialchars($icons['cargos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalCargoTitleText">Nuevo cargo</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formCargo" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="cargo_id" name="id" value="">

                    <div class="mb-3">
                        <label for="cargo_codigo" class="form-label small fw-semibold">
                            Código interno <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control erp-mono text-uppercase"
                            id="cargo_codigo"
                            name="codigo"
                            maxlength="50"
                            placeholder="Ej. AUX_ALMACEN"
                            required
                        >
                        <div class="form-text small" id="cargoCodigoHelp">Solo mayúsculas, números y guion bajo (sin espacios). Editable únicamente mientras no tenga usuarios asignados.</div>
                        <div class="invalid-feedback" data-error-for="codigo"></div>
                    </div>

                    <div class="mb-3">
                        <label for="cargo_nombre" class="form-label small fw-semibold">
                            Nombre del cargo <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control text-uppercase"
                            id="cargo_nombre"
                            name="nombre"
                            maxlength="80"
                            placeholder="Ej. Auxiliar de Almacén"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="nombre"></div>
                    </div>

                    <div class="mb-0">
                        <label for="cargo_descripcion" class="form-label small fw-semibold">Descripción operativa</label>
                        <textarea
                            class="form-control"
                            id="cargo_descripcion"
                            name="descripcion"
                            rows="3"
                            maxlength="200"
                            placeholder="Describe brevemente el alcance y responsabilidades del cargo..."
                        ></textarea>
                        <div class="invalid-feedback" data-error-for="descripcion"></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarCargo">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar cargo</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
