<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenes */
$almacenes = isset($almacenes) && is_array($almacenes) ? $almacenes : [];
?>

<div class="modal fade" id="modalConfirmarOrden" tabindex="-1" aria-labelledby="modalConfirmarOrdenLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content" id="formConfirmarOrden" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0 d-flex align-items-center gap-2" id="modalConfirmarOrdenLabel">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                    <span id="confirmarOpTitulo">Confirmar orden</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="confOpId" value="">

                <div class="row g-3 align-items-end mb-3">
                    <div class="col-6 col-lg-3">
                        <label for="confOpCantProd" class="form-label small fw-semibold mb-1">Cant. real producida <span class="text-danger">*</span></label>
                        <input type="number" class="form-control erp-mono text-end" id="confOpCantProd" step="0.0001" min="0.0001" onfocus="this.select()" required>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label for="confOpAlmDest" class="form-label small fw-semibold mb-1">Almacén destino (PT) <span class="text-danger">*</span></label>
                        <select class="form-select" id="confOpAlmDest" required>
                            <?php foreach ($almacenes as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>"><?= htmlspecialchars((string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3 d-none" id="confOpLotePtWrap">
                        <label for="confOpLotePt" class="form-label small fw-semibold mb-1">Lote PT</label>
                        <input type="text" class="form-control text-uppercase erp-mono" id="confOpLotePt" maxlength="60" placeholder="L-20261229-01">
                    </div>
                    <div class="col-6 col-lg-3 d-none" id="confOpFechaVencPtWrap">
                        <label for="confOpFechaVencPt" class="form-label small fw-semibold mb-1">Vencimiento PT</label>
                        <input type="date" class="form-control" id="confOpFechaVencPt">
                    </div>
                </div>

                <div class="table-responsive border rounded-2">
                    <table class="table table-sm align-middle mb-0 erp-table">
                        <thead>
                            <tr>
                                <th>Material / Envase</th>
                                <th style="min-width: 150px;">Almacén</th>
                                <th class="text-end" style="width: 120px;">Cant. real</th>
                                <th class="d-none" id="confOpThLote" style="min-width: 140px;">Lote</th>
                                <th class="d-none" id="confOpThVenc" style="width: 145px;">Vencimiento</th>
                            </tr>
                        </thead>
                        <tbody id="confOpLineasBody"></tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnEjecutarConfirmarOp">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar y mover stock</span>
                </button>
            </div>
        </form>
    </div>
</div>
