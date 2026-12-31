/**
 * Módulo Tesorería — Cuentas por Pagar (Compras) con voucher único FIFO.
 */
import { initCarteraModule } from './cartera_shared.js';

initCarteraModule({
    rootId: 'erpTesCxpApp',
    prefix: 'cxp',
    permKey: 'pagar',
    rolTercero: 'PROVEEDOR',
    labelTercero: 'Proveedor',
    labelTerceroMin: 'proveedor',
    placeholderTodosTerceros: 'Todos los proveedores',
    placeholderBuscarTercero: 'Buscar proveedor...',
    textoSinTercero: 'Selecciona un proveedor e ingresa un monto para simular el reparto FIFO.',
    labelAccionRow: 'Pagar',
    btnRowClass: 'btn-outline-primary',
    codigoField: 'codigo_compra',
    filterTerceroId: 'cxpFilterProveedor',
    histTerceroId: 'cxpHistProveedor',
    modalId: 'modalPagoCxp',
    formId: 'formPagoCxp',
    btnNuevoId: 'btnNuevoVoucherCxp',
    btnConfirmarId: 'btnConfirmarPago',
    btnLimpiarDocsId: 'btnLimpiarCxp',
    btnLimpiarHistId: 'btnLimpiarCxpHist',
    tabHistBtnId: 'tabCxpHistBtn',
    modalDetalleId: 'modalCxpVoucherDetalle',
    docsEndpoint: '/tesoreria/cxp/listar',
    histEndpoint: '/tesoreria/cxp/historial',
    previewEndpoint: '/tesoreria/cxp/preview-fifo',
    submitEndpoint: '/tesoreria/cxp/pagar-fifo',
    updateKpis: (kpis, fmt) => {
        const elPen = document.getElementById('kpiCxpPen');
        const elUsd = document.getElementById('kpiCxpUsd');
        const elVenc = document.getElementById('kpiCxpVencido');
        const elAnt = document.getElementById('kpiCxpAnticiposPen');
        if (elPen) elPen.textContent = fmt(kpis.por_pagar_pen ?? 0, 'PEN');
        if (elUsd) elUsd.textContent = fmt(kpis.por_pagar_usd ?? 0, 'USD');
        if (elVenc) elVenc.textContent = fmt(kpis.vencido_pen ?? 0, 'PEN');
        if (elAnt) elAnt.textContent = fmt(kpis.anticipos?.pen ?? 0, 'PEN');
    },
});
