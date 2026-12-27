<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalDetalleAuditoria" tabindex="-1" aria-labelledby="modalDetalleAuditoriaTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalDetalleAuditoriaTitle">
                        <i class="<?= htmlspecialchars($icons['auditoria'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span id="auditModalTitulo">Detalle de evento forense</span>
                    </h2>
                    <div class="small text-secondary" id="auditModalSubtitulo">
                        Registro inmutable de auditoría
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body" id="auditModalBody">
                <div class="erp-table-state">Cargando detalle...</div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="small text-secondary">
                    <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Este registro es solo lectura y no puede modificarse ni eliminarse.
                </div>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
