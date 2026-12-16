<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalDuplicarCargo" tabindex="-1" aria-labelledby="modalDuplicarCargoTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalDuplicarCargoTitle">
                    <i class="<?= htmlspecialchars($icons['duplicar'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Duplicar cargo</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formDuplicarCargo" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="dup_origen_id" name="origen_id" value="">

                    <div class="alert alert-light border small mb-3">
                        Se copiará la matriz completa de permisos del cargo:
                        <strong id="dupOrigenNombre">—</strong>
                    </div>

                    <div class="mb-3">
                        <label for="dup_codigo" class="form-label small fw-semibold">
                            Nuevo código <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control erp-mono text-uppercase"
                            id="dup_codigo"
                            name="codigo"
                            maxlength="50"
                            placeholder="Ej. ALMACEN_TURNO_NOCHE"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="codigo"></div>
                    </div>

                    <div class="mb-3">
                        <label for="dup_nombre" class="form-label small fw-semibold">
                            Nuevo nombre <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="dup_nombre"
                            name="nombre"
                            maxlength="80"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="nombre"></div>
                    </div>

                    <div class="mb-0">
                        <label for="dup_descripcion" class="form-label small fw-semibold">Descripción</label>
                        <textarea
                            class="form-control"
                            id="dup_descripcion"
                            name="descripcion"
                            rows="2"
                            maxlength="200"
                        ></textarea>
                        <div class="invalid-feedback" data-error-for="descripcion"></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnConfirmarDuplicarCargo">
                        <i class="<?= htmlspecialchars($icons['duplicar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Crear copia</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
