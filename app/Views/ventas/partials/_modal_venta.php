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
<?php
$tienePermisoBonificar = isset($tienePermiso) && (bool) $tienePermiso('ventas.ordenes.bonificar');
$almacenesJson = json_encode(
    array_map(static fn (array $a): array => [
        'id'     => (int) $a['id'],
        'codigo' => (string) ($a['codigo'] ?? ''),
        'nombre' => (string) ($a['nombre'] ?? ''),
    ], $almacenesPermitidos),
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<style>
#modalVenta .erp-vnt-lines-table input[type="number"]::-webkit-outer-spin-button,
#modalVenta .erp-vnt-lines-table input[type="number"]::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
#modalVenta .erp-vnt-lines-table input[type="number"] {
    -moz-appearance: textfield;
    appearance: textfield;
}
@media (max-width: 575.98px) {
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="num"] {
        display: none !important;
    }
    #modalVenta .erp-vnt-lines-table thead {
        display: none;
    }
    #modalVenta .erp-vnt-lines-table,
    #modalVenta .erp-vnt-lines-table tbody {
        display: block;
        width: 100%;
    }
    #modalVenta .erp-vnt-lines-table tr[data-vnt-row] {
        display: grid;
        grid-template-columns: 1fr 1fr;
        grid-template-areas:
            "item item"
            "unidad cantidad"
            "bonif precio"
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
    #modalVenta .erp-vnt-lines-table tr[data-vnt-row]:not(.has-bonif) {
        grid-template-areas:
            "item item"
            "unidad cantidad"
            "precio precio"
            "lote lote"
            "total total";
    }
    #modalVenta .erp-vnt-lines-table tr[data-vnt-row] > td {
        display: block;
        border: 0;
        padding: 0;
        width: auto !important;
        min-width: 0 !important;
        text-align: left !important;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="item"] {
        grid-area: item;
        padding-right: 2.5rem !important;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="remove"] {
        position: absolute;
        top: 0.75rem;
        right: 0.75rem;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="unidad"] {
        grid-area: unidad;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="cantidad"] {
        grid-area: cantidad;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="bonif"] {
        grid-area: bonif;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="precio"] {
        grid-area: precio;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="lote"] {
        grid-area: lote;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="total"] {
        grid-area: total;
        display: flex !important;
        align-items: center;
        justify-content: space-between;
        padding-top: 0.45rem !important;
        margin-top: 0.15rem;
        border-top: 1px solid var(--erp-border-color) !important;
        font-size: var(--erp-font-size-sm);
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col][data-label]::before {
        content: attr(data-label);
        display: block;
        font-size: var(--erp-font-size-xs);
        font-weight: 600;
        color: var(--erp-text-secondary);
        margin-bottom: 0.2rem;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="total"]::before {
        margin-bottom: 0;
    }
    #modalVenta .erp-vnt-lines-table td[data-vnt-col="remove"]::before {
        display: none;
    }
}
</style>
<div class="modal fade" id="modalVenta" tabindex="-1" aria-labelledby="modalVentaTitle" aria-hidden="true" data-almacenes="<?= htmlspecialchars($almacenesJson ?: '[]', ENT_QUOTES, 'UTF-8') ?>">
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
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
                <input type="hidden" name="estado_objetivo" value="BORRADOR">

                <?php if ($ventasIaHabilitada): ?>
                    <div
                        class="border rounded-3 p-2 mb-3 bg-light-subtle"
                        id="vntIaPanelWrap"
                        data-ia-enabled="1"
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
                            <span class="small text-secondary">Solo sugiere datos; tú revisas y guardas.</span>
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
                                        Captura / foto del pedido (máx. <?= (int) $ventasIaMaxImageMb ?> MB)
                                    </label>
                                    <input
                                        type="file"
                                        class="d-none"
                                        id="vntIaImagen"
                                        accept="image/jpeg,image/png,image/webp"
                                    >
                                    <div
                                        id="vntIaDropzone"
                                        role="button"
                                        tabindex="0"
                                        aria-label="Pegar, arrastrar o seleccionar una captura del pedido"
                                        class="border rounded-2 bg-white px-3 py-2 text-center"
                                        style="border-style: dashed !important; border-color: var(--erp-border-strong) !important; cursor: pointer; min-height: 76px; display: flex; flex-direction: column; align-items: center; justify-content: center;"
                                    >
                                        <div id="vntIaDropPrompt" class="small text-secondary lh-sm">
                                            <i class="<?= htmlspecialchars($icons['subir'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary me-1" aria-hidden="true"></i>
                                            <span class="fw-semibold text-dark">Ctrl + V</span> para pegar recorte, arrastra aquí o <span class="text-primary text-decoration-underline">haz clic</span>
                                            <div class="text-muted mt-1" style="font-size: 0.72rem;">JPG, PNG o WEBP</div>
                                        </div>
                                        <div class="d-none align-items-center gap-2 w-100 text-start" id="vntIaPreviewWrap">
                                            <img
                                                id="vntIaPreviewImg"
                                                alt="Vista previa del pedido"
                                                class="rounded border flex-shrink-0"
                                                style="height: 54px; width: 72px; object-fit: cover;"
                                            >
                                            <div class="flex-grow-1 min-w-0">
                                                <div class="small fw-semibold text-dark text-truncate" id="vntIaImgName">Imagen adjunta</div>
                                                <div class="text-muted erp-mono" style="font-size: 0.72rem;" id="vntIaImgSize">—</div>
                                            </div>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-circle d-inline-flex align-items-center justify-content-center p-0 flex-shrink-0"
                                                style="width: 26px; height: 26px;"
                                                id="btnQuitarVentaIaImg"
                                                title="Quitar imagen"
                                                aria-label="Quitar imagen"
                                            >
                                                <i class="<?= htmlspecialchars($icons['cancelar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                            </button>
                                        </div>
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
                                >
                                    <i class="<?= htmlspecialchars($icons['ia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Extraer sugerencia</span>
                                </button>
                            </div>

                            <div class="small mt-2 d-none" id="vntIaStatusBox" role="status" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="alert alert-warning py-2 px-3 small mb-3 d-none" id="vntIaAvisoBox" role="alert"></div>
                <?php endif; ?>

                <div class="row g-3 align-items-start mb-3">
                    <div class="col-12 col-md-9" id="vntClienteWrap">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <label for="vnt_tercero_id" class="form-label small fw-semibold mb-0">
                                Cliente <span class="text-danger">*</span>
                            </label>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="vnt_es_prospecto" name="es_prospecto" value="1">
                                <label class="form-check-label small" for="vnt_es_prospecto">
                                    Cliente nuevo / Prospecto
                                </label>
                            </div>
                        </div>

                        <div id="vntClienteSelectWrap">
                            <select class="form-select" id="vnt_tercero_id" name="tercero_id"></select>
                            <div class="invalid-feedback" data-error-for="tercero_id"></div>
                        </div>

                        <div id="vntProspectoWrap" class="d-none">
                            <input type="hidden" id="vnt_prospecto_datos_json" name="prospecto_datos_json" value="">
                            <div class="row g-2">
                                <div class="col-5 col-sm-3">
                                    <select class="form-select" id="vnt_prospecto_tipo_doc" name="prospecto_tipo_doc" aria-label="Tipo documento prospecto">
                                        <option value="DNI" selected>DNI</option>
                                        <option value="RUC">RUC</option>
                                        <option value="CE">CE</option>
                                        <option value="PASAPORTE">Pas.</option>
                                        <option value="SIN_DOC">Sin documento</option>
                                    </select>
                                </div>
                                <div class="col-7 col-sm-4" id="vntProspectoDocCol">
                                    <div class="input-group">
                                        <input
                                            type="text"
                                            class="form-control erp-mono text-uppercase"
                                            id="vnt_prospecto_documento"
                                            name="prospecto_documento"
                                            inputmode="numeric"
                                            maxlength="8"
                                            placeholder="DNI (8 dígitos)"
                                        >
                                        <button
                                            type="button"
                                            class="btn btn-outline-primary d-inline-flex align-items-center gap-1"
                                            id="btnBuscarProspectoDoc"
                                            title="Buscar en SUNAT / RENIEC"
                                            aria-label="Buscar en SUNAT o RENIEC"
                                        >
                                            <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                            <span class="d-none d-sm-inline">Buscar</span>
                                        </button>
                                    </div>
                                    <div class="invalid-feedback d-block" data-error-for="prospecto_documento"></div>
                                </div>
                                <div class="col-12 col-sm-5" id="vntProspectoNombreCol">
                                    <input
                                        type="text"
                                        class="form-control text-uppercase"
                                        id="vnt_prospecto_nombre"
                                        name="prospecto_nombre"
                                        maxlength="200"
                                        placeholder="Nombre o Razón Social *"
                                    >
                                    <div class="invalid-feedback d-block" data-error-for="prospecto_nombre"></div>
                                </div>
                            </div>
                            <div class="row g-2 mt-1 d-none" id="vntProspectoContactoWrap">
                                <div class="col-12 col-sm-5">
                                    <input
                                        type="tel"
                                        class="form-control erp-mono"
                                        id="vnt_prospecto_telefono"
                                        name="prospecto_telefono"
                                        maxlength="25"
                                        placeholder="Teléfono / Celular"
                                    >
                                </div>
                                <div class="col-12 col-sm-7">
                                    <input
                                        type="text"
                                        class="form-control text-uppercase"
                                        id="vnt_prospecto_direccion"
                                        name="prospecto_direccion"
                                        maxlength="255"
                                        placeholder="Dirección o referencia de entrega"
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-md-3" id="vntFechaEmisionWrap">
                        <label for="vnt_fecha_emision" class="form-label small fw-semibold mb-1">
                            Fecha de emisión <span class="text-danger">*</span>
                        </label>
                        <input type="date" class="form-control erp-mono" id="vnt_fecha_emision" name="fecha_emision" required>
                        <div class="invalid-feedback" data-error-for="fecha_emision"></div>
                    </div>

                    <div class="col-6 col-md-3" id="vntMonedaWrap">
                        <label for="vnt_moneda" class="form-label small fw-semibold mb-1">Moneda</label>
                        <select class="form-select" id="vnt_moneda" name="moneda">
                            <option value="PEN" selected>PEN (S/)</option>
                            <option value="USD">USD ($)</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="moneda"></div>
                    </div>

                    <div class="col-6 col-md-2 d-none" id="vntTcWrap">
                        <label for="vnt_tc" class="form-label small fw-semibold mb-1">Tipo Cambio</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control erp-mono" id="vnt_tc" name="tipo_cambio_snapshot" value="1.0000">
                        <div class="invalid-feedback" data-error-for="tipo_cambio_snapshot"></div>
                    </div>

                    <div class="col-12 col-md-4" id="vntIgvWrap">
                        <label for="vnt_modo_igv" class="form-label small fw-semibold mb-1">Tratamiento IGV (18%)</label>
                        <select class="form-select" id="vnt_modo_igv" name="modo_igv">
                            <?php foreach ($modosIgv as $cod => $etq): ?>
                                <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>"<?= $cod === 'EXONERADO' ? ' selected' : '' ?>>
                                    <?= htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback" data-error-for="modo_igv"></div>
                    </div>

                    <div class="col-12 col-md-5" id="vntObsWrap">
                        <label for="vnt_observaciones" class="form-label small fw-semibold mb-1">Observaciones</label>
                        <input type="text" class="form-control" id="vnt_observaciones" name="observaciones" maxlength="1000" placeholder="Notas de despacho o condiciones (opcional)">
                        <div class="invalid-feedback" data-error-for="observaciones"></div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="vnt_es_bonificacion" name="es_bonificacion" value="1">
                                <label class="form-check-label small fw-semibold" for="vnt_es_bonificacion">
                                    Es bonificación / donación (sin deuda en CxC)
                                </label>
                            </div>
                            <div class="flex-grow-1 d-none" id="vntMotivoBonifWrap" style="min-width: 240px;">
                                <input type="text" class="form-control form-control-sm" id="vnt_motivo_bonificacion" name="motivo_bonificacion" maxlength="255" placeholder="Motivo obligatorio (ej. Donación, degustación o cortesía)">
                                <div class="invalid-feedback" data-error-for="motivo_bonificacion"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="erp-alm-section-title mb-0">Detalle de ítems vendidos</div>
                </div>

                <div class="small text-secondary mb-2 d-flex align-items-center gap-1" id="vntClienteRequeridoHint">
                    <i class="<?= htmlspecialchars($icons['info'] ?? 'bi bi-info-circle', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Selecciona un cliente o ingresa el nombre del prospecto para habilitar los ítems y calcular precios.</span>
                </div>

                <div class="erp-alm-kardex-lines" id="vntLineasSection">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 erp-vnt-lines-table">
                            <thead class="table-light small">
                                <tr>
                                    <th class="text-center" style="width: 34px;">#</th>
                                    <th style="width: 28%;">Ítem</th>
                                    <th style="width: 17%;">Unidad</th>
                                    <th style="width: 11%;" class="text-end">Cantidad</th>
                                    <?php if ($tienePermisoBonificar): ?>
                                        <th style="width: 10%;" class="text-end" title="Bonificación promocional sin costo (ej. 10+1)">Bonif.</th>
                                    <?php endif; ?>
                                    <th style="width: 13%;" class="text-end" id="vntColPrecioLabel">Precio unit.</th>
                                    <th style="width: 13%;" class="text-end">Total línea</th>
                                    <th class="d-none" id="vntThLote" style="width: 12%;">Lote</th>
                                    <th style="width: 44px;"></th>
                                </tr>
                            </thead>
                            <tbody id="vntLineasBody"></tbody>
                        </table>
                    </div>
                    <div class="erp-alm-kardex-summary">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarLineaVenta">
                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Agregar línea</span>
                            </button>
                            <div class="small text-secondary" id="vntLineasErrorBox"></div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="badge bg-info-subtle text-info-emphasis border erp-mono" id="vntPesoTotal">Peso: 0.00 kg</span>
                            <span class="small text-warning-emphasis d-none" id="vntPesoAlerta">⚠ Hay ítems sin peso configurado</span>
                            <span class="small text-secondary d-none" id="vntSubtotalWrap">Subtotal neto: <strong class="erp-mono text-dark" id="vntSubtotalNeto">S/ 0.00</strong></span>
                            <span class="small text-secondary d-none" id="vntIgvWrapSummary">IGV: <strong class="erp-mono text-dark" id="vntIgvMonto">S/ 0.00</strong></span>
                            <span class="small text-secondary">Total: <span class="h6 fw-bold erp-mono mb-0 text-primary" id="vntTotalDoc">S/ 0.00</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-2" id="btnGuardarVenta">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span id="btnGuardarVentaText">Guardar borrador</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal rápido para registrar un prospecto como Cliente en Terceros al confirmar una venta -->
<div class="modal fade" id="modalClienteProspecto" tabindex="-1" aria-labelledby="modalClienteProspectoTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="formClienteProspecto" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalClienteProspectoTitle">
                    <i class="<?= htmlspecialchars($icons['cliente'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Registrar cliente para confirmar</span>
                    <span class="badge erp-badge-success">Cliente</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="cp_venta_id" value="">
                <input type="hidden" id="cp_estado_sunat" value="">
                <input type="hidden" id="cp_condicion_sunat" value="">
                <div class="row g-2 mb-2">
                    <div class="col-4" id="cpTipoDocCol">
                        <label for="cp_tipo_documento" class="form-label small fw-semibold">Tipo doc. *</label>
                        <select class="form-select form-select-sm" id="cp_tipo_documento" required>
                            <option value="DNI">DNI</option>
                            <option value="RUC">RUC</option>
                            <option value="CE">CE</option>
                            <option value="PASAPORTE">Pasaporte</option>
                            <option value="SIN_DOC">Sin documento</option>
                        </select>
                    </div>
                    <div class="col-8" id="cpNumDocCol">
                        <label for="cp_numero_documento" class="form-label small fw-semibold">Número doc. *</label>
                        <input type="text" class="form-control form-control-sm erp-mono text-uppercase" id="cp_numero_documento" maxlength="20" required>
                        <div class="invalid-feedback" data-error-for="numero_documento"></div>
                    </div>
                    <div class="col-8 d-none" id="cpSinDocAliasCol">
                        <label for="cp_nombre_comercial" class="form-label small fw-semibold">Nombre / Alias comercial *</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_nombre_comercial" maxlength="150" placeholder="Ej. Bodega Don Pepe">
                        <div class="invalid-feedback" data-error-for="nombre_comercial"></div>
                    </div>
                </div>
                <div class="row g-2 mb-2 d-none" id="cpJuridicaWrap">
                    <div class="col-12">
                        <label for="cp_razon_social" class="form-label small fw-semibold">Razón social *</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_razon_social" maxlength="180">
                        <div class="invalid-feedback" data-error-for="razon_social"></div>
                    </div>
                </div>
                <div class="row g-2 mb-2" id="cpNaturalWrap">
                    <div class="col-12 col-sm-4">
                        <label for="cp_nombres" class="form-label small fw-semibold">Nombres *</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_nombres" maxlength="100">
                        <div class="invalid-feedback" data-error-for="nombres"></div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <label for="cp_ape_pat" class="form-label small fw-semibold">Ape. paterno *</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_ape_pat" maxlength="80">
                        <div class="invalid-feedback" data-error-for="apellido_paterno"></div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <label for="cp_ape_mat" class="form-label small fw-semibold">Ape. materno</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_ape_mat" maxlength="80">
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label for="cp_telefono" class="form-label small fw-semibold">Teléfono / Celular</label>
                        <input type="text" class="form-control form-control-sm erp-mono" id="cp_telefono" maxlength="25" placeholder="+51999999999">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="cp_correo" class="form-label small fw-semibold">Correo electrónico</label>
                        <input type="email" class="form-control form-control-sm" id="cp_correo" maxlength="120" placeholder="Opcional">
                    </div>
                    <div class="col-12">
                        <label for="cp_direccion" class="form-label small fw-semibold">Dirección</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="cp_direccion" maxlength="255" placeholder="Opcional">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-1" id="btnGuardarClienteProspecto">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar y continuar</span>
                </button>
            </div>
        </form>
    </div>
</div>
