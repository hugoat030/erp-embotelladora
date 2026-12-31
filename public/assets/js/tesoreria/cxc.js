/**
 * Módulo Tesorería — Cuentas por Cobrar (Ventas) con voucher único FIFO.
 */
import { initCarteraModule } from './cartera_shared.js';

initCarteraModule({
    rootId: 'erpTesCxcApp',
    prefix: 'cxc',
    permKey: 'cobrar',
    rolTercero: 'CLIENTE',
    labelTercero: 'Cliente',
    labelTerceroMin: 'cliente',
    placeholderTodosTerceros: 'Todos los clientes',
    placeholderBuscarTercero: 'Buscar cliente...',
    textoSinTercero: 'Selecciona un cliente e ingresa un monto para simular el reparto FIFO.',
    labelAccionRow: 'Cobrar',
    btnRowClass: 'btn-outline-success',
    codigoField: 'codigo_venta',
    filterTerceroId: 'cxcFilterCliente',
    histTerceroId: 'cxcHistCliente',
    modalId: 'modalCobroCxc',
    formId: 'formCobroCxc',
    btnNuevoId: 'btnNuevoVoucherCxc',
    btnConfirmarId: 'btnConfirmarCobro',
    btnLimpiarDocsId: 'btnLimpiarCxc',
    btnLimpiarHistId: 'btnLimpiarCxcHist',
    tabHistBtnId: 'tabCxcHistBtn',
    modalDetalleId: 'modalCxcVoucherDetalle',
    docsEndpoint: '/tesoreria/cxc/listar',
    histEndpoint: '/tesoreria/cxc/historial',
    previewEndpoint: '/tesoreria/cxc/preview-fifo',
    submitEndpoint: '/tesoreria/cxc/cobrar-fifo',
    updateKpis: (kpis, fmt) => {
        const elCont = document.getElementById('kpiCxcContadoPen');
        const elCred = document.getElementById('kpiCxcCreditoPen');
        const elVenc = document.getElementById('kpiCxcVencido');
        const elAnt = document.getElementById('kpiCxcAnticiposPen');
        if (elCont) elCont.textContent = fmt(kpis.cobranza_contado_pen ?? 0, 'PEN');
        if (elCred) elCred.textContent = fmt(kpis.cartera_credito_pen ?? 0, 'PEN');
        if (elVenc) elVenc.textContent = fmt(kpis.vencido_pen ?? 0, 'PEN');
        if (elAnt) elAnt.textContent = fmt(kpis.anticipos?.pen ?? 0, 'PEN');
    },
});
