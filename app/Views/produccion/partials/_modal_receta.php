<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>

<div class="modal fade" id="modalReceta" tabindex="-1" aria-labelledby="modalRecetaLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content" id="formReceta" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0 d-flex align-items-center gap-2" id="modalRecetaLabel">
                    <i class="<?= htmlspecialchars($icons['recetas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalRecetaTitulo">Nueva receta</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="recetaId" value="">
                <input type="hidden" id="recetaCodigo" name="codigo" value="">
                <input type="hidden" id="recetaNombre" name="nombre" value="">

                <div class="row g-3 align-items-end mb-3">
                    <div class="col-12 col-lg-6">
                        <label for="recetaItemId" class="form-label small fw-semibold mb-1">Producto terminado / semielaborado <span class="text-danger">*</span></label>
                        <select class="form-select" id="recetaItemId" name="item_id" required>
                            <option value="">Buscar producto...</option>
                        </select>
                        <div class="invalid-feedback d-block" data-error-for="item_id"></div>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="recetaRendimientoCantidad" class="form-label small fw-semibold mb-1">Rendimiento por lote <span class="text-danger">*</span></label>
                        <input
                            type="number"
                            class="form-control erp-mono text-end"
                            id="recetaRendimientoCantidad"
                            name="rendimiento_cantidad"
                            step="0.0001"
                            min="0.0001"
                            placeholder="0"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="rendimiento_cantidad"></div>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="recetaRendimientoUnidad" class="form-label small fw-semibold mb-1">Unidad rendimiento <span class="text-danger">*</span></label>
                        <select class="form-select" id="recetaRendimientoUnidad" name="rendimiento_unidad_id" required>
                            <option value="">Selecciona...</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="rendimiento_unidad_id"></div>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="recetaTiempoMin" class="form-label small fw-semibold mb-1">Tiempo estimado (min)</label>
                        <input
                            type="number"
                            class="form-control erp-mono text-end"
                            id="recetaTiempoMin"
                            name="tiempo_estimado_minutos"
                            step="1"
                            min="1"
                            max="10080"
                            placeholder="Ej. 30"
                        >
                        <div class="invalid-feedback" data-error-for="tiempo_estimado_minutos"></div>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="recetaTiempoBase" class="form-label small fw-semibold mb-1">Calculado por</label>
                        <select class="form-select" id="recetaTiempoBase" name="tiempo_estimado_base">
                            <option value="LOTE" selected>Por lote</option>
                            <option value="UNIDAD_BASE">Por unidad base</option>
                        </select>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="recetaEsVigente" name="es_vigente" checked>
                            <label class="form-check-label small fw-semibold" for="recetaEsVigente">Marcar como versión vigente</label>
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="recetaDescripcion" class="form-label small fw-semibold mb-1">Notas técnicas / observaciones</label>
                        <textarea
                            class="form-control"
                            id="recetaDescripcion"
                            name="descripcion"
                            rows="2"
                            maxlength="1000"
                            placeholder="Parámetros de llenado, calidad o indicaciones de planta..."
                        ></textarea>
                    </div>
                </div>

                <div class="border rounded-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 bg-body-tertiary border-bottom">
                        <span class="small fw-bold text-uppercase">Insumos, empaques y envases retornables</span>
                        <span class="small text-secondary" id="recetaLineasResumen">0 líneas</span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 erp-table" id="recetaLineasTable">
                            <thead>
                                <tr>
                                    <th style="min-width: 240px;">Insumo / Material</th>
                                    <th style="min-width: 130px;">Unidad</th>
                                    <th class="text-end" style="width: 120px;">Cant. / Lote</th>
                                    <th class="text-end" style="width: 105px;">% Merma</th>
                                    <th style="min-width: 140px;">Notas</th>
                                    <th class="text-center" style="width: 56px;"></th>
                                </tr>
                            </thead>
                            <tbody id="recetaLineasBody"></tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="6" class="bg-body-tertiary px-3 py-2">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaReceta">
                                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                                <span>Agregar línea</span>
                                            </button>
                                            <div class="small text-danger" id="recetaLineasError"></div>
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnGuardarReceta">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar receta</span>
                </button>
            </div>
        </form>
    </div>
</div>
