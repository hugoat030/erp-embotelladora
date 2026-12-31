/**
 * Módulo Producción — Órdenes de Producción (multi-almacén, horario, Kardex y envases retornables).
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarToast } from '../core/ui.js';
import { createProduccionIAController } from './produccion_ia.js';

const appEl = document.getElementById('erpOrdenesProdApp');
if (appEl) {
    initOrdenesApp(appEl);
}

function initOrdenesApp(root) {
    const permisos = JSON.parse(root.dataset.permissions || '{}');
    const almacenes = JSON.parse(root.dataset.almacenes || '[]');
    const almacenDefaultId = Number(root.dataset.almacenDefaultId || 0) || (almacenes[0] ? Number(almacenes[0].id) : 0);
    const baseUrl = document.body?.dataset?.baseUrl ?? '';

    const kpiTotal = document.getElementById('kpiOpTotal');
    const kpiBorr = document.getElementById('kpiOpBorradores');
    const kpiConf = document.getElementById('kpiOpConfirmadas');
    const kpiAnu = document.getElementById('kpiOpAnuladas');

    const tbodyEl = document.getElementById('opTableBody');
    const stateEl = document.getElementById('opTableState');
    const summaryEl = document.getElementById('opPaginationInfo');
    const paginationEl = document.getElementById('opPaginationControls');
    const perPageSelect = document.getElementById('opPerPage');
    const searchInput = document.getElementById('opSearch');
    const filterEstado = document.getElementById('opFilterEstado');
    const filterDesde = document.getElementById('opFilterDesde');
    const filterHasta = document.getElementById('opFilterHasta');
    const clearFiltersBtn = document.getElementById('opClearFilters');

    const modalOpEl = document.getElementById('modalOrdenProd');
    const modalOp = modalOpEl ? new window.bootstrap.Modal(modalOpEl) : null;
    const formOp = document.getElementById('formOrdenProd');
    const opIdEl = document.getElementById('opId');
    const opOrigenEl = document.getElementById('opOrigen');
    const opRecetaEl = document.getElementById('opRecetaId');
    const opCantLotesEl = document.getElementById('opCantidadLotes');
    const opFechaEl = document.getElementById('opFechaProduccion');
    const opHoraIniEl = document.getElementById('opHoraInicio');
    const opHoraFinEl = document.getElementById('opHoraFin');
    const opAlmOrigEl = document.getElementById('opAlmacenOrigenId');
    const opAlmDestEl = document.getElementById('opAlmacenDestinoId');
    const opLotePtEl = document.getElementById('opLotePt');
    const opFVencPtEl = document.getElementById('opFechaVencPt');
    const opLotePtWrap = document.getElementById('opLotePtWrap');
    const opFechaVencPtWrap = document.getElementById('opFechaVencPtWrap');
    const opThLoteInsumo = document.getElementById('opThLoteInsumo');
    const opObsEl = document.getElementById('opObservaciones');
    const opLineasBody = document.getElementById('opLineasBody');
    const opLineasResumen = document.getElementById('opLineasResumen');
    const opLineasError = document.getElementById('opLineasError');
    const btnGuardarOp = document.getElementById('btnGuardarOrdenProd');

    const modalConfEl = document.getElementById('modalConfirmarOrden');
    const modalConf = modalConfEl ? new window.bootstrap.Modal(modalConfEl) : null;
    const formConf = document.getElementById('formConfirmarOrden');
    const confOpIdEl = document.getElementById('confOpId');
    const confCantProdEl = document.getElementById('confOpCantProd');
    const confAlmDestEl = document.getElementById('confOpAlmDest');
    const confLotePtEl = document.getElementById('confOpLotePt');
    const confFVencPtEl = document.getElementById('confOpFechaVencPt');
    const confLotePtWrap = document.getElementById('confOpLotePtWrap');
    const confFVencPtWrap = document.getElementById('confOpFechaVencPtWrap');
    const confThLote = document.getElementById('confOpThLote');
    const confThVenc = document.getElementById('confOpThVenc');
    const confLineasBody = document.getElementById('confOpLineasBody');
    const btnEjecutarConf = document.getElementById('btnEjecutarConfirmarOp');

    const modalDetEl = document.getElementById('modalOrdenDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detOpBody = document.getElementById('detOpBody');
    const detOpBtnAnalisisIA = document.getElementById('detOpBtnAnalisisIA');
    let detalleOrdenActualId = 0;

    let recetaSelect = null;
    let recetaMetaActual = null;
    let lineasBorradorCache = [];

    function aplicarVisibilidadLotePt(controlaLote) {
        const show = Boolean(controlaLote);
        opLotePtWrap?.classList.toggle('d-none', !show);
        opFechaVencPtWrap?.classList.toggle('d-none', !show);
        if (!show) {
            if (opLotePtEl) opLotePtEl.value = '';
            if (opFVencPtEl) opFVencPtEl.value = '';
        }
    }

    function recalcularHoraFinEstimada() {
        const tMin = Number(recetaMetaActual?.tiempo_estimado_minutos || 0);
        if (tMin <= 0 || !opHoraIniEl?.value) return;
        const m = /^(\d{2}):(\d{2})/.exec(opHoraIniEl.value);
        if (!m) return;
        const lotes = Math.max(0.01, Number(opCantLotesEl.value || 1));
        const rendBase = Math.max(0.0001, Number(recetaMetaActual?.rendimiento_cantidad_base || 1));
        const base = recetaMetaActual?.tiempo_estimado_base === 'UNIDAD_BASE' ? 'UNIDAD_BASE' : 'LOTE';
        const durMin = Math.max(1, Math.round(base === 'UNIDAD_BASE' ? tMin * rendBase * lotes : tMin * lotes));
        const totalMin = (Number(m[1]) * 60 + Number(m[2]) + durMin) % (24 * 60);
        const hh = String(Math.floor(totalMin / 60)).padStart(2, '0');
        const mm = String(totalMin % 60).padStart(2, '0');
        if (opHoraFinEl) opHoraFinEl.value = `${hh}:${mm}`;
    }

    const iaController = createProduccionIAController({
        baseUrl,
        onApplySuggestion: async (data, origen) => {
            if (opOrigenEl) opOrigenEl.value = origen || 'IA_CHAT';
            if (data.fecha_produccion) opFechaEl.value = data.fecha_produccion;
            if (data.hora_inicio) opHoraIniEl.value = data.hora_inicio;
            if (data.hora_fin) opHoraFinEl.value = data.hora_fin;
            if (data.cantidad_lotes) opCantLotesEl.value = String(data.cantidad_lotes);
            if (data.almacen_origen_id) opAlmOrigEl.value = String(data.almacen_origen_id);
            if (data.almacen_destino_id) opAlmDestEl.value = String(data.almacen_destino_id);
            if (data.lote_codigo_pt) opLotePtEl.value = data.lote_codigo_pt;
            if (data.fecha_vencimiento_pt) opFVencPtEl.value = data.fecha_vencimiento_pt;
            if (data.observaciones) opObsEl.value = data.observaciones;

            if (data.receta_id && recetaSelect) {
                recetaSelect.addOption({ value: String(data.receta_id), label: data.receta_label || `Receta #${data.receta_id}` });
                recetaSelect.setValue(String(data.receta_id), true);
                await cargarLineasDesdeReceta(Number(data.receta_id));
            }

            if (Array.isArray(data.lineas) && data.lineas.length > 0 && lineasBorradorCache.length > 0) {
                data.lineas.forEach((sug) => {
                    const row = lineasBorradorCache.find((l) => Number(l.item_id) === Number(sug.item_id));
                    if (!row) return;
                    if (sug.cantidad) row.cantidad_real_ingresada = Number(sug.cantidad);
                    if (sug.almacen_id) row.almacen_id = Number(sug.almacen_id);
                    if (sug.lote_codigo) row.lote_codigo = sug.lote_codigo;
                });
                renderLineasOrden();
            }
        },
    });

    function notificar(mensaje, tipo = 'info') {
        const map = { success: 'exito', warning: 'advertencia', error: 'error', info: 'info' };
        mostrarToast({ mensaje, tipo: map[tipo] ?? tipo });
    }

    function setBtnBusy(btn, busy, text = 'Procesando...') {
        if (!btn) return;
        if (busy) {
            if (!btn.dataset.origHtml) btn.dataset.origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span><span>${escapeHtml(text)}</span>`;
        } else {
            btn.disabled = false;
            if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
        }
    }

    function optionsAlmacenesHtml(selectedId) {
        const targetId = Number(selectedId || 0) || Number(opAlmOrigEl?.value || 0) || almacenDefaultId;
        return almacenes.map((a) => `<option value="${a.id}" ${Number(a.id) === targetId ? 'selected' : ''}>${escapeHtml(a.nombre)}</option>`).join('');
    }

    const table = createServerTable({
        endpoint: `${baseUrl}/produccion/ordenes/listar`,
        tbody: tbodyEl,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn,
        extraFilters: [
            { element: filterEstado, name: 'estado' },
            { element: filterDesde, name: 'fecha_desde' },
            { element: filterHasta, name: 'fecha_hasta' },
        ],
        emptyTitle: 'Sin órdenes de producción',
        emptyMessage: 'Programa tu primera orden seleccionando una receta BOM activa.',
        onLoaded: ({ data }) => {
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total ?? 0);
            if (kpiBorr) kpiBorr.textContent = String(r.borradores ?? 0);
            if (kpiConf) kpiConf.textContent = String(r.confirmadas ?? 0);
            if (kpiAnu) kpiAnu.textContent = String(r.anuladas ?? 0);
        },
        renderRow: (row) => {
            const badge = row.estado === 'CONFIRMADA'
                ? '<span class="badge erp-badge-success">Confirmada</span>'
                : (row.estado === 'ANULADA'
                    ? '<span class="badge erp-badge-danger">Anulada</span>'
                    : '<span class="badge erp-badge-warning">Borrador</span>');
            const horario = [row.hora_inicio, row.hora_fin].filter(Boolean).join(' – ');
            const cantPt = row.cantidad_producida_base ?? row.cantidad_planificada_base;

            const menu = [];
            if (permisos.editar && row.estado === 'BORRADOR') {
                menu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-primary" data-action="editar" data-id="${row.id}">${renderIcon('editar')} Editar borrador</button></li>`);
            }
            if (permisos.confirmar && row.estado === 'BORRADOR') {
                menu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-success" data-action="confirmar" data-id="${row.id}">${renderIcon('confirmar')} Confirmar y mover stock</button></li>`);
            }
            if (permisos.exportar) {
                menu.push(`<li><a class="dropdown-item d-flex align-items-center gap-2" href="${baseUrl}/produccion/ordenes/pdf?id=${row.id}" target="_blank">${renderIcon('exportar_pdf')} Descargar PDF</a></li>`);
            }
            if (permisos.anular && row.estado === 'CONFIRMADA') {
                menu.push('<li><hr class="dropdown-divider"></li>');
                menu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="anular" data-id="${row.id}" data-codigo="${escapeHtml(row.codigo_orden)}">${renderIcon('anular')} Anular orden</button></li>`);
            }
            if (permisos.eliminar && row.estado === 'BORRADOR') {
                menu.push('<li><hr class="dropdown-divider"></li>');
                menu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${row.id}" data-codigo="${escapeHtml(row.codigo_orden)}">${renderIcon('eliminar')} Eliminar borrador</button></li>`);
            }

            return `
                <tr data-row-id="${row.id}">
                    <td class="erp-mono fw-semibold">${escapeHtml(row.codigo_orden)}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(row.item_nombre)}</div>
                        <div class="small text-secondary">${escapeHtml(row.receta_codigo)} v${row.receta_version}</div>
                    </td>
                    <td>
                        <div>${formatDateUi(row.fecha_produccion)}</div>
                        ${horario ? `<div class="small text-secondary erp-mono">${escapeHtml(horario)}</div>` : ''}
                    </td>
                    <td class="text-end erp-mono">
                        <div>${formatQty(row.cantidad_lotes, 2)} lotes</div>
                        <div class="small text-secondary">${formatQty(cantPt, 2)} ${escapeHtml(row.unidad_base_abrev)}</div>
                    </td>
                    <td class="text-end erp-mono">${row.estado === 'CONFIRMADA' ? formatUnitCostPen(row.costo_unitario_pt) : '—'}</td>
                    <td class="text-center">${badge}</td>
                    <td class="text-end">
                        <div class="d-inline-flex align-items-center gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-action="ver" data-id="${row.id}" title="Ver detalle">${renderIcon('ver')}</button>
                            <a class="btn btn-sm btn-outline-secondary" href="${baseUrl}/produccion/ordenes/imprimir?id=${row.id}" target="_blank" title="Imprimir">${renderIcon('imprimir')}</a>
                            ${menu.length > 0 ? `
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'>${renderIcon('mas_acciones')}</button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">${menu.join('')}</ul>
                                </div>
                            ` : ''}
                        </div>
                    </td>
                </tr>
            `;
        },
    });

    function initRecetaSelect() {
        if (opRecetaEl.tomselect) opRecetaEl.tomselect.destroy();
        recetaSelect = createRemoteSelect(opRecetaEl, {
            endpoint: `${baseUrl}/produccion/recetas/buscar?solo_vigentes=0`,
            wrapperClass: 'erp-ts-modal-single',
            dropdownParent: 'body',
            placeholder: 'Buscar receta activa...',
            onChange: async (val) => {
                if (!val) return;
                await cargarLineasDesdeReceta(Number(val));
            },
        });
    }

    async function cargarLineasDesdeReceta(recetaId) {
        const res = await apiFetch(`${baseUrl}/produccion/recetas/detalle?id=${encodeURIComponent(recetaId)}`);
        if (!res?.success) {
            notificar(res?.message || 'No se pudo cargar la receta.', 'error');
            return;
        }
        const rMeta = res.data.receta || {};
        recetaMetaActual = rMeta;
        aplicarVisibilidadLotePt(Boolean(rMeta.item_controla_lote));
        recalcularHoraFinEstimada();
        const lotes = Math.max(0.01, Number(opCantLotesEl.value || 1));
        const almDefault = Number(opAlmOrigEl.value || almacenDefaultId || 0);
        lineasBorradorCache = (res.data.lineas || []).map((l) => ({
            receta_item_id: l.id,
            item_id: l.item_id,
            item_sku: l.item_sku,
            item_nombre: l.item_nombre,
            almacen_id: almDefault,
            unidad_id: l.unidad_id,
            item_unidad_id: l.item_unidad_id,
            unidad_abrev: l.unidad_abrev,
            es_envase_retornable: Boolean(l.es_envase_retornable),
            controla_lote: Boolean(l.controla_lote),
            porcentaje_merma_ref: Number(l.porcentaje_merma || 0),
            cantidad_por_lote: Number(l.cantidad_requerida || 0),
            cantidad_teorica_base: Number(l.cantidad_base || 0) * lotes,
            cantidad_real_ingresada: Number(l.cantidad_requerida || 0) * lotes,
            lote_codigo: '',
            notas: '',
        }));
        renderLineasOrden();
    }

    function renderLineasOrden() {
        opLineasResumen.textContent = `${lineasBorradorCache.length} líneas`;
        const mostrarColLote = lineasBorradorCache.some((l) => !l.es_envase_retornable && Boolean(l.controla_lote));
        opThLoteInsumo?.classList.toggle('d-none', !mostrarColLote);
        opLineasBody.innerHTML = lineasBorradorCache.map((l, idx) => `
            <tr data-idx="${idx}">
                <td>
                    <div class="fw-semibold">${escapeHtml(l.item_nombre)}</div>
                    ${l.es_envase_retornable ? '<span class="badge erp-badge-info">Envase retornable (LLENADO)</span>' : `<span class="small text-secondary erp-mono">${escapeHtml(l.item_sku)}</span>`}
                </td>
                <td><select class="form-select form-select-sm js-op-alm">${optionsAlmacenesHtml(l.almacen_id)}</select></td>
                <td class="erp-mono small">${escapeHtml(l.unidad_abrev)}</td>
                <td><input type="number" class="form-control form-control-sm erp-mono text-end js-op-cant" step="0.0001" min="0.0001" value="${l.cantidad_real_ingresada}" onfocus="this.select()"></td>
                ${mostrarColLote ? `<td><input type="text" class="form-control form-control-sm text-uppercase erp-mono js-op-lote" maxlength="60" placeholder="${!l.controla_lote || l.es_envase_retornable ? '—' : 'Lote'}" value="${escapeHtml(l.lote_codigo || '')}" ${!l.controla_lote || l.es_envase_retornable ? 'disabled' : ''}></td>` : ''}
                <td class="text-center erp-mono small">${l.es_envase_retornable ? '—' : `${formatQty(l.porcentaje_merma_ref, 2)}%`}</td>
            </tr>
        `).join('');
    }

    opCantLotesEl?.addEventListener('change', () => {
        const lotes = Math.max(0.01, Number(opCantLotesEl.value || 1));
        if (lineasBorradorCache.some((l) => l.cantidad_por_lote !== undefined)) {
            lineasBorradorCache.forEach((l) => {
                if (l.cantidad_por_lote !== undefined) {
                    l.cantidad_real_ingresada = Number((l.cantidad_por_lote * lotes).toFixed(4));
                }
            });
            renderLineasOrden();
        }
        recalcularHoraFinEstimada();
    });

    opHoraIniEl?.addEventListener('change', recalcularHoraFinEstimada);

    opAlmOrigEl?.addEventListener('change', () => {
        const alm = Number(opAlmOrigEl.value || 0) || almacenDefaultId;
        lineasBorradorCache.forEach((l) => {
            l.almacen_id = alm;
        });
        opLineasBody.querySelectorAll('.js-op-alm').forEach((sel) => { sel.value = String(alm); });
    });

    document.getElementById('btnNuevaOrdenProd')?.addEventListener('click', () => {
        formOp.reset();
        opIdEl.value = '';
        if (opOrigenEl) opOrigenEl.value = 'MANUAL';
        iaController.setVisible(true);
        iaController.reset();
        opFechaEl.value = new Date().toISOString().slice(0, 10);
        opHoraIniEl.value = '08:00';
        opHoraFinEl.value = '12:00';
        if (almacenDefaultId > 0) {
            opAlmOrigEl.value = String(almacenDefaultId);
            opAlmDestEl.value = String(almacenDefaultId);
        }
        opLineasError.textContent = '';
        recetaMetaActual = null;
        aplicarVisibilidadLotePt(false);
        lineasBorradorCache = [];
        renderLineasOrden();
        document.getElementById('modalOrdenProdTitulo').textContent = 'Nueva orden de producción';
        initRecetaSelect();
        modalOp?.show();
    });

    formOp?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        opLineasError.textContent = '';
        const esEdicion = Number(opIdEl.value || 0) > 0;
        const lineasPayload = [];
        opLineasBody.querySelectorAll('tr').forEach((tr) => {
            const idx = Number(tr.dataset.idx);
            const base = lineasBorradorCache[idx];
            if (!base) return;
            lineasPayload.push({
                ...base,
                almacen_id: Number(tr.querySelector('.js-op-alm')?.value || opAlmOrigEl.value),
                cantidad_real_ingresada: tr.querySelector('.js-op-cant')?.value ?? base.cantidad_real_ingresada,
                lote_codigo: tr.querySelector('.js-op-lote')?.value ?? '',
            });
        });

        const payload = {
            id: esEdicion ? Number(opIdEl.value) : 0,
            receta_id: Number(recetaSelect?.getValue() || 0),
            cantidad_lotes: opCantLotesEl.value,
            fecha_produccion: opFechaEl.value,
            hora_inicio: opHoraIniEl.value,
            hora_fin: opHoraFinEl.value,
            almacen_origen_id: Number(opAlmOrigEl.value || 0),
            almacen_destino_id: Number(opAlmDestEl.value || 0),
            lote_codigo_pt: opLotePtEl.value.trim(),
            fecha_vencimiento_pt: opFVencPtEl.value,
            observaciones: opObsEl.value,
            origen: opOrigenEl?.value || 'MANUAL',
            lineas: lineasPayload,
        };

        setBtnBusy(btnGuardarOp, true, 'Guardando...');
        const url = esEdicion ? `${baseUrl}/produccion/ordenes/editar` : `${baseUrl}/produccion/ordenes/crear`;
        const res = await apiFetch(url, { method: 'POST', bodyJson: payload });
        setBtnBusy(btnGuardarOp, false);

        if (!res?.success) {
            if (res?.errors?.lineas) opLineasError.textContent = res.errors.lineas;
            notificar(res?.message || 'Revisa los datos de la orden.', 'error');
            return;
        }
        modalOp?.hide();
        notificar(res.message, 'success');
        table.resetToFirstPage?.({ highlightFirst: true });
    });

    tbodyEl?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id || 0);

        if (action === 'ver') {
            const res = await apiFetch(`${baseUrl}/produccion/ordenes/detalle?id=${encodeURIComponent(id)}`);
            if (!res?.success) return notificar(res?.message || 'Error al cargar detalle.', 'error');
            const { orden, consumos } = res.data;
            detalleOrdenActualId = Number(orden.id);
            document.getElementById('detOpTitulo').textContent = `Orden ${orden.codigo_orden}`;
            document.getElementById('detOpBtnImprimir').href = `${baseUrl}/produccion/ordenes/imprimir?id=${orden.id}`;
            document.getElementById('detOpBtnPdf').href = `${baseUrl}/produccion/ordenes/pdf?id=${orden.id}`;
            const horario = [orden.hora_inicio, orden.hora_fin].filter(Boolean).join(' – ');
            detOpBody.innerHTML = `
                <div class="row g-2 mb-3 small">
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Producto</span><strong>${escapeHtml(orden.item_nombre)}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Fecha / Horario</span><strong>${formatDateUi(orden.fecha_produccion)} ${horario ? `(${escapeHtml(horario)})` : ''}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Costo insumos</span><strong class="erp-mono">${formatMoneyPen(orden.costo_total_insumos)}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Costo unit. PT</span><strong class="erp-mono text-primary">${formatUnitCostPen(orden.costo_unitario_pt)}</strong></div>
                </div>
                <div class="table-responsive border rounded-2">
                    <table class="table table-sm align-middle mb-0 erp-table">
                        <thead><tr><th>Material</th><th>Almacén</th><th>Lote</th><th class="text-end">Cant. real</th><th class="text-end">Merma ref.</th><th class="text-end">Costo</th></tr></thead>
                        <tbody>${consumos.map((c) => `
                            <tr>
                                <td>${escapeHtml(c.item_nombre)} ${c.es_envase_retornable ? '<span class="badge erp-badge-info">Envase</span>' : ''}</td>
                                <td>${escapeHtml(c.almacen_nombre)}</td>
                                <td class="erp-mono">${escapeHtml(c.lote_codigo || '—')}</td>
                                <td class="text-end erp-mono">${formatQty(c.cantidad_real_base, 4)} ${escapeHtml(c.unidad_base_abrev)}</td>
                                <td class="text-end erp-mono">${c.es_envase_retornable ? '—' : `${formatQty(c.porcentaje_merma_ref, 2)}%`}</td>
                                <td class="text-end erp-mono">${c.es_envase_retornable ? 'No aplica' : formatMoneyPen(c.costo_total)}</td>
                            </tr>
                        `).join('')}</tbody>
                    </table>
                </div>
                <div class="mt-3 d-none" id="detOpIaWrap"></div>
            `;
            modalDet?.show();
        } else if (action === 'editar') {
            const res = await apiFetch(`${baseUrl}/produccion/ordenes/detalle?id=${encodeURIComponent(id)}`);
            if (!res?.success) return notificar(res?.message || 'Error al cargar orden.', 'error');
            const { orden, consumos } = res.data;
            opIdEl.value = String(orden.id);
            if (opOrigenEl) opOrigenEl.value = 'MANUAL';
            iaController.setVisible(false);
            iaController.reset();
            opFechaEl.value = orden.fecha_produccion;
            opHoraIniEl.value = orden.hora_inicio || '';
            opHoraFinEl.value = orden.hora_fin || '';
            opCantLotesEl.value = String(orden.cantidad_lotes);
            opAlmOrigEl.value = String(orden.almacen_origen_id);
            opAlmDestEl.value = String(orden.almacen_destino_id);
            opLotePtEl.value = orden.lote_codigo_pt || '';
            opFVencPtEl.value = orden.fecha_vencimiento_pt || '';
            aplicarVisibilidadLotePt(Boolean(orden.item_controla_lote));
            recetaMetaActual = null;
            opObsEl.value = orden.observaciones || '';
            document.getElementById('modalOrdenProdTitulo').textContent = `Editar ${orden.codigo_orden}`;
            initRecetaSelect();
            recetaSelect?.addOption({ value: String(orden.receta_id), label: `${orden.receta_codigo} — ${orden.item_nombre} (v${orden.receta_version})` });
            recetaSelect?.setValue(String(orden.receta_id), true);
            lineasBorradorCache = consumos.map((c) => ({ ...c }));
            renderLineasOrden();
            modalOp?.show();
        } else if (action === 'confirmar') {
            const res = await apiFetch(`${baseUrl}/produccion/ordenes/detalle?id=${encodeURIComponent(id)}`);
            if (!res?.success) return notificar(res?.message || 'Error al cargar orden.', 'error');
            const { orden, consumos } = res.data;
            confOpIdEl.value = String(orden.id);
            document.getElementById('confirmarOpTitulo').textContent = `Confirmar ${orden.codigo_orden}`;
            confCantProdEl.value = String(orden.cantidad_producida_base ?? orden.cantidad_planificada_base);
            confAlmDestEl.value = String(orden.almacen_destino_id);
            const ptControlaLote = Boolean(orden.item_controla_lote);
            confLotePtWrap?.classList.toggle('d-none', !ptControlaLote);
            confFVencPtWrap?.classList.toggle('d-none', !ptControlaLote);
            confLotePtEl.value = ptControlaLote ? (orden.lote_codigo_pt || '') : '';
            confFVencPtEl.value = ptControlaLote ? (orden.fecha_vencimiento_pt || '') : '';

            const mostrarColsLote = consumos.some((c) => !c.es_envase_retornable && Boolean(c.controla_lote));
            confThLote?.classList.toggle('d-none', !mostrarColsLote);
            confThVenc?.classList.toggle('d-none', !mostrarColsLote);

            confLineasBody.innerHTML = consumos.map((c) => {
                const lineLote = !c.es_envase_retornable && Boolean(c.controla_lote);
                return `
                <tr data-cid="${c.id}">
                    <td>${escapeHtml(c.item_nombre)} ${c.es_envase_retornable ? '<span class="badge erp-badge-info">LLENADO</span>' : ''}</td>
                    <td><select class="form-select form-select-sm js-c-alm">${optionsAlmacenesHtml(c.almacen_id)}</select></td>
                    <td><input type="number" class="form-control form-control-sm erp-mono text-end js-c-cant" step="0.0001" min="0.0001" value="${c.cantidad_real_ingresada}"></td>
                    ${mostrarColsLote ? `<td><input type="text" class="form-control form-control-sm text-uppercase erp-mono js-c-lote" value="${lineLote ? escapeHtml(c.lote_codigo || '') : ''}" ${lineLote ? '' : 'disabled'}></td>` : ''}
                    ${mostrarColsLote ? `<td><input type="date" class="form-control form-control-sm js-c-fvenc" value="${lineLote ? escapeHtml(c.fecha_vencimiento || '') : ''}" ${lineLote ? '' : 'disabled'}></td>` : ''}
                </tr>
            `;
            }).join('');
            modalConf?.show();
        } else if (action === 'anular') {
            const r = await window.Swal?.fire({
                title: `Anular ${btn.dataset.codigo}`,
                input: 'textarea',
                inputLabel: 'Motivo de anulación (obligatorio)',
                inputPlaceholder: 'Ej. Error en registro de consumo...',
                showCancelButton: true,
                confirmButtonText: 'Anular orden',
                cancelButtonText: 'Cancelar',
                buttonsStyling: false,
                customClass: { confirmButton: 'btn btn-danger px-4', cancelButton: 'btn btn-outline-secondary px-4 me-2' },
                inputValidator: (v) => (!v || v.trim().length < 5 ? 'Ingresa al menos 5 caracteres.' : null),
            });
            if (!r?.isConfirmed) return;
            const res = await apiFetch(`${baseUrl}/produccion/ordenes/anular`, { method: 'POST', bodyJson: { id, motivo: r.value.trim() } });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.reload();
        } else if (action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: 'Eliminar borrador',
                texto: `¿Eliminar lógicamente ${btn.dataset.codigo}?`,
                textoConfirmar: 'Eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;
            const res = await apiFetch(`${baseUrl}/produccion/ordenes/eliminar`, { method: 'POST', bodyJson: { id } });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.reload();
        }
    });

    detOpBtnAnalisisIA?.addEventListener('click', async () => {
        if (!detalleOrdenActualId) return;
        const wrap = document.getElementById('detOpIaWrap');
        if (!wrap) return;
        setBtnBusy(detOpBtnAnalisisIA, true, 'Analizando...');
        const res = await apiFetch(`${baseUrl}/produccion/ordenes/ia/resumen`, {
            method: 'POST',
            bodyJson: { id: detalleOrdenActualId },
        });
        setBtnBusy(detOpBtnAnalisisIA, false);
        if (!res?.success) {
            return notificar(res?.message || 'No se pudo generar el resumen.', 'error');
        }
        const { modo, nota_ia, narrativa, metricas } = res.data || {};
        const badgeModo = modo === 'IA_GEMINI'
            ? '<span class="badge erp-badge-info">Análisis IA</span>'
            : '<span class="badge bg-light text-secondary border">Cálculo local</span>';
        const varCls = Number(metricas?.variacion_costo_total || 0) > 0 ? 'text-danger' : 'text-success';
        const linesHtml = String(narrativa || '').split('\n').map((l) => l.trim()).filter(Boolean).map((l) => `<div>${escapeHtml(l)}</div>`).join('');
        wrap.innerHTML = `
            <div class="border rounded-2 p-3 bg-body-tertiary">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <span class="small fw-bold text-uppercase d-inline-flex align-items-center gap-1">${renderIcon('ia', 'text-primary')} Resumen de desviaciones y costos</span>
                    ${badgeModo}
                </div>
                <div class="row g-2 mb-2 small">
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Duración turno</span><strong class="erp-mono">${escapeHtml(metricas?.duracion_turno || '—')}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Costo teórico</span><strong class="erp-mono">${formatMoneyPen(metricas?.costo_teorico_total || 0)}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Costo real</span><strong class="erp-mono">${formatMoneyPen(metricas?.costo_real_total || 0)}</strong></div>
                    <div class="col-6 col-md-3"><span class="text-secondary d-block">Variación</span><strong class="erp-mono ${varCls}">${formatMoneyPen(metricas?.variacion_costo_total || 0)} (${formatQty(metricas?.variacion_costo_pct || 0, 2)}%)</strong></div>
                </div>
                <div class="small">${linesHtml}</div>
                ${nota_ia ? `<div class="small text-secondary mt-2 fst-italic">${escapeHtml(nota_ia)}</div>` : ''}
            </div>
        `;
        wrap.classList.remove('d-none');
        wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });

    formConf?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const lineas = [];
        confLineasBody.querySelectorAll('tr').forEach((tr) => {
            lineas.push({
                id: Number(tr.dataset.cid),
                almacen_id: Number(tr.querySelector('.js-c-alm')?.value || 0),
                cantidad_real_ingresada: tr.querySelector('.js-c-cant')?.value ?? '',
                lote_codigo: tr.querySelector('.js-c-lote')?.value ?? '',
                fecha_vencimiento: tr.querySelector('.js-c-fvenc')?.value ?? '',
            });
        });

        setBtnBusy(btnEjecutarConf, true, 'Confirmando...');
        const res = await apiFetch(`${baseUrl}/produccion/ordenes/confirmar`, {
            method: 'POST',
            bodyJson: {
                id: Number(confOpIdEl.value),
                almacen_destino_id: Number(confAlmDestEl.value),
                cantidad_producida_base: confCantProdEl.value,
                lote_codigo_pt: confLotePtEl.value.trim(),
                fecha_vencimiento_pt: confFVencPtEl.value,
                lineas,
            },
        });
        setBtnBusy(btnEjecutarConf, false);

        if (!res?.success) return notificar(res?.message || 'No se pudo confirmar.', 'error');
        modalConf?.hide();
        notificar(res.message, 'success');
        table.reload();
    });

    table.load();
}
