<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalResetClave" tabindex="-1" aria-labelledby="modalResetClaveTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalResetClaveTitle">
                    <i class="<?= htmlspecialchars($icons['password'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Restablecer contraseña temporal</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formResetClave" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="reset_usr_id" name="id" value="">

                    <div class="alert alert-warning small py-2 px-3 mb-3">
                        <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                        Al guardar, se cerrarán inmediatamente todas las sesiones activas de
                        <strong id="resetUsrNombre">—</strong> y deberá ingresar con la nueva clave temporal.
                    </div>

                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label for="reset_password_temporal" class="form-label small fw-semibold mb-0">
                                Nueva contraseña temporal <span class="text-danger">*</span>
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="btnGenerarClaveReset">
                                Generar
                            </button>
                        </div>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control erp-mono"
                                id="reset_password_temporal"
                                name="password_temporal"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="btn btn-outline-secondary" data-erp-toggle-pass="reset_password_temporal" aria-label="Mostrar u ocultar contraseña">
                                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="password_temporal"></div>
                    </div>

                    <div class="mb-3">
                        <label for="reset_confirmar_password" class="form-label small fw-semibold">
                            Confirmar contraseña temporal <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control erp-mono"
                                id="reset_confirmar_password"
                                name="confirmar_password"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="btn btn-outline-secondary" data-erp-toggle-pass="reset_confirmar_password" aria-label="Mostrar u ocultar confirmación">
                                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="confirmar_password"></div>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="reset_debe_cambiar_clave" name="debe_cambiar_clave" value="1" checked>
                        <label class="form-check-label small text-secondary" for="reset_debe_cambiar_clave">
                            Obligar a cambiar esta clave al iniciar sesión
                        </label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnConfirmarResetClave">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Asignar clave temporal</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
