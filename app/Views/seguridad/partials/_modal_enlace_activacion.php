<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalEnlaceActivacion" tabindex="-1" aria-labelledby="modalEnlaceActivacionTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalEnlaceActivacionTitle">
                    <i class="<?= htmlspecialchars($icons['enlace'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="enlaceModalTitulo">Enlace de activación generado (Vista única)</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="alert alert-warning py-2 px-3 small mb-3 d-flex align-items-start gap-2" role="alert">
                    <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                    <div>
                        <strong>Vista única de seguridad:</strong> este enlace es de <strong>un solo uso</strong> y no volverá a mostrarse al cerrar esta ventana.
                        Si vence o el usuario lo pierde, deberás generar un nuevo enlace desde <em>Restablecer acceso</em>.
                    </div>
                </div>

                <!-- Resumen visual del colaborador -->
                <div class="border rounded-3 p-3 bg-light mb-3 small">
                    <div class="row g-2">
                        <div class="col-12 col-sm-6">
                            <div class="text-secondary">Colaborador</div>
                            <div class="fw-semibold text-dark" id="enlaceInfoNombre">—</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-secondary">Usuario de acceso</div>
                            <div class="erp-mono fw-semibold text-primary" id="enlaceInfoUsuario">—</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-secondary">Roles asignados</div>
                            <div class="text-dark" id="enlaceInfoRoles">—</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="text-secondary">Vigencia del enlace</div>
                            <div class="fw-semibold text-danger erp-mono" id="enlaceInfoVigencia">—</div>
                        </div>
                    </div>
                </div>

                <!-- Enlace directo de activación -->
                <div class="mb-3">
                    <label for="enlaceUrlInput" class="form-label small fw-semibold mb-1">
                        Enlace único de activación
                    </label>
                    <div class="input-group">
                        <input
                            type="text"
                            class="form-control form-control-sm erp-mono bg-white"
                            id="enlaceUrlInput"
                            readonly
                        >
                        <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnCopiarSoloEnlace">
                            <i class="<?= htmlspecialchars($icons['copiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Copiar enlace</span>
                        </button>
                    </div>
                </div>

                <!-- Mensaje profesional listo para entregar -->
                <div>
                    <label for="enlaceMensajePreview" class="form-label small fw-semibold mb-1">
                        Mensaje listo para enviar al colaborador
                    </label>
                    <textarea
                        class="form-control form-control-sm erp-mono bg-white"
                        id="enlaceMensajePreview"
                        rows="9"
                        readonly
                    ></textarea>
                </div>
            </div>

            <div class="modal-footer justify-content-between flex-wrap gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" id="btnCopiarMensajeEnlace">
                        <i class="<?= htmlspecialchars($icons['copiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Copiar mensaje completo</span>
                    </button>

                    <a
                        href="#"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-success btn-sm d-inline-flex align-items-center gap-1"
                        id="btnEnviarWhatsappEnlace"
                    >
                        <i class="<?= htmlspecialchars($icons['whatsapp'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Enviar por WhatsApp</span>
                    </a>

                    <a
                        href="#"
                        class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 d-none"
                        id="btnEnviarCorreoEnlace"
                    >
                        <i class="<?= htmlspecialchars($icons['correo'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Abrir en correo</span>
                    </a>
                </div>

                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                    Ya lo entregué, cerrar
                </button>
            </div>
        </div>
    </div>
</div>
