<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, string> $tiposComprobante */
$tiposComprobante = isset($tiposComprobante) && is_array($tiposComprobante) ? $tiposComprobante : [];
/** @var array<string, string> $modosIgv */
$modosIgv = isset($modosIgv) && is_array($modosIgv) ? $modosIgv : [];
?>
<div class="modal fade" id="modalCompra" tabindex="-1" aria-labelledby="modalCompraTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="formCompra" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalCompraTitle">
                    <i class="<?= htmlspecialchars($icons['compras'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalCompraTitleText">Nueva Compra (Borrador)</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="cmp_id" name="id" value="">

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-5">
                        <label for="cmp_tercero_id" class="form-label small fw-semibold">
                            Proveedor <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="cmp_tercero_id" name="tercero_id" required></select>
                        <div class="invalid-feedback" data-error-for="tercero_id"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="cmp_almacen_destino_id" class="form-label small fw-semibold">
                            Almacén destino (ingreso a Kardex)
                        </label>
                        <select class="form-select" id="cmp_almacen_destino_id" name="almacen_destino_id">
                            <option value="">Selecciona almacén (oblig. si hay stock)...</option>
                            <?php foreach ($almacenesPermitidos as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>">
                                    <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="almacen_destino_id"></div>
                    </div>

                    <div class="col-12 col-md-3">
                        <label for="cmp_fecha_emision" class="form-label small fw-semibold">
                            Fecha de emisión <span class="text-danger">*</span>
                        </label>
                        <input type="date" class="form-control erp-mono" id="cmp_fecha_emision" name="fecha_emision" required>
                        <div class="invalid-feedback" data-error-for="fecha_emision"></div>
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="cmp_tipo_comprobante" class="form-label small fw-semibold">Comprobante (opc.)</label>
                        <select class="form-select" id="cmp_tipo_comprobante" name="tipo_comprobante">
                            <option value="">Sin comprobante aún (Pendiente)</option>
                            <?php foreach ($tiposComprobante as $cod => $etq): ?>
                                <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="tipo_comprobante"></div>
                    </div>

                    <div class="col-3 col-md-2">
                        <label for="cmp_serie" class="form-label small fw-semibold">Serie</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_serie" name="serie_comprobante" maxlength="10" placeholder="F001">
                        <div class="invalid-feedback" data-error-for="serie_comprobante"></div>
                    </div>

                    <div class="col-3 col-md-2">
                        <label for="cmp_numero" class="form-label small fw-semibold">Número</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_numero" name="numero_comprobante" maxlength="20" placeholder="000142">
                        <div class="invalid-feedback" data-error-for="numero_comprobante"></div>
                    </div>

                    <div class="col-6 col-md-2">
                        <label for="cmp_condicion_pago" class="form-label small fw-semibold">Condición</label>
                        <select class="form-select" id="cmp_condicion_pago" name="condicion_pago">
                            <option value="CONTADO">Contado</option>
                            <option value="CREDITO">Crédito</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="condicion_pago"></div>
                        <?php if (isset($tienePermiso) && (bool) $tienePermiso('tesoreria.pagos.rapido')): ?>
                            <div class="form-check form-switch mt-1" id="cmpMarcarPagadoWrap">
                                <input class="form-check-input" type="checkbox" id="cmp_marcar_pagado" name="marcar_pagado" value="1">
                                <label class="form-check-label small" for="cmp_marcar_pagado">Marcar pagado ahora</label>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="cmp_fecha_vencimiento" class="form-label small fw-semibold">Vencimiento (opc.)</label>
                        <input type="date" class="form-control erp-mono" id="cmp_fecha_vencimiento" name="fecha_vencimiento">
                        <div class="invalid-feedback" data-error-for="fecha_vencimiento"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="cmp_modo_igv" class="form-label small fw-semibold">Tratamiento IGV (18%)</label>
                        <select class="form-select" id="cmp_modo_igv" name="modo_igv">
                            <?php foreach ($modosIgv as $cod => $etq): ?>
                                <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">Al confirmar, Kardex recibe siempre el costo neto (sin IGV).</div>
                        <div class="invalid-feedback" data-error-for="modo_igv"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="cmp_nro_guia_referencia" class="form-label small fw-semibold">Nro. Guía de Remisión (ref. SUNAT)</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_nro_guia_referencia" name="nro_guia_referencia" maxlength="40" placeholder="Ej. T001-000245 (opcional)">
                        <div class="invalid-feedback" data-error-for="nro_guia_referencia"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="cmp_observaciones" class="form-label small fw-semibold">Observaciones</label>
                        <input type="text" class="form-control" id="cmp_observaciones" name="observaciones" maxlength="1000" placeholder="Notas de recepción o condiciones acordadas (opcional)">
                        <div class="invalid-feedback" data-error-for="observaciones"></div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <div class="erp-alm-section-title mb-0">Detalle de ítems comprados</div>
                        <div class="small text-muted">Solo se muestran ítems marcados como comprables. Cant. Base = Cantidad × Equivalencia · Subtotal = Cant. Base × Precio unit. base.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaCompra">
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
                                    <th style="min-width: 90px;" class="text-end">Cantidad</th>
                                    <th style="min-width: 105px;" class="text-end">Cant. Base</th>
                                    <th style="min-width: 130px;" class="text-end" id="cmpColPrecioLabel">Precio unit. base (S/)</th>
                                    <th style="min-width: 105px;" class="text-end">Total línea</th>
                                    <th style="min-width: 120px;">Lote / Venc.</th>
                                    <th style="width: 44px;"></th>
                                </tr>
                            </thead>
                            <tbody id="cmpLineasBody"></tbody>
                        </table>
                    </div>
                    <div class="erp-alm-kardex-summary">
                        <div class="small text-secondary" id="cmpLineasErrorBox"></div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="badge bg-light text-secondary border erp-mono" id="cmpTotalLineas">1 línea</span>
                            <span class="small text-secondary">Subtotal neto: <strong class="erp-mono text-dark" id="cmpSubtotalNeto">S/ 0.00</strong></span>
                            <span class="small text-secondary">IGV: <strong class="erp-mono text-dark" id="cmpIgvMonto">S/ 0.00</strong></span>
                            <span class="small text-secondary">Total: <span class="h6 fw-bold erp-mono mb-0 text-primary" id="cmpTotalDoc">S/ 0.00</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarCompra">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar borrador</span>
                </button>
            </div>
        </form>
    </div>
</div>
