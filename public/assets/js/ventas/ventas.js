/**
 * Módulo Ventas — Registro en Borrador, Confirmación con Salida en Kardex y Anulación.
 */
import { apiFetch } from '../core/api.js';
import { cargarAdjuntosEntidad, createAdjuntosController, renderListaAdjuntosHtml } from '../core/adjuntos.js';
import { formatDateUi, formatMoneyPen, formatQty } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, refreshRemoteSelectExcluded } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';
import { createVentaIAController } from './venta_ia.js';

const rootEl = document.getElementById('erpVentasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiVentasTotal');
    const kpiBorradores = document.getElementById('kpiVentasBorradores');
    const kpiConfirmadas = document.getElementById('kpiVentasConfirmadas');
    const kpiMonto = document.getElementById('kpiVentasMonto');

    const tbody = document.getElementById('ventasTableBody');
    const tableWrapper = document.getElementById('ventasTableWrapper');
    const stateEl = document.getElementById('ventasTableState');
    const summaryEl = document.getElementById('ventasSummary');
    const paginationEl = document.getElementById('ventasPagination');
    const perPageSelect = document.getElementById('ventasPerPage');
    const searchInput = document.getElementById('ventasSearch');
    const filterCliente = document.getElementById('ventasFilterCliente');
    const filterEstado = document.getElementById('ventasFilterEstado');
    const filterDesde = document.getElementById('ventasFilterDesde');
    const filterHasta = document.getElementById('ventasFilterHasta');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosVentas');
    const btnNueva = document.getElementById('btnNuevaVenta');
    const btnExcel = document.getElementById('btnExportVentasExcel');

    // Modal Crear / Editar Borrador
    const modalEl = document.getElementById('modalVenta');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalVentaTitleText');
    const form = document.getElementById('formVenta');
    const selectCliente = document.getElementById('vnt_tercero_id');
    const selectMoneda = document.getElementById('vnt_moneda');
    const inputTc = document.getElementById('vnt_tc');
    const selectModoIgv = document.getElementById('vnt_modo_igv');
    const colPrecioLabel = document.getElementById('vntColPrecioLabel');
    const lineasBody = document.getElementById('vntLineasBody');
    const btnAgregarLinea = document.getElementById('btnAgregarLineaVenta');
    const errorBox = document.getElementById('vntLineasErrorBox');
    const totalLineasEl = document.getElementById('vntTotalLineas');
    const subtotalNetoEl = document.getElementById('vntSubtotalNeto');
    const igvMontoEl = document.getElementById('vntIgvMonto');
    const totalDocEl = document.getElementById('vntTotalDoc');
    const btnGuardar = document.getElementById('btnGuardarVenta');

    // Modal Detalle
    const modalDetEl = document.getElementById('modalVentaDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detTitulo = document.getElementById('vntDetTitulo');
    const detBody = document.getElementById('vntDetBody');
    const btnDetImprimir = document.getElementById('btnVentaDetImprimir');
    const btnDetDespacho = document.getElementById('btnVentaDetDespacho');
    const tcWrap = document.getElementById('vntTcWrap');
    const vigenciaWrap = document.getElementById('vntVigenciaWrap');
    const inputVigencia = document.getElementById('vnt_fecha_vencimiento');
    const radioDocVenta = document.getElementById('vnt_doc_venta');
    const radioDocProforma = document.getElementById('vnt_doc_proforma');
    const btnGuardarText = document.getElementById('btnGuardarVentaText');
    const pesoTotalEl = document.getElementById('vntPesoTotal');
    const pesoAlertaEl = document.getElementById('vntPesoAlerta');

    const adjuntosCtrl = createAdjuntosController({
        baseUrl,
        onChanged: () => tableCtrl?.reload(),
    });

    async function aplicarSugerenciaIA(data) {
        const terceroId = Number(data?.tercero_id || 0);
        const obs = String(data?.observaciones || '').trim();
        const lineas = Array.isArray(data?.lineas) ? data.lineas : [];

        if (terceroId > 0 && clienteModalSelect) {
            try {
                const queryCli = String(data?.tercero_nombre || '').trim();
                const resCli = await apiFetch(
                    `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE&q=${encodeURIComponent(queryCli)}&limit=20`,
                    { method: 'GET' }
                );
                const foundCli = (resCli?.data?.items ?? []).find((c) => Number(c.value ?? c.id) === terceroId);
                if (foundCli) {
                    clienteModalSelect.addOption(foundCli);
                    clienteModalSelect.setValue(String(foundCli.value), true);
                } else if (data?.tercero_nombre) {
                    clienteModalSelect.addOption({
                        value: String(terceroId),
                        label: String(data.tercero_nombre),
                        sublabel: '',
                    });
                    clienteModalSelect.setValue(String(terceroId), true);
                }
                await cargarPreciosCliente(terceroId);
                isDirty = true;
            } catch {
                // Si falla la precarga del cliente, el usuario puede elegirlo manualmente.
            }
        }

        const obsInput = document.getElementById('vnt_observaciones');
        if (obsInput && obs) {
            obsInput.value = obs;
            isDirty = true;
        }

        if (lineas.length > 0) {
            // Consolidar defensivamente por item_id para evitar filas duplicadas
            const mapaUnico = new Map();
            for (const ln of lineas) {
                const itemId = Number(ln?.item_id || 0);
                const cant = Number(ln?.cantidad || 0);
                if (itemId <= 0 || cant <= 0) continue;
                if (mapaUnico.has(itemId)) {
                    const prev = mapaUnico.get(itemId);
                    prev.cantidad = Math.round((prev.cantidad + cant) * 10000) / 10000;
                } else {
                    mapaUnico.set(itemId, {
                        item_id: itemId,
                        sku: String(ln.sku || ''),
                        cantidad: Math.round(cant * 10000) / 10000,
                    });
                }
            }

            const lineasUnicas = Array.from(mapaUnico.values());
            if (lineasUnicas.length > 0) {
                limpiarLineas();
                for (const ln of lineasUnicas) {
                    await agregarFilaLinea({
                        item_id: ln.item_id,
                        sku: ln.sku,
                        cantidad: ln.cantidad,
                        precio_unitario_ingresado: '0',
                    });
                    const lastRow = lineasBody?.querySelector('tr[data-vnt-row]:last-child');
                    if (lastRow) {
                        // Resolver precio y reglas estrictamente desde catálogo / lista / tarifa cliente del ERP
                        actualizarEstadoPrecioFila(lastRow, { forzarSugerido: true });
                    }
                }
                // Sincronizar exclusiones en todos los selectores Tom Select tras precarga silenciosa
                sincronizarExclusionesLineas();
                isDirty = true;
                recalcularTotales();
            }
        }
    }

    const ventaIaCtrl = createVentaIAController({
        baseUrl,
        onApplySuggestion: aplicarSugerenciaIA,
    });

    const ESTADO_BADGE = Object.freeze({
        BORRADOR: 'erp-badge-warning',
        PROFORMA: 'erp-badge-info',
        CONFIRMADO: 'erp-badge-success',
        ANULADO: 'erp-badge-danger',
        RECHAZADA: 'erp-badge-danger',
    });

    let isDirty = false;
    let lineaSeq = 0;
    const rowItemMeta = new WeakMap();
    const preciosClienteMap = new Map();
    const listaPreciosMap = new Map();
    let listaNombreCliente = null;

    async function cargarPreciosCliente(terceroId) {
        preciosClienteMap.clear();
        listaPreciosMap.clear();
        listaNombreCliente = null;
        if (!terceroId) return;
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/precios?tercero_id=${terceroId}`, { method: 'GET' });
            const items = res?.data?.items || [];
            items.forEach((it) => {
                preciosClienteMap.set(Number(it.item_id), Number(it.precio_pactado));
            });
            listaNombreCliente = res?.data?.lista_nombre || null;
            const listaPreciosObj = res?.data?.lista_precios || {};
            Object.entries(listaPreciosObj).forEach(([itemId, precio]) => {
                listaPreciosMap.set(Number(itemId), Number(precio));
            });
        } catch {
            // Silencioso si no hay tarifas
        }
    }

    function actualizarEstadoPrecioFila(tr, { forzarSugerido = false } = {}) {
        const inpPrecio = tr.querySelector('[data-vnt-field="precio_unitario"]');
        const badgeEl = tr.querySelector('[data-vnt-precio-badge]');
        const warnEl = tr.querySelector('[data-vnt-precio-warn]');
        const updWrap = tr.querySelector('[data-vnt-precio-upd-wrap]');
        const updChk = tr.querySelector('[data-vnt-field="actualizar_precio_cliente"]');
        if (!inpPrecio) return;

        const itemId = Number(tr.querySelector('[data-vnt-field="item_id"]')?.value || 0);
        const costoRef = Number(tr.dataset.costoRef || 0);
        const precioCat = Number(tr.dataset.precioRef || 0);
        const precioCliente = preciosClienteMap.has(itemId) ? preciosClienteMap.get(itemId) : null;
        const precioLista = listaPreciosMap.has(itemId) ? listaPreciosMap.get(itemId) : null;

        let origen = 'CATALOGO';
        let precioSugerido = precioCat;
        if (precioCliente !== null && precioCliente > 0) {
            origen = 'CLIENTE';
            precioSugerido = precioCliente;
        } else if (precioLista !== null && precioLista > 0) {
            origen = 'LISTA';
            precioSugerido = precioLista;
        }

        if (forzarSugerido && precioSugerido > 0) {
            inpPrecio.value = precioSugerido.toFixed(2);
        }

        if (badgeEl) {
            if (itemId <= 0) {
                badgeEl.innerHTML = '';
            } else if (origen === 'CLIENTE') {
                badgeEl.innerHTML = '<span class="badge bg-info-subtle text-info-emphasis border">Tarifa cliente</span>';
            } else if (origen === 'LISTA') {
                badgeEl.innerHTML = `<span class="badge bg-primary-subtle text-primary border">${escapeHtml(listaNombreCliente ? `Lista: ${listaNombreCliente}` : 'Lista de precios')}</span>`;
            } else {
                badgeEl.innerHTML = '<span class="badge bg-light text-secondary border">Catálogo</span>';
            }
        }

        const valActual = Number(inpPrecio.value || 0);
        if (warnEl) {
            const bajoCosto = itemId > 0 && costoRef > 0 && valActual > 0 && valActual < costoRef;
            warnEl.classList.toggle('d-none', !bajoCosto);
        }

        const clienteActivo = Number(selectCliente?.value || 0) > 0;
        const modificado = itemId > 0 && clienteActivo && valActual > 0 && Math.abs(valActual - precioSugerido) > 0.0001;
        if (updWrap) {
            updWrap.classList.toggle('d-none', !modificado);
            if (!modificado && updChk) updChk.checked = false;
        }
    }

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function hoyIso() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    }

    function simboloMoneda(moneda = null) {
        const m = moneda || selectMoneda?.value || 'PEN';
        return m === 'USD' ? '$ ' : 'S/ ';
    }

    function formatMontoMoneda(val, moneda = null) {
        const num = Number(val || 0);
        return `${simboloMoneda(moneda)}${num.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    function clearErrors() {
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form?.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
        if (errorBox) errorBox.textContent = '';
    }

    function applyErrors(errors) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            if (k === 'lineas' && errorBox) {
                errorBox.innerHTML = `<span class="text-danger fw-semibold">${renderIcon('error', 'me-1')}${escapeHtml(msg)}</span>`;
                continue;
            }
            const inp = form?.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = form?.querySelector(`[data-error-for="${k}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setBusy(busy, label = 'Guardando...') {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>${escapeHtml(label)}</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function fechaMasDiasIso(baseIso, dias) {
        const dt = new Date(`${baseIso}T00:00:00`);
        if (Number.isNaN(dt.getTime())) return hoyIso();
        dt.setDate(dt.getDate() + dias);
        const pad = (n) => String(n).padStart(2, '0');
        return `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}`;
    }

    function obtenerEstadoObjetivo() {
        if (radioDocProforma?.checked) return 'PROFORMA';
        return 'BORRADOR';
    }

    function setEstadoObjetivo(estado) {
        if (radioDocVenta) radioDocVenta.checked = estado !== 'PROFORMA';
        if (radioDocProforma) radioDocProforma.checked = estado === 'PROFORMA';
        syncModoDocumento();
    }

    function syncModoDocumento() {
        const esProforma = obtenerEstadoObjetivo() === 'PROFORMA';
        const esEdicion = Number(document.getElementById('vnt_id')?.value || 0) > 0;
        vigenciaWrap?.classList.toggle('d-none', !esProforma);
        if (esProforma && inputVigencia && !inputVigencia.value) {
            const base = document.getElementById('vnt_fecha_emision')?.value || hoyIso();
            inputVigencia.value = fechaMasDiasIso(base, 7);
        }
        if (!esEdicion && modalTitleText) {
            modalTitleText.textContent = esProforma ? 'Nueva Proforma / Cotización' : 'Nueva Venta (Borrador)';
        }
        if (btnGuardarText) {
            btnGuardarText.textContent = esProforma ? 'Guardar Proforma' : 'Guardar borrador';
        }
    }

    async function actualizarEstadoTipoCambio() {
        if (!selectMoneda || !inputTc) return;
        const esUsd = selectMoneda.value === 'USD';
        tcWrap?.classList.toggle('d-none', !esUsd);
        inputTc.readOnly = !esUsd;
        if (!esUsd) {
            inputTc.value = '1.0000';
        } else if (!Number(inputTc.value) || Number(inputTc.value) === 1) {
            try {
                const res = await apiFetch(`${baseUrl}/tesoreria/tipo-cambio/actual?moneda=USD`, { method: 'GET' });
                const tcVenta = Number(res?.data?.tipo_cambio_venta || 0);
                inputTc.value = (tcVenta > 0 ? tcVenta : 3.75).toFixed(4);
            } catch {
                inputTc.value = '3.7500';
            }
        }
        recalcularTotales();
    }

    function obtenerOpcionUnidadActiva(tr) {
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
        const opt = selUnd?.selectedOptions?.[0];
        if (!opt || !opt.value) return null;
        const itemUndRaw = opt.dataset.itemUnidadId || '';
        return {
            unidadId: Number(opt.dataset.unidadId || 0),
            itemUnidadId: itemUndRaw !== '' ? Number(itemUndRaw) : null,
            factor: Number(opt.dataset.factor || 1),
            esBase: opt.dataset.esBase === '1',
        };
    }

    function poblarUnidadesLinea(tr, itemOpt, { selectedItemUnidadId = null, selectedUnidadId = null } = {}) {
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
        if (!selUnd) return;
        selUnd.innerHTML = '';

        if (!itemOpt) {
            selUnd.innerHTML = '<option value="">—</option>';
            selUnd.disabled = true;
            return;
        }

        const unidades = Array.isArray(itemOpt.unidades) ? itemOpt.unidades : [];
        unidades.forEach((u) => {
            const o = document.createElement('option');
            o.value = u.es_base ? 'BASE' : `CONV:${u.item_unidad_id}`;
            o.dataset.unidadId = String(u.unidad_id);
            o.dataset.itemUnidadId = u.item_unidad_id ? String(u.item_unidad_id) : '';
            o.dataset.factor = String(u.factor_conversion);
            o.dataset.esBase = u.es_base ? '1' : '0';

            if (u.es_base) {
                o.textContent = `${u.nombre} (${u.abreviatura})`;
            } else if (u.etiqueta && String(u.etiqueta).trim() !== '') {
                o.textContent = `${u.nombre} — ${u.etiqueta} (×${u.factor_conversion})`;
            } else {
                o.textContent = `${u.nombre} (×${u.factor_conversion})`;
            }
            selUnd.appendChild(o);
        });

        if (selectedItemUnidadId) {
            const target = `CONV:${selectedItemUnidadId}`;
            if (selUnd.querySelector(`option[value="${target}"]`)) {
                selUnd.value = target;
            }
        } else if (selectedUnidadId && Number(selectedUnidadId) === Number(itemOpt.unidad_base_id)) {
            selUnd.value = 'BASE';
        }
        selUnd.disabled = false;
    }

    function recalcularTotales() {
        const modoIgv = selectModoIgv?.value || 'INCLUYE_IGV';
        const sim = simboloMoneda();
        if (colPrecioLabel) {
            colPrecioLabel.textContent = modoIgv === 'INCLUYE_IGV'
                ? `Precio unit. base c/IGV (${sim.trim()})`
                : (modoIgv === 'MAS_IGV' ? `Valor unit. base s/IGV (${sim.trim()})` : `Precio unit. base (${sim.trim()})`);
        }

        let subtotalDoc = 0;
        let igvDoc = 0;
        let totalDoc = 0;
        let pesoTotalDoc = 0;
        let haySinPeso = false;
        const rows = lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? [];

        rows.forEach((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            const cant = Number(tr.querySelector('[data-vnt-field="cantidad"]')?.value || 0);
            const cantBonif = Number(tr.querySelector('[data-vnt-field="cantidad_bonificada"]')?.value || 0);
            const precio = Number(tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0);
            const pesoUnitKg = Number(tr.dataset.pesoUnitKg || 0);
            const hasItem = Boolean(tr.querySelector('[data-vnt-field="item_id"]')?.value);
            const factor = und?.factor || 1;
            const cantBase = cant > 0 ? cant * factor : 0;
            const cantFisicaBase = (cant > 0 || cantBonif > 0) ? (Math.max(0, cant) + Math.max(0, cantBonif)) * factor : 0;
            const pesoLineaKg = Math.round(cantFisicaBase * pesoUnitKg * 10000) / 10000;

            if (hasItem && pesoUnitKg <= 0) {
                haySinPeso = true;
            }

            let subLinea = 0;
            let igvLinea = 0;
            let totalLinea = 0;
            if (cantBase > 0 && precio >= 0) {
                if (modoIgv === 'INCLUYE_IGV') {
                    totalLinea = Math.round(cantBase * precio * 100) / 100;
                    subLinea = Math.round((totalLinea / 1.18) * 100) / 100;
                    igvLinea = Math.round((totalLinea - subLinea) * 100) / 100;
                } else if (modoIgv === 'MAS_IGV') {
                    subLinea = Math.round(cantBase * precio * 100) / 100;
                    igvLinea = Math.round(subLinea * 0.18 * 100) / 100;
                    totalLinea = Math.round((subLinea + igvLinea) * 100) / 100;
                } else {
                    subLinea = Math.round(cantBase * precio * 100) / 100;
                    igvLinea = 0;
                    totalLinea = subLinea;
                }
            }

            subtotalDoc += subLinea;
            igvDoc += igvLinea;
            totalDoc += totalLinea;
            pesoTotalDoc += pesoLineaKg;

            const cantBaseEl = tr.querySelector('[data-vnt-calc="cant_base"]');
            const totalLineaEl = tr.querySelector('[data-vnt-calc="total_linea"]');
            const pesoLineaEl = tr.querySelector('[data-vnt-calc="peso_linea"]');
            if (cantBaseEl) {
                cantBaseEl.textContent = cantBase > 0 ? `${formatQty(cantBase)} ${abrev}` : '—';
            }
            if (totalLineaEl) {
                totalLineaEl.textContent = formatMontoMoneda(totalLinea);
            }
            if (pesoLineaEl) {
                pesoLineaEl.textContent = pesoLineaKg > 0 ? `${pesoLineaKg.toFixed(2)} kg` : '0.00 kg';
            }
        });

        if (totalLineasEl) totalLineasEl.textContent = `${rows.length} ${rows.length === 1 ? 'línea' : 'líneas'}`;
        if (pesoTotalEl) pesoTotalEl.textContent = `Peso: ${pesoTotalDoc.toFixed(2)} kg`;
        if (pesoAlertaEl) pesoAlertaEl.classList.toggle('d-none', !haySinPeso);
        if (subtotalNetoEl) subtotalNetoEl.textContent = formatMontoMoneda(subtotalDoc);
        if (igvMontoEl) igvMontoEl.textContent = formatMontoMoneda(igvDoc);
        if (totalDocEl) totalDocEl.textContent = formatMontoMoneda(totalDoc);
    }

    async function agregarFilaLinea(prefill = null) {
        if (!lineasBody) return;
        lineaSeq += 1;
        const rowId = `vnt-row-${lineaSeq}`;
        const tr = document.createElement('tr');
        tr.dataset.vntRow = rowId;
        tr.dataset.pesoUnitKg = String(prefill?.peso_unitario_kg ?? 0);
        const colBonifHtml = perms.bonificar
            ? `<td><input type="number" step="0.0001" min="0" class="form-control form-control-sm text-end erp-mono" data-vnt-field="cantidad_bonificada" value="${prefill?.cantidad_bonificada ?? '0'}" placeholder="0"></td>`
            : '';

        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm" id="${rowId}-item" data-vnt-field="item_id" aria-label="Ítem"></select>
            </td>
            <td>
                <select class="form-select form-select-sm" data-vnt-field="unidad_id" aria-label="Unidad" disabled>
                    <option value="">—</option>
                </select>
            </td>
            <td>
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end erp-mono" data-vnt-field="cantidad" value="${prefill?.cantidad ?? '1'}" placeholder="0.0000">
            </td>
            ${colBonifHtml}
            <td class="text-end small erp-mono text-secondary" data-vnt-calc="cant_base">—</td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm text-end erp-mono" data-vnt-field="precio_unitario" value="${prefill?.precio_unitario_ingresado ?? '0'}" placeholder="0.0000">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-1 mt-1">
                    <span data-vnt-precio-badge></span>
                    <span class="small text-warning-emphasis d-none" data-vnt-precio-warn title="Precio por debajo del costo referencial">⚠ Bajo costo</span>
                </div>
                <div class="form-check mt-1 d-none" data-vnt-precio-upd-wrap>
                    <input class="form-check-input" type="checkbox" id="${rowId}-upd-cli" data-vnt-field="actualizar_precio_cliente" value="1">
                    <label class="form-check-label small text-muted" for="${rowId}-upd-cli">Actualizar precio habitual de este cliente</label>
                </div>
            </td>
            <td class="text-end small erp-mono fw-semibold" data-vnt-calc="total_linea">S/ 0.00</td>
            <td class="text-end small erp-mono text-info-emphasis" data-vnt-calc="peso_linea">0.00 kg</td>
            <td>
                <input type="text" class="form-control form-control-sm erp-mono text-uppercase" data-vnt-field="lote_codigo" value="${escapeHtml(prefill?.lote_codigo ?? '')}" placeholder="Opcional" maxlength="50">
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" data-vnt-remove title="Quitar línea" aria-label="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);

        const selItem = tr.querySelector('[data-vnt-field="item_id"]');
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
        const inpLote = tr.querySelector('[data-vnt-field="lote_codigo"]');
        const inpPrecio = tr.querySelector('[data-vnt-field="precio_unitario"]');

        const obtenerItemsExcluidos = (trActual) => {
            const ids = [];
            lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((otraTr) => {
                if (otraTr === trActual) return;
                const inst = rowItemMeta.get(otraTr);
                const val = String(inst?.getValue?.() || otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '');
                if (val !== '') ids.push(val);
            });
            return ids;
        };

        const refrescarSelectoresLineas = () => {
            sincronizarExclusionesLineas();
        };

        const itemSelect = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
            placeholder: 'Buscar producto...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            formatLabel: (it) => String(it?.nombre || '').trim() || String(it?.label || '').replace(/^[^—]+—\s*/, ''),
            getExcludedValues: () => obtenerItemsExcluidos(tr),
            onChange: (val, optParam) => {
                isDirty = true;
                const opt = optParam || itemSelect?.options?.[val] || null;
                if (!val || !opt) {
                    tr.dataset.unidadBaseAbrev = 'und';
                    tr.dataset.pesoUnitKg = '0';
                    poblarUnidadesLinea(tr, null);
                    recalcularTotales();
                    refrescarSelectoresLineas();
                    return;
                }

                // Evitar seleccionar el mismo ítem en más de una línea
                let filaDuplicada = null;
                lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((otraTr) => {
                    if (otraTr === tr) return;
                    const otroVal = otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '';
                    if (String(otroVal) === String(val)) {
                        filaDuplicada = otraTr;
                    }
                });
                if (filaDuplicada) {
                    mostrarToast({
                        mensaje: 'Este ítem ya fue agregado; ajusta la cantidad en la línea existente.',
                        tipo: 'advertencia',
                    });
                    itemSelect.clear(true);
                    tr.dataset.unidadBaseAbrev = 'und';
                    tr.dataset.pesoUnitKg = '0';
                    poblarUnidadesLinea(tr, null);
                    recalcularTotales();
                    filaDuplicada.querySelector('[data-vnt-field="cantidad"]')?.focus();
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || opt.unidad_base_abrev || 'und';
                tr.dataset.pesoUnitKg = String(opt.peso_unitario_kg ?? 0);
                tr.dataset.costoRef = String(opt.costo_referencial ?? 0);
                tr.dataset.precioRef = String(opt.precio_referencial ?? 0);
                poblarUnidadesLinea(tr, opt);
                actualizarEstadoPrecioFila(tr, { forzarSugerido: true });
                if (inpLote) {
                    inpLote.placeholder = opt.controla_lote ? 'Requerido' : 'Opcional';
                }
                recalcularTotales();
                refrescarSelectoresLineas();
            },
        });

        rowItemMeta.set(tr, itemSelect);

        selUnd?.addEventListener('change', () => {
            isDirty = true;
            recalcularTotales();
        });
        tr.querySelectorAll('input').forEach((inp) => {
            inp.addEventListener('input', () => {
                isDirty = true;
                if (inp.dataset.vntField === 'precio_unitario') {
                    actualizarEstadoPrecioFila(tr, { forzarSugerido: false });
                }
                recalcularTotales();
            });
        });
        tr.querySelector('[data-vnt-remove]')?.addEventListener('click', () => {
            if (lineasBody.querySelectorAll('tr[data-vnt-row]').length <= 1) {
                mostrarToast({ mensaje: 'La venta debe tener al menos una línea.', tipo: 'advertencia' });
                return;
            }
            isDirty = true;
            itemSelect?.destroy?.();
            tr.remove();
            recalcularTotales();
            refrescarSelectoresLineas();
        });

        if (prefill?.item_id && prefill?.sku) {
            try {
                const resItem = await apiFetch(`${baseUrl}/almacen/items/buscar?solo_vendibles=1&q=${encodeURIComponent(prefill.sku)}&limit=10`, { method: 'GET' });
                const found = (resItem.data?.items ?? []).find((it) => Number(it.value ?? it.id) === Number(prefill.item_id));
                if (found && itemSelect) {
                    itemSelect.addOption(found);
                    itemSelect.setValue(String(found.value), true);
                    tr.dataset.unidadBaseAbrev = found.unidad_abrev || found.unidad_base_abrev || 'und';
                    tr.dataset.pesoUnitKg = String(found.peso_unitario_kg ?? prefill.peso_unitario_kg ?? 0);
                    tr.dataset.costoRef = String(found.costo_referencial ?? 0);
                    tr.dataset.precioRef = String(found.precio_referencial ?? 0);
                    poblarUnidadesLinea(tr, found, {
                        selectedItemUnidadId: prefill.item_unidad_id ?? null,
                        selectedUnidadId: prefill.unidad_id ?? null,
                    });
                    actualizarEstadoPrecioFila(tr, { forzarSugerido: false });
                    if (inpLote) {
                        inpLote.placeholder = found.controla_lote ? 'Requerido' : 'Opcional';
                    }
                }
            } catch {
                // El usuario puede volver a seleccionar el ítem si falló la precarga.
            }
        }

        recalcularTotales();
    }

    function limpiarLineas() {
        lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
            rowItemMeta.get(tr)?.destroy?.();
        });
        if (lineasBody) lineasBody.innerHTML = '';
    }

    function sincronizarExclusionesLineas() {
        const rows = Array.from(lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? []);
        rows.forEach((trActual) => {
            const inst = rowItemMeta.get(trActual);
            if (!inst) return;
            const ids = [];
            rows.forEach((otraTr) => {
                if (otraTr === trActual) return;
                const otraInst = rowItemMeta.get(otraTr);
                const val = String(otraInst?.getValue?.() || otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '');
                if (val !== '') ids.push(val);
            });
            refreshRemoteSelectExcluded(inst, ids);
        });
    }

    const clienteFilterSelect = createRemoteSelect(filterCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Todos los clientes',
        wrapperClass: 'erp-ts-filter-wide',
        onChange: () => tableCtrl?.reload(),
    });

    const clienteModalSelect = createRemoteSelect(selectCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Buscar cliente por RUC, DNI o nombre...',
        dropdownParent: 'body',
        onChange: async (val) => {
            isDirty = true;
            await cargarPreciosCliente(Number(val || 0));
            const esEdicion = Number(document.getElementById('vnt_id')?.value || 0) > 0;
            lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
                actualizarEstadoPrecioFila(tr, { forzarSugerido: !esEdicion });
            });
            recalcularTotales();
        },
    });

    function renderAcciones(v) {
        const btns = [
            `<button type="button" class="btn btn-outline-secondary" data-action="ver" data-id="${v.id}" title="Ver detalle">${renderIcon('ver')}</button>`,
        ];
        if (v.estado === 'CONFIRMADO' || v.estado === 'PROFORMA') {
            btns.push(`<a href="${baseUrl}/ventas/imprimir?id=${v.id}" target="_blank" rel="noopener" class="btn btn-outline-dark" title="Imprimir">${renderIcon('imprimir')}</a>`);
        }

        const menuItems = [];
        if (v.estado === 'BORRADOR') {
            if (perms.editar) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="editar" data-id="${v.id}">${renderIcon('editar')}Editar borrador</button></li>`);
            }
            if (perms.confirmar) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-success" data-action="confirmar" data-id="${v.id}">${renderIcon('confirmar')}Confirmar Venta</button></li>`);
            }
            if (perms.adjuntos_ver) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${v.id}">${renderIcon('adjunto')}Adjuntos / Evidencias</button></li>`);
            }
            if (perms.eliminar) {
                menuItems.push(`<li><hr class="dropdown-divider"></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${v.id}">${renderIcon('eliminar')}Eliminar borrador</button></li>`);
            }
        } else if (v.estado === 'PROFORMA') {
            if (perms.editar) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="editar" data-id="${v.id}">${renderIcon('editar')}Editar / Renovar</button></li>`);
            }
            if (perms.proformas) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-success fw-semibold" data-action="convertir" data-id="${v.id}">${renderIcon('confirmar')}Convertir a Venta</button></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-warning-emphasis" data-action="rechazar" data-id="${v.id}">${renderIcon('cancelar')}Anular / Rechazar</button></li>`);
            }
            if (perms.eliminar) {
                menuItems.push(`<li><hr class="dropdown-divider"></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${v.id}">${renderIcon('eliminar')}Eliminar</button></li>`);
            }
        } else if (v.estado === 'CONFIRMADO') {
            if (perms.adjuntos_ver) {
                const adjCount = Number(v.adjuntos_count || 0);
                const adjTxt = adjCount > 0 ? `Adjuntos / Evidencias (${adjCount})` : 'Adjuntos / Evidencias';
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${v.id}">${renderIcon('adjunto')}${adjTxt}</button></li>`);
            }
            menuItems.push(`<li><a class="dropdown-item d-flex align-items-center gap-2" href="${baseUrl}/ventas/despacho?id=${v.id}" target="_blank" rel="noopener">${renderIcon('despacho')}Orden de Despacho</a></li>`);
            if (perms.cxc_cobrar && (v.estado_pago || 'PENDIENTE') !== 'PAGADO') {
                menuItems.push(`<li><a class="dropdown-item d-flex align-items-center gap-2 text-success fw-semibold" href="${baseUrl}/tesoreria/cxc?q=${encodeURIComponent(v.codigo_venta)}">${renderIcon('moneda')}Registrar Cobro</a></li>`);
            }
            if (perms.anular) {
                menuItems.push(`<li><hr class="dropdown-divider"></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="anular" data-id="${v.id}">${renderIcon('anular')}Anular venta</button></li>`);
            }
        }

        if (menuItems.length > 0) {
            btns.push(`
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Más acciones">
                        ${renderIcon('mas_acciones')}
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">${menuItems.join('')}</ul>
                </div>
            `);
        }

        return `<div class="btn-group btn-group-sm" role="group">${btns.join('')}</div>`;
    }

    function renderRow(v) {
        cache.set(Number(v.id), v);
        const badgeCls = ESTADO_BADGE[v.estado] ?? 'erp-badge-muted';
        const vencBadge = v.proforma_vencida
            ? '<div class="mt-1"><span class="badge bg-danger-subtle text-danger border">Vencida</span></div>'
            : '';
        const almTxt = v.almacen_codigo
            ? `<div class="small fw-semibold erp-mono">${escapeHtml(v.almacen_codigo)}</div><div class="small text-secondary erp-mono">${escapeHtml(v.kardex_codigo || 'Pendiente Kardex')}</div>`
            : '<span class="small text-secondary">Solo servicios</span>';

        return `
            <tr>
                <td>
                    <div class="fw-semibold erp-mono">${escapeHtml(v.codigo_venta)}</div>
                    <div class="small text-secondary">${escapeHtml(v.condicion_pago)} · ${escapeHtml(v.estado_pago || 'PENDIENTE')} · ${escapeHtml(v.moneda)}</div>
                </td>
                <td class="erp-mono small">${escapeHtml(formatDateUi(v.fecha_emision))}</td>
                <td>
                    <div class="fw-semibold">${escapeHtml(v.cliente_nombre)}</div>
                    <div class="small text-secondary erp-mono">${escapeHtml(v.cliente_documento || '—')}</div>
                </td>
                <td>
                    <div class="small fw-semibold">${escapeHtml(v.tipo_etiqueta)}</div>
                    <div class="small text-secondary erp-mono">${escapeHtml(v.comprobante_texto)}</div>
                </td>
                <td>${almTxt}</td>
                <td class="text-center">
                    <span class="badge bg-light text-dark border erp-mono">${Number(v.total_items || 0)}</span>
                    ${Number(v.peso_total_kg || 0) > 0 ? `<div class="small text-muted erp-mono">${Number(v.peso_total_kg).toFixed(2)} kg</div>` : ''}
                </td>
                <td class="text-end erp-mono fw-semibold">${escapeHtml(formatMontoMoneda(v.total, v.moneda))}</td>
                <td class="text-center"><span class="badge erp-badge ${badgeCls}">${escapeHtml(v.estado)}</span>${vencBadge}</td>
                <td class="text-end">${renderAcciones(v)}</td>
            </tr>
        `;
    }

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/ventas/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'estado', element: filterEstado },
            { name: 'tercero_id', element: filterCliente },
            { name: 'fecha_desde', element: filterDesde },
            { name: 'fecha_hasta', element: filterHasta },
            { name: 'tipo_doc', getValue: () => document.querySelector('input[name="ventasQuickTipo"]:checked')?.value || '' },
        ],
        emptyTitle: 'Sin ventas registradas',
        emptyMessage: 'No hay ventas registradas para los filtros actuales.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            (items ?? []).forEach((it) => cache.set(Number(it.id), it));
            const res = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(res.total_docs ?? 0);
            if (kpiBorradores) kpiBorradores.textContent = String(res.borradores ?? 0);
            if (kpiConfirmadas) kpiConfirmadas.textContent = String(res.confirmadas_mes ?? 0);
            if (kpiMonto) kpiMonto.textContent = formatMoneyPen(res.monto_mes ?? 0);
        },
        renderRow,
    });

    document.querySelectorAll('input[name="ventasQuickTipo"]').forEach((r) => {
        r.addEventListener('change', () => tableCtrl.reload());
    });

    btnLimpiar?.addEventListener('click', () => {
        clienteFilterSelect?.clear(true);
        const rTodas = document.getElementById('vntQuickTodas');
        if (rTodas) rTodas.checked = true;
    });

    async function abrirNuevaVenta() {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);
        document.getElementById('vnt_id').value = '';
        document.getElementById('vnt_fecha_emision').value = hoyIso();
        if (inputVigencia) inputVigencia.value = '';
        document.getElementById('vnt_tipo_comprobante').value = 'NOTA_VENTA';
        if (selectMoneda) selectMoneda.value = 'PEN';
        await actualizarEstadoTipoCambio();
        setEstadoObjetivo('BORRADOR');
        ventaIaCtrl.setVisible(true);
        ventaIaCtrl.reset();
        await agregarFilaLinea();
        isDirty = false;
        modal?.show();
    }

    btnNueva?.addEventListener('click', () => { abrirNuevaVenta(); });
    btnAgregarLinea?.addEventListener('click', () => {
        isDirty = true;
        agregarFilaLinea();
    });
    selectModoIgv?.addEventListener('change', () => {
        isDirty = true;
        recalcularTotales();
    });
    selectMoneda?.addEventListener('change', () => {
        isDirty = true;
        actualizarEstadoTipoCambio();
    });
    form?.querySelectorAll('input, select').forEach((el) => {
        el.addEventListener('change', () => { isDirty = true; });
    });

    modalEl?.addEventListener('hide.bs.modal', async (ev) => {
        if (!isDirty) return;
        ev.preventDefault();
        const ok = await confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes datos modificados en este borrador de venta. ¿Deseas salir y descartar los cambios?',
            textoConfirmar: 'Descartar cambios',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        });
        if (ok) {
            isDirty = false;
            modal?.hide();
        }
    });

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        clearErrors();

        const id = Number(document.getElementById('vnt_id')?.value || 0);
        const esEdicion = id > 0;
        const lineas = [];

        lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
            const itemVal = tr.querySelector('[data-vnt-field="item_id"]')?.value || '';
            const und = obtenerOpcionUnidadActiva(tr);
            lineas.push({
                item_id: Number(itemVal || 0),
                unidad_id: und?.unidadId ?? 0,
                item_unidad_id: und?.itemUnidadId ?? null,
                cantidad: tr.querySelector('[data-vnt-field="cantidad"]')?.value || 0,
                cantidad_bonificada: tr.querySelector('[data-vnt-field="cantidad_bonificada"]')?.value || 0,
                precio_unitario: tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0,
                lote_codigo: tr.querySelector('[data-vnt-field="lote_codigo"]')?.value || '',
                actualizar_precio_cliente: Boolean(tr.querySelector('[data-vnt-field="actualizar_precio_cliente"]')?.checked),
            });
        });

        const estadoObj = obtenerEstadoObjetivo();
        const payload = {
            id,
            tercero_id: Number(selectCliente?.value || 0),
            almacen_origen_id: document.getElementById('vnt_almacen_origen_id')?.value || null,
            fecha_emision: document.getElementById('vnt_fecha_emision')?.value || '',
            fecha_vencimiento: estadoObj === 'PROFORMA' ? (inputVigencia?.value || '') : '',
            tipo_comprobante: document.getElementById('vnt_tipo_comprobante')?.value || 'NOTA_VENTA',
            condicion_pago: 'CONTADO',
            marcar_pagado: false,
            estado_objetivo: estadoObj,
            moneda: selectMoneda?.value || 'PEN',
            tipo_cambio_snapshot: selectMoneda?.value === 'USD' ? (inputTc?.value || '1') : '1',
            modo_igv: selectModoIgv?.value || 'INCLUYE_IGV',
            observaciones: document.getElementById('vnt_observaciones')?.value || '',
            lineas,
        };

        setBusy(true, 'Guardando borrador...');
        try {
            const res = await apiFetch(`${baseUrl}/ventas/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });

            if (!res.success) {
                applyErrors(res.errors);
                await mostrarAlerta({ titulo: 'Revisa el formulario', texto: res.message || 'No se pudo guardar la venta.', icono: 'warning' });
                return;
            }

            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Borrador guardado correctamente.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Ocurrió un problema al guardar la venta.', icono: 'error' });
        } finally {
            setBusy(false);
        }
    });

    async function abrirDetalle(id) {
        if (!detBody) return;
        detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
        btnDetImprimir?.classList.add('d-none');
        btnDetDespacho?.classList.add('d-none');
        modalDet?.show();

        try {
            const res = await apiFetch(`${baseUrl}/ventas/detalle?id=${id}`, { method: 'GET' });
            if (!res.success) {
                detBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(res.message)}</div>`;
                return;
            }

            const v = res.data.venta;
            const dets = res.data.detalles ?? [];
            if (detTitulo) detTitulo.textContent = `Venta ${v.codigo_venta} — ${v.estado}`;
            if (btnDetImprimir && (v.estado === 'CONFIRMADO' || v.estado === 'PROFORMA')) {
                btnDetImprimir.href = `${baseUrl}/ventas/imprimir?id=${v.id}`;
                btnDetImprimir.classList.remove('d-none');
            }
            if (btnDetDespacho) {
                btnDetDespacho.href = `${baseUrl}/ventas/despacho?id=${v.id}`;
                btnDetDespacho.classList.remove('d-none');
            }

            const comp = [v.serie_comprobante, v.numero_comprobante].filter(Boolean).join('-') || '—';
            const filas = dets.map((d, idx) => `
                <tr>
                    <td class="text-center small text-secondary">${idx + 1}</td>
                    <td class="erp-mono small">${escapeHtml(d.sku)}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(d.item_nombre)}</div>
                        ${d.lote_codigo ? `<div class="small text-secondary erp-mono">Lote: ${escapeHtml(d.lote_codigo)}</div>` : ''}
                    </td>
                    <td class="small">${escapeHtml(d.unidad_nombre)}${d.presentacion_etiqueta ? ` (${escapeHtml(d.presentacion_etiqueta)})` : ''}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatQty(d.cantidad))}${Number(d.cantidad_bonificada || 0) > 0 ? `<div class="small text-success">+${escapeHtml(formatQty(d.cantidad_bonificada))} bonif.</div>` : ''}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatQty(d.cantidad_base))} ${escapeHtml(d.unidad_base_abrev)}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatMontoMoneda(d.precio_unitario_ingresado, v.moneda))}</td>
                    <td class="text-end erp-mono fw-semibold">${escapeHtml(formatMontoMoneda(d.total_linea, v.moneda))}</td>
                </tr>
            `).join('');

            detBody.innerHTML = `
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6"><strong>Cliente:</strong> ${escapeHtml(v.cliente_nombre)} (${escapeHtml(v.cliente_documento || '—')})</div>
                    <div class="col-md-6"><strong>Comprobante:</strong> ${escapeHtml(v.tipo_etiqueta)} · <span class="erp-mono">${escapeHtml(comp)}</span></div>
                    <div class="col-md-6"><strong>Almacén origen:</strong> ${v.almacen_nombre ? escapeHtml(`${v.almacen_codigo} — ${v.almacen_nombre}`) : 'Solo servicios'}</div>
                    <div class="col-md-6"><strong>Fecha emisión:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_emision))}</span>${v.fecha_vencimiento ? ` · <strong>Vigencia/Venc.:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_vencimiento))}</span>` : ''} · <strong>Condición:</strong> ${escapeHtml(v.condicion_pago)} (${escapeHtml(v.estado_pago || 'PENDIENTE')}) · <strong>Moneda:</strong> ${escapeHtml(v.moneda)}</div>
                    <div class="col-md-6"><strong>Modo IGV:</strong> ${escapeHtml(v.modo_igv_etiqueta)} · <strong>Peso Total:</strong> <span class="erp-mono">${Number(v.peso_total_kg || 0).toFixed(2)} kg</span></div>
                    <div class="col-md-6"><strong>Kardex:</strong> <span class="erp-mono">${escapeHtml(v.kardex_codigo || 'Sin movimiento aún')}</span></div>
                    ${v.observaciones ? `<div class="col-12"><strong>Observaciones:</strong> ${escapeHtml(v.observaciones)}</div>` : ''}
                    ${v.motivo_anulacion ? `<div class="col-12 text-danger"><strong>Motivo anulación:</strong> ${escapeHtml(v.motivo_anulacion)}</div>` : ''}
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-3">
                        <thead class="table-light small">
                            <tr>
                                <th class="text-center">#</th><th>SKU</th><th>Ítem</th><th>Unidad</th>
                                <th class="text-end">Cant.</th><th class="text-end">Cant. Base</th>
                                <th class="text-end">Precio Unit.</th><th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>${filas}</tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end gap-4 small">
                    <span>Subtotal neto: <strong class="erp-mono">${escapeHtml(formatMontoMoneda(v.subtotal_neto, v.moneda))}</strong></span>
                    <span>IGV: <strong class="erp-mono">${escapeHtml(formatMontoMoneda(v.igv_monto, v.moneda))}</strong></span>
                    <span class="h6 mb-0">Total: <strong class="erp-mono text-primary">${escapeHtml(formatMontoMoneda(v.total, v.moneda))}</strong></span>
                </div>
                <div class="mt-3 pt-3 border-top">
                    <h3 class="h6 fw-bold mb-2">${renderIcon('adjunto', 'me-1 text-primary')}Evidencia / Documentos Adjuntos</h3>
                    <div id="vntDetAdjuntosBox" class="small text-secondary">Cargando adjuntos...</div>
                </div>
            `;

            const adjBox = document.getElementById('vntDetAdjuntosBox');
            if (adjBox && perms.adjuntos_ver) {
                cargarAdjuntosEntidad('VENTA', v.id, baseUrl).then((rAdj) => {
                    adjBox.innerHTML = rAdj.success
                        ? renderListaAdjuntosHtml(rAdj.data?.items ?? [], baseUrl, { allowDelete: false })
                        : escapeHtml(rAdj.message || 'No se pudieron cargar los adjuntos.');
                }).catch(() => {
                    adjBox.textContent = 'No se pudieron cargar los adjuntos.';
                });
            } else if (adjBox) {
                adjBox.textContent = 'Sin permiso para visualizar adjuntos.';
            }
        } catch (err) {
            detBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(err.message || 'No se pudo cargar el detalle.')}</div>`;
        }
    }

    async function abrirEdicion(id) {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);
        ventaIaCtrl.setVisible(false);

        try {
            const res = await apiFetch(`${baseUrl}/ventas/detalle?id=${id}`, { method: 'GET' });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No disponible', texto: res.message || 'No se pudo cargar la venta.', icono: 'error' });
                return;
            }
            const v = res.data.venta;
            const dets = res.data.detalles ?? [];

            document.getElementById('vnt_id').value = String(v.id);
            document.getElementById('vnt_almacen_origen_id').value = v.almacen_origen_id ? String(v.almacen_origen_id) : '';
            document.getElementById('vnt_fecha_emision').value = v.fecha_emision || hoyIso();
            if (inputVigencia) inputVigencia.value = v.fecha_vencimiento || '';
            document.getElementById('vnt_tipo_comprobante').value = v.tipo_comprobante || 'NOTA_VENTA';
            if (selectMoneda) selectMoneda.value = v.moneda || 'PEN';
            if (inputTc) inputTc.value = String(v.tipo_cambio_snapshot || 1);
            await actualizarEstadoTipoCambio();
            setEstadoObjetivo(v.estado === 'PROFORMA' ? 'PROFORMA' : 'BORRADOR');
            document.getElementById('vnt_modo_igv').value = v.modo_igv || 'INCLUYE_IGV';
            document.getElementById('vnt_observaciones').value = v.observaciones || '';

            if (clienteModalSelect && v.tercero_id) {
                await cargarPreciosCliente(Number(v.tercero_id));
                const cliOpt = {
                    value: String(v.tercero_id),
                    label: v.cliente_nombre,
                    sublabel: v.cliente_documento || '',
                };
                clienteModalSelect.addOption(cliOpt);
                clienteModalSelect.setValue(String(v.tercero_id), true);
            }

            if (modalTitleText) {
                modalTitleText.textContent = v.estado === 'PROFORMA'
                    ? `Editar / Renovar Proforma — ${v.codigo_venta}`
                    : `Editar Borrador — ${v.codigo_venta}`;
            }
            if (dets.length) {
                for (const d of dets) {
                    await agregarFilaLinea(d);
                }
            } else {
                await agregarFilaLinea();
            }

            isDirty = false;
            modal?.show();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo cargar el borrador.', icono: 'error' });
        }
    }

    tbody?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('button[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id || 0);
        const item = cache.get(id);
        if (!id || !item) return;

        if (action === 'ver') {
            await abrirDetalle(id);
            return;
        }

        if (action === 'adjuntos') {
            adjuntosCtrl?.open('VENTA', id, item.codigo_venta);
            return;
        }

        if (action === 'editar') {
            await abrirEdicion(id);
            return;
        }

        if (action === 'convertir') {
            try {
                const preRes = await apiFetch(`${baseUrl}/ventas/prevalidar-proforma?id=${id}`, { method: 'GET' });
                if (!preRes.success) {
                    await mostrarAlerta({ titulo: 'No se pudo validar', texto: preRes.message || 'Error al validar proforma.', icono: 'warning' });
                    return;
                }
                const info = preRes.data || {};
                const sinStock = Array.isArray(info.sin_stock) ? info.sin_stock : [];
                if (sinStock.length > 0) {
                    await mostrarAlerta({
                        titulo: 'Stock insuficiente para convertir',
                        texto: sinStock.join('\n'),
                        icono: 'warning',
                    });
                    return;
                }

                const cambios = Array.isArray(info.cambios_precio) ? info.cambios_precio : [];
                const esVencida = Boolean(info.proforma_vencida);
                let modoPrecio = 'MANTENER';

                if (esVencida && cambios.length > 0 && window.Swal) {
                    const listaHtml = cambios.map((c) => `<li><strong>${escapeHtml(c.sku)}</strong>: ${Number(c.precio_cotizado).toFixed(2)} → ${Number(c.precio_actual).toFixed(2)}</li>`).join('');
                    const sw = await window.Swal.fire({
                        icon: 'warning',
                        title: `Proforma ${item.codigo_venta} vencida con cambios de precio`,
                        html: `<p class="small text-start mb-2">Los siguientes ítems variaron respecto a la tarifa vigente:</p><ul class="small text-start mb-0">${listaHtml}</ul>`,
                        showCancelButton: true,
                        showDenyButton: true,
                        confirmButtonText: 'Actualizar a precios actuales',
                        denyButtonText: 'Mantener precio anterior',
                        cancelButtonText: 'Cancelar',
                    });
                    if (sw.isDismissed) return;
                    modoPrecio = sw.isConfirmed ? 'ACTUALIZAR' : 'MANTENER';
                } else {
                    const avisoPrecio = cambios.length > 0
                        ? ' Nota: algunos precios de catálogo variaron, pero se respetará el precio cotizado por estar vigente.'
                        : '';
                    const ok = await confirmarAccion({
                        titulo: `Convertir Proforma ${item.codigo_venta} a Venta`,
                        texto: `Al convertirla se descontará el stock en Kardex y se generará la Nota de Venta.${avisoPrecio} ¿Continuar?`,
                        textoConfirmar: 'Convertir a Venta',
                        icono: 'question',
                    });
                    if (!ok) return;
                }

                const res = await apiFetch(`${baseUrl}/ventas/convertir-proforma`, {
                    method: 'POST',
                    bodyJson: { id, modo_precio: modoPrecio },
                });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo convertir', texto: res.message || 'Verifica la vigencia y el stock disponible.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Proforma convertida a venta.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al convertir proforma.', icono: 'error' });
            }
            return;
        }

        if (action === 'rechazar') {
            const ok = await confirmarAccion({
                titulo: `Rechazar Proforma ${item.codigo_venta}`,
                texto: 'La proforma quedará marcada como RECHAZADA sin afectar inventario.',
                textoConfirmar: 'Marcar rechazada',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/rechazar-proforma`, { method: 'POST', bodyJson: { id } });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo rechazar', texto: res.message || 'Error al rechazar proforma.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Proforma rechazada.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al rechazar proforma.', icono: 'error' });
            }
            return;
        }

        if (action === 'confirmar') {
            const ok = await confirmarAccion({
                titulo: `Confirmar ${item.codigo_venta}`,
                texto: 'Al confirmar, la venta quedará inmutable y generará la salida automática de stock en Kardex. ¿Deseas continuar?',
                textoConfirmar: 'Confirmar y emitir salida',
                icono: 'question',
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/confirmar`, { method: 'POST', bodyJson: { id } });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo confirmar', texto: res.message || 'Verifica el stock disponible en el almacén.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Venta confirmada.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo confirmar la venta.', icono: 'error' });
            }
            return;
        }

        if (action === 'anular') {
            if (!window.Swal) return;
            const resSwal = await window.Swal.fire({
                icon: 'warning',
                title: `Anular ${item.codigo_venta}`,
                text: 'Se generará un contra-movimiento automático en Kardex para devolver el stock.',
                input: 'textarea',
                inputPlaceholder: 'Indica el motivo obligatorio de la anulación (mínimo 5 caracteres)...',
                showCancelButton: true,
                confirmButtonText: 'Anular venta',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#b42318',
                inputValidator: (v) => {
                    const txt = (v || '').trim();
                    if (txt.length < 5) return 'Ingresa un motivo de al menos 5 caracteres.';
                    return undefined;
                },
            });
            if (!resSwal.isConfirmed) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/anular`, {
                    method: 'POST',
                    bodyJson: { id, motivo: String(resSwal.value || '').trim() },
                });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo anular', texto: res.message || 'No fue posible anular la venta.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Venta anulada.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al anular la venta.', icono: 'error' });
            }
            return;
        }

        if (action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: `Eliminar borrador ${item.codigo_venta}`,
                texto: 'El borrador se eliminará lógicamente y no afectará Kardex.',
                textoConfirmar: 'Eliminar borrador',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/eliminar`, { method: 'POST', bodyJson: { id } });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || 'Error al eliminar borrador.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Borrador eliminado.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo eliminar el borrador.', icono: 'error' });
            }
        }
    });

    btnExcel?.addEventListener('click', () => {
        const p = new URLSearchParams();
        const q = (searchInput?.value ?? '').trim();
        if (q) p.set('q', q);
        if (filterEstado?.value) p.set('estado', filterEstado.value);
        if (filterCliente?.value) p.set('tercero_id', filterCliente.value);
        if (filterDesde?.value) p.set('fecha_desde', filterDesde.value);
        if (filterHasta?.value) p.set('fecha_hasta', filterHasta.value);
        const qs = p.toString();
        window.location.href = `${baseUrl}/ventas/excel${qs ? `?${qs}` : ''}`;
    });

    radioDocVenta?.addEventListener('change', syncModoDocumento);
    radioDocProforma?.addEventListener('change', syncModoDocumento);
    syncModoDocumento();

    tableCtrl.load();
}
