/**
 * Módulo Compras — Registro en Borrador, Confirmación con Ingreso a Kardex y Anulación.
 */
import { apiFetch } from '../core/api.js';
import { cargarAdjuntosEntidad, createAdjuntosController, renderListaAdjuntosHtml } from '../core/adjuntos.js';
import { abreviarRazonSocial, formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpComprasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiComprasTotal');
    const kpiBorradores = document.getElementById('kpiComprasBorradores');
    const kpiConfirmadas = document.getElementById('kpiComprasConfirmadas');
    const kpiMonto = document.getElementById('kpiComprasMonto');

    const tbody = document.getElementById('comprasTableBody');
    const tableWrapper = document.getElementById('comprasTableWrapper');
    const stateEl = document.getElementById('comprasTableState');
    const summaryEl = document.getElementById('comprasSummary');
    const paginationEl = document.getElementById('comprasPagination');
    const perPageSelect = document.getElementById('comprasPerPage');
    const searchInput = document.getElementById('comprasSearch');
    const filterProveedor = document.getElementById('comprasFilterProveedor');
    const filterEstado = document.getElementById('comprasFilterEstado');
    const filterDesde = document.getElementById('comprasFilterDesde');
    const filterHasta = document.getElementById('comprasFilterHasta');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosCompras');
    const btnNueva = document.getElementById('btnNuevaCompra');
    const btnExcel = document.getElementById('btnExportComprasExcel');

    // Modal Crear / Editar Borrador
    const modalEl = document.getElementById('modalCompra');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalCompraTitleText');
    const form = document.getElementById('formCompra');
    const selectProveedor = document.getElementById('cmp_tercero_id');
    const selectModoIgv = document.getElementById('cmp_modo_igv');
    const colPrecioLabel = document.getElementById('cmpColPrecioLabel');
    const lineasBody = document.getElementById('cmpLineasBody');
    const btnAgregarLinea = document.getElementById('btnAgregarLineaCompra');
    const errorBox = document.getElementById('cmpLineasErrorBox');
    const totalLineasEl = document.getElementById('cmpTotalLineas');
    const subtotalNetoEl = document.getElementById('cmpSubtotalNeto');
    const igvMontoEl = document.getElementById('cmpIgvMonto');
    const totalDocEl = document.getElementById('cmpTotalDoc');
    const btnGuardar = document.getElementById('btnGuardarCompra');

    // Modal Detalle
    const modalDetEl = document.getElementById('modalCompraDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detTitulo = document.getElementById('cmpDetTitulo');
    const detBody = document.getElementById('cmpDetBody');
    const btnDetPdf = document.getElementById('btnCompraDetPdf');
    const btnDetImprimir = document.getElementById('btnCompraDetImprimir');

    // Modal Completar Comprobante
    const modalCompEl = document.getElementById('modalCompletarComprobante');
    const modalComp = modalCompEl ? new window.bootstrap.Modal(modalCompEl) : null;
    const formComp = document.getElementById('formCompletarComprobante');
    const cmpCompTitulo = document.getElementById('cmpCompTitulo');
    const btnGuardarComp = document.getElementById('btnGuardarCompletarComp');

    const adjuntosCtrl = createAdjuntosController({
        baseUrl,
        onChanged: () => tabla.reload(),
    });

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

    function obtenerOpcionUnidadActiva(tr) {
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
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
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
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
        if (colPrecioLabel) {
            colPrecioLabel.textContent = modoIgv === 'INCLUYE_IGV'
                ? 'Precio unit. base c/IGV'
                : (modoIgv === 'MAS_IGV' ? 'Valor unit. base (neto)' : 'Costo unit. base (S/)');
        }

        let subtotalDoc = 0;
        let igvDoc = 0;
        let totalDoc = 0;
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];

        rows.forEach((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            const cant = Number(tr.querySelector('[data-cmp-field="cantidad"]')?.value || 0);
            const precio = Number(tr.querySelector('[data-cmp-field="precio_unitario"]')?.value || 0);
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
                    totalLinea = subLinea;
                }
            }

            subtotalDoc += subLinea;
            igvDoc += igvLinea;
            totalDoc += totalLinea;

            const cantBaseEl = tr.querySelector('[data-cmp-cant-base]');
            if (cantBaseEl) {
                if (!und) {
                    cantBaseEl.innerHTML = '<span class="small text-muted">—</span>';
                } else if (cant > 0) {
                    const factorSub = !und.esBase ? `<div class="small text-muted erp-mono">×${factor}</div>` : '';
                    cantBaseEl.innerHTML = `<div class="erp-mono fw-semibold text-primary">${formatQty(cantBase)} <span class="small fw-normal text-muted">${escapeHtml(abrev)}</span></div>${factorSub}`;
                } else {
                    cantBaseEl.innerHTML = `<span class="small text-muted">0 ${escapeHtml(abrev)}</span>`;
                }
            }

            const costoAbrevEl = tr.querySelector('[data-cmp-costo-abrev]');
            if (costoAbrevEl) {
                costoAbrevEl.textContent = und ? `por ${abrev}` : '';
            }

            const subEl = tr.querySelector('[data-cmp-subtotal]');
            if (subEl) subEl.textContent = formatMoneyPen(totalLinea);
        });

        if (totalLineasEl) {
            totalLineasEl.textContent = `${rows.length} ${rows.length === 1 ? 'línea' : 'líneas'}`;
        }
        if (subtotalNetoEl) subtotalNetoEl.textContent = formatMoneyPen(subtotalDoc);
        if (igvMontoEl) igvMontoEl.textContent = formatMoneyPen(igvDoc);
        if (totalDocEl) totalDocEl.textContent = formatMoneyPen(totalDoc);
    }

    async function agregarLineaCompra(prefill = null) {
        const idx = ++lineaSeq;
        const tr = document.createElement('tr');
        tr.dataset.cmpRow = String(idx);
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm" data-cmp-field="item_id" id="cmp_item_${idx}"></select>
                <div class="small text-secondary mt-1" data-cmp-item-hint></div>
            </td>
            <td>
                <select class="form-select form-select-sm" data-cmp-field="unidad_id" disabled>
                    <option value="">—</option>
                </select>
            </td>
            <td>
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-cmp-field="cantidad" value="${prefill ? escapeHtml(String(prefill.cantidad)) : ''}" placeholder="0" required>
            </td>
            <td class="text-end" data-cmp-cant-base>
                <span class="small text-muted">—</span>
            </td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm erp-mono text-end"
                       data-cmp-field="precio_unitario" value="${prefill ? Number(prefill.precio_unitario_ingresado).toFixed(4) : '0.0000'}" onfocus="this.select()">
                <div class="small text-end text-muted mt-1" data-cmp-costo-abrev></div>
            </td>
            <td class="text-end erp-mono small fw-semibold" data-cmp-subtotal>S/ 0.00</td>
            <td>
                <input type="text" maxlength="50" class="form-control form-control-sm erp-mono text-uppercase mb-1"
                       data-cmp-field="lote_codigo" value="${prefill ? escapeHtml(prefill.lote_codigo || '') : ''}" placeholder="Lote (opc.)">
                <input type="date" class="form-control form-control-sm erp-mono"
                       data-cmp-field="fecha_vencimiento" value="${prefill ? escapeHtml(prefill.fecha_vencimiento || '') : ''}" title="Vencimiento (opcional)">
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-cmp-row="true" title="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);

        const selItem = tr.querySelector('[data-cmp-field="item_id"]');
        const loteInp = tr.querySelector('[data-cmp-field="lote_codigo"]');
        const hintEl = tr.querySelector('[data-cmp-item-hint]');

        const ts = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_comprables=1`,
            placeholder: 'Buscar SKU o ítem comprable...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            onChange: (val) => {
                isDirty = true;
                const opt = ts?.options?.[val] || null;
                rowItemMeta.set(tr, opt);

                if (!opt) {
                    poblarUnidadesLinea(tr, null);
                    if (hintEl) hintEl.textContent = '';
                    recalcularTotales();
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || 'und';
                poblarUnidadesLinea(tr, opt);
                const precioInp = tr.querySelector('[data-cmp-field="precio_unitario"]');
                if (precioInp && Number(precioInp.value || 0) === 0 && Number(opt.costo_referencial || 0) > 0) {
                    precioInp.value = Number(opt.costo_referencial).toFixed(4);
                }
                if (loteInp) {
                    loteInp.placeholder = opt.controla_lote ? 'Lote * (oblig.)' : 'Lote (opc.)';
                }
                if (hintEl) {
                    hintEl.textContent = opt.sublabel || '';
                }
                recalcularTotales();
            },
        });

        if (prefill && ts && prefill.item_nombre) {
            const unidadesPrefill = Array.isArray(prefill.unidades) && prefill.unidades.length > 0
                ? prefill.unidades
                : [{
                    item_unidad_id: prefill.item_unidad_id ? Number(prefill.item_unidad_id) : null,
                    unidad_id: Number(prefill.unidad_id || 0),
                    nombre: prefill.presentacion_etiqueta || prefill.unidad_nombre || prefill.unidad_abrev || 'UND',
                    abreviatura: prefill.unidad_abrev || prefill.unidad_base_abrev || 'und',
                    factor: Number(prefill.factor_conversion || 1),
                    es_base: !prefill.item_unidad_id,
                }];
            const found = {
                value: String(prefill.item_id),
                id: Number(prefill.item_id),
                label: String(prefill.item_nombre),
                sku: String(prefill.sku || ''),
                sublabel: String(prefill.sku || ''),
                unidad_abrev: prefill.unidad_base_abrev || prefill.unidad_abrev || 'und',
                controla_lote: Boolean(prefill.controla_lote),
                unidades: unidadesPrefill,
            };
            ts.addOption(found);
            ts.setValue(String(found.value), true);
            rowItemMeta.set(tr, found);
            tr.dataset.unidadBaseAbrev = found.unidad_abrev;
            poblarUnidadesLinea(tr, found, {
                selectedItemUnidadId: prefill.item_unidad_id,
                selectedUnidadId: prefill.unidad_id,
            });
            if (loteInp) {
                loteInp.placeholder = found.controla_lote ? 'Lote * (oblig.)' : 'Lote (opc.)';
            }
            if (hintEl) hintEl.textContent = found.sublabel || '';
            recalcularTotales();
        } else if (prefill && ts) {
            try {
                const resItem = await apiFetch(`${baseUrl}/almacen/items/buscar?solo_comprables=1&q=${encodeURIComponent(prefill.sku)}&limit=10`, { method: 'GET' });
                const found = (resItem.data?.items || []).find((x) => Number(x.value) === Number(prefill.item_id));
                if (found) {
                    ts.addOption(found);
                    ts.setValue(String(found.value), true);
                    rowItemMeta.set(tr, found);
                    tr.dataset.unidadBaseAbrev = found.unidad_abrev || 'und';
                    poblarUnidadesLinea(tr, found, {
                        selectedItemUnidadId: prefill.item_unidad_id,
                        selectedUnidadId: prefill.unidad_id,
                    });
                    if (loteInp) {
                        loteInp.placeholder = found.controla_lote ? 'Lote * (oblig.)' : 'Lote (opc.)';
                    }
                    if (hintEl) hintEl.textContent = found.sublabel || '';
                    recalcularTotales();
                }
            } catch {
                // Silencioso
            }
        }
    }

    function leerLineasCompra() {
        const rows = lineasBody.querySelectorAll('tr[data-cmp-row]');
        return Array.from(rows).map((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            return {
                item_id: Number(tr.querySelector('[data-cmp-field="item_id"]')?.value || 0),
                unidad_id: und ? und.unidadId : 0,
                item_unidad_id: und ? und.itemUnidadId : null,
                cantidad: tr.querySelector('[data-cmp-field="cantidad"]')?.value ?? '',
                precio_unitario: tr.querySelector('[data-cmp-field="precio_unitario"]')?.value ?? '0',
                lote_codigo: tr.querySelector('[data-cmp-field="lote_codigo"]')?.value?.trim() ?? '',
                fecha_vencimiento: tr.querySelector('[data-cmp-field="fecha_vencimiento"]')?.value ?? '',
            };
        });
    }

    // Selectores remotos de proveedor (filtro y modal)
    createRemoteSelect(filterProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Filtrar por proveedor...',
        wrapperClass: 'erp-ts-filter-wide',
    });

    const tsModalProveedor = createRemoteSelect(selectProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Buscar proveedor por RUC o nombre...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
        onChange: () => { isDirty = true; },
    });

    selectModoIgv?.addEventListener('change', () => {
        isDirty = true;
        recalcularTotales();
    });

    btnAgregarLinea?.addEventListener('click', () => {
        agregarLineaCompra();
        isDirty = true;
        const ultimaFila = lineasBody?.lastElementChild;
        if (ultimaFila) {
            ultimaFila.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const tsControl = ultimaFila.querySelector('.ts-control input, select');
            if (tsControl && typeof tsControl.focus === 'function') {
                setTimeout(() => tsControl.focus({ preventScroll: true }), 120);
            }
        }
    });

    lineasBody?.addEventListener('input', () => {
        isDirty = true;
        recalcularTotales();
    });
    lineasBody?.addEventListener('change', () => {
        isDirty = true;
        recalcularTotales();
    });
    lineasBody?.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-remove-cmp-row="true"]');
        if (!btn) return;
        const rows = lineasBody.querySelectorAll('tr[data-cmp-row]');
        if (rows.length <= 1) {
            mostrarToast({ mensaje: 'La compra debe tener al menos una línea.', tipo: 'advertencia' });
            return;
        }
        const tr = btn.closest('tr');
        const sel = tr?.querySelector('[data-cmp-field="item_id"]');
        if (sel?.tomselect) sel.tomselect.destroy();
        tr?.remove();
        recalcularTotales();
    });

    form?.addEventListener('input', () => { isDirty = true; });
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios sin guardar en el borrador de compra. ¿Deseas descartarlos?',
            textoConfirmar: 'Descartar',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        }).then((ok) => {
            if (ok) {
                isDirty = false;
                modal?.hide();
            }
        });
    });
    window.addEventListener('erp:force-close-modals', () => { isDirty = false; });

    const tabla = createServerTable({
        endpoint: `${baseUrl}/compras/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'tercero_id', element: filterProveedor },
            { name: 'estado', element: filterEstado },
            { name: 'fecha_desde', element: filterDesde },
            { name: 'fecha_hasta', element: filterHasta },
        ],
        emptyTitle: 'Sin compras registradas',
        emptyMessage: 'Registra una compra en borrador y confírmala para generar automáticamente el ingreso al Kardex.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total_docs ?? 0);
            if (kpiBorradores) kpiBorradores.textContent = String(r.borradores ?? 0);
            if (kpiConfirmadas) kpiConfirmadas.textContent = String(r.confirmadas_mes ?? 0);
            if (kpiMonto) kpiMonto.textContent = formatMoneyPen(r.monto_mes ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const estadoCls = ESTADO_BADGE[item.estado] ?? 'erp-badge-info';
            const esBorrador = item.estado === 'BORRADOR';
            const esConfirmada = item.estado === 'CONFIRMADO';

            const btns = [
                `<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-action="ver" data-id="${id}" title="Ver detalle">${renderIcon('ver')}</button>`,
                `<a href="${baseUrl}/compras/imprimir?id=${id}" target="_blank" rel="noopener" class="btn btn-outline-secondary erp-alm-action-btn" title="Imprimir comprobante">${renderIcon('imprimir')}</a>`,
            ];
            if (perms.adjuntos_ver) {
                const adjCount = Number(item.adjuntos_count || 0);
                const adjBadge = adjCount > 0 ? `<span class="badge bg-primary ms-1">${adjCount}</span>` : '';
                btns.push(`<button type="button" class="btn btn-outline-info erp-alm-action-btn" data-action="adjuntos" data-id="${id}" title="Evidencia y adjuntos">${renderIcon('adjunto')}${adjBadge}</button>`);
            }
            if (item.estado !== 'ANULADO' && perms.completar_comprobante) {
                btns.push(`<button type="button" class="btn btn-outline-secondary erp-alm-action-btn" data-action="completar_comp" data-id="${id}" title="Completar o actualizar comprobante/guía">${renderIcon('comprobante')}</button>`);
            }
            if (esBorrador && perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-secondary erp-alm-action-btn" data-action="editar" data-id="${id}" title="Editar borrador">${renderIcon('editar')}</button>`);
            }
            if (esBorrador && perms.confirmar) {
                btns.push(`<button type="button" class="btn btn-outline-success erp-alm-action-btn" data-action="confirmar" data-id="${id}" title="Confirmar compra e ingresar a Kardex">${renderIcon('confirmar')}</button>`);
            }
            if (esConfirmada && perms.anular) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="anular" data-id="${id}" title="Anular compra (revierte Kardex)">${renderIcon('anular')}</button>`);
            }
            if (esBorrador && perms.eliminar) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar borrador">${renderIcon('eliminar')}</button>`);
            }

            const docPendiente = item.estado_documental === 'PENDIENTE_COMPROBANTE';
            const docBadge = docPendiente
                ? `<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" title="Falta completar comprobante">${renderIcon('pendiente', 'me-1')}Pend.</span>`
                : '';
            const guiaTxt = item.nro_guia_referencia
                ? `<div class="small text-muted erp-mono">Guía: ${escapeHtml(item.nro_guia_referencia)}</div>`
                : '';

            const provRaw = String(item.proveedor_nombre || '').trim();
            const provVis = abreviarRazonSocial(provRaw) || '—';
            const provTitleAttr = provRaw !== '' && provRaw !== provVis
                ? ` title="${escapeHtml(provRaw)}"`
                : '';

            return `
                <tr class="${item.estado === 'ANULADO' ? 'opacity-75' : ''}">
                    <td>
                        <div class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo_compra)}</div>
                        <div class="small text-muted">${escapeHtml(item.condicion_pago)} · <span class="${item.estado_pago === 'PAGADO' ? 'text-success fw-semibold' : 'text-warning-emphasis'}">${escapeHtml(item.estado_pago || 'PENDIENTE')}</span></div>
                    </td>
                    <td class="small erp-mono text-nowrap text-secondary">${escapeHtml(formatDateUi(item.fecha_emision))}</td>
                    <td>
                        <div class="fw-semibold text-dark small"${provTitleAttr}>${escapeHtml(provVis)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(item.proveedor_documento)}</div>
                    </td>
                    <td>
                        <div class="small">${escapeHtml(item.tipo_etiqueta)}${docBadge}</div>
                        <div class="small erp-mono text-secondary">${escapeHtml(item.comprobante_texto)}</div>
                        ${guiaTxt}
                    </td>
                    <td>
                        <div class="small fw-medium">${item.almacen_nombre ? escapeHtml(item.almacen_nombre) : '<span class="text-muted">Solo servicios</span>'}</div>
                        ${item.kardex_codigo ? `<div class="small erp-mono text-success">${renderIcon('kardex', 'me-1')}${escapeHtml(item.kardex_codigo)}</div>` : ''}
                    </td>
                    <td class="text-center erp-mono fw-semibold">${Number(item.total_items)}</td>
                    <td class="text-end erp-mono fw-bold text-dark">${formatMoneyPen(item.total)}</td>
                    <td class="text-center"><span class="badge ${estadoCls}">${escapeHtml(item.estado)}</span></td>
                    <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    function limpiarLineasModal() {
        lineasBody.querySelectorAll('[data-cmp-field="item_id"]').forEach((s) => s.tomselect?.destroy());
        lineasBody.innerHTML = '';
    }

    btnNueva?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('cmp_id').value = '';
        document.getElementById('cmp_fecha_emision').value = hoyIso();
        if (tsModalProveedor) tsModalProveedor.clear(true);
        limpiarLineasModal();
        agregarLineaCompra();
        recalcularTotales();
        if (modalTitleText) modalTitleText.textContent = 'Nueva Compra (Borrador)';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('cmp_id').value || 0);
        const esEdicion = id > 0;

        const payload = {
            id,
            tercero_id: Number(selectProveedor.value || 0),
            almacen_destino_id: Number(document.getElementById('cmp_almacen_destino_id').value || 0),
            fecha_emision: document.getElementById('cmp_fecha_emision').value,
            tipo_comprobante: document.getElementById('cmp_tipo_comprobante')?.value || '',
            serie_comprobante: (document.getElementById('cmp_serie')?.value || '').trim().toUpperCase(),
            numero_comprobante: (document.getElementById('cmp_numero')?.value || '').trim().toUpperCase(),
            nro_guia_referencia: document.getElementById('cmp_nro_guia_referencia').value.trim().toUpperCase(),
            condicion_pago: document.getElementById('cmp_condicion_pago')?.value || 'CONTADO',
            fecha_vencimiento: document.getElementById('cmp_fecha_vencimiento')?.value || '',
            marcar_pagado: false,
            modo_igv: selectModoIgv.value,
            observaciones: document.getElementById('cmp_observaciones').value.trim(),
            lineas: leerLineasCompra(),
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/compras/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                mostrarToast({ mensaje: res.message || 'No se pudo guardar el borrador.', tipo: 'error' });
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la compra.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const row = cache.get(id);
        if (!row) return;

        if (btn.dataset.action === 'ver') {
            detTitulo.textContent = `Compra ${row.codigo_compra}`;
            detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
            if (btnDetPdf) {
                btnDetPdf.href = `${baseUrl}/compras/pdf?id=${id}`;
                btnDetPdf.classList.remove('d-none');
            }
            if (btnDetImprimir) {
                btnDetImprimir.href = `${baseUrl}/compras/imprimir?id=${id}`;
                btnDetImprimir.classList.remove('d-none');
            }
            modalDet?.show();

            try {
                const res = await apiFetch(`${baseUrl}/compras/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.compra) {
                    detBody.innerHTML = `<div class="alert alert-danger small mb-0">${escapeHtml(res.message || 'No se pudo cargar la compra.')}</div>`;
                    return;
                }
                const c = res.data.compra;
                const dets = Array.isArray(res.data.detalles) ? res.data.detalles : [];
                const badgeCls = ESTADO_BADGE[c.estado] ?? 'erp-badge-info';
                const compTxt = [c.serie_comprobante, c.numero_comprobante].filter(Boolean).join('-') || '—';

                const anuladoAlert = c.estado === 'ANULADO'
                    ? `<div class="alert alert-danger small py-2 mb-3">
                           <strong>Compra ANULADA</strong> el ${escapeHtml(c.anulado_at || '')} por ${escapeHtml(c.anulado_usuario || '—')}.
                           <br>Motivo: ${escapeHtml(c.motivo_anulacion)}
                       </div>`
                    : '';

                detBody.innerHTML = `
                    ${anuladoAlert}
                    <div class="row g-3 mb-3 small">
                        <div class="col-6 col-md-3"><div class="text-muted">Código</div><div class="erp-mono fw-bold text-primary">${escapeHtml(c.codigo_compra)}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Estado</div><span class="badge ${badgeCls}">${escapeHtml(c.estado)}</span> <span class="badge bg-light text-secondary border">${escapeHtml(c.origen)}</span></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Fecha emisión</div><div class="erp-mono">${escapeHtml(formatDateUi(c.fecha_emision))}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Kardex vinculado</div><div class="erp-mono fw-semibold text-success">${escapeHtml(c.kardex_codigo || 'Pendiente (Borrador)')}</div></div>
                        <div class="col-12 col-md-6"><div class="text-muted">Proveedor</div><div class="fw-semibold" title="${escapeHtml(c.proveedor_nombre || '')}">${escapeHtml(abreviarRazonSocial(c.proveedor_nombre) || '—')} <span class="erp-mono text-secondary">(${escapeHtml(c.proveedor_documento)})</span></div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Comprobante</div><div class="erp-mono">${escapeHtml(c.tipo_etiqueta)} · ${escapeHtml(compTxt)}${c.estado_documental === 'PENDIENTE_COMPROBANTE' ? ' <span class="badge bg-warning-subtle text-warning-emphasis border">Pendiente</span>' : ''}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Almacén destino</div><div>${c.almacen_nombre ? escapeHtml(`${c.almacen_codigo} — ${c.almacen_nombre}`) : 'Solo servicios'}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Guía remisión (ref.)</div><div class="erp-mono">${escapeHtml(c.nro_guia_referencia || '—')}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Condición / IGV</div><div>${escapeHtml(c.condicion_pago)}${c.fecha_vencimiento ? ` (Vence: ${escapeHtml(formatDateUi(c.fecha_vencimiento))})` : ''} · ${escapeHtml(c.modo_igv_etiqueta)}</div></div>
                        <div class="col-12 col-md-6"><div class="text-muted">Observaciones</div><div>${escapeHtml(c.observaciones || '—')}</div></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Ítem</th>
                                    <th>Unidad</th>
                                    <th class="text-end">Cantidad</th>
                                    <th class="text-end">Cant. Base</th>
                                    <th class="text-end">Costo Base (Neto)</th>
                                    <th class="text-end">Total Línea</th>
                                    <th>Lote / Venc.</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${dets.map((d) => {
                                    const presTxt = d.presentacion_etiqueta
                                        ? `${d.unidad_nombre} — ${d.presentacion_etiqueta} (×${d.factor_conversion})`
                                        : (Number(d.factor_conversion) !== 1 ? `${d.unidad_nombre} (×${d.factor_conversion})` : d.unidad_nombre);
                                    return `
                                        <tr>
                                            <td><span class="erp-mono fw-semibold text-primary">${escapeHtml(d.sku)}</span> — ${escapeHtml(d.item_nombre)}</td>
                                            <td>${escapeHtml(presTxt)}</td>
                                            <td class="text-end erp-mono">${formatQty(d.cantidad)}</td>
                                            <td class="text-end erp-mono fw-semibold">${formatQty(d.cantidad_base)} ${escapeHtml(d.unidad_base_abrev)}</td>
                                            <td class="text-end erp-mono">${formatUnitCostPen(d.costo_unitario_base)}</td>
                                            <td class="text-end erp-mono fw-semibold">${formatMoneyPen(d.total_linea)}</td>
                                            <td class="erp-mono text-secondary">${d.lote_codigo ? `${escapeHtml(d.lote_codigo)}${d.fecha_vencimiento ? ` · ${escapeHtml(formatDateUi(d.fecha_vencimiento))}` : ''}` : '—'}</td>
                                        </tr>
                                    `;
                                }).join('')}
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <td colspan="5" class="text-end">Subtotal neto:</td>
                                    <td class="text-end erp-mono fw-semibold">${formatMoneyPen(c.subtotal_neto)}</td>
                                    <td></td>
                                </tr>
                                <tr class="table-light">
                                    <td colspan="5" class="text-end">IGV (18%):</td>
                                    <td class="text-end erp-mono fw-semibold">${formatMoneyPen(c.igv_monto)}</td>
                                    <td></td>
                                </tr>
                                <tr class="table-light fw-bold">
                                    <td colspan="5" class="text-end">Total (PEN):</td>
                                    <td class="text-end erp-mono text-primary">${formatMoneyPen(c.total)}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="mt-3 pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 class="h6 fw-bold mb-0">${renderIcon('adjunto', 'me-1 text-primary')}Evidencia / Documentos Adjuntos</h3>
                        </div>
                        <div id="cmpDetAdjuntosBox" class="small text-secondary">Cargando adjuntos...</div>
                    </div>
                `;

                const adjBox = document.getElementById('cmpDetAdjuntosBox');
                if (adjBox && perms.adjuntos_ver) {
                    cargarAdjuntosEntidad('COMPRA', c.id, baseUrl).then((rAdj) => {
                        adjBox.innerHTML = rAdj.success
                            ? renderListaAdjuntosHtml(rAdj.data?.items ?? [], baseUrl, { allowDelete: false })
                            : escapeHtml(rAdj.message || 'No se pudieron cargar los adjuntos.');
                    }).catch(() => {
                        adjBox.textContent = 'No se pudieron cargar los adjuntos.';
                    });
                } else if (adjBox) {
                    adjBox.textContent = 'Sin permiso para visualizar adjuntos.';
                }
            } catch {
                detBody.innerHTML = '<div class="alert alert-danger small mb-0">Error de conexión al cargar la compra.</div>';
            }
            return;
        }

        if (btn.dataset.action === 'adjuntos') {
            adjuntosCtrl?.open('COMPRA', id, row.codigo_compra);
            return;
        }

        if (btn.dataset.action === 'completar_comp') {
            formComp?.reset();
            formComp?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
            formComp?.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
            document.getElementById('cmp_comp_id').value = String(id);
            document.getElementById('cmp_comp_tipo').value = row.tipo_comprobante || '';
            const compParts = (row.comprobante_texto && row.comprobante_texto !== '—') ? row.comprobante_texto.split('-') : [];
            document.getElementById('cmp_comp_serie').value = compParts[0] || '';
            document.getElementById('cmp_comp_numero').value = compParts.slice(1).join('-') || '';
            document.getElementById('cmp_comp_guia').value = row.nro_guia_referencia || '';
            if (cmpCompTitulo) cmpCompTitulo.textContent = `Completar Comprobante — ${row.codigo_compra}`;
            modalComp?.show();
            return;
        }

        if (btn.dataset.action === 'editar') {
            try {
                const res = await apiFetch(`${baseUrl}/compras/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.compra) {
                    mostrarToast({ mensaje: res.message || 'No se pudo cargar el borrador.', tipo: 'error' });
                    return;
                }
                const c = res.data.compra;
                const dets = Array.isArray(res.data.detalles) ? res.data.detalles : [];

                form.reset();
                clearErrors();
                document.getElementById('cmp_id').value = String(c.id);
                document.getElementById('cmp_almacen_destino_id').value = c.almacen_destino_id ? String(c.almacen_destino_id) : '';
                document.getElementById('cmp_fecha_emision').value = c.fecha_emision;
                if (document.getElementById('cmp_tipo_comprobante')) document.getElementById('cmp_tipo_comprobante').value = c.tipo_comprobante || '';
                if (document.getElementById('cmp_serie')) document.getElementById('cmp_serie').value = c.serie_comprobante || '';
                if (document.getElementById('cmp_numero')) document.getElementById('cmp_numero').value = c.numero_comprobante || '';
                document.getElementById('cmp_nro_guia_referencia').value = c.nro_guia_referencia || '';
                if (document.getElementById('cmp_condicion_pago')) document.getElementById('cmp_condicion_pago').value = c.condicion_pago;
                if (document.getElementById('cmp_fecha_vencimiento')) document.getElementById('cmp_fecha_vencimiento').value = c.fecha_vencimiento || '';
                if (selectModoIgv) selectModoIgv.value = c.modo_igv;
                document.getElementById('cmp_observaciones').value = c.observaciones || '';

                if (tsModalProveedor) {
                    tsModalProveedor.clear(true);
                    tsModalProveedor.addOption({
                        value: String(c.tercero_id),
                        label: c.proveedor_nombre,
                        sublabel: c.proveedor_documento,
                    });
                    tsModalProveedor.setValue(String(c.tercero_id), true);
                }

                limpiarLineasModal();
                for (const d of dets) {
                    await agregarLineaCompra(d);
                }
                recalcularTotales();
                if (modalTitleText) modalTitleText.textContent = `Editar Borrador — ${c.codigo_compra}`;
                isDirty = false;
                modal?.show();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al cargar el borrador.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'confirmar') {
            const ok = await confirmarAccion({
                titulo: `¿Confirmar compra ${row.codigo_compra}?`,
                texto: 'Al confirmar, la compra quedará inmutable y generará automáticamente la ENTRADA en el Kardex con el costo neto sin IGV.',
                textoConfirmar: 'Sí, confirmar e ingresar',
                icono: 'question',
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/compras/confirmar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'No se pudo confirmar', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al confirmar.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'anular') {
            if (typeof window.Swal === 'undefined') return;
            const resSwal = await window.Swal.fire({
                title: `¿Anular compra ${row.codigo_compra}?`,
                text: 'Se revertirá automáticamente el ingreso en Kardex (validando que el almacén no quede con stock negativo).',
                icon: 'warning',
                input: 'text',
                inputLabel: 'Motivo de anulación (obligatorio)',
                inputPlaceholder: 'Ej. Comprobante emitido con error de proveedor',
                showCancelButton: true,
                confirmButtonText: 'Sí, anular compra',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                buttonsStyling: false,
                customClass: {
                    popup: 'erp-swal-popup',
                    title: 'erp-swal-title',
                    htmlContainer: 'erp-swal-html',
                    actions: 'erp-swal-actions',
                    confirmButton: 'btn btn-danger px-4',
                    cancelButton: 'btn btn-outline-secondary px-4',
                },
                inputValidator: (value) => {
                    if (!value || value.trim().length < 5) {
                        return 'Ingresa un motivo claro (mínimo 5 caracteres).';
                    }
                    return null;
                },
            });
            if (!resSwal.isConfirmed) return;

            try {
                const res = await apiFetch(`${baseUrl}/compras/anular`, {
                    method: 'POST',
                    bodyJson: { id, motivo: String(resSwal.value ?? '').trim() },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'No se pudo anular', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al anular.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: `¿Eliminar borrador ${row.codigo_compra}?`,
                texto: 'El borrador será retirado mediante borrado lógico auditable.',
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/compras/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar.', tipo: 'error' });
            }
        }
    });

    btnExcel?.addEventListener('click', () => {
        const p = new URLSearchParams();
        const q = searchInput?.value?.trim() ?? '';
        if (q) p.set('q', q);
        if (filterProveedor?.value) p.set('tercero_id', filterProveedor.value);
        if (filterEstado?.value) p.set('estado', filterEstado.value);
        if (filterDesde?.value) p.set('fecha_desde', filterDesde.value);
        if (filterHasta?.value) p.set('fecha_hasta', filterHasta.value);
        const qs = p.toString();
        window.location.href = `${baseUrl}/compras/excel${qs ? `?${qs}` : ''}`;
    });

    formComp?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        formComp.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        formComp.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });

        const payload = {
            id: Number(document.getElementById('cmp_comp_id')?.value || 0),
            tipo_comprobante: document.getElementById('cmp_comp_tipo')?.value || '',
            serie_comprobante: (document.getElementById('cmp_comp_serie')?.value || '').trim().toUpperCase(),
            numero_comprobante: (document.getElementById('cmp_comp_numero')?.value || '').trim().toUpperCase(),
            nro_guia_referencia: (document.getElementById('cmp_comp_guia')?.value || '').trim().toUpperCase(),
        };

        if (btnGuardarComp) btnGuardarComp.disabled = true;
        try {
            const res = await apiFetch(`${baseUrl}/compras/completar-comprobante`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                if (res.errors && typeof res.errors === 'object') {
                    for (const [k, msg] of Object.entries(res.errors)) {
                        const inp = formComp.querySelector(`[name="${k}"]`);
                        if (inp) inp.classList.add('is-invalid');
                        const fb = formComp.querySelector(`[data-error-for="${k}"]`);
                        if (fb) fb.textContent = String(msg);
                    }
                }
                mostrarToast({ mensaje: res.message || 'No se pudo actualizar el comprobante.', tipo: 'error' });
                return;
            }
            modalComp?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al actualizar comprobante.', tipo: 'error' });
        } finally {
            if (btnGuardarComp) btnGuardarComp.disabled = false;
        }
    });

    tabla.load();
}
