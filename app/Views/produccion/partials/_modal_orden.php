<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenes */
$almacenes = isset($almacenes) && is_array($almacenes) ? $almacenes : [];
?>

<div class="modal fade" id="modalOrdenProd" tabindex="-1" aria-labelledby="modalOrdenProdLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content" id="formOrdenProd" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0 d-flex align-items-center gap-2" id="modalOrdenProdLabel">
                    <i class="<?= htmlspecialchars($icons['produccion'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalOrdenProdTitulo">Nueva orden de producción</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="opId" value="">
                <input type="hidden" id="opOrigen" value="MANUAL">

                <!-- Panel colapsable de Asistencia IA (Human-in-the-Loop, solo prellenado) -->
                <div
                    class="border rounded-2 bg-body-tertiary mb-3"
                    id="opIaPanelWrap"
                    data-ia-enabled="<?= !empty($iaEnabled) ? '1' : '0' ?>"
                    data-ia-max-mb="<?= (int) ($iaMaxImageMb ?? 4) ?>"
                >
                    <button
                        type="button"
                        class="btn btn-sm w-100 d-flex align-items-center justify-content-between px-3 py-2 text-start fw-semibold"
                        id="btnToggleOpIA"
                        data-bs-toggle="collapse"
                        data-bs-target="#opIaCollapse"
                        aria-expanded="false"
                        aria-controls="opIaCollapse"
                    >
                        <span class="d-inline-flex align-items-center gap-2 text-primary">
                            <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Prellenar con IA (texto, voz o foto)</span>
                        </span>
                        <span class="small text-secondary"><?= !empty($iaEnabled) ? 'Opcional' : 'Deshabilitado' ?></span>
                    </button>

                    <div class="collapse border-top px-3 py-2" id="opIaCollapse">
                        <div class="row g-2 align-items-start">
                            <div class="col-12 col-lg-7">
                                <textarea
                                    class="form-control form-control-sm"
                                    id="opIaTexto"
                                    rows="2"
                                    maxlength="4000"
                                    placeholder="Ej: Hoy produjimos 10 lotes de agua 625 ml de 08:00 a 12:45, lote L-2912, consumimos 100 tapas y 98 etiquetas de Almacén General 1..."
                                ></textarea>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnDictarOpIa">
                                        <i class="<?= htmlspecialchars($icons['microfono'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                        <span>Dictar</span>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarOpIa">Limpiar</button>
                                    <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 ms-auto" id="btnExtraerOpIa" <?= empty($iaEnabled) ? 'disabled' : '' ?>>
                                        <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                        <span>Extraer borrador</span>
                                    </button>
                                </div>
                            </div>
                            <div class="col-12 col-lg-5">
                                <label class="form-label small text-secondary mb-1" for="opIaArchivo">Foto o PDF del parte diario (máx. <?= (int) ($iaMaxImageMb ?? 4) ?> MB)</label>
                                <input class="form-control form-control-sm" type="file" id="opIaArchivo" accept="image/jpeg,image/png,image/webp,application/pdf">
                                <div class="small text-secondary mt-1 d-none" id="opIaArchivoInfo"></div>
                            </div>
                        </div>
                        <div class="small mt-2 d-none" id="opIaStatusBox"></div>
                        <div class="alert alert-warning py-2 px-3 small mt-2 mb-0 d-none" id="opIaAvisoBox"></div>
                    </div>
                </div>

                <div class="row g-3 align-items-end mb-3">
                    <div class="col-12 col-lg-4">
                        <label for="opRecetaId" class="form-label small fw-semibold mb-1">Receta BOM <span class="text-danger">*</span></label>
                        <select class="form-select" id="opRecetaId" name="receta_id" required>
                            <option value="">Buscar receta activa...</option>
                        </select>
                        <div class="invalid-feedback d-block" data-error-for="receta_id"></div>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label for="opCantidadLotes" class="form-label small fw-semibold mb-1">Cantidad lotes <span class="text-danger">*</span></label>
                        <input type="number" class="form-control erp-mono text-end" id="opCantidadLotes" name="cantidad_lotes" step="0.01" min="0.01" value="1" onfocus="this.select()" required>
                        <div class="invalid-feedback" data-error-for="cantidad_lotes"></div>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label for="opFechaProduccion" class="form-label small fw-semibold mb-1">Fecha prod. <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="opFechaProduccion" name="fecha_produccion" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label for="opHoraInicio" class="form-label small fw-semibold mb-1">Inicio</label>
                        <input type="time" class="form-control" id="opHoraInicio" name="hora_inicio" value="08:00">
                    </div>

                    <div class="col-6 col-lg-2">
                        <label for="opHoraFin" class="form-label small fw-semibold mb-1">Fin</label>
                        <input type="time" class="form-control" id="opHoraFin" name="hora_fin" value="12:00">
                        <div class="invalid-feedback" data-error-for="hora_fin"></div>
                    </div>

                    <?php $almDefOp = (int) ($almacenDefaultId ?? 0); ?>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="opAlmacenOrigenId" class="form-label small fw-semibold mb-1">Almacén origen (por defecto) <span class="text-danger">*</span></label>
                        <select class="form-select" id="opAlmacenOrigenId" name="almacen_origen_id" required>
                            <?php foreach ($almacenes as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>" <?= (int) $alm['id'] === $almDefOp ? 'selected' : '' ?>><?= htmlspecialchars((string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="opAlmacenDestinoId" class="form-label small fw-semibold mb-1">Almacén destino (PT) <span class="text-danger">*</span></label>
                        <select class="form-select" id="opAlmacenDestinoId" name="almacen_destino_id" required>
                            <?php foreach ($almacenes as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>" <?= (int) $alm['id'] === $almDefOp ? 'selected' : '' ?>><?= htmlspecialchars((string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="opLotePt" class="form-label small fw-semibold mb-1">Lote PT</label>
                        <input type="text" class="form-control text-uppercase erp-mono" id="opLotePt" name="lote_codigo_pt" maxlength="60" placeholder="L-20261229-01">
                    </div>

                    <div class="col-6 col-lg-3">
                        <label for="opFechaVencPt" class="form-label small fw-semibold mb-1">Vencimiento PT</label>
                        <input type="date" class="form-control" id="opFechaVencPt" name="fecha_vencimiento_pt">
                    </div>

                    <div class="col-12">
                        <label for="opObservaciones" class="form-label small fw-semibold mb-1">Observaciones</label>
                        <textarea class="form-control" id="opObservaciones" name="observaciones" rows="2" maxlength="1000" placeholder="Notas operativas del turno o línea de envasado..."></textarea>
                    </div>
                </div>

                <div class="border rounded-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 bg-body-tertiary border-bottom">
                        <span class="small fw-bold text-uppercase">Consumos reales por línea (multi-almacén)</span>
                        <span class="small text-secondary" id="opLineasResumen">0 líneas</span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 erp-table">
                            <thead>
                                <tr>
                                    <th style="min-width: 210px;">Material / Envase</th>
                                    <th style="min-width: 150px;">Almacén</th>
                                    <th style="min-width: 90px;">Unidad</th>
                                    <th class="text-end" style="width: 115px;">Cant. real</th>
                                    <th style="min-width: 135px;">Lote insumo</th>
                                    <th class="text-center" style="width: 85px;">Merma ref.</th>
                                </tr>
                            </thead>
                            <tbody id="opLineasBody"></tbody>
                        </table>
                    </div>
                    <div class="px-3 py-2 small text-danger" id="opLineasError"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnGuardarOrdenProd">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar borrador</span>
                </button>
            </div>
        </form>
    </div>
</div>
