<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalVentaDetalle" tabindex="-1" aria-labelledby="modalVentaDetalleTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalVentaDetalleTitle">
                    <i class="<?= htmlspecialchars($icons['documento'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="vntDetTitulo">Detalle de Venta</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body" id="vntDetBody">
                <div class="text-center py-4 small text-secondary">Cargando venta...</div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <a href="#" target="_blank" rel="noopener" class="btn btn-outline-danger d-inline-flex align-items-center gap-1 d-none" id="btnVentaDetPdf">
                        <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>PDF</span>
                    </a>
                    <a href="#" target="_blank" rel="noopener" class="btn btn-outline-secondary d-inline-flex align-items-center gap-1 d-none" id="btnVentaDetImprimir">
                        <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Imprimir</span>
                    </a>
                    <a href="#" target="_blank" rel="noopener" class="btn btn-outline-primary d-inline-flex align-items-center gap-1 d-none" id="btnVentaDetDespacho">
                        <i class="<?= htmlspecialchars($icons['despacho'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Orden de Despacho</span>
                    </a>
                </div>
                <button type="button" class="btn btn-outline-secondary ms-auto" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
