/**
 * Módulo Almacén — Centro de Reportes PDF y Excel.
 */
import { createRemoteSelect } from '../core/select.js';

const rootEl = document.getElementById('erpReportesAlmacenApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const repKxItem = document.getElementById('repKxItem');

    createRemoteSelect(repKxItem, {
        endpoint: `${baseUrl}/almacen/items/buscar`,
        placeholder: 'Todos los ítems...',
        wrapperClass: 'erp-ts-modal-sm',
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

    document.getElementById('btnRepStockExcel')?.addEventListener('click', () => {
        const qs = qsStock();
        window.location.href = `${baseUrl}/almacen/reportes/stock/excel${qs ? `?${qs}` : ''}`;
    });
    document.getElementById('btnRepStockPdf')?.addEventListener('click', () => {
        const qs = qsStock();
        window.open(`${baseUrl}/almacen/reportes/stock/pdf${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });

    document.getElementById('btnRepKxExcel')?.addEventListener('click', () => {
        const qs = qsKardex();
        window.location.href = `${baseUrl}/almacen/reportes/kardex/excel${qs ? `?${qs}` : ''}`;
    });
    document.getElementById('btnRepKxPdf')?.addEventListener('click', () => {
        const qs = qsKardex();
        window.open(`${baseUrl}/almacen/reportes/kardex/pdf${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });

    document.getElementById('btnRepEnvExcel')?.addEventListener('click', () => {
        const qs = qsEnvases();
        window.location.href = `${baseUrl}/almacen/reportes/envases/excel${qs ? `?${qs}` : ''}`;
    });
    document.getElementById('btnRepEnvPdf')?.addEventListener('click', () => {
        const qs = qsEnvases();
        window.open(`${baseUrl}/almacen/reportes/envases/pdf${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });
}
