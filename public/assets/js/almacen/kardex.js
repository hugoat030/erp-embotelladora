/**
 * Módulo Almacén — Kardex Transaccional Multi-Ítem Atómico.
 */
import { apiFetch } from '../core/api.js';
import { formatDateTimeUi, formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, createSearchSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpKardexApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiHoy = document.getElementById('kpiKardexHoy');
    const kpiTotal = document.getElementById('kpiKardexTotal');
    const kpiEntradas = document.getElementById('kpiKardexEntradas');
    const kpiSalidas = document.getElementById('kpiKardexSalidas');
    const kpiAnulados = document.getElementById('kpiKardexAnulados');

    const tbody = document.getElementById('kardexTableBody');
    const tableWrapper = document.getElementById('kardexTableWrapper');
    const stateEl = document.getElementById('kardexTableState');
    const summaryEl = document.getElementById('kardexSummary');
    const paginationEl = document.getElementById('kardexPagination');
    const perPageSelect = document.getElementById('kardexPerPage');
    const searchInput = document.getElementById('kardexSearch');
    const filterTipo = document.getElementById('kardexFilterTipo');
    const filterAlmacen = document.getElementById('kardexFilterAlmacen');
    const filterItem = document.getElementById('kardexFilterItem');
    const filterDesde = document.getElementById('kardexFilterDesde');
    const filterHasta = document.getElementById('kardexFilterHasta');
    const filterEstado = document.getElementById('kardexFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosKardex');
    const btnNuevo = document.getElementById('btnNuevoKardex');
    const btnExcel = document.getElementById('btnExportKardexExcel');
    const btnPdf = document.getElementById('btnExportKardexPdf');

    // Modal Nuevo Movimiento
    const modalEl = document.getElementById('modalKardexNuevo');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalKardexNuevoTitleText');
    const form = document.getElementById('formKardexNuevo');
    const selectTipoOp = document.getElementById('kx_tipo_operacion');
    const colOrigen = document.getElementById('kxColAlmacenOrigen');
    const colDestino = document.getElementById('kxColAlmacenDestino');
    const selectAlmOrigen = document.getElementById('kx_almacen_origen_id');
    const selectAlmDestino = document.getElementById('kx_almacen_destino_id');
    const selectTercero = document.getElementById('kx_tercero_id');
    const lineasBody = document.getElementById('kxLineasBody');
    const btnAgregarLinea = document.getElementById('btnAgregarLineaKardex');
    const errorBox = document.getElementById('kxLineasErrorBox');
    const totalLineasEl = document.getElementById('kxTotalLineas');
    const totalEstimadoEl = document.getElementById('kxTotalEstimado');
    const btnGuardar = document.getElementById('btnGuardarKardex');

    // Modal Detalle
    const modalDetEl = document.getElementById('modalKardexDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detTitulo = document.getElementById('kxDetTitulo');
    const detBody = document.getElementById('kxDetBody');

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
    });

    let isDirty = false;
    let lineaSeq = 0;
    const rowItemMeta = new WeakMap();

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function ahoraDatetimeLocal() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    }

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
        if (errorBox) errorBox.textContent = '';
    }

    function applyErrors(errors) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            if (k === 'lineas' && errorBox) {
                errorBox.innerHTML = `<span class="text-danger fw-semibold">${renderIcon('error', 'me-1')}${escapeHtml(msg)}</span>`;
                continue;
            }
            const inp = form.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = form.querySelector(`[data-error-for="${k}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setBusy(busy) {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Procesando...</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function esOperacionEntrada() {
        const t = selectTipoOp?.value ?? '';
        return t === 'ENTRADA' || t === 'AJUSTE_POSITIVO';
    }

    function actualizarVisibilidadAlmacenes() {
        const t = selectTipoOp?.value ?? 'ENTRADA';
        const usaOrigen = t === 'SALIDA' || t === 'TRANSFERENCIA' || t === 'AJUSTE_NEGATIVO';
        const usaDestino = t === 'ENTRADA' || t === 'TRANSFERENCIA' || t === 'AJUSTE_POSITIVO';
        const esAjuste = t === 'AJUSTE_POSITIVO' || t === 'AJUSTE_NEGATIVO';

        colOrigen?.classList.toggle('d-none', !usaOrigen);
        colDestino?.classList.toggle('d-none', !usaDestino);

        const subtipoEl = document.getElementById('kx_subtipo');
        const subtipoReq = document.getElementById('kxSubtipoReq');
        if (subtipoEl) subtipoEl.required = esAjuste;
        if (subtipoReq) subtipoReq.classList.toggle('d-none', !esAjuste);

        // En salidas/transferencias el costo unitario base lo fija el promedio ponderado
        lineasBody?.querySelectorAll('tr[data-kx-row]').forEach((tr) => {
            const costoInput = tr.querySelector('[data-kx-field="costo_unitario"]');
            if (costoInput) {
                costoInput.readOnly = !esOperacionEntrada();
                if (!esOperacionEntrada()) {
                    costoInput.placeholder = 'Auto (Prom.)';
                }
            }
            if (esOperacionEntrada()) {
                aplicarCostoSugeridoUnidad(tr, { force: false });
            }
            refrescarStockDisponibleLinea(tr);
        });
        recalcularTotales();
    }

    async function refrescarStockDisponibleLinea(tr) {
        const badgeEl = tr.querySelector('[data-kx-stock-badge]');
        if (!badgeEl) return;

        const itemId = Number(tr.querySelector('[data-kx-field="item_id"]')?.value || 0);
        const almId = Number(esOperacionEntrada() ? (selectAlmDestino?.value || 0) : (selectAlmOrigen?.value || 0));

        if (!itemId || !almId) {
            badgeEl.textContent = '';
            return;
        }

        try {
            const res = await apiFetch(`${baseUrl}/almacen/stock/saldo?almacen_id=${almId}&item_id=${itemId}`, { method: 'GET' });
            if (!res.ok) return;
            const st = Number(res.data?.stock_actual ?? 0);
            const cp = Number(res.data?.costo_promedio ?? 0);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            badgeEl.innerHTML = `Disp: <strong class="erp-mono">${formatQty(st)} ${escapeHtml(abrev)}</strong> · Prom: <span class="erp-mono">${formatUnitCostPen(cp)}</span>`;

            if (!esOperacionEntrada()) {
                const costoInp = tr.querySelector('[data-kx-field="costo_unitario"]');
                if (costoInp) {
                    costoInp.value = cp.toFixed(4);
                    recalcularTotales();
                }

                // Si el ítem controla lote, sugerir lotes activos en orden FEFO
                const itemOpt = rowItemMeta.get(tr);
                if (itemOpt?.controla_lote) {
                    const resLot = await apiFetch(`${baseUrl}/almacen/stock/lotes-item?almacen_id=${almId}&item_id=${itemId}`, { method: 'GET' });
                    const lotes = resLot.ok && Array.isArray(resLot.data?.lotes) ? resLot.data.lotes : [];
                    if (lotes.length > 0) {
                        const chips = lotes.slice(0, 3).map((l) => {
                            const cls = l.vencido ? 'btn-outline-danger' : 'btn-outline-secondary';
                            const vStr = l.fecha_vencimiento ? ` · ${formatDateUi(l.fecha_vencimiento)}` : '';
                            return `<button type="button" class="btn btn-sm ${cls} py-0 px-1 me-1 mt-1 erp-mono" style="font-size: 0.7rem;" data-pick-lote="${escapeHtml(l.lote_codigo)}" data-pick-venc="${escapeHtml(l.fecha_vencimiento || '')}" title="Usar lote FEFO (${formatQty(l.stock_actual)} ${escapeHtml(abrev)})">${escapeHtml(l.lote_codigo)}${escapeHtml(vStr)} (${formatQty(l.stock_actual)})</button>`;
                        }).join('');
                        badgeEl.innerHTML += `<div class="mt-1"><span class="text-muted">FEFO:</span> ${chips}</div>`;
                    }
                }
            }
        } catch {
            // Silencioso
        }
    }

    function obtenerOpcionUnidadActiva(tr) {
        const selUnd = tr.querySelector('[data-kx-field="unidad_id"]');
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

    function poblarUnidadesLinea(tr, itemOpt) {
        const selUnd = tr.querySelector('[data-kx-field="unidad_id"]');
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

        selUnd.disabled = false;
    }

    function aplicarCostoSugeridoUnidad(tr, { force = false } = {}) {
        if (!esOperacionEntrada()) return;
        const costoInp = tr.querySelector('[data-kx-field="costo_unitario"]');
        const itemOpt = rowItemMeta.get(tr);
        if (!costoInp || !itemOpt) return;

        const costoRefBase = Number(itemOpt.costo_referencial || 0);
        if (force || tr.dataset.costoManual !== '1') {
            costoInp.value = costoRefBase.toFixed(4);
            tr.dataset.costoManual = '0';
        }
    }

    function recalcularTotales() {
        let total = 0;
        const rows = lineasBody?.querySelectorAll('tr[data-kx-row]') ?? [];
        rows.forEach((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            const cant = Number(tr.querySelector('[data-kx-field="cantidad"]')?.value || 0);
            const costoBase = Number(tr.querySelector('[data-kx-field="costo_unitario"]')?.value || 0);
            const factor = und?.factor || 1;
            const cantBase = cant > 0 ? cant * factor : 0;
            const sub = Number.isFinite(cantBase * costoBase) ? cantBase * costoBase : 0;
            total += sub;

            const cantBaseEl = tr.querySelector('[data-kx-cant-base]');
            if (cantBaseEl) {
                if (!und) {
                    cantBaseEl.innerHTML = '<span class="small text-muted">—</span>';
                } else if (cant > 0) {
                    const factorSub = !und.esBase
                        ? `<div class="small text-muted erp-mono">×${factor}</div>`
                        : '';
                    cantBaseEl.innerHTML = `<div class="erp-mono fw-semibold text-primary">${formatQty(cantBase)} <span class="small fw-normal text-muted">${escapeHtml(abrev)}</span></div>${factorSub}`;
                } else if (!und.esBase) {
                    cantBaseEl.innerHTML = `<div class="small text-muted erp-mono">1 = ${formatQty(factor)} ${escapeHtml(abrev)}</div>`;
                } else {
                    cantBaseEl.innerHTML = `<span class="small text-muted">0 ${escapeHtml(abrev)}</span>`;
                }
            }

            const costoAbrevEl = tr.querySelector('[data-kx-costo-abrev]');
            if (costoAbrevEl) {
                costoAbrevEl.textContent = und ? `por ${abrev}` : '';
            }

            const subEl = tr.querySelector('[data-kx-subtotal]');
            if (subEl) subEl.textContent = formatMoneyPen(sub);
        });
        if (totalLineasEl) {
            totalLineasEl.textContent = `${rows.length} ${rows.length === 1 ? 'línea' : 'líneas'}`;
        }
        if (totalEstimadoEl) totalEstimadoEl.textContent = formatMoneyPen(total);
    }

    function agregarLineaKardex() {
        const idx = ++lineaSeq;
        const tr = document.createElement('tr');
        tr.dataset.kxRow = String(idx);
        tr.dataset.costoManual = '0';
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm" data-kx-field="item_id" id="kx_item_${idx}"></select>
                <div class="small text-secondary mt-1" data-kx-stock-badge></div>
            </td>
            <td>
                <select class="form-select form-select-sm" data-kx-field="unidad_id" disabled>
                    <option value="">—</option>
                </select>
            </td>
            <td>
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-kx-field="cantidad" placeholder="0" required>
            </td>
            <td class="text-end" data-kx-cant-base>
                <span class="small text-muted">—</span>
            </td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm erp-mono text-end"
                       data-kx-field="costo_unitario" value="0.0000" ${!esOperacionEntrada() ? 'readonly' : ''}>
                <div class="small text-end text-muted mt-1" data-kx-costo-abrev></div>
            </td>
            <td class="text-end erp-mono small fw-semibold" data-kx-subtotal>S/ 0.00</td>
            <td>
                <input type="text" maxlength="50" class="form-control form-control-sm erp-mono text-uppercase mb-1"
                       data-kx-field="lote_codigo" placeholder="Lote (opc.)">
                <input type="date" class="form-control form-control-sm erp-mono"
                       data-kx-field="fecha_vencimiento" title="Vencimiento (opcional)">
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-kx-row="true" title="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);

        const selItem = tr.querySelector('[data-kx-field="item_id"]');
        const loteInp = tr.querySelector('[data-kx-field="lote_codigo"]');

        const ts = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_stock=1`,
            placeholder: 'Buscar SKU o ítem...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: modalEl,
            onChange: (val) => {
                isDirty = true;
                const opt = ts?.options?.[val] || null;
                rowItemMeta.set(tr, opt);
                tr.dataset.costoManual = '0';

                if (!opt) {
                    poblarUnidadesLinea(tr, null);
                    recalcularTotales();
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || 'und';
                poblarUnidadesLinea(tr, opt);
                aplicarCostoSugeridoUnidad(tr, { force: true });

                if (loteInp) {
                    loteInp.placeholder = opt.controla_lote ? 'Lote * (oblig.)' : 'Lote (opc.)';
                }
                refrescarStockDisponibleLinea(tr);
                recalcularTotales();
            },
        });
    }

    function leerLineasKardex() {
        const rows = lineasBody.querySelectorAll('tr[data-kx-row]');
        return Array.from(rows).map((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            return {
                item_id: Number(tr.querySelector('[data-kx-field="item_id"]')?.value || 0),
                unidad_id: und ? und.unidadId : 0,
                item_unidad_id: und ? und.itemUnidadId : null,
                cantidad: tr.querySelector('[data-kx-field="cantidad"]')?.value ?? '',
                costo_unitario: tr.querySelector('[data-kx-field="costo_unitario"]')?.value ?? '0',
                lote_codigo: tr.querySelector('[data-kx-field="lote_codigo"]')?.value?.trim() ?? '',
                fecha_vencimiento: tr.querySelector('[data-kx-field="fecha_vencimiento"]')?.value ?? '',
            };
        });
    }

    // Selectores escalables
    createSearchSelect(filterAlmacen, { placeholder: 'Todos los almacenes', wrapperClass: 'erp-ts-filter' });
    createRemoteSelect(filterItem, {
        endpoint: `${baseUrl}/almacen/items/buscar`,
        placeholder: 'Filtrar por ítem...',
        wrapperClass: 'erp-ts-filter-wide',
    });
    createRemoteSelect(selectTercero, {
        endpoint: `${baseUrl}/directorio/terceros/buscar`,
        placeholder: 'Buscar proveedor, cliente o distribuidor...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: modalEl,
        onChange: () => {
            isDirty = true;
        },
    });

    selectTipoOp?.addEventListener('change', actualizarVisibilidadAlmacenes);
    selectAlmOrigen?.addEventListener('change', () => {
        lineasBody.querySelectorAll('tr[data-kx-row]').forEach(refrescarStockDisponibleLinea);
    });
    selectAlmDestino?.addEventListener('change', () => {
        lineasBody.querySelectorAll('tr[data-kx-row]').forEach(refrescarStockDisponibleLinea);
    });

    btnAgregarLinea?.addEventListener('click', () => {
        agregarLineaKardex();
        isDirty = true;
    });

    lineasBody?.addEventListener('input', (e) => {
        isDirty = true;
        const tr = e.target.closest('tr[data-kx-row]');
        if (tr && e.target.matches('[data-kx-field="costo_unitario"]')) {
            tr.dataset.costoManual = '1';
        }
        recalcularTotales();
    });
    lineasBody?.addEventListener('change', (e) => {
        isDirty = true;
        recalcularTotales();
    });
    lineasBody?.addEventListener('click', (e) => {
        const pickLote = e.target.closest('button[data-pick-lote]');
        if (pickLote) {
            const tr = pickLote.closest('tr[data-kx-row]');
            if (tr) {
                const loteInp = tr.querySelector('[data-kx-field="lote_codigo"]');
                const vencInp = tr.querySelector('[data-kx-field="fecha_vencimiento"]');
                if (loteInp) loteInp.value = pickLote.dataset.pickLote || '';
                if (vencInp && pickLote.dataset.pickVenc) vencInp.value = pickLote.dataset.pickVenc;
                isDirty = true;
            }
            return;
        }
        const btn = e.target.closest('button[data-remove-kx-row="true"]');
        if (!btn) return;
        const rows = lineasBody.querySelectorAll('tr[data-kx-row]');
        if (rows.length <= 1) {
            mostrarToast({ mensaje: 'El documento debe tener al menos una línea.', tipo: 'advertencia' });
            return;
        }
        const tr = btn.closest('tr');
        const sel = tr?.querySelector('[data-kx-field="item_id"]');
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
            texto: 'Tienes un movimiento de Kardex sin confirmar. ¿Deseas descartarlo?',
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
        endpoint: `${baseUrl}/almacen/kardex/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'tipo_operacion', element: filterTipo },
            { name: 'almacen_id', element: filterAlmacen },
            { name: 'item_id', element: filterItem },
            { name: 'fecha_desde', element: filterDesde },
            { name: 'fecha_hasta', element: filterHasta },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin movimientos de Kardex',
        emptyMessage: 'Registra entradas, salidas, transferencias o ajustes justificados para iniciar el historial.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiHoy) kpiHoy.textContent = String(r.hoy ?? 0);
            if (kpiTotal) kpiTotal.textContent = `${Number(r.total_docs ?? 0)} documentos totales`;
            if (kpiEntradas) kpiEntradas.textContent = String(r.entradas_mes ?? 0);
            if (kpiSalidas) kpiSalidas.textContent = String(r.salidas_mes ?? 0);
            if (kpiAnulados) kpiAnulados.textContent = String(r.anulados ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const badgeTipoCls = BADGE_MAP[item.tipo_badge] ?? 'erp-badge-info';
            const estadoCls = item.estado === 'CONFIRMADO'
                ? 'erp-badge-success'
                : (item.estado === 'ANULADO' ? 'erp-badge-danger' : 'erp-badge-warning');

            let almHtml = '';
            if (item.almacen_origen_nombre && item.almacen_destino_nombre) {
                almHtml = `<div class="small">${escapeHtml(item.almacen_origen_codigo)} → ${escapeHtml(item.almacen_destino_codigo)}</div>
                           <div class="small text-muted">${escapeHtml(item.almacen_origen_nombre)} → ${escapeHtml(item.almacen_destino_nombre)}</div>`;
            } else if (item.almacen_destino_nombre) {
                almHtml = `<div class="small fw-medium">${escapeHtml(item.almacen_destino_nombre)}</div>
                           <div class="small erp-mono text-muted">${escapeHtml(item.almacen_destino_codigo)}</div>`;
            } else {
                almHtml = `<div class="small fw-medium">${escapeHtml(item.almacen_origen_nombre)}</div>
                           <div class="small erp-mono text-muted">${escapeHtml(item.almacen_origen_codigo)}</div>`;
            }

            const btns = [
                `<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-action="ver" data-id="${id}" title="Ver detalle del documento">${renderIcon('ver')}</button>`,
            ];
            if (perms.anular && item.puede_anular) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="anular" data-id="${id}" title="Anular documento (genera contra-movimiento)">${renderIcon('anular')}</button>`);
            }

            return `
                <tr class="${item.estado === 'ANULADO' ? 'opacity-75' : ''}">
                    <td>
                        <div class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo_documento)}</div>
                        ${item.documento_referencia ? `<div class="small erp-mono text-muted">Ref: ${escapeHtml(item.documento_referencia)}</div>` : ''}
                    </td>
                    <td class="small erp-mono text-nowrap text-secondary">${escapeHtml(formatDateTimeUi(item.fecha_movimiento))}</td>
                    <td>
                        <span class="badge ${badgeTipoCls}">${renderIcon(item.tipo_icono, 'me-1')}${escapeHtml(item.tipo_etiqueta)}</span>
                        ${item.documento_anulado_codigo ? `<div class="small erp-mono text-danger mt-1">Revierte ${escapeHtml(item.documento_anulado_codigo)}</div>` : ''}
                    </td>
                    <td>${almHtml}</td>
                    <td>
                        <div class="small text-dark">${escapeHtml(item.motivo)}</div>
                        ${item.tercero_nombre ? `<div class="small text-secondary">${renderIcon('terceros', 'me-1')}${escapeHtml(item.tercero_nombre)}</div>` : ''}
                    </td>
                    <td class="text-center erp-mono fw-semibold">${Number(item.total_items)}</td>
                    <td class="text-end erp-mono fw-semibold text-dark">${formatMoneyPen(item.costo_total)}</td>
                    <td class="text-center"><span class="badge ${estadoCls}">${escapeHtml(item.estado)}</span></td>
                    <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    function abrirModalMovimiento() {
        form.reset();
        clearErrors();
        document.getElementById('kx_fecha_movimiento').value = ahoraDatetimeLocal();
        if (selectTercero?.tomselect) selectTercero.tomselect.clear(true);
        // Limpiar líneas previas
        lineasBody.querySelectorAll('[data-kx-field="item_id"]').forEach((s) => s.tomselect?.destroy());
        lineasBody.innerHTML = '';

        const motivoInp = document.getElementById('kx_motivo');
        if (modalTitleText) modalTitleText.textContent = 'Registrar Movimiento de Kardex';
        if (motivoInp) motivoInp.placeholder = 'Ej. Ingreso de preformas 24g según guía de proveedor';

        actualizarVisibilidadAlmacenes();
        agregarLineaKardex();
        recalcularTotales();
        isDirty = false;
        modal?.show();
    }

    btnNuevo?.addEventListener('click', abrirModalMovimiento);

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();

        const payload = {
            tipo_operacion: selectTipoOp.value,
            subtipo: document.getElementById('kx_subtipo').value,
            fecha_movimiento: document.getElementById('kx_fecha_movimiento').value,
            almacen_origen_id: Number(selectAlmOrigen.value || 0),
            almacen_destino_id: Number(selectAlmDestino.value || 0),
            tercero_id: Number(selectTercero.value || 0),
            documento_referencia: document.getElementById('kx_documento_referencia').value.trim(),
            motivo: document.getElementById('kx_motivo').value.trim(),
            observaciones: document.getElementById('kx_observaciones').value.trim(),
            lineas: leerLineasKardex(),
        };

        setBusy(true);
        try {
            const res = await apiFetch(`${baseUrl}/almacen/kardex/registrar`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                mostrarToast({ mensaje: res.message || 'No se pudo registrar el movimiento.', tipo: 'error' });
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al confirmar el movimiento.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const docRow = cache.get(id);
        if (!docRow) return;

        if (btn.dataset.action === 'ver') {
            detTitulo.textContent = `Documento ${docRow.codigo_documento}`;
            detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
            modalDet?.show();

            try {
                const res = await apiFetch(`${baseUrl}/almacen/kardex/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.documento) {
                    detBody.innerHTML = `<div class="alert alert-danger small mb-0">${escapeHtml(res.message || 'No se pudo cargar el detalle.')}</div>`;
                    return;
                }
                const d = res.data.documento;
                const lineas = Array.isArray(res.data.lineas) ? res.data.lineas : [];
                const badgeTipoCls = BADGE_MAP[d.tipo_badge] ?? 'erp-badge-info';
                const estadoCls = d.estado === 'CONFIRMADO' ? 'erp-badge-success' : 'erp-badge-danger';

                const anuladoAlert = d.estado === 'ANULADO'
                    ? `<div class="alert alert-danger small py-2 mb-3">
                           <strong>Documento ANULADO</strong> el ${escapeHtml(formatDateTimeUi(d.anulado_at))} por ${escapeHtml(d.anulado_usuario || '—')}.
                           <br>Motivo: ${escapeHtml(d.motivo_anulacion)}
                       </div>`
                    : '';

                detBody.innerHTML = `
                    ${anuladoAlert}
                    <div class="row g-3 mb-3 small">
                        <div class="col-6 col-md-3"><div class="text-muted">Código</div><div class="erp-mono fw-bold text-primary">${escapeHtml(d.codigo_documento)}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Tipo / Estado</div><span class="badge ${badgeTipoCls} me-1">${escapeHtml(d.tipo_etiqueta)}</span><span class="badge ${estadoCls}">${escapeHtml(d.estado)}</span></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Fecha movimiento</div><div class="erp-mono">${escapeHtml(formatDateTimeUi(d.fecha_movimiento))}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Registrado por</div><div>${escapeHtml(d.actor_nombre || d.actor_usuario || '—')} <span class="badge bg-light text-secondary border">${escapeHtml(d.origen)}</span></div></div>
                        ${d.almacen_origen_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Almacén origen</div><div class="fw-semibold">${escapeHtml(d.almacen_origen_nombre)}</div></div>` : ''}
                        ${d.almacen_destino_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Almacén destino</div><div class="fw-semibold">${escapeHtml(d.almacen_destino_nombre)}</div></div>` : ''}
                        ${d.tercero_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Tercero</div><div class="fw-semibold">${escapeHtml(d.tercero_nombre)}</div></div>` : ''}
                        <div class="col-12 col-md-8"><div class="text-muted">Motivo</div><div class="fw-medium text-dark">${escapeHtml(d.motivo)}</div></div>
                        <div class="col-12 col-md-4"><div class="text-muted">Doc. Referencia</div><div class="erp-mono">${escapeHtml(d.documento_referencia || '—')}</div></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Almacén</th>
                                    <th>Ítem</th>
                                    <th class="text-center">Sentido</th>
                                    <th class="text-end">Ingresado</th>
                                    <th class="text-end">Cant. Base</th>
                                    <th class="text-end">Saldo Ant → Post</th>
                                    <th class="text-end">Costo Unit.</th>
                                    <th class="text-end">Total</th>
                                    <th>Lote / Venc.</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${lineas.map((l) => {
                                    const orig = String(l.conversion_origen || 'BASE');
                                    const factorReal = Number(l.factor_conversion || 1);
                                    const factorTeor = l.factor_teorico !== null && l.factor_teorico !== undefined ? Number(l.factor_teorico) : null;
                                    const convBadges = [];
                                    if (orig === 'PROVEEDOR') convBadges.push('<span class="badge erp-badge-info">Prov.</span>');
                                    if (orig === 'MANUAL_VARIABLE') convBadges.push('<span class="badge erp-badge-warning">Real/Var.</span>');
                                    const factorInfo = factorReal !== 1 || orig !== 'BASE'
                                        ? `<div class="small text-muted erp-mono">×${factorReal.toFixed(4)}${factorTeor !== null && Math.abs(factorTeor - factorReal) > 0.0001 ? ` (teór. ×${factorTeor.toFixed(4)})` : ''} ${convBadges.join(' ')}</div>`
                                        : '';
                                    return `
                                    <tr>
                                        <td class="erp-mono">${escapeHtml(l.almacen_codigo)}</td>
                                        <td><span class="erp-mono fw-semibold text-primary">${escapeHtml(l.sku)}</span> — ${escapeHtml(l.item_nombre)}</td>
                                        <td class="text-center">
                                            <span class="badge ${l.sentido === 'ENTRADA' ? 'erp-badge-success' : 'erp-badge-danger'}">${escapeHtml(l.sentido)}</span>
                                        </td>
                                        <td class="text-end erp-mono">
                                            <div>${formatQty(l.cantidad_ingresada)} ${escapeHtml(l.unidad_abrev)}</div>
                                            ${factorInfo}
                                        </td>
                                        <td class="text-end erp-mono fw-semibold">${formatQty(l.cantidad_base)} ${escapeHtml(l.unidad_base_abrev)}</td>
                                        <td class="text-end erp-mono text-secondary">${formatQty(l.stock_anterior)} → <strong>${formatQty(l.stock_posterior)}</strong></td>
                                        <td class="text-end erp-mono">${formatUnitCostPen(l.costo_unitario)}</td>
                                        <td class="text-end erp-mono fw-semibold">${formatMoneyPen(l.costo_total)}</td>
                                        <td class="erp-mono text-secondary">${l.lote_codigo ? `${escapeHtml(l.lote_codigo)}${l.fecha_vencimiento ? ` · ${escapeHtml(formatDateUi(l.fecha_vencimiento))}` : ''}` : '—'}</td>
                                    </tr>
                                `;
                                }).join('')}
                            </tbody>
                            <tfoot>
                                <tr class="table-light fw-bold">
                                    <td colspan="7" class="text-end">Valor total del documento:</td>
                                    <td class="text-end erp-mono text-primary">${formatMoneyPen(d.costo_total)}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                `;
            } catch {
                detBody.innerHTML = '<div class="alert alert-danger small mb-0">Error de conexión al cargar el detalle.</div>';
            }
            return;
        }

        if (btn.dataset.action === 'anular') {
            if (typeof window.Swal === 'undefined') {
                return;
            }
            const resSwal = await window.Swal.fire({
                title: `¿Anular ${docRow.codigo_documento}?`,
                text: 'Se generará un contra-movimiento inmutable que revierte los saldos de stock (validando que ningún almacén quede en negativo).',
                icon: 'warning',
                input: 'text',
                inputLabel: 'Motivo de anulación (obligatorio)',
                inputPlaceholder: 'Ej. Error en cantidad registrada según guía física',
                showCancelButton: true,
                confirmButtonText: 'Sí, anular documento',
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
                const res = await apiFetch(`${baseUrl}/almacen/kardex/anular`, {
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
                mostrarToast({ mensaje: 'Error de conexión al anular el documento.', tipo: 'error' });
            }
        }
    });

    function construirQueryExport() {
        const params = new URLSearchParams();
        if (filterTipo?.value) params.set('tipo_operacion', filterTipo.value);
        if (filterAlmacen?.value) params.set('almacen_id', filterAlmacen.value);
        if (filterItem?.value) params.set('item_id', filterItem.value);
        if (filterDesde?.value) params.set('fecha_desde', filterDesde.value);
        if (filterHasta?.value) params.set('fecha_hasta', filterHasta.value);
        return params.toString();
    }

    btnExcel?.addEventListener('click', () => {
        const qs = construirQueryExport();
        window.location.href = `${baseUrl}/almacen/reportes/kardex/excel${qs ? `?${qs}` : ''}`;
    });

    btnPdf?.addEventListener('click', () => {
        const qs = construirQueryExport();
        window.open(`${baseUrl}/almacen/reportes/kardex/pdf${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });

    tabla.load();
}
