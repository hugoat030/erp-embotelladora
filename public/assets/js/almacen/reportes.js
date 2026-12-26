/**
 * Centro de Reportes — Catálogo compacto con buscador, pills por módulo y modal único.
 */
import { createRemoteSelect } from '../core/select.js';

const rootEl = document.getElementById('erpReportesAlmacenApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const searchInput = document.getElementById('repCatalogSearch');
    const pillsWrap = document.getElementById('repModulePills');
    const catalogGrid = document.getElementById('repCatalogGrid');
    const emptyState = document.getElementById('repCatalogEmpty');

    const modalEl = document.getElementById('modalGenerarReporte');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitle = document.getElementById('modalGenerarReporteTitle');
    const modalDesc = document.getElementById('modalGenerarReporteDesc');
    const btnModalExcel = document.getElementById('btnRepModalExcel');
    const btnModalPdf = document.getElementById('btnRepModalPdf');

    const repKxItem = document.getElementById('repKxItem');
    createRemoteSelect(repKxItem, {
        endpoint: `${baseUrl}/almacen/items/buscar`,
        placeholder: 'Todos los ítems...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
    });

    let moduloActivo = 'todos';
    let reporteActivo = '';

    function filtrarCatalogo() {
        const q = (searchInput?.value ?? '').trim().toLowerCase();
        let visibles = 0;

        catalogGrid?.querySelectorAll('[data-rep-item]').forEach((col) => {
            const mod = col.dataset.repModulo || '';
            const txt = col.dataset.repSearch || '';
            const coincideModulo = moduloActivo === 'todos' || mod === moduloActivo;
            const coincideTexto = q === '' || txt.includes(q);
            const mostrar = coincideModulo && coincideTexto;

            col.classList.toggle('d-none', !mostrar);
            if (mostrar) visibles += 1;
        });

        emptyState?.classList.toggle('d-none', visibles > 0);
    }

    searchInput?.addEventListener('input', filtrarCatalogo);

    pillsWrap?.addEventListener('click', (ev) => {
        const btn = ev.target.closest('button[data-rep-filter-mod]');
        if (!btn) return;
        pillsWrap.querySelectorAll('.nav-link').forEach((el) => {
            el.classList.remove('active');
            el.setAttribute('aria-selected', 'false');
        });
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
        moduloActivo = btn.dataset.repFilterMod || 'todos';
        filtrarCatalogo();
    });

    function qsStock() {
        const p = new URLSearchParams();
        const alm = document.getElementById('repStockAlmacen')?.value;
        const tipo = document.getElementById('repStockTipo')?.value;
        const nivel = document.getElementById('repStockNivel')?.value;
        if (alm) p.set('almacen_id', alm);
        if (tipo) p.set('tipo_item', tipo);
        if (nivel) p.set('nivel', nivel);
        return p.toString();
    }

    function qsKardex() {
        const p = new URLSearchParams();
        const alm = document.getElementById('repKxAlmacen')?.value;
        const item = repKxItem?.value;
        const desde = document.getElementById('repKxDesde')?.value;
        const hasta = document.getElementById('repKxHasta')?.value;
        const tipo = document.getElementById('repKxTipo')?.value;
        if (alm) p.set('almacen_id', alm);
        if (item) p.set('item_id', item);
        if (desde) p.set('fecha_desde', desde);
        if (hasta) p.set('fecha_hasta', hasta);
        if (tipo) p.set('tipo_operacion', tipo);
        return p.toString();
    }

    function qsEnvases() {
        const p = new URLSearchParams();
        const alm = document.getElementById('repEnvAlmacen')?.value;
        if (alm) p.set('almacen_id', alm);
        return p.toString();
    }

    const REPORT_ENDPOINTS = {
        stock: {
            excel: `${baseUrl}/almacen/reportes/stock/excel`,
            pdf: `${baseUrl}/almacen/reportes/stock/pdf`,
            buildQs: qsStock,
        },
        kardex: {
            excel: `${baseUrl}/almacen/reportes/kardex/excel`,
            pdf: `${baseUrl}/almacen/reportes/kardex/pdf`,
            buildQs: qsKardex,
        },
        envases: {
            excel: `${baseUrl}/almacen/reportes/envases/excel`,
            pdf: `${baseUrl}/almacen/reportes/envases/pdf`,
            buildQs: qsEnvases,
        },
    };

    catalogGrid?.addEventListener('click', (ev) => {
        const card = ev.target.closest('button[data-rep-open]');
        if (!card || !modal) return;

        const key = card.dataset.repOpen || '';
        if (!REPORT_ENDPOINTS[key]) return;

        reporteActivo = key;
        if (modalTitle) modalTitle.textContent = card.dataset.repTitle || 'Generar reporte';
        if (modalDesc) modalDesc.textContent = card.dataset.repDesc || '';

        modalEl?.querySelectorAll('[data-rep-pane]').forEach((pane) => {
            pane.classList.toggle('d-none', pane.dataset.repPane !== key);
        });

        modal.show();
    });

    btnModalExcel?.addEventListener('click', () => {
        const cfg = REPORT_ENDPOINTS[reporteActivo];
        if (!cfg) return;
        const qs = cfg.buildQs();
        window.location.href = `${cfg.excel}${qs ? `?${qs}` : ''}`;
    });

    btnModalPdf?.addEventListener('click', () => {
        const cfg = REPORT_ENDPOINTS[reporteActivo];
        if (!cfg) return;
        const qs = cfg.buildQs();
        window.open(`${cfg.pdf}${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });
}
