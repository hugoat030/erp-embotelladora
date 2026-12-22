/**
 * Módulo Ventas — Registro en Borrador, Confirmación con Salida en Kardex y Anulación.
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi, formatMoneyPen, formatQty } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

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
    const btnDetPdf = document.getElementById('btnVentaDetPdf');

    const ESTADO_BADGE = Object.freeze({
        BORRADOR: 'erp-badge-warning',
        CONFIRMADO: 'erp-badge-success',
        ANULADO: 'erp-badge-danger',
    });

    let isDirty = false;
    let lineaSeq = 0;
    const rowItemMeta = new WeakMap();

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

    function actualizarEstadoTipoCambio() {
        if (!selectMoneda || !inputTc) return;
        const esUsd = selectMoneda.value === 'USD';
        inputTc.readOnly = !esUsd;
        if (!esUsd) {
            inputTc.value = '1.0000';
        } else if (!Number(inputTc.value) || Number(inputTc.value) === 1) {
            inputTc.value = '3.7500';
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
        const rows = lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? [];

        rows.forEach((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            const cant = Number(tr.querySelector('[data-vnt-field="cantidad"]')?.value || 0);
            const precio = Number(tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0);
            const factor = und?.factor || 1;
            const cantBase = cant > 0 ? cant * factor : 0;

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

            const cantBaseEl = tr.querySelector('[data-vnt-calc="cant_base"]');
            const totalLineaEl = tr.querySelector('[data-vnt-calc="total_linea"]');
            if (cantBaseEl) {
                cantBaseEl.textContent = cantBase > 0 ? `${formatQty(cantBase)} ${abrev}` : '—';
            }
            if (totalLineaEl) {
                totalLineaEl.textContent = formatMontoMoneda(totalLinea);
            }
        });

        if (totalLineasEl) totalLineasEl.textContent = `${rows.length} ${rows.length === 1 ? 'línea' : 'líneas'}`;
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
            <td class="text-end small erp-mono text-secondary" data-vnt-calc="cant_base">—</td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm text-end erp-mono" data-vnt-field="precio_unitario" value="${prefill?.precio_unitario_ingresado ?? '0'}" placeholder="0.0000">
            </td>
            <td class="text-end small erp-mono fw-semibold" data-vnt-calc="total_linea">S/ 0.00</td>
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

        const itemSelect = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
            placeholder: 'Buscar SKU o ítem vendible...',
            minLength: 0,
            mapResult: (d) => (d.items ?? []).map((it) => ({
                value: String(it.id),
                text: `${it.sku} — ${it.nombre}`,
                ...it,
            })),
            onChange: (val, opt) => {
                isDirty = true;
                if (!val || !opt) {
                    tr.dataset.unidadBaseAbrev = 'und';
                    poblarUnidadesLinea(tr, null);
                    recalcularTotales();
                    return;
                }
                tr.dataset.unidadBaseAbrev = opt.unidad_base_abrev || 'und';
                poblarUnidadesLinea(tr, opt);
                if (inpLote) {
                    inpLote.placeholder = opt.controla_lote ? 'Requerido' : 'Opcional';
                }
                recalcularTotales();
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
                recalcularTotales();
            });
        });
        tr.querySelector('[data-vnt-remove]')?.addEventListener('click', () => {
            if (lineasBody.querySelectorAll('tr[data-vnt-row]').length <= 1) {
                mostrarToast('warning', 'La venta debe tener al menos una línea.');
                return;
            }
            isDirty = true;
            itemSelect?.destroy?.();
            tr.remove();
            recalcularTotales();
        });

        if (prefill?.item_id && prefill?.sku) {
            try {
                const resItem = await apiFetch(`${baseUrl}/almacen/items/buscar?solo_vendibles=1&q=${encodeURIComponent(prefill.sku)}&limit=10`, { method: 'GET' });
                const found = (resItem.data?.items ?? []).find((it) => Number(it.id) === Number(prefill.item_id));
                if (found && itemSelect) {
                    const optObj = { value: String(found.id), text: `${found.sku} — ${found.nombre}`, ...found };
                    itemSelect.addOption(optObj);
                    itemSelect.setValue(String(found.id), true);
                    tr.dataset.unidadBaseAbrev = found.unidad_base_abrev || 'und';
                    poblarUnidadesLinea(tr, found, {
                        selectedItemUnidadId: prefill.item_unidad_id ?? null,
                        selectedUnidadId: prefill.unidad_id ?? null,
                    });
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

    const clienteFilterSelect = createRemoteSelect(filterCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Todos los clientes',
        minLength: 0,
        mapResult: (d) => (d.items ?? []).map((t) => ({
            value: String(t.id),
            text: `${t.numero_documento || ''} — ${t.nombre_completo}`,
        })),
        onChange: () => tableCtrl?.reload(1),
    });

    const clienteModalSelect = createRemoteSelect(selectCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Buscar cliente por RUC, DNI o nombre...',
        minLength: 0,
        dropdownParent: modalEl,
        mapResult: (d) => (d.items ?? []).map((t) => ({
            value: String(t.id),
            text: `${t.numero_documento || ''} — ${t.nombre_completo}`,
        })),
        onChange: () => { isDirty = true; },
    });

    function renderAcciones(v) {
        const btns = [
            `<button type="button" class="btn btn-outline-secondary" data-action="ver" data-id="${v.id}" title="Ver detalle">${renderIcon('ver')}</button>`,
            `<a href="${baseUrl}/ventas/pdf?id=${v.id}" target="_blank" rel="noopener" class="btn btn-outline-danger" title="Imprimir PDF">${renderIcon('exportar_pdf')}</a>`,
        ];

        if (v.estado === 'BORRADOR') {
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary" data-action="editar" data-id="${v.id}" title="Editar borrador">${renderIcon('editar')}</button>`);
            }
            if (perms.confirmar) {
                btns.push(`<button type="button" class="btn btn-outline-success" data-action="confirmar" data-id="${v.id}" title="Confirmar y descontar de Kardex">${renderIcon('confirmar')}</button>`);
            }
            if (perms.eliminar) {
                btns.push(`<button type="button" class="btn btn-outline-danger" data-action="eliminar" data-id="${v.id}" title="Eliminar borrador">${renderIcon('eliminar')}</button>`);
            }
        } else if (v.estado === 'CONFIRMADO' && perms.anular) {
            btns.push(`<button type="button" class="btn btn-outline-warning" data-action="anular" data-id="${v.id}" title="Anular venta y revertir Kardex">${renderIcon('anular')}</button>`);
        }

        return `<div class="btn-group btn-group-sm" role="group">${btns.join('')}</div>`;
    }

    function renderRow(v) {
        cache.set(Number(v.id), v);
        const badgeCls = ESTADO_BADGE[v.estado] ?? 'erp-badge-muted';
        const almTxt = v.almacen_codigo
            ? `<div class="small fw-semibold erp-mono">${escapeHtml(v.almacen_codigo)}</div><div class="small text-secondary erp-mono">${escapeHtml(v.kardex_codigo || 'Pendiente Kardex')}</div>`
            : '<span class="small text-secondary">Solo servicios</span>';

        return `
            <tr>
                <td>
                    <div class="fw-semibold erp-mono">${escapeHtml(v.codigo_venta)}</div>
                    <div class="small text-secondary">${escapeHtml(v.condicion_pago)} · ${escapeHtml(v.moneda)}</div>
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
                <td class="text-center"><span class="badge bg-light text-dark border erp-mono">${Number(v.total_items || 0)}</span></td>
                <td class="text-end erp-mono fw-semibold">${escapeHtml(formatMontoMoneda(v.total, v.moneda))}</td>
                <td class="text-center"><span class="badge erp-badge ${badgeCls}">${escapeHtml(v.estado)}</span></td>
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
        emptyMessage: 'No hay ventas registradas para los filtros actuales.',
        getFilters: () => ({
            estado: filterEstado?.value ?? '',
            tercero_id: filterCliente?.value ?? '',
            fecha_desde: filterDesde?.value ?? '',
            fecha_hasta: filterHasta?.value ?? '',
        }),
        onData: (data) => {
            cache.clear();
            const res = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(res.total_docs ?? 0);
            if (kpiBorradores) kpiBorradores.textContent = String(res.borradores ?? 0);
            if (kpiConfirmadas) kpiConfirmadas.textContent = String(res.confirmadas_mes ?? 0);
            if (kpiMonto) kpiMonto.textContent = formatMoneyPen(res.monto_mes ?? 0);
            return data?.items ?? [];
        },
        renderRow,
    });

    [filterEstado, filterDesde, filterHasta].forEach((el) => {
        el?.addEventListener('change', () => tableCtrl.reload(1));
    });

    btnLimpiar?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (filterEstado) filterEstado.value = '';
        if (filterDesde) filterDesde.value = '';
        if (filterHasta) filterHasta.value = '';
        clienteFilterSelect?.clear(true);
        tableCtrl.reload(1);
    });

    async function abrirNuevaVenta() {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);
        document.getElementById('vnt_id').value = '';
        document.getElementById('vnt_fecha_emision').value = hoyIso();
        document.getElementById('vnt_tipo_comprobante').value = 'NOTA_VENTA';
        if (selectMoneda) selectMoneda.value = 'PEN';
        if (inputTc) {
            inputTc.value = '1.0000';
            inputTc.readOnly = true;
        }
        if (modalTitleText) modalTitleText.textContent = 'Nueva Venta (Borrador)';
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
            title: 'Cambios sin guardar',
            text: 'Tienes datos modificados en este borrador de venta. ¿Deseas salir y descartar los cambios?',
            confirmButtonText: 'Descartar cambios',
            confirmButtonColor: '#b42318',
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
                precio_unitario: tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0,
                lote_codigo: tr.querySelector('[data-vnt-field="lote_codigo"]')?.value || '',
            });
        });

        const payload = {
            id,
            tercero_id: Number(selectCliente?.value || 0),
            almacen_origen_id: document.getElementById('vnt_almacen_origen_id')?.value || null,
            fecha_emision: document.getElementById('vnt_fecha_emision')?.value || '',
            fecha_vencimiento: document.getElementById('vnt_fecha_vencimiento')?.value || '',
            tipo_comprobante: document.getElementById('vnt_tipo_comprobante')?.value || 'NOTA_VENTA',
            serie_comprobante: document.getElementById('vnt_serie')?.value || '',
            numero_comprobante: document.getElementById('vnt_numero')?.value || '',
            condicion_pago: document.getElementById('vnt_condicion_pago')?.value || 'CONTADO',
            moneda: selectMoneda?.value || 'PEN',
            tipo_cambio_snapshot: inputTc?.value || '1',
            modo_igv: selectModoIgv?.value || 'INCLUYE_IGV',
            observaciones: document.getElementById('vnt_observaciones')?.value || '',
            lineas,
        };

        setBusy(true, 'Guardando borrador...');
        try {
            const res = await apiFetch(`${baseUrl}/ventas/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                body: payload,
            });

            if (!res.success) {
                applyErrors(res.errors);
                await mostrarAlerta('warning', 'Revisa el formulario', res.message || 'No se pudo guardar la venta.');
                return;
            }

            isDirty = false;
            modal?.hide();
            mostrarToast('success', res.message || 'Borrador guardado correctamente.');
            tableCtrl.reload(esEdicion ? undefined : 1);
        } catch (err) {
            await mostrarAlerta('error', 'Error', err.message || 'Ocurrió un problema al guardar la venta.');
        } finally {
            setBusy(false);
        }
    });

    async function abrirDetalle(id) {
        if (!detBody) return;
        detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
        btnDetPdf?.classList.add('d-none');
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
            if (btnDetPdf) {
                btnDetPdf.href = `${baseUrl}/ventas/pdf?id=${v.id}`;
                btnDetPdf.classList.remove('d-none');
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
                    <td class="text-end erp-mono">${escapeHtml(formatQty(d.cantidad))}</td>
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
                    <div class="col-md-6"><strong>Fecha emisión:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_emision))}</span> · <strong>Condición:</strong> ${escapeHtml(v.condicion_pago)} · <strong>Moneda:</strong> ${escapeHtml(v.moneda)}</div>
                    <div class="col-md-6"><strong>Modo IGV:</strong> ${escapeHtml(v.modo_igv_etiqueta)}</div>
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
            `;
        } catch (err) {
            detBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(err.message || 'No se pudo cargar el detalle.')}</div>`;
        }
    }

    async function abrirEdicion(id) {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);

        try {
            const res = await apiFetch(`${baseUrl}/ventas/detalle?id=${id}`, { method: 'GET' });
            if (!res.success) {
                await mostrarAlerta('error', 'No disponible', res.message || 'No se pudo cargar la venta.');
                return;
            }
            const v = res.data.venta;
            const dets = res.data.detalles ?? [];

            document.getElementById('vnt_id').value = String(v.id);
            document.getElementById('vnt_almacen_origen_id').value = v.almacen_origen_id ? String(v.almacen_origen_id) : '';
            document.getElementById('vnt_fecha_emision').value = v.fecha_emision || hoyIso();
            document.getElementById('vnt_fecha_vencimiento').value = v.fecha_vencimiento || '';
            document.getElementById('vnt_tipo_comprobante').value = v.tipo_comprobante || 'NOTA_VENTA';
            document.getElementById('vnt_serie').value = v.serie_comprobante || '';
            document.getElementById('vnt_numero').value = v.numero_comprobante || '';
            document.getElementById('vnt_condicion_pago').value = v.condicion_pago || 'CONTADO';
            if (selectMoneda) selectMoneda.value = v.moneda || 'PEN';
            if (inputTc) {
                inputTc.value = String(v.tipo_cambio_snapshot || 1);
                inputTc.readOnly = (v.moneda || 'PEN') !== 'USD';
            }
            document.getElementById('vnt_modo_igv').value = v.modo_igv || 'INCLUYE_IGV';
            document.getElementById('vnt_observaciones').value = v.observaciones || '';

            if (clienteModalSelect && v.tercero_id) {
                const cliOpt = { value: String(v.tercero_id), text: `${v.cliente_documento || ''} — ${v.cliente_nombre}` };
                clienteModalSelect.addOption(cliOpt);
                clienteModalSelect.setValue(String(v.tercero_id), true);
            }

            if (modalTitleText) modalTitleText.textContent = `Editar Borrador — ${v.codigo_venta}`;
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
            await mostrarAlerta('error', 'Error', err.message || 'No se pudo cargar el borrador.');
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

        if (action === 'editar') {
            await abrirEdicion(id);
            return;
        }

        if (action === 'confirmar') {
            const ok = await confirmarAccion({
                title: `Confirmar ${item.codigo_venta}`,
                text: 'Al confirmar, la venta quedará inmutable y generará la salida automática de stock en Kardex. ¿Deseas continuar?',
                confirmButtonText: 'Confirmar y emitir salida',
                confirmButtonColor: '#027a48',
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/confirmar`, { method: 'POST', body: { id } });
                if (!res.success) {
                    await mostrarAlerta('warning', 'No se pudo confirmar', res.message || 'Verifica el stock disponible en el almacén.');
                    return;
                }
                mostrarToast('success', res.message || 'Venta confirmada.');
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta('error', 'Error', err.message || 'No se pudo confirmar la venta.');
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
                    body: { id, motivo: String(resSwal.value || '').trim() },
                });
                if (!res.success) {
                    await mostrarAlerta('warning', 'No se pudo anular', res.message || 'No fue posible anular la venta.');
                    return;
                }
                mostrarToast('success', res.message || 'Venta anulada.');
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta('error', 'Error', err.message || 'Error al anular la venta.');
            }
            return;
        }

        if (action === 'eliminar') {
            const ok = await confirmarAccion({
                title: `Eliminar borrador ${item.codigo_venta}`,
                text: 'El borrador se eliminará lógicamente y no afectará Kardex.',
                confirmButtonText: 'Eliminar borrador',
                confirmButtonColor: '#b42318',
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/eliminar`, { method: 'POST', body: { id } });
                if (!res.success) {
                    await mostrarAlerta('warning', 'No se pudo eliminar', res.message || 'Error al eliminar borrador.');
                    return;
                }
                mostrarToast('success', res.message || 'Borrador eliminado.');
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta('error', 'Error', err.message || 'No se pudo eliminar el borrador.');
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

    tableCtrl.reload(1);
}
