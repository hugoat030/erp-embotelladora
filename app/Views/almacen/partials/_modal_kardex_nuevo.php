<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, string> $subtiposSugeridos */
$subtiposSugeridos = isset($subtiposSugeridos) && is_array($subtiposSugeridos) ? $subtiposSugeridos : [];
$puedeCrear = isset($puedeCrear) ? (bool) $puedeCrear : true;
$puedeAjustar = isset($puedeAjustar) ? (bool) $puedeAjustar : false;
?>
<div class="modal fade" id="modalKardexNuevo" tabindex="-1" aria-labelledby="modalKardexNuevoTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="formKardexNuevo" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalKardexNuevoTitle">
                    <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalKardexNuevoTitleText">Registrar Movimiento de Kardex</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label for="kx_tipo_operacion" class="form-label small fw-semibold">
                                Tipo de operación <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="kx_tipo_operacion" name="tipo_operacion" required>
                                <?php if ($puedeCrear): ?>
                                    <option value="ENTRADA">Entrada de Almacén (+)</option>
                                    <option value="SALIDA">Salida de Almacén (-)</option>
                                    <option value="TRANSFERENCIA">Transferencia entre Almacenes</option>
                                <?php endif; ?>
                                <?php if ($puedeAjustar): ?>
                                    <option value="AJUSTE_POSITIVO">Ajuste Positivo Justificado (+)</option>
                                    <option value="AJUSTE_NEGATIVO">Ajuste Negativo / Merma (-)</option>
                                <?php endif; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo_operacion"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="kx_subtipo" class="form-label small fw-semibold">
                                Concepto / Subtipo <span class="text-danger d-none" id="kxSubtipoReq">*</span>
                            </label>
                            <select class="form-select" id="kx_subtipo" name="subtipo">
                                <option value="">Seleccionar concepto...</option>
                                <?php foreach ($subtiposSugeridos as $cod => $etq): ?>
                                    <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="subtipo"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="kx_fecha_movimiento" class="form-label small fw-semibold">Fecha y hora</label>
                            <input type="datetime-local" class="form-control erp-mono" id="kx_fecha_movimiento" name="fecha_movimiento">
                            <div class="invalid-feedback" data-error-for="fecha_movimiento"></div>
                        </div>

                        <div class="col-12 col-md-4 d-none" id="kxColAlmacenOrigen">
                            <label for="kx_almacen_origen_id" class="form-label small fw-semibold">
                                Almacén origen <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="kx_almacen_origen_id" name="almacen_origen_id">
                                <option value="">Selecciona almacén origen...</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>">
                                        <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="almacen_origen_id"></div>
                        </div>

                        <div class="col-12 col-md-4" id="kxColAlmacenDestino">
                            <label for="kx_almacen_destino_id" class="form-label small fw-semibold">
                                Almacén destino <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="kx_almacen_destino_id" name="almacen_destino_id">
                                <option value="">Selecciona almacén destino...</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>">
                                        <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="almacen_destino_id"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="kx_tercero_id" class="form-label small fw-semibold">Tercero (Proveedor / Cliente opc.)</label>
                            <select class="form-select" id="kx_tercero_id" name="tercero_id"></select>
                            <div class="invalid-feedback" data-error-for="tercero_id"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="kx_documento_referencia" class="form-label small fw-semibold">Doc. Referencia (Guía / Factura / OP)</label>
                            <input type="text" class="form-control erp-mono text-uppercase" id="kx_documento_referencia" name="documento_referencia" maxlength="60" placeholder="Ej. T001-000142">
                            <div class="invalid-feedback" data-error-for="documento_referencia"></div>
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="kx_motivo" class="form-label small fw-semibold">
                                Motivo / Sustento operativo <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="kx_motivo" name="motivo" maxlength="255" placeholder="Ej. Ingreso de preformas 24g según guía de proveedor" required>
                            <div class="invalid-feedback" data-error-for="motivo"></div>
                        </div>

                        <div class="col-12">
                            <label for="kx_observaciones" class="form-label small fw-semibold">Observaciones adicionales</label>
                            <input type="text" class="form-control" id="kx_observaciones" name="observaciones" placeholder="Opcional">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div>
                            <div class="erp-alm-section-title mb-0">Detalle de ítems del documento</div>
                            <div class="small text-muted">Cálculo directo: <strong>Cant. Base</strong> = Cantidad × Equivalencia · <strong>Subtotal</strong> = Cant. Base × Costo unit. base (S/).</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaKardex">
                            <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Agregar línea</span>
                        </button>
                    </div>

                    <div class="erp-alm-kardex-lines">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th style="min-width: 225px;">Ítem (SKU / Nombre)</th>
                                        <th style="min-width: 170px;">Unidad</th>
                                        <th style="min-width: 95px;" class="text-end">Cantidad</th>
                                        <th style="min-width: 110px;" class="text-end">Cant. Base</th>
                                        <th style="min-width: 130px;" class="text-end">Costo unit. base (S/)</th>
                                        <th style="min-width: 105px;" class="text-end">Subtotal</th>
                                        <th style="min-width: 120px;">Lote / Venc.</th>
                                        <th style="width: 44px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="kxLineasBody"></tbody>
                            </table>
                        </div>
                        <div class="erp-alm-kardex-summary">
                            <div class="small text-secondary" id="kxLineasErrorBox"></div>
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <span class="badge bg-light text-secondary border erp-mono" id="kxTotalLineas">1 línea</span>
                                <span class="small text-secondary">Total estimado:</span>
                                <span class="h6 fw-bold erp-mono mb-0 text-primary" id="kxTotalEstimado">S/ 0.00</span>
                            </div>
                        </div>
                    </div>
                </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarKardex">
                    <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Confirmar movimiento</span>
                </button>
            </div>
        </form>
    </div>
</div>
