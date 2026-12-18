/**
 * Módulo Almacén — Stock en Tiempo Real y Alertas de Mínimo.
 */
import { formatDateTimeUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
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
        },
        renderRow: (item) => {
            const badgeCls = BADGE_MAP[item.nivel_badge] ?? 'erp-badge-info';
            const iconKey = item.nivel === 'SALUDABLE' ? 'activo' : (item.nivel === 'MINIMO' ? 'alerta_stock' : 'inactivo');

            return `
                <tr>
                    <td>
                        <div class="fw-semibold text-dark small">${escapeHtml(item.almacen_nombre)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(item.almacen_codigo)} · ${escapeHtml(item.sucursal_nombre)}</div>
                    </td>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.sku)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.item_nombre)}</div>
                        <div class="small text-secondary">${escapeHtml(item.tipo_etiqueta)}</div>
                    </td>
                    <td class="text-end erp-mono fw-bold ${item.nivel === 'AGOTADO' ? 'text-danger' : (item.nivel === 'MINIMO' ? 'text-warning' : 'text-dark')}">
                        ${formatQty(item.stock_actual)} <span class="small fw-normal text-muted">${escapeHtml(item.unidad_abrev)}</span>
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
