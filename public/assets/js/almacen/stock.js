/**
 * Módulo Almacén — Stock en Tiempo Real Unificado con Lotes y Caducidad (FEFO).
 */
import { formatDateTimeUi, formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createSearchSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';

const rootEl = document.getElementById('erpStockApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';

    const kpiConStock = document.getElementById('kpiStockConStock');
    const kpiRegistros = document.getElementById('kpiStockRegistros');
    const kpiMinimo = document.getElementById('kpiStockMinimo');
    const kpiAgotados = document.getElementById('kpiStockAgotados');
    const kpiValor = document.getElementById('kpiStockValor');
    const kpiToneladas = document.getElementById('kpiStockToneladas');

    const kpiLotesActivos = document.getElementById('kpiLotesActivos');
    const kpiLotesVencidos = document.getElementById('kpiLotesVencidos');
    const kpiLotesPorVencer = document.getElementById('kpiLotesPorVencer');
    const kpiLotesVigentes = document.getElementById('kpiLotesVigentes');
    const kpiLotesCuarentena = document.getElementById('kpiLotesCuarentena');
    const lotesResumenBar = document.getElementById('stockLotesResumenBar');

    const tbody = document.getElementById('stockTableBody');
    const tableWrapper = document.getElementById('stockTableWrapper');
    const stateEl = document.getElementById('stockTableState');
    const summaryEl = document.getElementById('stockSummary');
    const paginationEl = document.getElementById('stockPagination');
    const perPageSelect = document.getElementById('stockPerPage');
    const searchInput = document.getElementById('stockSearch');
    const filterAlmacen = document.getElementById('stockFilterAlmacen');
    const filterTipo = document.getElementById('stockFilterTipo');
    const filterNivel = document.getElementById('stockFilterNivel');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosStock');
    const btnExcel = document.getElementById('btnExportStockExcel');
    const btnPdf = document.getElementById('btnExportStockPdf');

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
        secondary: 'bg-light text-secondary border',
    });

    const rowLotsMap = new Map();
    const rowDesgloseMap = new Map();
    let modoActual = 'consolidado';
    let currentPage = 1;
    let currentPerPage = 25;

    createSearchSelect(filterAlmacen, {
        placeholder: 'Todos los almacenes',
        wrapperClass: 'erp-ts-filter',
    });

    function renderLoteBadge(lote) {
        const badgeCls = BADGE_MAP[lote.estado_badge] ?? 'erp-badge-info';
        const vencTxt = lote.fecha_vencimiento ? formatDateUi(lote.fecha_vencimiento) : 'Sin venc.';
        const diasTxt = lote.dias_restantes !== null && lote.dias_restantes !== undefined
            ? (lote.dias_restantes < 0
                ? ` · ${Math.abs(lote.dias_restantes)}d venc.`
                : ` · ${lote.dias_restantes}d`)
            : '';
        return `<span class="badge ${badgeCls}" title="${escapeHtml(lote.estado_etiqueta)}">${escapeHtml(vencTxt)}${escapeHtml(diasTxt)}</span>`;
    }

    function renderColumnaLotes(item, rowKey) {
        const lotes = Array.isArray(item.lotes) ? item.lotes : [];
        if (lotes.length === 0) {
            return item.controla_lote
                ? '<span class="small text-muted">Sin lotes activos</span>'
                : '<span class="small text-muted">—</span>';
        }

        const primero = lotes[0];
        const extraCount = lotes.length - 1;
        const extraBtn = extraCount > 0
            ? `<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 erp-mono ms-1" style="font-size: 0.7rem;" data-toggle-lotes="${escapeHtml(rowKey)}" aria-expanded="false" title="Ver los ${lotes.length} lotes activos (FEFO)">+${extraCount} ${extraCount === 1 ? 'lote' : 'lotes'}</button>`
            : '';

        return `
            <div class="d-flex flex-wrap align-items-center gap-1">
                <span class="small erp-mono fw-semibold text-dark text-nowrap">${renderIcon('lote', 'me-1 text-secondary')}${escapeHtml(primero.lote_codigo)}</span>
                ${extraBtn}
            </div>
            <div class="mt-1">${renderLoteBadge(primero)}</div>
        `;
    }

    function construirSubfilaDesglose(itemId) {
        const info = rowDesgloseMap.get(String(itemId));
        if (!info || !Array.isArray(info.desglose) || info.desglose.length === 0) return null;

        const filasHtml = info.desglose.map((d) => {
            const pesoTxt = Number(d.peso_total_kg ?? 0) > 0
                ? `${formatQty(d.peso_total_kg)} kg`
                : '—';
            return `
                <tr>
                    <td>
                        <div class="fw-semibold text-dark small">${escapeHtml(d.almacen_nombre)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(d.almacen_codigo)}${d.sucursal_nombre ? ` · ${escapeHtml(d.sucursal_nombre)}` : ''}</div>
                    </td>
                    <td class="text-end erp-mono fw-bold text-dark">${formatQty(d.stock_actual)} <span class="small fw-normal text-muted">${escapeHtml(info.unidadAbrev)}</span></td>
                    <td class="text-end erp-mono small text-secondary">${escapeHtml(pesoTxt)}</td>
                    <td class="text-end erp-mono fw-semibold text-dark">${formatMoneyPen(d.valor_total)}</td>
                    <td class="small erp-mono text-secondary text-nowrap">${escapeHtml(formatDateTimeUi(d.ultimo_movimiento_at))}</td>
                </tr>
            `;
        }).join('');

        const tr = document.createElement('tr');
        tr.dataset.desgloseFor = String(itemId);
        tr.className = 'table-light';
        tr.innerHTML = `
            <td colspan="10" class="py-2 px-3">
                <div class="small fw-semibold text-secondary mb-1">
                    ${renderIcon('almacenes', 'me-1 text-primary')}Desglose por almacén — <span class="erp-mono text-primary">${escapeHtml(info.sku)}</span> · ${escapeHtml(info.itemNombre)}
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 bg-white border rounded">
                        <thead class="table-light small">
                            <tr>
                                <th>Almacén</th>
                                <th class="text-end">Stock</th>
                                <th class="text-end">Peso</th>
                                <th class="text-end">Valor</th>
                                <th>Últ. movimiento</th>
                            </tr>
                        </thead>
                        <tbody>${filasHtml}</tbody>
                    </table>
                </div>
            </td>
        `;
        return tr;
    }

    function construirSubfilaLotes(rowKey) {
        const info = rowLotsMap.get(rowKey);
        if (!info || !Array.isArray(info.lotes) || info.lotes.length === 0) return null;

        const filasHtml = info.lotes.map((l) => {
            const badgeCls = BADGE_MAP[l.estado_badge] ?? 'erp-badge-info';
            const iconKey = l.estado_caducidad === 'VIGENTE'
                ? 'activo'
                : (l.estado_caducidad === 'POR_VENCER'
                    ? 'alerta_stock'
                    : (l.estado_caducidad === 'VENCIDO' ? 'error' : 'info'));
            const vencTxt = l.fecha_vencimiento ? formatDateUi(l.fecha_vencimiento) : 'Sin fecha';
            const diasTxt = l.dias_restantes !== null && l.dias_restantes !== undefined
                ? (l.dias_restantes < 0
                    ? `<span class="text-danger fw-semibold">(${Math.abs(l.dias_restantes)}d vencido)</span>`
                    : `<span class="text-secondary">(${l.dias_restantes}d)</span>`)
                : '';

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-dark">${renderIcon('lote', 'me-1 text-secondary')}${escapeHtml(l.lote_codigo)}</td>
                    <td class="small erp-mono text-nowrap">${escapeHtml(vencTxt)} ${diasTxt}</td>
                    <td class="text-end erp-mono fw-bold text-dark">${formatQty(l.stock_actual)} <span class="small fw-normal text-muted">${escapeHtml(info.unidadAbrev)}</span></td>
                    <td class="text-center"><span class="badge ${badgeCls}">${renderIcon(iconKey, 'me-1')}${escapeHtml(l.estado_etiqueta)}</span></td>
                    <td class="small erp-mono text-secondary text-nowrap">${escapeHtml(formatDateTimeUi(l.ultimo_movimiento_at))}</td>
                </tr>
            `;
        }).join('');

        const tr = document.createElement('tr');
        tr.dataset.lotesDetailFor = rowKey;
        tr.className = 'table-light';
        tr.innerHTML = `
            <td colspan="10" class="py-2 px-3">
                <div class="small fw-semibold text-secondary mb-1">
                    ${renderIcon('lote', 'me-1 text-primary')}Desglose de lotes activos (orden FEFO) — <span class="erp-mono text-primary">${escapeHtml(info.sku)}</span> · ${escapeHtml(info.almacenNombre)}
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 bg-white border rounded">
                        <thead class="table-light small">
                            <tr>
                                <th>Lote</th>
                                <th>Vencimiento (FEFO)</th>
                                <th class="text-end">Stock lote</th>
                                <th class="text-center">Estado caducidad</th>
                                <th>Últ. movimiento</th>
                            </tr>
                        </thead>
                        <tbody>${filasHtml}</tbody>
                    </table>
                </div>
            </td>
        `;
        return tr;
    }

    // Permitir abrir directamente con filtro de caducidad desde el Dashboard (/almacen/stock?tab=lotes o ?nivel=...)
    const urlParams = new URLSearchParams(window.location.search);
    const initialNivel = urlParams.get('nivel');
    const initialTab = urlParams.get('tab');
    if (filterNivel) {
        if (initialNivel && filterNivel.querySelector(`option[value="${initialNivel}"]`)) {
            filterNivel.value = initialNivel;
        } else if (initialTab === 'lotes') {
            filterNivel.value = 'LOTE_ALERTA';
        }
    }

    const tabla = createServerTable({
        endpoint: `${baseUrl}/almacen/stock/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'almacen_id', element: filterAlmacen },
            { name: 'tipo_item', element: filterTipo },
            { name: 'nivel', element: filterNivel },
        ],
        emptyTitle: 'Sin saldos registrados',
        emptyMessage: 'Los saldos aparecerán automáticamente al registrar movimientos de entrada en el Kardex.',
        onLoaded: ({ items, data, meta }) => {
            modoActual = data?.modo === 'almacen' ? 'almacen' : 'consolidado';
            currentPage = Number(meta?.page ?? 1);
            currentPerPage = Number(meta?.per_page ?? 25);

            rowLotsMap.clear();
            rowDesgloseMap.clear();
            items.forEach((item) => {
                const key = `${item.almacen_id}:${item.item_id}`;
                rowLotsMap.set(key, {
                    sku: item.sku,
                    almacenNombre: item.almacen_nombre,
                    unidadAbrev: item.unidad_abrev,
                    lotes: Array.isArray(item.lotes) ? item.lotes : [],
                });
                if (Array.isArray(item.desglose) && item.desglose.length > 0) {
                    rowDesgloseMap.set(String(item.item_id), {
                        sku: item.sku,
                        itemNombre: item.item_nombre,
                        unidadAbrev: item.unidad_abrev,
                        desglose: item.desglose,
                    });
                }
            });

            const r = data?.resumen ?? {};
            if (kpiConStock) kpiConStock.textContent = String(r.con_stock ?? 0);
            if (kpiRegistros) {
                const regCount = Number(r.registros ?? 0);
                kpiRegistros.textContent = modoActual === 'consolidado'
                    ? `${regCount} ${regCount === 1 ? 'ubicación' : 'ubicaciones'} en almacenes`
                    : `${regCount} ${regCount === 1 ? 'registro' : 'registros'} en almacén`;
            }
            if (kpiMinimo) kpiMinimo.textContent = String(r.alerta_minimo ?? 0);
            if (kpiAgotados) kpiAgotados.textContent = String(r.agotados ?? 0);
            if (kpiValor) kpiValor.textContent = formatMoneyPen(r.valor_total ?? 0);
            if (kpiToneladas) {
                const kg = Number(r.peso_total_kg ?? 0);
                const ton = Number(r.toneladas_total ?? 0);
                kpiToneladas.textContent = `${ton.toFixed(3)} t (${formatQty(kg)} kg)`;
            }

            const rl = data?.resumen_lotes ?? {};
            if (kpiLotesActivos) kpiLotesActivos.textContent = String(rl.total_activos ?? 0);
            if (kpiLotesVencidos) kpiLotesVencidos.textContent = String(rl.vencidos ?? 0);
            if (kpiLotesPorVencer) kpiLotesPorVencer.textContent = String(rl.por_vencer ?? 0);
            if (kpiLotesVigentes) kpiLotesVigentes.textContent = String(rl.vigentes ?? 0);
            if (kpiLotesCuarentena) kpiLotesCuarentena.textContent = String(rl.en_cuarentena ?? 0);
        },
        renderRow: (item, idx = 0) => {
            const numFila = ((currentPage - 1) * currentPerPage) + idx + 1;
            const rowKey = `${item.almacen_id}:${item.item_id}`;
            const badgeCls = BADGE_MAP[item.nivel_badge] ?? 'erp-badge-info';
            const iconKey = item.nivel === 'SALUDABLE'
                ? 'activo'
                : (item.nivel === 'MINIMO'
                    ? 'alerta_stock'
                    : (item.nivel === 'AGOTADO' ? 'inactivo' : 'info'));

            const esMultiAlmacen = modoActual === 'consolidado' && Number(item.almacenes_count ?? 0) > 1;
            let almacenCellHtml = '';
            if (esMultiAlmacen) {
                const nAlm = Number(item.almacenes_count);
                almacenCellHtml = `
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary py-0 px-2 d-inline-flex align-items-center gap-1"
                        data-toggle-desglose="${escapeHtml(String(item.item_id))}"
                        aria-expanded="false"
                        title="Ver desglose por almacén"
                    >
                        <span>${nAlm} almacenes</span>
                        <span data-chevron style="font-size: 0.7rem;">▾</span>
                    </button>
                `;
            } else {
                almacenCellHtml = `
                    <div class="fw-semibold text-dark small">${escapeHtml(item.almacen_nombre)}</div>
                    <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                        <span class="small erp-mono text-muted">${escapeHtml(item.almacen_codigo)}${item.sucursal_nombre ? ` · ${escapeHtml(item.sucursal_nombre)}` : ''}</span>
                    </div>
                `;
            }

            return `
                <tr data-stock-row="${escapeHtml(rowKey)}"${esMultiAlmacen ? ` data-stock-expandable="${escapeHtml(String(item.item_id))}" style="cursor: pointer;"` : ''}>
                    <td class="text-center small erp-mono text-secondary">${numFila}</td>
                    <td>${almacenCellHtml}</td>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.sku)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.item_nombre)}</div>
                        <div class="small text-secondary">${escapeHtml(item.tipo_etiqueta)}</div>
                    </td>
                    <td class="text-end erp-mono fw-bold ${item.nivel === 'AGOTADO' ? 'text-danger' : (item.nivel === 'MINIMO' ? 'text-warning' : 'text-dark')}">
                        <div>${formatQty(item.stock_actual)} <span class="small fw-normal text-muted">${escapeHtml(item.unidad_abrev)}</span></div>
                        ${Number(item.peso_total_kg ?? 0) > 0 ? `<div class="small fw-normal text-secondary">${formatQty(item.peso_total_kg)} kg (${Number(item.toneladas ?? 0).toFixed(3)} t)</div>` : ''}
                    </td>
                    <td class="text-end erp-mono small text-secondary">${formatQty(item.stock_minimo)}</td>
                    <td class="text-end erp-mono small text-secondary">${formatUnitCostPen(item.costo_promedio)}</td>
                    <td class="text-end erp-mono fw-semibold text-dark">${formatMoneyPen(item.valor_total)}</td>
                    <td class="text-center">
                        <span class="badge ${badgeCls}">${renderIcon(iconKey, 'me-1')}${escapeHtml(item.nivel_etiqueta)}</span>
                    </td>
                    <td class="small erp-mono text-secondary text-nowrap">${escapeHtml(formatDateTimeUi(item.ultimo_movimiento_at))}</td>
                </tr>
            `;
        },
    });

    tbody?.addEventListener('click', (event) => {
        // Toggle de desglose multi-almacén (clic en badge o en toda la fila expandible)
        const btnDesg = event.target.closest('button[data-toggle-desglose]');
        const expRow = btnDesg ? btnDesg.closest('tr') : event.target.closest('tr[data-stock-expandable]');
        if (expRow && !event.target.closest('button[data-toggle-lotes]')) {
            const itemId = expRow.dataset.stockExpandable || btnDesg?.dataset.toggleDesglose;
            if (!itemId) return;

            const existing = tbody.querySelector(`tr[data-desglose-for="${CSS.escape(itemId)}"]`);
            const badgeBtn = expRow.querySelector('button[data-toggle-desglose]');
            const chevron = badgeBtn?.querySelector('[data-chevron]');

            if (existing) {
                existing.remove();
                badgeBtn?.setAttribute('aria-expanded', 'false');
                if (chevron) chevron.textContent = '▾';
                return;
            }

            const subRow = construirSubfilaDesglose(itemId);
            if (subRow) {
                expRow.insertAdjacentElement('afterend', subRow);
                badgeBtn?.setAttribute('aria-expanded', 'true');
                if (chevron) chevron.textContent = '▴';
            }
            return;
        }

        const btn = event.target.closest('button[data-toggle-lotes]');
        if (!btn) return;
        const rowKey = btn.dataset.toggleLotes;
        const mainRow = btn.closest('tr');
        if (!rowKey || !mainRow) return;

        const existing = tbody.querySelector(`tr[data-lotes-detail-for="${CSS.escape(rowKey)}"]`);
        if (existing) {
            existing.remove();
            btn.setAttribute('aria-expanded', 'false');
            return;
        }

        const subRow = construirSubfilaLotes(rowKey);
        if (subRow) {
            mainRow.insertAdjacentElement('afterend', subRow);
            btn.setAttribute('aria-expanded', 'true');
        }
    });

    lotesResumenBar?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-quick-nivel]');
        if (!btn || !filterNivel) return;
        const val = btn.dataset.quickNivel || '';
        filterNivel.value = filterNivel.value === val ? '' : val;
        filterNivel.dispatchEvent(new Event('change', { bubbles: true }));
    });

    function construirQueryExport() {
        const params = new URLSearchParams();
        const q = searchInput?.value?.trim() ?? '';
        if (q) params.set('q', q);
        if (filterAlmacen?.value) params.set('almacen_id', filterAlmacen.value);
        if (filterTipo?.value) params.set('tipo_item', filterTipo.value);
        if (filterNivel?.value) params.set('nivel', filterNivel.value);
        return params.toString();
    }

    btnExcel?.addEventListener('click', () => {
        const qs = construirQueryExport();
        window.location.href = `${baseUrl}/almacen/reportes/stock/excel${qs ? `?${qs}` : ''}`;
    });

    btnPdf?.addEventListener('click', () => {
        const qs = construirQueryExport();
        window.open(`${baseUrl}/almacen/reportes/stock/pdf${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });

    tabla.load();
}
