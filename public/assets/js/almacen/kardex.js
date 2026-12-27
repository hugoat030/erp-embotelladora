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

    const SUBTIPOS_POR_TIPO = Object.freeze({
        ENTRADA: ['INVENTARIO_INICIAL', 'PRODUCCION', 'SOPLADO_MAQUILA', 'CONTEO_FISICO'],
        SALIDA: ['MERMA_ROTURA', 'CONSUMO_PLANTA', 'CONTEO_FISICO', 'DEVOLUCION_PROVEEDOR'],
        TRANSFERENCIA: ['TRASLADO_INTERNO'],
        AJUSTE_POSITIVO: ['CONTEO_FISICO'],
        AJUSTE_NEGATIVO: ['CONTEO_FISICO'],
    });

    const SUBTIPO_ETIQUETAS = Object.freeze({
        INVENTARIO_INICIAL: 'Carga de inventario inicial',
        PRODUCCION: 'Ingreso de producción / envasado',
        SOPLADO_MAQUILA: 'Servicio de soplado / maquila',
        CONTEO_FISICO: 'Regularización por conteo físico',
        MERMA_ROTURA: 'Merma / Rotura definitiva',
        CONSUMO_PLANTA: 'Consumo de materia prima en planta',
        DEVOLUCION_PROVEEDOR: 'Devolución a proveedor',
        TRASLADO_INTERNO: 'Traslado entre almacenes / sedes',
    });

    function actualizarOpcionesSubtipo(tipoOp) {
        const subtipoEl = document.getElementById('kx_subtipo');
        if (!subtipoEl) return;

        const permitidos = SUBTIPOS_POR_TIPO[tipoOp] ?? [];
        const valorPrevio = subtipoEl.value;

        subtipoEl.innerHTML = '';
        if (permitidos.length !== 1) {
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = 'Seleccionar concepto...';
            subtipoEl.appendChild(emptyOpt);
        }

        permitidos.forEach((codigo) => {
            const opt = document.createElement('option');
            opt.value = codigo;
            opt.textContent = SUBTIPO_ETIQUETAS[codigo] ?? codigo;
            subtipoEl.appendChild(opt);
        });

        if (permitidos.length === 1) {
            subtipoEl.value = permitidos[0];
        } else if (permitidos.includes(valorPrevio)) {
            subtipoEl.value = valorPrevio;
        } else {
            subtipoEl.value = '';
        }
    }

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

    function renumerarLineas() {
        lineasBody?.querySelectorAll('tr[data-kx-row]').forEach((tr, index) => {
            const numEl = tr.querySelector('[data-kx-rownum]');
            if (numEl) numEl.textContent = String(index + 1);
        });
    }

    function actualizarVisibilidadAlmacenes() {
        const t = selectTipoOp?.value ?? 'ENTRADA';
        const usaOrigen = t === 'SALIDA' || t === 'TRANSFERENCIA' || t === 'AJUSTE_NEGATIVO';
        const usaDestino = t === 'ENTRADA' || t === 'TRANSFERENCIA' || t === 'AJUSTE_POSITIVO';
        const esEntrada = esOperacionEntrada();
        const esAjuste = t === 'AJUSTE_POSITIVO' || t === 'AJUSTE_NEGATIVO';

        colOrigen?.classList.toggle('d-none', !usaOrigen);
        colDestino?.classList.toggle('d-none', !usaDestino);

        const colDocRef = document.getElementById('kxColDocRef');
        const colMotivo = document.getElementById('kxColMotivo');
        if (t === 'TRANSFERENCIA') {
            colDocRef?.classList.remove('col-md-3');
            colDocRef?.classList.add('col-md-4');
            colMotivo?.classList.remove('col-md-5');
            colMotivo?.classList.add('col-md-12');
        } else {
            colDocRef?.classList.remove('col-md-4');
            colDocRef?.classList.add('col-md-3');
            colMotivo?.classList.remove('col-md-12');
            colMotivo?.classList.add('col-md-5');
        }

        // Mostrar columnas de costo/subtotal y total estimado solo en Entradas / Ajustes positivos
        modalEl?.querySelectorAll('[data-kx-costo-col]').forEach((el) => {
            el.classList.toggle('d-none', !esEntrada);
        });

        const subtipoEl = document.getElementById('kx_subtipo');
        const subtipoReq = document.getElementById('kxSubtipoReq');
        actualizarOpcionesSubtipo(t);
        if (subtipoEl) subtipoEl.required = esAjuste;
        if (subtipoReq) subtipoReq.classList.toggle('d-none', !esAjuste);

        const motivoInp = document.getElementById('kx_motivo');
        if (motivoInp) {
            motivoInp.placeholder = 'Ej. Inventario inicial o ingreso de producción del turno';
        }

        // En salidas/transferencias el costo unitario base lo fija el promedio ponderado
        lineasBody?.querySelectorAll('tr[data-kx-row]').forEach((tr) => {
            const costoInput = tr.querySelector('[data-kx-field="costo_unitario"]');
            if (costoInput) {
                costoInput.readOnly = !esEntrada;
                if (!esEntrada) {
                    costoInput.placeholder = 'Auto (Prom.)';
                }
            }
            if (esEntrada) {
                aplicarCostoSugeridoUnidad(tr, { force: false });
            }
            refrescarStockDisponibleLinea(tr);
        });
        recalcularTotales();
    }

    async function refrescarStockDisponibleLinea(tr) {
        const badgeEl = tr.querySelector('[data-kx-stock-badge]');
        if (!badgeEl) return;

        if (esOperacionEntrada()) {
            badgeEl.textContent = '';
            badgeEl.classList.add('d-none');
        }

        const itemId = Number(tr.querySelector('[data-kx-field="item_id"]')?.value || 0);
        const almId = Number(esOperacionEntrada() ? (selectAlmDestino?.value || 0) : (selectAlmOrigen?.value || 0));

        if (!itemId || !almId) {
            badgeEl.textContent = '';
            badgeEl.classList.add('d-none');
            return;
        }

        try {
            const res = await apiFetch(`${baseUrl}/almacen/stock/saldo?almacen_id=${almId}&item_id=${itemId}`, { method: 'GET' });
            if (!res.ok) return;
            const st = Number(res.data?.stock_actual ?? 0);
            const cp = Number(res.data?.costo_promedio ?? 0);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';

            if (!esOperacionEntrada()) {
                badgeEl.innerHTML = `Disp: <strong class="erp-mono">${formatQty(st)} ${escapeHtml(abrev)}</strong>`;
                badgeEl.classList.remove('d-none');
                const costoInp = tr.querySelector('[data-kx-field="costo_unitario"]');
                if (costoInp) {
                    costoInp.value = cp.toFixed(4);
                    recalcularTotales();
                }
            } else {
                badgeEl.textContent = '';
                badgeEl.classList.add('d-none');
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

    function actualizarVisibilidadVencimiento() {
        const rows = lineasBody?.querySelectorAll('tr[data-kx-row]') ?? [];
        const hayConVenc = Array.from(rows).some((tr) => {
            const opt = rowItemMeta.get(tr);
            return Boolean(opt && (opt.controla_lote || opt.controla_vencimiento));
        });
        modalEl?.querySelectorAll('[data-kx-venc-col]').forEach((el) => {
            el.classList.toggle('d-none', !hayConVenc);
        });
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

            const subEl = tr.querySelector('[data-kx-subtotal]');
            if (subEl) subEl.textContent = formatMoneyPen(sub);
        });
        if (totalEstimadoEl) totalEstimadoEl.textContent = formatMoneyPen(total);
    }

    function agregarLineaKardex() {
        const idx = ++lineaSeq;
        const esEntrada = esOperacionEntrada();
        const tr = document.createElement('tr');
        tr.className = 'align-middle';
        tr.dataset.kxRow = String(idx);
        tr.dataset.costoManual = '0';
        tr.innerHTML = `
            <td class="text-center small erp-mono text-secondary align-middle" data-kx-rownum></td>
            <td class="align-middle">
                <select class="form-select form-select-sm" data-kx-field="item_id" id="kx_item_${idx}"></select>
                <div class="small text-secondary mt-1 d-none" data-kx-stock-badge></div>
            </td>
            <td class="align-middle">
                <select class="form-select form-select-sm" data-kx-field="unidad_id" disabled>
                    <option value="">—</option>
                </select>
            </td>
            <td class="align-middle">
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-kx-field="cantidad" placeholder="0" required>
            </td>
            <td data-kx-costo-col class="align-middle${!esEntrada ? ' d-none' : ''}">
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm erp-mono text-end"
                       data-kx-field="costo_unitario" value="0.0000" ${!esEntrada ? 'readonly' : ''}>
            </td>
            <td class="text-end erp-mono small fw-semibold align-middle${!esEntrada ? ' d-none' : ''}" data-kx-subtotal data-kx-costo-col>S/ 0.00</td>
            <td data-kx-venc-cell data-kx-venc-col class="align-middle d-none">
                <span class="small text-muted" data-kx-venc-empty>—</span>
                <input type="date" class="form-control form-control-sm erp-mono d-none"
                       data-kx-field="fecha_vencimiento" title="Fecha de vencimiento">
            </td>
            <td class="text-end align-middle">
                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-kx-row="true" title="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);
        renumerarLineas();
        actualizarVisibilidadVencimiento();

        const selItem = tr.querySelector('[data-kx-field="item_id"]');
        const vencInp = tr.querySelector('[data-kx-field="fecha_vencimiento"]');
        const vencEmpty = tr.querySelector('[data-kx-venc-empty]');

        const ts = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_stock=1`,
            placeholder: 'Buscar ítem...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            formatLabel: (it) => String(it?.nombre || '').trim() || String(it?.label || '').replace(/^[^—]+—\s*/, ''),
            onChange: (val) => {
                isDirty = true;
                const opt = ts?.options?.[val] || null;
                rowItemMeta.set(tr, opt);
                tr.dataset.costoManual = '0';

                if (!opt) {
                    poblarUnidadesLinea(tr, null);
                    if (vencInp) {
                        vencInp.value = '';
                        vencInp.classList.add('d-none');
                    }
                    vencEmpty?.classList.remove('d-none');
                    actualizarVisibilidadVencimiento();
                    recalcularTotales();
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || 'und';
                poblarUnidadesLinea(tr, opt);
                aplicarCostoSugeridoUnidad(tr, { force: true });

                const controlaVenc = Boolean(opt.controla_lote || opt.controla_vencimiento);
                if (vencInp) {
                    vencInp.classList.toggle('d-none', !controlaVenc);
                    if (!controlaVenc) vencInp.value = '';
                }
                vencEmpty?.classList.toggle('d-none', controlaVenc);

                actualizarVisibilidadVencimiento();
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
                lote_codigo: '',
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
        const ultimaFila = lineasBody?.lastElementChild;
        if (ultimaFila) {
            ultimaFila.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const tsControl = ultimaFila.querySelector('.ts-control input, select');
            if (tsControl && typeof tsControl.focus === 'function') {
                setTimeout(() => tsControl.focus({ preventScroll: true }), 120);
            }
        }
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
        renumerarLineas();
        actualizarVisibilidadVencimiento();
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
            const totalDocs = Number(r.total_docs ?? 0);
            if (kpiTotal) kpiTotal.textContent = `${totalDocs} ${totalDocs === 1 ? 'documento total' : 'documentos totales'}`;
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

            const subtipoEtiqueta = item.subtipo_etiqueta
                || (item.subtipo ? (SUBTIPO_ETIQUETAS[item.subtipo] ?? item.subtipo) : '');
            const motivoUpper = item.motivo ? String(item.motivo).toLocaleUpperCase('es-PE') : '';

            return `
                <tr class="${item.estado === 'ANULADO' ? 'opacity-75' : ''}">
                    <td>
                        <div class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo_documento)}</div>
                        ${item.documento_referencia ? `<div class="small erp-mono text-muted">Ref: ${escapeHtml(item.documento_referencia)}</div>` : ''}
                    </td>
                    <td class="small erp-mono text-nowrap text-secondary">${escapeHtml(formatDateTimeUi(item.fecha_movimiento))}</td>
                    <td>
                        <span class="badge ${badgeTipoCls}">${renderIcon(item.tipo_icono, 'me-1')}${escapeHtml(item.tipo_etiqueta)}</span>
                        ${subtipoEtiqueta ? `<div class="small text-secondary mt-1">${escapeHtml(subtipoEtiqueta)}</div>` : ''}
                        ${item.documento_anulado_codigo ? `<div class="small erp-mono text-danger mt-1">Revierte ${escapeHtml(item.documento_anulado_codigo)}</div>` : ''}
                    </td>
                    <td>${almHtml}</td>
                    <td>
                        <div class="small text-dark">${escapeHtml(motivoUpper)}</div>
                        ${item.tercero_nombre ? `<div class="small text-secondary">${renderIcon('terceros', 'me-1')}${escapeHtml(item.tercero_nombre)}</div>` : ''}
                        ${item.documento_referencia ? `<div class="small text-muted erp-mono">Ref: ${escapeHtml(item.documento_referencia)}</div>` : ''}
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
        // Limpiar líneas previas
        lineasBody.querySelectorAll('[data-kx-field="item_id"]').forEach((s) => s.tomselect?.destroy());
        lineasBody.innerHTML = '';

        const motivoInp = document.getElementById('kx_motivo');
        if (modalTitleText) modalTitleText.textContent = 'Registrar Movimiento de Kardex';
        if (motivoInp) motivoInp.placeholder = 'Ej. Inventario inicial o ingreso de producción del turno';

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
            tercero_id: 0,
            documento_referencia: document.getElementById('kx_documento_referencia').value.trim(),
            motivo: document.getElementById('kx_motivo').value.trim(),
            observaciones: '',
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

                const esTransferencia = d.tipo_operacion === 'TRANSFERENCIA';
                const hayVencimiento = lineas.some((l) => Boolean(l.fecha_vencimiento));
                const motivoUpper = d.motivo ? String(d.motivo).toLocaleUpperCase('es-PE') : '—';
                const docRef = String(d.documento_referencia || '').trim();
                const colCount = 5 + (esTransferencia ? 1 : 0) + (hayVencimiento ? 1 : 0);

                detBody.innerHTML = `
                    ${anuladoAlert}
                    <div class="row g-3 mb-3 small">
                        <div class="col-6 col-md-3"><div class="text-muted">Código</div><div class="erp-mono fw-bold text-primary">${escapeHtml(d.codigo_documento)}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Tipo / Estado</div><span class="badge ${badgeTipoCls} me-1">${escapeHtml(d.tipo_etiqueta)}</span><span class="badge ${estadoCls}">${escapeHtml(d.estado)}</span></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Fecha movimiento</div><div class="erp-mono">${escapeHtml(formatDateTimeUi(d.fecha_movimiento))}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Registrado por</div><div>${escapeHtml(d.actor_nombre || d.actor_usuario || '—')}</div></div>
                        ${d.almacen_origen_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Almacén origen</div><div class="fw-semibold">${escapeHtml(d.almacen_origen_nombre)}</div></div>` : ''}
                        ${d.almacen_destino_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Almacén destino</div><div class="fw-semibold">${escapeHtml(d.almacen_destino_nombre)}</div></div>` : ''}
                        ${d.tercero_nombre ? `<div class="col-6 col-md-4"><div class="text-muted">Tercero</div><div class="fw-semibold">${escapeHtml(d.tercero_nombre)}</div></div>` : ''}
                        <div class="col-12 ${docRef !== '' ? 'col-md-8' : ''}"><div class="text-muted">Motivo</div><div class="fw-medium text-dark">${escapeHtml(motivoUpper)}</div></div>
                        ${docRef !== '' ? `<div class="col-12 col-md-4"><div class="text-muted">Doc. Referencia</div><div class="erp-mono">${escapeHtml(docRef)}</div></div>` : ''}
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    ${esTransferencia ? '<th>Almacén</th>' : ''}
                                    <th>Ítem</th>
                                    <th class="text-end">Cantidad</th>
                                    <th class="text-end">Saldo Ant → Post</th>
                                    <th class="text-end">Costo Unit.</th>
                                    <th class="text-end">Total</th>
                                    ${hayVencimiento ? '<th>Vencimiento</th>' : ''}
                                </tr>
                            </thead>
                            <tbody>
                                ${lineas.map((l) => {
                                    return `
                                    <tr>
                                        ${esTransferencia ? `<td class="erp-mono">${escapeHtml(l.almacen_codigo)}</td>` : ''}
                                        <td><span class="erp-mono fw-semibold text-primary">${escapeHtml(l.sku)}</span> — ${escapeHtml(l.item_nombre)}</td>
                                        <td class="text-end erp-mono fw-semibold">${formatQty(l.cantidad_ingresada)} ${escapeHtml(l.unidad_abrev)}</td>
                                        <td class="text-end erp-mono text-secondary">${formatQty(l.stock_anterior)} → <strong>${formatQty(l.stock_posterior)}</strong></td>
                                        <td class="text-end erp-mono">${formatUnitCostPen(l.costo_unitario)}</td>
                                        <td class="text-end erp-mono fw-semibold">${formatMoneyPen(l.costo_total)}</td>
                                        ${hayVencimiento ? `<td class="erp-mono text-secondary">${l.fecha_vencimiento ? escapeHtml(formatDateUi(l.fecha_vencimiento)) : '—'}</td>` : ''}
                                    </tr>
                                `;
                                }).join('')}
                            </tbody>
                            <tfoot>
                                <tr class="table-light fw-bold">
                                    <td colspan="${colCount - (hayVencimiento ? 2 : 1)}" class="text-end">Total del documento:</td>
                                    <td class="text-end erp-mono text-primary">${formatMoneyPen(d.costo_total)}</td>
                                    ${hayVencimiento ? '<td></td>' : ''}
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
