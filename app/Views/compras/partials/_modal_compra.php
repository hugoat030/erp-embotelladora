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
/** @var array<int, array<string, mixed>> $conceptosGasto */
$conceptosGasto = isset($conceptosGasto) && is_array($conceptosGasto) ? $conceptosGasto : [];
$comprasIaHabilitada = isset($comprasIaHabilitada) ? (bool) $comprasIaHabilitada : false;
$comprasIaMaxImageMb = isset($comprasIaMaxImageMb) ? max(1, (int) $comprasIaMaxImageMb) : 4;
?>
<style>
#modalCompra .erp-cmp-lines-table input[type="number"]::-webkit-outer-spin-button,
#modalCompra .erp-cmp-lines-table input[type="number"]::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
#modalCompra .erp-cmp-lines-table input[type="number"] {
    -moz-appearance: textfield;
    appearance: textfield;
}
@media (max-width: 575.98px) {
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="num"],
    #modalCompra .erp-cmp-lines-table thead {
        display: none !important;
    }
    #modalCompra .erp-cmp-lines-table,
    #modalCompra .erp-cmp-lines-table tbody {
        display: block;
        width: 100%;
    }
    #modalCompra .erp-cmp-lines-table tr[data-cmp-row] {
        display: grid;
        grid-template-columns: 1fr 1fr;
        grid-template-areas:
            "item item"
            "unidad cantidad"
            "precio precio"
            "lote lote"
            "total total";
        gap: 0.5rem;
        padding: 0.75rem;
        margin-bottom: 0.625rem;
        background: var(--erp-bg-surface);
        border: 1px solid var(--erp-border-color);
        border-radius: var(--erp-radius-md);
        position: relative;
    }
    #modalCompra .erp-cmp-lines-table tr[data-cmp-row]:not(.has-lote) {
        grid-template-areas:
            "item item"
            "unidad cantidad"
            "precio precio"
            "total total";
    }
    #modalCompra .erp-cmp-lines-table tr[data-cmp-row] > td {
        display: block;
        border: 0;
        padding: 0;
        width: auto !important;
        min-width: 0 !important;
        text-align: left !important;
    }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="item"] {
        grid-area: item;
        padding-right: 2.5rem !important;
    }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="remove"] {
        position: absolute;
        top: 0.75rem;
        right: 0.75rem;
    }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="unidad"] { grid-area: unidad; }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="cantidad"] { grid-area: cantidad; }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="precio"] { grid-area: precio; }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="lote"] { grid-area: lote; }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="total"] {
        grid-area: total;
        display: flex !important;
        align-items: center;
        justify-content: space-between;
        padding-top: 0.45rem !important;
        margin-top: 0.15rem;
        border-top: 1px solid var(--erp-border-color) !important;
        font-size: var(--erp-font-size-sm);
    }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col][data-label]::before {
        content: attr(data-label);
        display: block;
        font-size: var(--erp-font-size-xs);
        font-weight: 600;
        color: var(--erp-text-secondary);
        margin-bottom: 0.2rem;
    }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="total"]::before { margin-bottom: 0; }
    #modalCompra .erp-cmp-lines-table td[data-cmp-col="remove"]::before { display: none; }
}
</style>
<div class="modal fade" id="modalCompra" tabindex="-1" aria-labelledby="modalCompraTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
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
                <input type="hidden" id="cmp_origen" name="origen" value="MANUAL">

                <?php if ($comprasIaHabilitada): ?>
                    <div
                        class="border rounded-3 p-2 mb-3 bg-light-subtle"
                        id="cmpIaPanelWrap"
                        data-ia-enabled="1"
                        data-ia-max-mb="<?= (int) $comprasIaMaxImageMb ?>"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                id="btnToggleCompraIA"
                                data-bs-toggle="collapse"
                                data-bs-target="#cmpIaCollapse"
                                aria-expanded="false"
                                aria-controls="cmpIaCollapse"
                            >
                                <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Autocompletar con IA</span>
                            </button>
                            <span class="small text-secondary">Solo sugiere datos; tú revisas y guardas.</span>
                        </div>

                        <div class="collapse mt-2" id="cmpIaCollapse">
                            <div class="row g-2">
                                <div class="col-12 col-md-7">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                        <label for="cmpIaTexto" class="form-label small fw-semibold mb-0">Texto de la orden / factura del proveedor</label>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 py-0 px-2"
                                            id="btnDictarCompraIA"
                                            title="Dictar orden por voz (es-PE)"
                                            aria-label="Dictar orden por voz"
                                            aria-pressed="false"
                                        >
                                            <i class="<?= htmlspecialchars($icons['microfono'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                            <span id="btnDictarCompraIALabel">Dictar</span>
                                        </button>
                                    </div>
                                    <textarea
                                        class="form-control form-control-sm"
                                        id="cmpIaTexto"
                                        rows="3"
                                        maxlength="4000"
                                        placeholder="Ej: Proveedor Envases SAC, 5000 preformas 28mm, lote PF-2401, vence 2027-06-30, S/ 0.18 c/u..."
                                    ></textarea>
                                </div>
                                <div class="col-12 col-md-5">
                                    <label for="cmpIaImagen" class="form-label small fw-semibold mb-1">
                                        Foto / PDF del comprobante o guía (máx. <?= (int) $comprasIaMaxImageMb ?> MB)
                                    </label>
                                    <input
                                        type="file"
                                        class="d-none"
                                        id="cmpIaImagen"
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                    >
                                    <div
                                        id="cmpIaDropzone"
                                        role="button"
                                        tabindex="0"
                                        aria-label="Pegar, arrastrar o seleccionar una captura o PDF del comprobante"
                                        class="border rounded-2 bg-white px-3 py-2 text-center"
                                        style="border-style: dashed !important; border-color: var(--erp-border-strong) !important; cursor: pointer; min-height: 76px; display: flex; flex-direction: column; align-items: center; justify-content: center;"
                                    >
                                        <div id="cmpIaDropPrompt" class="small text-secondary lh-sm">
                                            <i class="<?= htmlspecialchars($icons['subir'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary me-1" aria-hidden="true"></i>
                                            <span class="fw-semibold text-dark">Ctrl + V</span> para pegar recorte, arrastra aquí o <span class="text-primary text-decoration-underline">haz clic</span>
                                            <div class="text-muted mt-1" style="font-size: 0.72rem;">JPG, PNG, WEBP o PDF</div>
                                        </div>
                                        <div class="d-none align-items-center gap-2 w-100 text-start" id="cmpIaPreviewWrap">
                                            <img
                                                id="cmpIaPreviewImg"
                                                alt="Vista previa del comprobante"
                                                class="rounded border flex-shrink-0 d-none"
                                                style="height: 54px; width: 72px; object-fit: cover;"
                                            >
                                            <span
                                                id="cmpIaPreviewPdf"
                                                class="rounded border bg-danger-subtle text-danger d-none align-items-center justify-content-center flex-shrink-0"
                                                style="height: 54px; width: 54px;"
                                            >
                                                <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?> fs-4" aria-hidden="true"></i>
                                            </span>
                                            <div class="flex-grow-1 min-w-0">
                                                <div class="small fw-semibold text-dark text-truncate" id="cmpIaImgName">Archivo adjunto</div>
                                                <div class="text-muted erp-mono" style="font-size: 0.72rem;" id="cmpIaImgSize">—</div>
                                            </div>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-circle d-inline-flex align-items-center justify-content-center p-0 flex-shrink-0"
                                                style="width: 26px; height: 26px;"
                                                id="btnQuitarCompraIaImg"
                                                title="Quitar archivo"
                                                aria-label="Quitar archivo"
                                            >
                                                <i class="<?= htmlspecialchars($icons['cancelar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mt-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCompraIA">
                                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                    <span>Limpiar</span>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                    id="btnExtraerCompraIA"
                                >
                                    <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Extraer sugerencia</span>
                                </button>
                            </div>

                            <div class="small mt-2 d-none" id="cmpIaStatusBox" role="status" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="alert alert-warning py-2 px-3 small mb-3 d-none" id="cmpIaAvisoBox" role="alert"></div>
                <?php endif; ?>

                <div class="row g-3 align-items-start mb-3">
                    <div class="col-12 col-md-3">
                        <label for="cmp_tipo_compra" class="form-label small fw-semibold mb-1">
                            Tipo de registro <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="cmp_tipo_compra" name="tipo_compra">
                            <option value="MERCADERIA" selected>Mercadería / Insumos (Kardex)</option>
                            <option value="GASTO_SERVICIO">Gasto / Servicio (sin stock)</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="tipo_compra"></div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="cmp_tercero_id" class="form-label small fw-semibold mb-1">
                            Proveedor <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="cmp_tercero_id" name="tercero_id" required></select>
                        <div class="invalid-feedback" data-error-for="tercero_id"></div>
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="cmp_fecha_emision" class="form-label small fw-semibold mb-1">
                            Fecha de emisión <span class="text-danger">*</span>
                        </label>
                        <input type="date" class="form-control erp-mono" id="cmp_fecha_emision" name="fecha_emision" required>
                        <div class="invalid-feedback" data-error-for="fecha_emision"></div>
                    </div>

                    <div class="col-6 col-md-2">
                        <label for="cmp_moneda" class="form-label small fw-semibold">Moneda</label>
                        <select class="form-select" id="cmp_moneda" name="moneda">
                            <option value="PEN" selected>PEN (S/)</option>
                            <option value="USD">USD ($)</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="moneda"></div>
                    </div>

                    <div class="col-6 col-md-2 d-none" id="cmpTcWrap">
                        <label for="cmp_tc" class="form-label small fw-semibold">Tipo cambio</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control erp-mono" id="cmp_tc" name="tipo_cambio_snapshot" value="1.0000">
                        <div class="invalid-feedback" data-error-for="tipo_cambio_snapshot"></div>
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
                        <div class="invalid-feedback" data-error-for="modo_igv"></div>
                    </div>

                    <div class="col-12 col-md-3" id="cmpNroGuiaWrap">
                        <label for="cmp_nro_guia_referencia" class="form-label small fw-semibold">Nro. Guía (ref. SUNAT)</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cmp_nro_guia_referencia" name="nro_guia_referencia" maxlength="40" placeholder="Ej. T001-000245">
                        <div class="invalid-feedback" data-error-for="nro_guia_referencia"></div>
                    </div>

                    <div class="col-12 col-md-3" id="cmpObservacionesWrap">
                        <label for="cmp_observaciones" class="form-label small fw-semibold">Observaciones</label>
                        <input type="text" class="form-control" id="cmp_observaciones" name="observaciones" maxlength="1000" placeholder="Notas opcionales">
                        <div class="invalid-feedback" data-error-for="observaciones"></div>
                    </div>
                </div>

                <div class="border rounded-3 p-3 mb-3 bg-light-subtle d-none" id="cmpGastoWrap">
                    <div class="erp-alm-section-title mb-2">Detalle de gasto / servicio (sin movimiento de Kardex)</div>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="cmp_concepto_id" class="form-label small fw-semibold mb-1">
                                Concepto <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="cmp_concepto_id" name="concepto_id">
                                <option value="">Selecciona concepto...</option>
                                <?php foreach ($conceptosGasto as $cg): ?>
                                    <option value="<?= (int) $cg['id'] ?>">
                                        <?= htmlspecialchars((string) $cg['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="concepto_id"></div>
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="cmp_descripcion_gasto" class="form-label small fw-semibold mb-1">
                                Descripción <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="cmp_descripcion_gasto" name="descripcion_gasto" maxlength="255" placeholder="Ej. Flete Trujillo–Lima, recibo de luz marzo">
                            <div class="invalid-feedback" data-error-for="descripcion_gasto"></div>
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="cmp_monto_gasto" class="form-label small fw-semibold mb-1">
                                Monto <span class="text-danger">*</span>
                            </label>
                            <input type="number" step="0.01" min="0.01" class="form-control erp-mono text-end" id="cmp_monto_gasto" name="monto_gasto" placeholder="0.00">
                            <div class="invalid-feedback" data-error-for="monto_gasto"></div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2" id="cmpDetalleTitleWrap">
                    <div class="erp-alm-section-title mb-0">Detalle de ítems comprados</div>
                </div>

                <div class="erp-alm-kardex-lines" id="cmpDetalleLineasWrap">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 erp-cmp-lines-table">
                            <thead class="table-light small">
                                <tr>
                                    <th class="text-center" style="width: 34px;">#</th>
                                    <th style="width: 34%;">Ítem</th>
                                    <th style="width: 20%;">Unidad</th>
                                    <th style="width: 13%;" class="text-end">Cantidad</th>
                                    <th style="width: 15%;" class="text-end" id="cmpColPrecioLabel">Precio unit. (S/)</th>
                                    <th style="width: 13%;" class="text-end">Total línea</th>
                                    <th class="d-none" id="cmpThLote" style="width: 14%;">Lote / Venc.</th>
                                    <th style="width: 44px;"></th>
                                </tr>
                            </thead>
                            <tbody id="cmpLineasBody"></tbody>
                        </table>
                    </div>
                    <div class="erp-alm-kardex-summary">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaCompra">
                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Agregar línea</span>
                            </button>
                            <div class="small text-secondary" id="cmpLineasErrorBox"></div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="small text-secondary" id="cmpSubtotalWrap">Subtotal neto: <strong class="erp-mono text-dark" id="cmpSubtotalNeto">S/ 0.00</strong></span>
                            <span class="small text-secondary" id="cmpIgvWrapSummary">IGV: <strong class="erp-mono text-dark" id="cmpIgvMonto">S/ 0.00</strong></span>
                            <span class="small text-secondary">Total: <span class="h6 fw-bold erp-mono mb-0 text-primary" id="cmpTotalDoc">S/ 0.00</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-2" id="btnGuardarCompra">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar borrador</span>
                </button>
            </div>
        </form>
    </div>
</div>
