<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalCompraDetalle" tabindex="-1" aria-labelledby="modalCompraDetalleTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalCompraDetalleTitle">
                    <i class="<?= htmlspecialchars($icons['documento'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="cmpDetTitulo">Detalle de Compra</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body" id="cmpDetBody">
                <div class="text-center py-4 small text-secondary">Cargando compra...</div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary d-none align-items-center gap-1 flex-fill flex-sm-grow-0" id="btnCompraDetImprimir">
                        <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Imprimir</span>
                    </button>
                </div>
                <button type="button" class="btn btn-outline-secondary ms-auto flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
