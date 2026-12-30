<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>

<div class="modal fade" id="modalOrdenDetalle" tabindex="-1" aria-labelledby="modalOrdenDetalleLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0 d-flex align-items-center gap-2" id="modalOrdenDetalleLabel">
                    <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="detOpTitulo">Detalle de orden</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body" id="detOpBody">
                <div class="text-center text-secondary py-4">Cargando...</div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-1 me-auto" id="detOpBtnAnalisisIA">
                    <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Resumen costos / desviaciones</span>
                </button>
                <a href="#" target="_blank" class="btn btn-outline-secondary d-inline-flex align-items-center gap-1" id="detOpBtnImprimir">
                    <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Imprimir</span>
                </a>
                <a href="#" target="_blank" class="btn btn-outline-primary d-inline-flex align-items-center gap-1" id="detOpBtnPdf">
                    <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>PDF</span>
                </a>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
