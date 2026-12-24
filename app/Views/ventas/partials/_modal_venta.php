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
$ventasIaHabilitada = isset($ventasIaHabilitada) ? (bool) $ventasIaHabilitada : false;
$ventasIaMaxImageMb = isset($ventasIaMaxImageMb) ? max(1, (int) $ventasIaMaxImageMb) : 4;
?>
<div class="modal fade" id="modalVenta" tabindex="-1" aria-labelledby="modalVentaTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="formVenta" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalVentaTitle">
                    <i class="<?= htmlspecialchars($icons['ventas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalVentaTitleText">Nueva Venta (Borrador)</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="vnt_id" name="id" value="">
                <input type="hidden" id="vnt_tipo_comprobante" name="tipo_comprobante" value="NOTA_VENTA">
                <input type="hidden" id="vnt_condicion_pago" name="condicion_pago" value="CONTADO">

                <?php if (isset($tienePermiso) && (bool) $tienePermiso('ventas.proformas.gestionar')): ?>
                    <div class="mb-3">
                        <div class="btn-group w-100" role="group" aria-label="Tipo de documento">
                            <input type="radio" class="btn-check" name="estado_objetivo" id="vnt_doc_venta" value="BORRADOR" checked>
                            <label class="btn btn-outline-primary fw-semibold" for="vnt_doc_venta">Venta</label>

                            <input type="radio" class="btn-check" name="estado_objetivo" id="vnt_doc_proforma" value="PROFORMA">
                            <label class="btn btn-outline-info fw-semibold" for="vnt_doc_proforma">Proforma / Cotización</label>
                        </div>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="estado_objetivo" value="BORRADOR">
                <?php endif; ?>

                <div
                    class="border rounded-3 p-2 mb-3 bg-light-subtle"
                    id="vntIaPanelWrap"
                    data-ia-enabled="<?= $ventasIaHabilitada ? '1' : '0' ?>"
                    data-ia-max-mb="<?= (int) $ventasIaMaxImageMb ?>"
                >
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                            id="btnToggleVentaIA"
                            data-bs-toggle="collapse"
                            data-bs-target="#vntIaCollapse"
                            aria-expanded="false"
                            aria-controls="vntIaCollapse"
                        >
                            <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Autocompletar con IA</span>
                        </button>
                        <span class="small text-secondary">
                            <?= $ventasIaHabilitada
                                ? 'Solo sugiere datos; tú revisas y guardas.'
                                : 'Asistente IA deshabilitado (configurar IA_* en .env).'; ?>
                        </span>
                    </div>

                    <div class="collapse mt-2" id="vntIaCollapse">
                        <div class="row g-2">
                            <div class="col-12 col-md-7">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <label for="vntIaTexto" class="form-label small fw-semibold mb-0">Texto del pedido (WhatsApp / mensaje)</label>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 py-0 px-2"
                                        id="btnDictarVentaIA"
                                        title="Dictar pedido por voz (es-PE)"
                                        aria-label="Dictar pedido por voz"
                                        aria-pressed="false"
                                    >
                                        <i class="<?= htmlspecialchars($icons['microfono'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                        <span id="btnDictarVentaIALabel">Dictar</span>
                                    </button>
                                </div>
                                <textarea
                                    class="form-control form-control-sm"
                                    id="vntIaTexto"
                                    rows="3"
                                    maxlength="4000"
                                    placeholder="Ej: Hola, soy Distribuidora Norte, mándame 10 bidones de 20L para mañana temprano..."
                                ></textarea>
                            </div>
                            <div class="col-12 col-md-5">
                                <label for="vntIaImagen" class="form-label small fw-semibold mb-1">
                                    Captura / foto del pedido (opcional, máx. <?= (int) $ventasIaMaxImageMb ?> MB)
                                </label>
                                <input
                                    type="file"
                                    class="form-control form-control-sm"
                                    id="vntIaImagen"
                                    accept="image/jpeg,image/png,image/webp"
                                >
                                <div class="d-none mt-2 align-items-center gap-2" id="vntIaPreviewWrap">
                                    <img
                                        id="vntIaPreviewImg"
                                        alt="Vista previa del pedido"
                                        class="rounded border"
                                        style="max-height: 64px; max-width: 120px; object-fit: cover;"
                                    >
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="btnQuitarVentaIaImg">
                                        Quitar imagen
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarVentaIA">
                                <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Limpiar</span>
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                id="btnExtraerVentaIA"
                                <?= $ventasIaHabilitada ? '' : 'disabled' ?>
                            >
                                <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Extraer sugerencia</span>
                            </button>
                        </div>

                        <div class="small mt-2 d-none" id="vntIaStatusBox" role="status" aria-live="polite"></div>
                    </div>
                </div>

                <div class="alert alert-warning py-2 px-3 small mb-3 d-none" id="vntIaAvisoBox" role="alert"></div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-5">
                        <label for="vnt_tercero_id" class="form-label small fw-semibold">
                            Cliente <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="vnt_tercero_id" name="tercero_id" required></select>
                        <div class="invalid-feedback" data-error-for="tercero_id"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="vnt_almacen_origen_id" class="form-label small fw-semibold">
                            Almacén origen (salida de Kardex)
                        </label>
                        <select class="form-select" id="vnt_almacen_origen_id" name="almacen_origen_id">
                            <option value="">Selecciona almacén (oblig. si hay stock)...</option>
                            <?php foreach ($almacenesPermitidos as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>">
                                    <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="almacen_origen_id"></div>
                    </div>

                    <div class="col-12 col-md-3">
                        <label for="vnt_fecha_emision" class="form-label small fw-semibold">
                            Fecha de emisión <span class="text-danger">*</span>
                        </label>
                        <input type="date" class="form-control erp-mono" id="vnt_fecha_emision" name="fecha_emision" required>
                        <div class="invalid-feedback" data-error-for="fecha_emision"></div>
                    </div>

                    <div class="col-6 col-md-3 d-none" id="vntVigenciaWrap">
                        <label for="vnt_fecha_vencimiento" class="form-label small fw-semibold">Vigencia (Proforma)</label>
                        <input type="date" class="form-control erp-mono" id="vnt_fecha_vencimiento" name="fecha_vencimiento">
                        <div class="invalid-feedback" data-error-for="fecha_vencimiento"></div>
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="vnt_moneda" class="form-label small fw-semibold">Moneda</label>
                        <select class="form-select" id="vnt_moneda" name="moneda">
                            <option value="PEN" selected>PEN (S/)</option>
                            <option value="USD">USD ($)</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="moneda"></div>
                    </div>

                    <div class="col-6 col-md-2 d-none" id="vntTcWrap">
                        <label for="vnt_tc" class="form-label small fw-semibold">Tipo Cambio</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control erp-mono" id="vnt_tc" name="tipo_cambio_snapshot" value="1.0000">
                        <div class="invalid-feedback" data-error-for="tipo_cambio_snapshot"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="vnt_modo_igv" class="form-label small fw-semibold">Tratamiento IGV (18%)</label>
                        <select class="form-select" id="vnt_modo_igv" name="modo_igv">
                            <?php foreach ($modosIgv as $cod => $etq): ?>
                                <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="modo_igv"></div>
                    </div>

                    <div class="col-12 col-md-5">
                        <label for="vnt_observaciones" class="form-label small fw-semibold">Observaciones</label>
                        <input type="text" class="form-control" id="vnt_observaciones" name="observaciones" maxlength="1000" placeholder="Notas de despacho o condiciones (opcional)">
                        <div class="invalid-feedback" data-error-for="observaciones"></div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <div class="erp-alm-section-title mb-0">Detalle de ítems vendidos</div>
                        <div class="small text-muted">Solo se muestran ítems marcados como vendibles. Cant. Base = Cantidad × Equivalencia · Total = Cant. Base × Precio unit. base.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaVenta">
                        <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Agregar línea</span>
                    </button>
                </div>

                <div class="erp-alm-kardex-lines">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th style="min-width: 225px;">Ítem</th>
                                    <th style="min-width: 170px;">Unidad</th>
                                    <th style="min-width: 90px;" class="text-end">Cantidad</th>
                                    <?php if (isset($tienePermiso) && (bool) $tienePermiso('ventas.ordenes.bonificar')): ?>
                                        <th style="min-width: 80px;" class="text-end" title="Bonificación promocional sin costo (ej. 10+1)">Bonif.</th>
                                    <?php endif; ?>
                                    <th style="min-width: 105px;" class="text-end">Cant. Base</th>
                                    <th style="min-width: 130px;" class="text-end" id="vntColPrecioLabel">Precio unit. base</th>
                                    <th style="min-width: 105px;" class="text-end">Total línea</th>
                                    <th style="min-width: 90px;" class="text-end">Peso (kg)</th>
                                    <th style="min-width: 115px;">Lote (opc.)</th>
                                    <th style="width: 44px;"></th>
                                </tr>
                            </thead>
                            <tbody id="vntLineasBody"></tbody>
                        </table>
                    </div>
                    <div class="erp-alm-kardex-summary">
                        <div class="small text-secondary" id="vntLineasErrorBox"></div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="badge bg-light text-secondary border erp-mono" id="vntTotalLineas">1 línea</span>
                            <span class="badge bg-info-subtle text-info-emphasis border erp-mono" id="vntPesoTotal">Peso: 0.00 kg</span>
                            <span class="small text-warning-emphasis d-none" id="vntPesoAlerta">⚠ Hay ítems sin peso configurado</span>
                            <span class="small text-secondary">Subtotal neto: <strong class="erp-mono text-dark" id="vntSubtotalNeto">S/ 0.00</strong></span>
                            <span class="small text-secondary">IGV: <strong class="erp-mono text-dark" id="vntIgvMonto">S/ 0.00</strong></span>
                            <span class="small text-secondary">Total: <span class="h6 fw-bold erp-mono mb-0 text-primary" id="vntTotalDoc">S/ 0.00</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarVenta">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span id="btnGuardarVentaText">Guardar borrador</span>
                </button>
            </div>
        </form>
    </div>
</div>
