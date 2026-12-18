/**
 * Módulo Almacén — Stock en Tiempo Real y Alertas de Mínimo.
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

    const tbody = document.getElementById('stockTableBody');
    const tableWrapper = document.getElementById('stockTableWrapper');
    const stateEl = document.getElementById('stockTableState');
    const summaryEl = document.getElementById('stockSummary');
    const paginationEl = document.getElementById('stockPagination');
    const perPageSelect = document.getElementById('stockPerPage');
    const searchInput = document.getElementById('stockSearch');
    const filterAlmacen = document.getElementById('stockFilterAlmacen');
    const filterTipoIndustrial = document.getElementById('stockFilterTipoIndustrial');
    const filterTipo = document.getElementById('stockFilterTipo');
    const filterNivel = document.getElementById('stockFilterNivel');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosStock');
    const btnExcel = document.getElementById('btnExportStockExcel');
    const btnPdf = document.getElementById('btnExportStockPdf');

    // Pestaña consolidada por ítem (multi-almacén)
    const tabConsBtn = document.getElementById('tabStockConsolidadoBtn');
    const consTbody = document.getElementById('stockConsTableBody');
    const consTableWrapper = document.getElementById('stockConsTableWrapper');
    const consStateEl = document.getElementById('stockConsTableState');
    const consSummaryEl = document.getElementById('stockConsSummary');
    const consPaginationEl = document.getElementById('stockConsPagination');
    const consPerPageSelect = document.getElementById('stockConsPerPage');
    const consSearchInput = document.getElementById('stockConsSearch');
    const consFilterTipoInd = document.getElementById('stockConsFilterTipoIndustrial');
    const consFilterTipo = document.getElementById('stockConsFilterTipo');
    const consBtnLimpiar = document.getElementById('btnLimpiarFiltrosStockCons');

    // Pestaña Lotes y caducidad (FEFO)
    const tabLotesBtn = document.getElementById('tabStockLotesBtn');
    const lotesTbody = document.getElementById('stockLotesTableBody');
    const lotesTableWrapper = document.getElementById('stockLotesTableWrapper');
    const lotesStateEl = document.getElementById('stockLotesTableState');
    const lotesSummaryEl = document.getElementById('stockLotesSummary');
    const lotesPaginationEl = document.getElementById('stockLotesPagination');
    const lotesPerPageSelect = document.getElementById('stockLotesPerPage');
    const lotesSearchInput = document.getElementById('stockLotesSearch');
    const lotesFilterAlmacen = document.getElementById('stockLotesFilterAlmacen');
    const lotesFilterEstado = document.getElementById('stockLotesFilterEstado');
    const lotesBtnLimpiar = document.getElementById('btnLimpiarFiltrosStockLotes');
    const kpiLotesActivos = document.getElementById('kpiLotesActivos');
    const kpiLotesVencidos = document.getElementById('kpiLotesVencidos');
    const kpiLotesPorVencer = document.getElementById('kpiLotesPorVencer');
    const kpiLotesVigentes = document.getElementById('kpiLotesVigentes');
    const kpiLotesCuarentena = document.getElementById('kpiLotesCuarentena');

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
        secondary: 'bg-light text-secondary border',
    });

    createSearchSelect(filterAlmacen, {
        placeholder: 'Todos los almacenes permitidos',
        wrapperClass: 'erp-ts-filter',
    });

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
            { name: 'tipo_industrial', element: filterTipoIndustrial },
            { name: 'tipo_item', element: filterTipo },
            { name: 'nivel', element: filterNivel },
        ],
        emptyTitle: 'Sin saldos registrados',
        emptyMessage: 'Los saldos aparecerán automáticamente al registrar movimientos de entrada en el Kardex.',
        onLoaded: ({ data }) => {
            const r = data?.resumen ?? {};
            if (kpiConStock) kpiConStock.textContent = String(r.con_stock ?? 0);
            if (kpiRegistros) kpiRegistros.textContent = `${Number(r.registros ?? 0)} registros totales`;
            if (kpiMinimo) kpiMinimo.textContent = String(r.alerta_minimo ?? 0);
            if (kpiAgotados) kpiAgotados.textContent = String(r.agotados ?? 0);
            if (kpiValor) kpiValor.textContent = formatMoneyPen(r.valor_total ?? 0);
            if (kpiToneladas) {
                const kg = Number(r.peso_total_kg ?? 0);
                const ton = Number(r.toneladas_total ?? 0);
                kpiToneladas.textContent = `${ton.toFixed(3)} t (${formatQty(kg)} kg)`;
            }
        },
        renderRow: (item) => {
            const badgeCls = BADGE_MAP[item.nivel_badge] ?? 'erp-badge-info';
            const almBadgeCls = BADGE_MAP[item.almacen_tipo_badge] ?? 'erp-badge-info';
            const iconKey = item.nivel === 'SALUDABLE'
                ? 'activo'
                : (item.nivel === 'MINIMO'
                    ? 'alerta_stock'
                    : (item.nivel === 'AGOTADO' ? 'inactivo' : 'info'));

            return `
                <tr>
                    <td>
                        <div class="fw-semibold text-dark small">${escapeHtml(item.almacen_nombre)}</div>
                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                            <span class="small erp-mono text-muted">${escapeHtml(item.almacen_codigo)} · ${escapeHtml(item.sucursal_nombre)}</span>
                            ${item.almacen_tipo_etiqueta ? `<span class="badge ${almBadgeCls}">${escapeHtml(item.almacen_tipo_etiqueta)}</span>` : ''}
                        </div>
                    </td>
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

    function construirQueryExport() {
        const params = new URLSearchParams();
        const q = searchInput?.value?.trim() ?? '';
        if (q) params.set('q', q);
        if (filterAlmacen?.value) params.set('almacen_id', filterAlmacen.value);
        if (filterTipoIndustrial?.value) params.set('tipo_industrial', filterTipoIndustrial.value);
        if (filterTipo?.value) params.set('tipo_item', filterTipo.value);
        if (filterNivel?.value) params.set('nivel', filterNivel.value);
        return params.toString();
    }

    let consLoaded = false;
    const tablaConsolidado = consTbody ? createServerTable({
        endpoint: `${baseUrl}/almacen/stock/consolidado`,
        tbody: consTbody,
        tableWrapper: consTableWrapper,
        stateEl: consStateEl,
        summaryEl: consSummaryEl,
        paginationEl: consPaginationEl,
        perPageSelect: consPerPageSelect,
        searchInput: consSearchInput,
        clearFiltersBtn: consBtnLimpiar,
        extraFilters: [
            { name: 'tipo_industrial', element: consFilterTipoInd },
            { name: 'tipo_item', element: consFilterTipo },
        ],
        emptyTitle: 'Sin ítems con saldo',
        emptyMessage: 'Cuando existan saldos en uno o más almacenes permitidos aparecerá aquí el desglose consolidado.',
        renderRow: (item) => {
            const chips = (Array.isArray(item.desglose) ? item.desglose : []).map((d) => {
                const zeroCls = Number(d.stock_actual) <= 0 ? ' text-danger' : ' text-dark';
                return `
                    <span class="erp-alm-pill-flag" title="${escapeHtml(d.almacen_nombre)} (${escapeHtml(d.almacen_tipo_etiqueta || '')})">
                        ${renderIcon('almacenes')}
                        <span>${escapeHtml(d.almacen_nombre)}:</span>
                        <strong class="erp-mono${zeroCls}">${formatQty(d.stock_actual)}</strong>
                    </span>
                `;
            }).join('');

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.sku)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.item_nombre)}</div>
                        <div class="small text-secondary">${escapeHtml(item.tipo_etiqueta)}</div>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">${chips || '<span class="small text-muted">—</span>'}</div>
                    </td>
                    <td class="text-end erp-mono fw-bold ${item.nivel === 'AGOTADO' ? 'text-danger' : (item.nivel === 'MINIMO' ? 'text-warning' : 'text-dark')}">
                        <div>${formatQty(item.stock_total)} <span class="small fw-normal text-muted">${escapeHtml(item.unidad_abrev)}</span></div>
                        ${Number(item.peso_total_kg ?? 0) > 0 ? `<div class="small fw-normal text-secondary">${formatQty(item.peso_total_kg)} kg (${Number(item.toneladas ?? 0).toFixed(3)} t)</div>` : ''}
                    </td>
                    <td class="text-end erp-mono fw-semibold text-dark">${formatMoneyPen(item.valor_total)}</td>
                    <td class="small erp-mono text-secondary text-nowrap">${escapeHtml(formatDateTimeUi(item.ultimo_movimiento_at))}</td>
                </tr>
            `;
        },
    }) : null;

    tabConsBtn?.addEventListener('shown.bs.tab', () => {
        if (!consLoaded && tablaConsolidado) {
            consLoaded = true;
            tablaConsolidado.load();
        }
    });

    if (lotesFilterAlmacen) {
        createSearchSelect(lotesFilterAlmacen, {
            placeholder: 'Todos los almacenes permitidos',
            wrapperClass: 'erp-ts-filter',
        });
    }

    let lotesLoaded = false;
    const tablaLotes = lotesTbody ? createServerTable({
        endpoint: `${baseUrl}/almacen/stock/lotes`,
        tbody: lotesTbody,
        tableWrapper: lotesTableWrapper,
        stateEl: lotesStateEl,
        summaryEl: lotesSummaryEl,
        paginationEl: lotesPaginationEl,
        perPageSelect: lotesPerPageSelect,
        searchInput: lotesSearchInput,
        clearFiltersBtn: lotesBtnLimpiar,
        extraFilters: [
            { name: 'almacen_id', element: lotesFilterAlmacen },
            { name: 'estado_caducidad', element: lotesFilterEstado },
        ],
        emptyTitle: 'Sin lotes con saldo activo',
        emptyMessage: 'Los lotes aparecen aquí automáticamente al ingresar ítems con "Controla lote / vencimiento" activo en el Kardex.',
        onLoaded: ({ data }) => {
            const r = data?.resumen ?? {};
            if (kpiLotesActivos) kpiLotesActivos.textContent = String(r.total_activos ?? 0);
            if (kpiLotesVencidos) kpiLotesVencidos.textContent = String(r.vencidos ?? 0);
            if (kpiLotesPorVencer) kpiLotesPorVencer.textContent = String(r.por_vencer ?? 0);
            if (kpiLotesVigentes) kpiLotesVigentes.textContent = String(r.vigentes ?? 0);
            if (kpiLotesCuarentena) kpiLotesCuarentena.textContent = String(r.en_cuarentena ?? 0);
        },
        renderRow: (l) => {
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
                    <td>
                        <div class="fw-semibold text-dark small">${escapeHtml(l.almacen_nombre)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(l.almacen_codigo)} · ${escapeHtml(l.sucursal_nombre)}</div>
                    </td>
                    <td>
                        <span class="erp-mono fw-semibold text-primary">${escapeHtml(l.sku)}</span>
                        <div class="small text-dark">${escapeHtml(l.item_nombre)}</div>
                    </td>
                    <td class="erp-mono fw-semibold text-dark text-nowrap">${renderIcon('lote', 'me-1 text-secondary')}${escapeHtml(l.lote_codigo)}</td>
                    <td class="small erp-mono text-nowrap">${escapeHtml(vencTxt)} ${diasTxt}</td>
                    <td class="text-end erp-mono fw-bold text-dark">${formatQty(l.stock_actual)} <span class="small fw-normal text-muted">${escapeHtml(l.unidad_abrev)}</span></td>
                    <td class="text-center">
                        <span class="badge ${badgeCls}">${renderIcon(iconKey, 'me-1')}${escapeHtml(l.estado_etiqueta)}</span>
                    </td>
                    <td class="small erp-mono text-secondary text-nowrap">${escapeHtml(formatDateTimeUi(l.ultimo_movimiento_at))}</td>
                </tr>
            `;
        },
    }) : null;

    tabLotesBtn?.addEventListener('shown.bs.tab', () => {
        if (!lotesLoaded && tablaLotes) {
            lotesLoaded = true;
            tablaLotes.load();
        }
    });

    // Permitir abrir directamente la pestaña de lotes desde el Dashboard (/almacen/stock?tab=lotes)
    const initialTab = new URLSearchParams(window.location.search).get('tab');
    if (initialTab === 'lotes' && tabLotesBtn && window.bootstrap?.Tab) {
        new window.bootstrap.Tab(tabLotesBtn).show();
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
