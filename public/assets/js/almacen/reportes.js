/**
 * Centro de Reportes — Catálogo compacto con buscador, pills por módulo, modal único y atajos por URL.
 */
import { createRemoteSelect } from '../core/select.js';
import { mostrarToast } from '../core/ui.js';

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
    const exportActionsWrap = document.getElementById('repModalExportActions');
    const btnModalExcel = document.getElementById('btnRepModalExcel');
    const btnModalPdf = document.getElementById('btnRepModalPdf');

    const repKxItem = document.getElementById('repKxItem');
    createRemoteSelect(repKxItem, {
        endpoint: `${baseUrl}/almacen/items/buscar`,
        placeholder: 'Todos los ítems...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
    });

    const repLpModo = document.getElementById('repLpModo');
    const repLpListaGroup = document.getElementById('repLpListaGroup');
    const repLpClienteGroup = document.getElementById('repLpClienteGroup');
    const repLpListaId = document.getElementById('repLpListaId');
    const repLpTerceroEl = document.getElementById('repLpTerceroId');
    const repLpTerceroTs = createRemoteSelect(repLpTerceroEl, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Buscar cliente por nombre, RUC o DNI...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
    });

    function actualizarModoTarifario() {
        const esCliente = (repLpModo?.value || 'LISTA') === 'CLIENTE';
        repLpListaGroup?.classList.toggle('d-none', esCliente);
        repLpClienteGroup?.classList.toggle('d-none', !esCliente);
    }

    repLpModo?.addEventListener('change', actualizarModoTarifario);

    let moduloActivo = 'todos';
    let reporteActivo = '';

    function activarModuloPill(mod) {
        if (!pillsWrap) return;
        const btn = pillsWrap.querySelector(`button[data-rep-filter-mod="${mod}"]`);
        if (!btn) return;
        pillsWrap.querySelectorAll('.nav-link').forEach((el) => {
            el.classList.remove('active');
            el.setAttribute('aria-selected', 'false');
        });
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
        moduloActivo = mod;
        filtrarCatalogo();
    }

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
        activarModuloPill(btn.dataset.repFilterMod || 'todos');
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

    function qsTomaFisica() {
        const p = new URLSearchParams();
        const alm = document.getElementById('repTfAlmacen')?.value;
        const tipo = document.getElementById('repTfTipo')?.value;
        const cat = document.getElementById('repTfCategoria')?.value;
        const incCero = document.getElementById('repTfIncluirCero')?.checked;
        if (alm) p.set('almacen_id', alm);
        if (tipo) p.set('tipo_item', tipo);
        if (cat) p.set('categoria_id', cat);
        if (incCero) p.set('incluir_cero', '1');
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

    function qsListasPrecios() {
        const modo = (repLpModo?.value || 'LISTA').toUpperCase();
        const p = new URLSearchParams({ modo });
        if (modo === 'CLIENTE') {
            const tid = Number(repLpTerceroEl?.value || 0);
            if (!tid) {
                mostrarToast('Selecciona un cliente para exportar su tarifa efectiva.', 'warning');
                return null;
            }
            p.set('tercero_id', String(tid));
            return p.toString();
        }

        const lid = Number(repLpListaId?.value || 0);
        if (!lid) {
            mostrarToast('Selecciona una lista de precios activa.', 'warning');
            return null;
        }
        p.set('lista_id', String(lid));
        return p.toString();
    }

    const REPORT_ENDPOINTS = {
        stock: {
            excel: `${baseUrl}/almacen/reportes/stock/excel`,
            pdf: `${baseUrl}/almacen/reportes/stock/pdf`,
            buildQs: qsStock,
        },
        toma_fisica: {
            excel: `${baseUrl}/almacen/reportes/toma-fisica/excel`,
            pdf: `${baseUrl}/almacen/reportes/toma-fisica`,
            pdfLabel: 'Imprimir',
            buildQs: qsTomaFisica,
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
        listas_precios: {
            excel: `${baseUrl}/ventas/listas-precios/reporte/excel`,
            pdf: `${baseUrl}/ventas/listas-precios/reporte/pdf`,
            buildQs: qsListasPrecios,
        },
    };

    function abrirModalReporte(card) {
        if (!card || !modal) return;
        const key = card.dataset.repOpen || '';
        if (!REPORT_ENDPOINTS[key]) return;

        reporteActivo = key;
        if (modalTitle) modalTitle.textContent = card.dataset.repTitle || 'Generar reporte';
        if (modalDesc) modalDesc.textContent = card.dataset.repDesc || '';

        const puedeExportarCard = card.dataset.repCanExport !== '0';
        exportActionsWrap?.classList.toggle('d-none', !puedeExportarCard);
        const pdfLabelSpan = btnModalPdf?.querySelector('span');
        if (pdfLabelSpan) {
            pdfLabelSpan.textContent = REPORT_ENDPOINTS[key]?.pdfLabel || 'PDF';
        }

        modalEl?.querySelectorAll('[data-rep-pane]').forEach((pane) => {
            pane.classList.toggle('d-none', pane.dataset.repPane !== key);
        });

        modal.show();
    }

    catalogGrid?.addEventListener('click', (ev) => {
        const card = ev.target.closest('button[data-rep-open]');
        if (!card) return;
        abrirModalReporte(card);
    });

    btnModalExcel?.addEventListener('click', () => {
        const cfg = REPORT_ENDPOINTS[reporteActivo];
        if (!cfg) return;
        const qs = cfg.buildQs();
        if (qs === null) return;
        window.location.href = `${cfg.excel}${qs ? `?${qs}` : ''}`;
    });

    btnModalPdf?.addEventListener('click', () => {
        const cfg = REPORT_ENDPOINTS[reporteActivo];
        if (!cfg) return;
        const qs = cfg.buildQs();
        if (qs === null) return;
        window.open(`${cfg.pdf}${qs ? `?${qs}` : ''}`, '_blank', 'noopener');
    });

    // Atajo estándar por URL: ?abrir=<clave>&...
    (function aplicarAtajoUrl() {
        const params = new URLSearchParams(window.location.search);
        const abrirKey = (params.get('abrir') || '').trim();
        if (!abrirKey || !REPORT_ENDPOINTS[abrirKey]) return;

        const card = catalogGrid?.querySelector(`button[data-rep-open="${CSS.escape(abrirKey)}"]`);
        if (!card) return;

        if (abrirKey === 'listas_precios') {
            const modoUrl = (params.get('modo') || '').trim().toUpperCase();
            if (repLpModo && (modoUrl === 'LISTA' || modoUrl === 'CLIENTE')) {
                repLpModo.value = modoUrl;
            }
            const listaIdUrl = (params.get('lista_id') || '').trim();
            if (listaIdUrl && repLpListaId && Number(listaIdUrl) > 0) {
                let opt = repLpListaId.querySelector(`option[value="${CSS.escape(listaIdUrl)}"]`);
                if (!opt) {
                    const listaNombreUrl = (params.get('lista_nombre') || '').trim();
                    if (listaNombreUrl) {
                        opt = document.createElement('option');
                        opt.value = listaIdUrl;
                        opt.textContent = listaNombreUrl;
                        repLpListaId.appendChild(opt);
                    }
                }
                if (opt) {
                    repLpListaId.value = listaIdUrl;
                }
            }
            const terceroIdUrl = (params.get('tercero_id') || '').trim();
            if (terceroIdUrl && Number(terceroIdUrl) > 0 && repLpTerceroTs) {
                const terceroLabelUrl = (params.get('tercero_label') || '').trim() || `Cliente #${terceroIdUrl}`;
                repLpTerceroTs.addOption({ value: terceroIdUrl, label: terceroLabelUrl });
                repLpTerceroTs.setValue(terceroIdUrl, true);
                if (repLpModo && !modoUrl) {
                    repLpModo.value = 'CLIENTE';
                }
            }
            actualizarModoTarifario();
        } else if (abrirKey === 'stock') {
            const alm = params.get('almacen_id');
            const tipo = params.get('tipo_item');
            const nivel = params.get('nivel');
            const selAlm = document.getElementById('repStockAlmacen');
            const selTipo = document.getElementById('repStockTipo');
            const selNivel = document.getElementById('repStockNivel');
            if (alm && selAlm) selAlm.value = alm;
            if (tipo && selTipo) selTipo.value = tipo;
            if (nivel && selNivel) selNivel.value = nivel;
        } else if (abrirKey === 'toma_fisica') {
            const alm = params.get('almacen_id');
            const tipo = params.get('tipo_item');
            const cat = params.get('categoria_id');
            const incCero = params.get('incluir_cero');
            const selAlm = document.getElementById('repTfAlmacen');
            const selTipo = document.getElementById('repTfTipo');
            const selCat = document.getElementById('repTfCategoria');
            const chkCero = document.getElementById('repTfIncluirCero');
            if (alm && selAlm) selAlm.value = alm;
            if (tipo && selTipo) selTipo.value = tipo;
            if (cat && selCat) selCat.value = cat;
            if (chkCero) chkCero.checked = incCero === '1' || incCero === 'true';
        } else if (abrirKey === 'kardex') {
            const alm = params.get('almacen_id');
            const desde = params.get('fecha_desde');
            const hasta = params.get('fecha_hasta');
            const tipo = params.get('tipo_operacion');
            const selAlm = document.getElementById('repKxAlmacen');
            const inpDesde = document.getElementById('repKxDesde');
            const inpHasta = document.getElementById('repKxHasta');
            const selTipo = document.getElementById('repKxTipo');
            if (alm && selAlm) selAlm.value = alm;
            if (desde && inpDesde) inpDesde.value = desde;
            if (hasta && inpHasta) inpHasta.value = hasta;
            if (tipo && selTipo) selTipo.value = tipo;
        } else if (abrirKey === 'envases') {
            const alm = params.get('almacen_id');
            const selAlm = document.getElementById('repEnvAlmacen');
            if (alm && selAlm) selAlm.value = alm;
        }

        const modCard = card.closest('[data-rep-item]')?.dataset?.repModulo;
        if (modCard) {
            activarModuloPill(modCard);
        }
        abrirModalReporte(card);
    })();
}
