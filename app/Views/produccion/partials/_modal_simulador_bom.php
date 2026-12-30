<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenes */
$almacenes = isset($almacenes) && is_array($almacenes) ? $almacenes : [];
?>

<div class="modal fade" id="modalSimuladorBom" tabindex="-1" aria-labelledby="modalSimuladorBomLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0 d-flex align-items-center gap-2" id="modalSimuladorBomLabel">
                    <i class="<?= htmlspecialchars($icons['simulador'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    Simulador de explosión de materiales
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <form id="formSimuladorBom" class="row g-3 align-items-end mb-3" novalidate>
                    <div class="col-12 col-lg-5">
                        <label for="simRecetaId" class="form-label small fw-semibold mb-1">Receta BOM <span class="text-danger">*</span></label>
                        <select class="form-select" id="simRecetaId" required>
                            <option value="">Buscar receta...</option>
                        </select>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label for="simCantidadLotes" class="form-label small fw-semibold mb-1">Cantidad de lotes <span class="text-danger">*</span></label>
                        <input
                            type="number"
                            class="form-control erp-mono text-end"
                            id="simCantidadLotes"
                            step="0.01"
                            min="0.01"
                            value="1"
                            onfocus="this.select()"
                            required
                        >
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="simAlmacenId" class="form-label small fw-semibold mb-1">Almacén de referencia</label>
                        <select class="form-select" id="simAlmacenId">
                            <option value="0">Todos los almacenes</option>
                            <?php $almDefSim = (int) ($almacenDefaultId ?? 0); ?>
                            <?php foreach ($almacenes as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>" <?= (int) $alm['id'] === $almDefSim ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-lg-2">
                        <button type="submit" class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-1" id="btnCalcularSimulacion">
                            <i class="<?= htmlspecialchars($icons['simulador'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Calcular</span>
                        </button>
                    </div>
                </form>

                <div id="simResultadoEmpty" class="text-center text-secondary py-4 border rounded-2 bg-body-tertiary">
                    <i class="<?= htmlspecialchars($icons['simulador'] ?? '', ENT_QUOTES, 'UTF-8') ?> fs-3 d-block mb-2 opacity-50" aria-hidden="true"></i>
                    <div class="small">Selecciona una receta y la cantidad de lotes para proyectar requerimientos de stock sin afectar inventario.</div>
                </div>

                <div id="simResultadoPane" class="d-none">
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="border rounded-2 p-2 bg-body-tertiary">
                                <div class="small text-secondary">Producción estimada</div>
                                <div class="fw-bold erp-mono" id="simProdTotal">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-2 p-2 bg-body-tertiary">
                                <div class="small text-secondary">Costo base insumos</div>
                                <div class="fw-bold erp-mono" id="simCostoNeto">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-2 p-2 bg-body-tertiary">
                                <div class="small text-secondary">Costo merma estimada</div>
                                <div class="fw-bold erp-mono text-warning" id="simCostoMerma">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="border rounded-2 p-2 bg-body-tertiary">
                                <div class="small text-secondary">Costo unitario est. PT</div>
                                <div class="fw-bold erp-mono text-primary" id="simCostoUnitPt">—</div>
                            </div>
                        </div>
                    </div>

                    <div id="simAlertaFaltantes" class="alert alert-warning py-2 px-3 small d-none mb-3"></div>

                    <h3 class="h6 fw-bold mb-2">Insumos y empaques de un solo uso</h3>
                    <div class="table-responsive border rounded-2 mb-3">
                        <table class="table table-sm align-middle mb-0 erp-table">
                            <thead>
                                <tr>
                                    <th>Insumo</th>
                                    <th class="text-end">Req. neto</th>
                                    <th class="text-end">Merma</th>
                                    <th class="text-end">Total req.</th>
                                    <th class="text-end">Stock disp.</th>
                                    <th class="text-end">Faltante</th>
                                    <th class="text-end">Costo est.</th>
                                </tr>
                            </thead>
                            <tbody id="simInsumosBody"></tbody>
                        </table>
                    </div>

                    <div id="simEnvasesWrap" class="d-none">
                        <h3 class="h6 fw-bold mb-2 d-flex align-items-center gap-2">
                            <span>Envases retornables (no suman al costo PT)</span>
                        </h3>
                        <div class="table-responsive border rounded-2">
                            <table class="table table-sm align-middle mb-0 erp-table">
                                <thead>
                                    <tr>
                                        <th>Envase</th>
                                        <th class="text-end">Requeridos</th>
                                        <th class="text-end">Vacíos disp.</th>
                                        <th class="text-end">Por lavar</th>
                                        <th class="text-end">Faltante</th>
                                        <th class="text-center">Estado</th>
                                    </tr>
                                </thead>
                                <tbody id="simEnvasesBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
