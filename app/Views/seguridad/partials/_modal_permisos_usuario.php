<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalPermisosUsuario" tabindex="-1" aria-labelledby="modalPermisosUsuarioTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalPermisosUsuarioTitle">
                        <i class="<?= htmlspecialchars($icons['permisos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span>Excepciones individuales — <span id="excUsrNombre">Usuario</span></span>
                    </h2>
                    <div class="small text-secondary mt-1 d-flex flex-wrap align-items-center gap-2" id="excUsrSubtitulo"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="exc_usuario_id" value="">

                <div class="alert alert-info py-2 px-3 small d-none mb-3" id="excAdminProtegidoAviso" role="note">
                    <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Protección Anti-Lockout activa: los permisos críticos de administración no pueden ser denegados en esta cuenta.
                </div>

                <div class="erp-perm-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge erp-badge-info erp-mono" id="excBadgeEfectivos">0 efectivos</span>
                        <span class="badge bg-white text-secondary border erp-mono" id="excBadgeHeredados">0 por rol</span>
                        <span class="badge erp-badge-success erp-mono" id="excBadgePermitir">+0 permitir</span>
                        <span class="badge erp-badge-danger erp-mono" id="excBadgeDenegar">-0 denegar</span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" id="excSoloExcepcionesToggle">
                            <label class="form-check-label small text-secondary" for="excSoloExcepcionesToggle">
                                Solo excepciones
                            </label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnExcRestablecerTodo">
                            <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                            Restablecer a heredado
                        </button>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="exc_motivo" class="form-label small fw-semibold mb-1">
                        Motivo del ajuste (opcional, se guarda en Auditoría Forense)
                    </label>
                    <input
                        type="text"
                        class="form-control form-control-sm"
                        id="exc_motivo"
                        maxlength="200"
                        placeholder="Ej. Acceso temporal al Kardex para inventario trimestral"
                    >
                </div>

                <div id="excMatrizContainer"></div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="small text-secondary">
                    <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Precedencia: <strong>Denegar &gt; Permitir &gt; Roles</strong>. Los cambios aplican en vivo sobre sesiones activas.
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarExcepcionesUsuario">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar excepciones</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
