<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalResetClave" tabindex="-1" aria-labelledby="modalResetClaveTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formResetClave" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalResetClaveTitle">
                    <i class="<?= htmlspecialchars($icons['enlace'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Generar enlace de recuperación</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="reset_usr_id" name="id" value="">

                <div class="alert alert-warning small py-2 px-3 mb-3">
                    <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Al confirmar, se cerrarán inmediatamente todas las sesiones activas de
                    <strong id="resetUsrNombre">—</strong>, se invalidarán enlaces previos y se generará un
                    <strong>enlace único</strong> para que configure una nueva contraseña personal.
                </div>

                <div>
                    <label for="reset_vigencia_horas" class="form-label small fw-semibold">
                        Vigencia del enlace de recuperación <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="reset_vigencia_horas" name="vigencia_horas">
                        <option value="24" selected>24 horas (Recomendado)</option>
                        <option value="48">48 horas</option>
                    </select>
                    <div class="form-text small">
                        El enlace es de un solo uso y caduca automáticamente al cumplirse el plazo.
                    </div>
                    <div class="invalid-feedback" data-error-for="vigencia_horas"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnConfirmarResetClave">
                    <i class="<?= htmlspecialchars($icons['enlace'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Generar enlace único</span>
                </button>
            </div>
        </form>
    </div>
</div>
