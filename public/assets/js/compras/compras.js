/**
 * Módulo Compras — Registro en Borrador, Confirmación Multi-Almacén con Ingreso a Kardex,
 * Pago Inmediato opcional (Tesorería CxP), Impresión y Anulación ACID.
 */
import { apiFetch } from '../core/api.js';
import { cargarAdjuntosEntidad, createAdjuntosController, renderListaAdjuntosHtml } from '../core/adjuntos.js';
import { abreviarRazonSocial, formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, invalidateRemoteSelectCache } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';
import { createCompraIAController } from './compra_ia.js';
import { cargarVouchersEnContenedor } from '../tesoreria/vouchers_doc.js';

const rootEl = document.getElementById('erpComprasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiComprasTotal');
    const kpiBorradores = document.getElementById('kpiComprasBorradores');
    const kpiConfirmadas = document.getElementById('kpiComprasConfirmadas');
    const kpiMonto = document.getElementById('kpiComprasMonto');

    const tbody = document.getElementById('comprasTableBody');
    const tableWrapper = document.getElementById('comprasTableWrapper');
    const stateEl = document.getElementById('comprasTableState');
    const summaryEl = document.getElementById('comprasSummary');
    const paginationEl = document.getElementById('comprasPagination');
    const perPageSelect = document.getElementById('comprasPerPage');
    const searchInput = document.getElementById('comprasSearch');
    const filterProveedor = document.getElementById('comprasFilterProveedor');
    const filterTipo = document.getElementById('comprasFilterTipo');
    const filterEstado = document.getElementById('comprasFilterEstado');
    const filterDesde = document.getElementById('comprasFilterDesde');
    const filterHasta = document.getElementById('comprasFilterHasta');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosCompras');
    const btnNueva = document.getElementById('btnNuevaCompra');
    const btnExcel = document.getElementById('btnExportComprasExcel');

    // Modal Crear / Editar Borrador
    const modalEl = document.getElementById('modalCompra');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalCompraTitleText');
    const form = document.getElementById('formCompra');
    const selectProveedor = document.getElementById('cmp_tercero_id');
    const selectTipoCompra = document.getElementById('cmp_tipo_compra');
    const gastoWrap = document.getElementById('cmpGastoWrap');
    const selectConceptoGasto = document.getElementById('cmp_concepto_id');
    const inputDescGasto = document.getElementById('cmp_descripcion_gasto');
    const inputMontoGasto = document.getElementById('cmp_monto_gasto');
    const detalleTitleWrap = document.getElementById('cmpDetalleTitleWrap');
    const detalleLineasWrap = document.getElementById('cmpDetalleLineasWrap');
    const nroGuiaWrap = document.getElementById('cmpNroGuiaWrap');
    const inputNroGuia = document.getElementById('cmp_nro_guia_referencia');
    const observacionesWrap = document.getElementById('cmpObservacionesWrap');
    const selectMoneda = document.getElementById('cmp_moneda');
    const tcWrap = document.getElementById('cmpTcWrap');
    const inputTc = document.getElementById('cmp_tc');
    const selectModoIgv = document.getElementById('cmp_modo_igv');
    const colPrecioLabel = document.getElementById('cmpColPrecioLabel');
    const thLote = document.getElementById('cmpThLote');
    const lineasBody = document.getElementById('cmpLineasBody');
    const btnAgregarLinea = document.getElementById('btnAgregarLineaCompra');
    const errorBox = document.getElementById('cmpLineasErrorBox');
    const subtotalWrap = document.getElementById('cmpSubtotalWrap');
    const igvWrapSummary = document.getElementById('cmpIgvWrapSummary');
    const subtotalNetoEl = document.getElementById('cmpSubtotalNeto');
    const igvMontoEl = document.getElementById('cmpIgvMonto');
    const totalDocEl = document.getElementById('cmpTotalDoc');
    const btnGuardar = document.getElementById('btnGuardarCompra');

    // Modal Detalle
    const modalDetEl = document.getElementById('modalCompraDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detTitulo = document.getElementById('cmpDetTitulo');
    const detBody = document.getElementById('cmpDetBody');

    // Modal Imprimir
    const modalPrintEl = document.getElementById('modalCompraPrint');
    const modalPrint = modalPrintEl ? new window.bootstrap.Modal(modalPrintEl) : null;
    const formPrint = document.getElementById('formCompraPrint');
    const printTitleText = document.getElementById('modalCompraPrintTitleText');
    const printFormato = document.getElementById('cmpPrintFormato');
    const printCopias = document.getElementById('cmpPrintCopias');
    const hiddenPrintFrame = document.getElementById('cmpHiddenPrintFrame');
    let printCompraId = 0;

    // Modal Confirmar Compra (Multi-almacén + Fecha recepción + Pago inmediato opcional)
    const modalConfEl = document.getElementById('modalConfirmarCompra');
    const modalConf = modalConfEl ? new window.bootstrap.Modal(modalConfEl) : null;
    const formConf = document.getElementById('formConfirmarCompra');
    const confTitleText = document.getElementById('confCompraTitleText');
    const confProveedorEl = document.getElementById('confCompraProveedor');
    const confFechaEmisionEl = document.getElementById('confCompraFechaEmision');
    const confTotalEl = document.getElementById('confCompraTotal');
    const confFechaRecepcion = document.getElementById('conf_cmp_fecha_recepcion');
    const confPagoSwitchWrap = document.getElementById('confCmpPagoSwitchWrap');
    const confRegistrarPago = document.getElementById('conf_cmp_registrar_pago');
    const confPagoFieldsWrap = document.getElementById('confCmpPagoFieldsWrap');
    const confCuentaId = document.getElementById('conf_cmp_cuenta_id');
    const confMetodoPago = document.getElementById('conf_cmp_metodo_pago');
    const confNumeroOperacion = document.getElementById('conf_cmp_numero_operacion');
    const confVoucher = document.getElementById('conf_cmp_voucher');
    const confVoucherReq = document.getElementById('conf_cmp_voucher_req');
    function sincronizarVoucherConfCompra() {
        if (confVoucher) confVoucher.required = false;
        if (confVoucherReq) {
            confVoucherReq.textContent = '(opcional)';
            confVoucherReq.className = 'text-secondary fw-normal';
        }
    }
    confMetodoPago?.addEventListener('change', sincronizarVoucherConfCompra);
    confCuentaId?.addEventListener('change', () => setTimeout(sincronizarVoucherConfCompra, 0));
    confRegistrarPago?.addEventListener('change', () => {
        if (confVoucher && !confRegistrarPago.checked) {
            confVoucher.value = '';
            confVoucher.classList.remove('is-invalid');
        }
        sincronizarVoucherConfCompra();
    });
    const confAlert = document.getElementById('confCmpAlert');
    const confAlertText = document.getElementById('confCmpAlertText');
    const confLineasBody = document.getElementById('confCmpLineasBody');
    const btnConfEditarBorrador = document.getElementById('btnConfCmpEditarBorrador');
    const btnEjecutarConfirmar = document.getElementById('btnEjecutarConfirmarCompra');

    // Modal Completar Comprobante
    const modalCompEl = document.getElementById('modalCompletarComprobante');
    const modalComp = modalCompEl ? new window.bootstrap.Modal(modalCompEl) : null;
    const formComp = document.getElementById('formCompletarComprobante');
    const cmpCompTitulo = document.getElementById('cmpCompTitulo');
    const btnGuardarComp = document.getElementById('btnGuardarCompletarComp');

    const adjuntosCtrl = createAdjuntosController({
        baseUrl,
        onChanged: () => tabla.reload(),
    });

    const origenInput = document.getElementById('cmp_origen');
    const compraIaCtrl = createCompraIAController({
        baseUrl,
        onApplySuggestion: async (data) => {
            if (origenInput && data.origen_ia) {
                origenInput.value = String(data.origen_ia);
            }
            if (data.tercero_id && tsModalProveedor) {
                tsModalProveedor.clear(true);
                tsModalProveedor.addOption({
                    value: String(data.tercero_id),
                    label: String(data.tercero_nombre || ''),
                    sublabel: String(data.tercero_documento || ''),
                });
                tsModalProveedor.setValue(String(data.tercero_id), true);
            }
            if (data.moneda && selectMoneda) {
                selectMoneda.value = String(data.moneda);
                actualizarMonedaUi();
            }
            if (data.fecha_emision) {
                const fEl = document.getElementById('cmp_fecha_emision');
                if (fEl) fEl.value = String(data.fecha_emision);
            }
            if (data.nro_guia_referencia) {
                const gEl = document.getElementById('cmp_nro_guia_referencia');
                if (gEl) gEl.value = String(data.nro_guia_referencia);
            }
            if (data.observaciones) {
                const oEl = document.getElementById('cmp_observaciones');
                if (oEl) oEl.value = String(data.observaciones);
            }

            const provIaId = Number(data.tercero_id || selectProveedor?.value || 0);
            await cargarUltimosPreciosProveedor(provIaId);

            if (Array.isArray(data.lineas) && data.lineas.length > 0) {
                limpiarLineasModal();
                for (const ln of data.lineas) {
                    await agregarLineaCompra(ln);
                }
                recalcularTotales();
            }
            isDirty = true;
        },
    });

    const ESTADO_BADGE = Object.freeze({
        BORRADOR: 'erp-badge-warning',
        CONFIRMADO: 'erp-badge-success',
        ANULADO: 'erp-badge-danger',
    });

    const METODO_LABELS = Object.freeze({
        EFECTIVO: 'EFECTIVO',
        YAPE_PLIN: 'YAPE / PLIN',
        TRANSFERENCIA: 'TRANSFERENCIA',
        DEPOSITO: 'DEPÓSITO',
        TARJETA: 'TARJETA',
        CHEQUE: 'CHEQUE',
    });

    let isDirty = false;
    let lineaSeq = 0;
    let confAsigSeq = 0;
    let detalleActual = null;
    let proveedorPreloadToken = 0;
    const rowItemMeta = new WeakMap();
    const ultimosPreciosProveedorMap = new Map();

    const confState = {
        compraId: 0,
        codigo: '',
        fechaEmision: '',
        condicionPago: 'CONTADO',
        moneda: 'PEN',
        total: 0,
        almacenes: [],
        cuentas: [],
        lineas: [],
        asignaciones: [],
    };

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function hoyIso() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    }

    function formatMoneyMoneda(val, moneda = 'PEN') {
        const num = Number(val || 0);
        if (String(moneda).toUpperCase() === 'USD') {
            return `$ ${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }
        return formatMoneyPen(num);
    }

    function formatUnitPriceMoneda(val, moneda = 'PEN') {
        const num = Number(val || 0);
        if (String(moneda).toUpperCase() === 'USD') {
            return `$ ${num.toLocaleString('en-US', { minimumFractionDigits: 4, maximumFractionDigits: 4 })}`;
        }
        return formatUnitCostPen(num);
    }

    function invalidarCacheSelectoresItemsModal() {
        lineasBody?.querySelectorAll('[data-cmp-field="item_id"]').forEach((sel) => {
            if (sel?.tomselect) {
                invalidateRemoteSelectCache(sel.tomselect);
            }
        });
    }

    async function cargarUltimosPreciosProveedor(terceroId) {
        const token = ++proveedorPreloadToken;
        ultimosPreciosProveedorMap.clear();
        invalidarCacheSelectoresItemsModal();

        const provId = Number(terceroId || 0);
        if (provId <= 0) return;

        try {
            const res = await apiFetch(`${baseUrl}/compras/ultimos-precios-proveedor?tercero_id=${provId}`, { method: 'GET' });
            if (token !== proveedorPreloadToken || !res.ok) return;
            const items = Array.isArray(res.data?.items) ? res.data.items : [];
            items.forEach((it) => {
                const itemId = Number(it.item_id || 0);
                if (itemId > 0) {
                    ultimosPreciosProveedorMap.set(itemId, it);
                }
            });
        } catch {
            // Degradación silenciosa al ingreso manual si falla la consulta histórica
        }
    }

    function abrirModalImpresion(compraId, codigo = '') {
        printCompraId = Number(compraId);
        if (printTitleText) printTitleText.textContent = codigo ? `Imprimir ${codigo}` : 'Imprimir compra';
        if (printFormato) printFormato.value = 'a4';
        if (printCopias) printCopias.value = '1';
        modalPrint?.show();
    }

    formPrint?.addEventListener('submit', (ev) => {
        ev.preventDefault();
        if (!printCompraId) return;
        const formato = printFormato?.value || 'a4';
        const copias = Math.max(1, Math.min(10, Number(printCopias?.value || 1)));
        const url = `${baseUrl}/compras/imprimir?id=${printCompraId}&formato=${encodeURIComponent(formato)}&copias=${copias}`;
        modalPrint?.hide();

        if (hiddenPrintFrame) {
            hiddenPrintFrame.src = url;
            hiddenPrintFrame.onload = () => {
                try {
                    hiddenPrintFrame.contentWindow?.focus();
                    hiddenPrintFrame.contentWindow?.print();
                } catch {
                    window.open(url, '_blank', 'noopener');
                }
            };
        } else {
            window.open(url, '_blank', 'noopener');
        }
    });

    function clearErrors() {
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form?.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
        if (errorBox) errorBox.textContent = '';
    }

    function applyErrors(errors) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            if (k === 'lineas' && errorBox) {
                errorBox.innerHTML = `<span class="text-danger fw-semibold">${renderIcon('error', 'me-1')}${escapeHtml(msg)}</span>`;
                continue;
            }
            const inp = form?.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = form?.querySelector(`[data-error-for="${k}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setBusy(busy, label = 'Guardando...') {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>${escapeHtml(label)}</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function itemDuplicadoEnOtraLinea(trActual, itemId, optMeta = null) {
        if (!itemId || Number(itemId) <= 0) return false;
        const loteActual = (trActual.querySelector('[data-cmp-field="lote_codigo"]')?.value || '').trim().toUpperCase();
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
        for (const otra of rows) {
            if (otra === trActual) continue;
            const otroItemId = Number(otra.querySelector('[data-cmp-field="item_id"]')?.value || 0);
            if (otroItemId !== Number(itemId)) continue;
            const controlaLote = Boolean(optMeta?.controla_lote ?? rowItemMeta.get(otra)?.controla_lote);
            if (!controlaLote) {
                return true;
            }
            const otroLote = (otra.querySelector('[data-cmp-field="lote_codigo"]')?.value || '').trim().toUpperCase();
            if (otroLote === loteActual) {
                return true;
            }
        }
        return false;
    }

    function obtenerIdsBloqueadosParaLinea(trActual) {
        const bloqueados = new Set();
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
        for (const otra of rows) {
            if (otra === trActual) continue;
            const oid = Number(otra.querySelector('[data-cmp-field="item_id"]')?.value || 0);
            if (oid <= 0) continue;
            const controlaLote = Boolean(rowItemMeta.get(otra)?.controla_lote);
            if (!controlaLote) {
                bloqueados.add(oid);
            }
        }
        return bloqueados;
    }

    function actualizarMonedaUi() {
        const esUsd = (selectMoneda?.value || 'PEN') === 'USD';
        tcWrap?.classList.toggle('d-none', !esUsd);
        if (!esUsd && inputTc) inputTc.value = '1.0000';
        recalcularTotales();
    }

    function sincronizarColumnaLote() {
        const rows = Array.from(lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? []);
        let hayLote = false;
        const estados = rows.map((tr) => {
            const meta = rowItemMeta.get(tr);
            const loteVal = (tr.querySelector('[data-cmp-field="lote_codigo"]')?.value || '').trim();
            const vencVal = (tr.querySelector('[data-cmp-field="fecha_vencimiento"]')?.value || '').trim();
            const req = Boolean(meta?.controla_lote) || loteVal !== '' || vencVal !== '';
            if (req) hayLote = true;
            return req;
        });

        thLote?.classList.toggle('d-none', !hayLote);
        rows.forEach((tr, i) => {
            const td = tr.querySelector('td[data-cmp-col="lote"]');
            const loteInp = tr.querySelector('[data-cmp-field="lote_codigo"]');
            const vencInp = tr.querySelector('[data-cmp-field="fecha_vencimiento"]');
            td?.classList.toggle('d-none', !hayLote);
            tr.classList.toggle('has-lote', estados[i]);
            if (loteInp) {
                loteInp.classList.toggle('d-none', hayLote && !estados[i]);
            }
            if (vencInp) {
                vencInp.classList.toggle('d-none', hayLote && !estados[i]);
            }
            let naEl = td?.querySelector('[data-cmp-lote-na]');
            if (hayLote && !estados[i]) {
                if (!naEl && td) {
                    naEl = document.createElement('span');
                    naEl.dataset.cmpLoteNa = '1';
                    naEl.className = 'small text-muted d-block text-center';
                    naEl.textContent = '—';
                    td.appendChild(naEl);
                }
            } else if (naEl) {
                naEl.remove();
            }
        });
    }

    function renumerarFilas() {
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
        rows.forEach((tr, idx) => {
            const numEl = tr.querySelector('[data-cmp-num]');
            if (numEl) numEl.textContent = String(idx + 1);
        });
    }

    function obtenerOpcionUnidadActiva(tr) {
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
        const opt = selUnd?.selectedOptions?.[0];
        if (!opt || !opt.value) return null;
        const itemUndRaw = opt.dataset.itemUnidadId || '';
        return {
            unidadId: Number(opt.dataset.unidadId || 0),
            itemUnidadId: itemUndRaw !== '' ? Number(itemUndRaw) : null,
            factor: Number(opt.dataset.factor || 1),
            esBase: opt.dataset.esBase === '1',
            abrev: opt.dataset.abrev || tr.dataset.unidadBaseAbrev || 'und',
        };
    }

    function poblarUnidadesLinea(tr, itemOpt, { selectedItemUnidadId = null, selectedUnidadId = null } = {}) {
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
        if (!selUnd) return;
        selUnd.innerHTML = '';

        if (!itemOpt) {
            selUnd.innerHTML = '<option value="">—</option>';
            selUnd.disabled = true;
            return;
        }

        const provActual = Number(selectProveedor?.value || 0);
        const selConvId = selectedItemUnidadId ? Number(selectedItemUnidadId) : 0;
        const rawUnidades = Array.isArray(itemOpt.unidades) ? itemOpt.unidades : [];
        const unidadesFiltradas = rawUnidades
            .filter((u) => {
                if (u.es_base) return true;
                if (selConvId > 0 && Number(u.item_unidad_id || 0) === selConvId) return true;
                const uProv = u.tercero_id ? Number(u.tercero_id) : 0;
                if (provActual > 0 && uProv > 0 && uProv !== provActual) return false;
                return true;
            })
            .sort((a, b) => {
                if (a.es_base !== b.es_base) return a.es_base ? -1 : 1;
                const aMatch = provActual > 0 && Number(a.tercero_id || 0) === provActual ? 0 : 1;
                const bMatch = provActual > 0 && Number(b.tercero_id || 0) === provActual ? 0 : 1;
                return aMatch - bMatch;
            });

        unidadesFiltradas.forEach((u) => {
            const o = document.createElement('option');
            o.value = u.es_base ? 'BASE' : `CONV:${u.item_unidad_id}`;
            o.dataset.unidadId = String(u.unidad_id);
            o.dataset.itemUnidadId = u.item_unidad_id ? String(u.item_unidad_id) : '';
            o.dataset.factor = String(u.factor_conversion);
            o.dataset.esBase = u.es_base ? '1' : '0';
            o.dataset.abrev = String(u.abreviatura || itemOpt.unidad_abrev || 'und');

            if (u.es_base) {
                o.textContent = `${u.nombre} (${u.abreviatura})`;
            } else if (u.etiqueta && String(u.etiqueta).trim() !== '') {
                o.textContent = `${u.nombre} — ${u.etiqueta} (×${u.factor_conversion})`;
            } else {
                o.textContent = `${u.nombre} (×${u.factor_conversion})`;
            }
            selUnd.appendChild(o);
        });

        if (selectedItemUnidadId) {
            const target = `CONV:${selectedItemUnidadId}`;
            if (selUnd.querySelector(`option[value="${target}"]`)) {
                selUnd.value = target;
            }
        } else if (selectedUnidadId && Number(selectedUnidadId) === Number(itemOpt.unidad_base_id)) {
            selUnd.value = 'BASE';
        }
        selUnd.disabled = false;
    }

    function aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad = false, forzar = false } = {}) {
        if (!forzar && tr.dataset.precioManual === '1') return;

        const itemId = Number(tr.querySelector('[data-cmp-field="item_id"]')?.value || 0);
        const precioInp = tr.querySelector('[data-cmp-field="precio_unitario"]');
        if (itemId <= 0 || !precioInp) return;

        const itemOpt = rowItemMeta.get(tr) || null;
        const hist = ultimosPreciosProveedorMap.get(itemId) || null;
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
        const monedaActual = String(selectMoneda?.value || 'PEN').toUpperCase();
        const modoIgvActual = String(selectModoIgv?.value || 'INCLUYE_IGV');

        if (hist) {
            if (cambiarUnidad && selUnd && !selUnd.disabled) {
                const targetConv = hist.item_unidad_id ? `CONV:${hist.item_unidad_id}` : '';
                if (targetConv && selUnd.querySelector(`option[value="${targetConv}"]`)) {
                    selUnd.value = targetConv;
                } else if (!hist.item_unidad_id && Number(hist.unidad_id) === Number(itemOpt?.unidad_base_id || 0)) {
                    selUnd.value = 'BASE';
                } else {
                    const matchOpt = Array.from(selUnd.options).find((o) => (
                        Number(o.dataset.unidadId || 0) === Number(hist.unidad_id || 0)
                        && Math.abs(Number(o.dataset.factor || 1) - Number(hist.factor_conversion || 1)) < 0.0001
                    ));
                    if (matchOpt) {
                        selUnd.value = matchOpt.value;
                    }
                }
            }

            const monedaHist = String(hist.moneda || 'PEN').toUpperCase();
            if (monedaHist !== monedaActual) {
                if (forzar || tr.dataset.precioAuto === '1') {
                    precioInp.value = '0.0000';
                    tr.dataset.precioAuto = '1';
                }
                return;
            }

            const und = obtenerOpcionUnidadActiva(tr);
            const factorActual = Math.max(0.0001, Number(und?.factor || 1));
            const factorHist = Math.max(0.0001, Number(hist.factor_conversion || 1));
            const modoIgvHist = String(hist.modo_igv || 'INCLUYE_IGV');
            const tasaIgv = (Number(hist.igv_porcentaje || 18) || 18) / 100;
            const actualIncluye = modoIgvActual === 'INCLUYE_IGV';
            const histIncluye = modoIgvHist === 'INCLUYE_IGV';

            let precioSugerido = 0;
            if (Math.abs(factorActual - factorHist) < 0.00005 && actualIncluye === histIncluye) {
                precioSugerido = Number(hist.precio_presentacion || 0);
            } else {
                const precioNetoPres = Number(hist.costo_base_sin_igv || 0) * factorActual;
                precioSugerido = actualIncluye ? precioNetoPres * (1 + tasaIgv) : precioNetoPres;
            }

            precioInp.value = Math.max(0, precioSugerido).toFixed(4);
            tr.dataset.precioAuto = '1';
            return;
        }

        if (forzar || tr.dataset.precioAuto === '1') {
            const und = obtenerOpcionUnidadActiva(tr);
            const factorActual = Math.max(0.0001, Number(und?.factor || 1));
            const costoRef = Number(itemOpt?.costo_referencial || 0);
            precioInp.value = costoRef > 0 ? (costoRef * factorActual).toFixed(4) : '0.0000';
            tr.dataset.precioAuto = '1';
        }
    }

    let modoIgvPrevMercaderia = 'INCLUYE_IGV';

    function esGastoServicioModal() {
        return String(selectTipoCompra?.value || 'MERCADERIA') === 'GASTO_SERVICIO';
    }

    function sincronizarTipoCompraModal(aplicarDefaultIgv = true) {
        const esGasto = esGastoServicioModal();
        gastoWrap?.classList.toggle('d-none', !esGasto);
        detalleTitleWrap?.classList.toggle('d-none', esGasto);
        detalleLineasWrap?.classList.toggle('d-none', esGasto);
        nroGuiaWrap?.classList.toggle('d-none', esGasto);
        if (observacionesWrap) {
            observacionesWrap.classList.toggle('col-md-3', !esGasto);
            observacionesWrap.classList.toggle('col-md-6', esGasto);
        }
        if (esGasto) {
            if (inputNroGuia) inputNroGuia.value = '';
            if (aplicarDefaultIgv && selectModoIgv) {
                modoIgvPrevMercaderia = selectModoIgv.value || 'INCLUYE_IGV';
                selectModoIgv.value = 'EXONERADO';
            }
            compraIaCtrl.setVisible(false);
        } else {
            if (aplicarDefaultIgv && selectModoIgv) {
                selectModoIgv.value = modoIgvPrevMercaderia || 'INCLUYE_IGV';
            }
            if (!Number(document.getElementById('cmp_id')?.value || 0)) {
                compraIaCtrl.setVisible(true);
            }
        }
        recalcularTotales();
    }

    selectTipoCompra?.addEventListener('change', () => {
        isDirty = true;
        sincronizarTipoCompraModal(true);
    });
    inputMontoGasto?.addEventListener('input', () => {
        isDirty = true;
        recalcularTotales();
    });

    function recalcularTotales() {
        const modoIgv = selectModoIgv?.value || 'INCLUYE_IGV';
        const moneda = selectMoneda?.value || 'PEN';
        const sym = moneda === 'USD' ? '$' : 'S/';

        if (colPrecioLabel) {
            colPrecioLabel.textContent = modoIgv === 'INCLUYE_IGV'
                ? `Precio unit. c/IGV (${sym})`
                : (modoIgv === 'MAS_IGV' ? `Precio unit. (${sym})` : `Precio unit. (${sym})`);
        }

        const esExonerado = modoIgv === 'EXONERADO';
        subtotalWrap?.classList.toggle('d-none', esExonerado);
        igvWrapSummary?.classList.toggle('d-none', esExonerado);

        if (esGastoServicioModal()) {
            const monto = Math.max(0, Number(inputMontoGasto?.value || 0));
            let subG = 0;
            let igvG = 0;
            let totG = 0;
            if (monto > 0) {
                if (modoIgv === 'INCLUYE_IGV') {
                    totG = Math.round(monto * 100) / 100;
                    subG = Math.round((totG / 1.18) * 100) / 100;
                    igvG = Math.round((totG - subG) * 100) / 100;
                } else if (modoIgv === 'MAS_IGV') {
                    subG = Math.round(monto * 100) / 100;
                    igvG = Math.round(subG * 0.18 * 100) / 100;
                    totG = Math.round((subG + igvG) * 100) / 100;
                } else {
                    subG = Math.round(monto * 100) / 100;
                    totG = subG;
                }
            }
            if (subtotalNetoEl) subtotalNetoEl.textContent = formatMoneyMoneda(subG, moneda);
            if (igvMontoEl) igvMontoEl.textContent = formatMoneyMoneda(igvG, moneda);
            if (totalDocEl) totalDocEl.textContent = formatMoneyMoneda(totG, moneda);
            return;
        }

        let subtotalDoc = 0;
        let igvDoc = 0;
        let totalDoc = 0;
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];

        rows.forEach((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            const abrevBase = tr.dataset.unidadBaseAbrev || 'und';
            const abrevPres = und?.abrev || abrevBase;
            const cant = Number(tr.querySelector('[data-cmp-field="cantidad"]')?.value || 0);
            const precio = Number(tr.querySelector('[data-cmp-field="precio_unitario"]')?.value || 0);
            const factor = und?.factor || 1;
            const cantBase = cant > 0 ? cant * factor : 0;

            let subLinea = 0;
            let igvLinea = 0;
            let totalLinea = 0;
            if (cant > 0 && precio >= 0) {
                const importeBruto = cant * precio;
                if (modoIgv === 'INCLUYE_IGV') {
                    totalLinea = Math.round(importeBruto * 100) / 100;
                    subLinea = Math.round((totalLinea / 1.18) * 100) / 100;
                    igvLinea = Math.round((totalLinea - subLinea) * 100) / 100;
                } else if (modoIgv === 'MAS_IGV') {
                    subLinea = Math.round(importeBruto * 100) / 100;
                    igvLinea = Math.round(subLinea * 0.18 * 100) / 100;
                    totalLinea = Math.round((subLinea + igvLinea) * 100) / 100;
                } else {
                    subLinea = Math.round(importeBruto * 100) / 100;
                    totalLinea = subLinea;
                }
            }

            subtotalDoc += subLinea;
            igvDoc += igvLinea;
            totalDoc += totalLinea;

            const cantBaseEl = tr.querySelector('[data-cmp-cant-base]');
            if (cantBaseEl) {
                if (und && !und.esBase && cant > 0) {
                    cantBaseEl.textContent = `= ${formatQty(cantBase)} ${abrevBase}`;
                } else {
                    cantBaseEl.textContent = '';
                }
            }

            const costoAbrevEl = tr.querySelector('[data-cmp-costo-abrev]');
            if (costoAbrevEl) {
                costoAbrevEl.textContent = und ? `por ${abrevPres}` : '';
            }

            const subEl = tr.querySelector('[data-cmp-subtotal]');
            if (subEl) subEl.textContent = formatMoneyMoneda(totalLinea, moneda);
        });

        if (subtotalNetoEl) subtotalNetoEl.textContent = formatMoneyMoneda(subtotalDoc, moneda);
        if (igvMontoEl) igvMontoEl.textContent = formatMoneyMoneda(igvDoc, moneda);
        if (totalDocEl) totalDocEl.textContent = formatMoneyMoneda(totalDoc, moneda);
    }

    async function agregarLineaCompra(prefill = null) {
        const idx = ++lineaSeq;
        const tr = document.createElement('tr');
        tr.dataset.cmpRow = String(idx);
        tr.innerHTML = `
            <td class="text-center small text-muted erp-mono" data-cmp-col="num" data-cmp-num>1</td>
            <td data-cmp-col="item" data-label="Ítem">
                <select class="form-select form-select-sm" data-cmp-field="item_id" id="cmp_item_${idx}"></select>
                <div class="small text-secondary mt-1" data-cmp-item-hint></div>
            </td>
            <td data-cmp-col="unidad" data-label="Unidad">
                <select class="form-select form-select-sm" data-cmp-field="unidad_id" disabled>
                    <option value="">—</option>
                </select>
            </td>
            <td data-cmp-col="cantidad" data-label="Cantidad">
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-cmp-field="cantidad" value="${prefill ? escapeHtml(String(prefill.cantidad)) : ''}" placeholder="0" required>
                <div class="small text-end text-muted erp-mono mt-1" data-cmp-cant-base></div>
            </td>
            <td data-cmp-col="precio" data-label="Precio unit.">
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm erp-mono text-end"
                       data-cmp-field="precio_unitario" value="${prefill ? Number(prefill.precio_unitario_ingresado).toFixed(4) : '0.0000'}" onfocus="this.select()">
                <div class="small text-end text-muted mt-1" data-cmp-costo-abrev></div>
            </td>
            <td class="text-end erp-mono small fw-semibold" data-cmp-col="total" data-label="Total línea" data-cmp-subtotal>S/ 0.00</td>
            <td class="d-none" data-cmp-col="lote" data-label="Lote / Venc.">
                <input type="text" maxlength="50" class="form-control form-control-sm erp-mono text-uppercase mb-1"
                       data-cmp-field="lote_codigo" value="${prefill ? escapeHtml(prefill.lote_codigo || '') : ''}" placeholder="Lote * (oblig.)">
                <input type="date" class="form-control form-control-sm erp-mono"
                       data-cmp-field="fecha_vencimiento" value="${prefill ? escapeHtml(prefill.fecha_vencimiento || '') : ''}" title="Vencimiento (opcional)">
            </td>
            <td class="text-end" data-cmp-col="remove">
                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-cmp-row="true" title="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);
        renumerarFilas();

        const selItem = tr.querySelector('[data-cmp-field="item_id"]');
        const selUnd = tr.querySelector('[data-cmp-field="unidad_id"]');
        const precioInp = tr.querySelector('[data-cmp-field="precio_unitario"]');
        const loteInp = tr.querySelector('[data-cmp-field="lote_codigo"]');
        const hintEl = tr.querySelector('[data-cmp-item-hint]');

        selUnd?.addEventListener('change', () => {
            if (tr.dataset.precioManual !== '1') {
                aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: false });
            }
            recalcularTotales();
        });

        precioInp?.addEventListener('input', () => {
            tr.dataset.precioManual = '1';
            tr.dataset.precioAuto = '0';
        });

        const aplicarVisibilidadLote = (controlaLote) => {
            if (loteInp) {
                loteInp.placeholder = controlaLote ? 'Lote * (oblig.)' : 'Lote (opc.)';
                loteInp.classList.toggle('border-warning', Boolean(controlaLote));
            }
            sincronizarColumnaLote();
        };

        const ts = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_comprables=1`,
            placeholder: 'Buscar producto...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            getExtraParams: () => ({
                tercero_id: Number(selectProveedor?.value || 0) || '',
            }),
            optgroups: [
                { value: 'habituales', label: 'Habituales de este proveedor' },
                { value: 'otros', label: 'Otros ítems' },
            ],
            getExcludedValues: () => Array.from(obtenerIdsBloqueadosParaLinea(tr)).map(String),
            onChange: (val) => {
                isDirty = true;
                const opt = ts?.options?.[val] || null;
                rowItemMeta.set(tr, opt);

                if (!opt) {
                    tr.dataset.precioManual = '0';
                    tr.dataset.precioAuto = '0';
                    if (precioInp) precioInp.value = '0.0000';
                    poblarUnidadesLinea(tr, null);
                    if (hintEl) hintEl.textContent = '';
                    aplicarVisibilidadLote(false);
                    recalcularTotales();
                    return;
                }

                // Prevención inmediata de ítems duplicados en el borrador
                if (itemDuplicadoEnOtraLinea(tr, Number(val), opt)) {
                    ts.clear(true);
                    rowItemMeta.delete(tr);
                    poblarUnidadesLinea(tr, null);
                    if (hintEl) hintEl.textContent = '';
                    aplicarVisibilidadLote(false);
                    recalcularTotales();
                    mostrarToast({
                        mensaje: opt.controla_lote
                            ? 'Ese ítem ya existe con el mismo lote en otra línea. Cambia el lote para agregar otro.'
                            : 'Ese producto ya está agregado en otra línea; ajusta su cantidad allí.',
                        tipo: 'advertencia',
                    });
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || 'und';
                tr.dataset.precioManual = '0';
                poblarUnidadesLinea(tr, opt);
                aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: true, forzar: true });
                aplicarVisibilidadLote(Boolean(opt.controla_lote));
                if (hintEl) {
                    hintEl.textContent = opt.sublabel || '';
                }
                recalcularTotales();
            },
        });

        if (prefill && ts && prefill.item_nombre) {
            const unidadesPrefill = Array.isArray(prefill.unidades) && prefill.unidades.length > 0
                ? prefill.unidades
                : [{
                    item_unidad_id: prefill.item_unidad_id ? Number(prefill.item_unidad_id) : null,
                    unidad_id: Number(prefill.unidad_id || 0),
                    nombre: prefill.presentacion_etiqueta || prefill.unidad_nombre || prefill.unidad_abrev || 'UND',
                    abreviatura: prefill.unidad_abrev || prefill.unidad_base_abrev || 'und',
                    factor_conversion: Number(prefill.factor_conversion || 1),
                    es_base: !prefill.item_unidad_id,
                }];
            const found = {
                value: String(prefill.item_id),
                id: Number(prefill.item_id),
                label: String(prefill.item_nombre),
                sku: String(prefill.sku || ''),
                sublabel: String(prefill.sku || ''),
                unidad_base_id: Number(prefill.unidad_base_id || prefill.unidad_id || 0),
                unidad_abrev: prefill.unidad_base_abrev || prefill.unidad_abrev || 'und',
                costo_referencial: Number(prefill.costo_referencial || 0),
                controla_lote: Boolean(prefill.controla_lote),
                unidades: unidadesPrefill,
            };
            ts.addOption(found);
            ts.setValue(String(found.value), true);
            rowItemMeta.set(tr, found);
            tr.dataset.unidadBaseAbrev = found.unidad_abrev;
            poblarUnidadesLinea(tr, found, {
                selectedItemUnidadId: prefill.item_unidad_id,
                selectedUnidadId: prefill.unidad_id,
            });
            if (prefill.precio_explicito === false) {
                tr.dataset.precioManual = '0';
                aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: true, forzar: true });
            } else {
                tr.dataset.precioManual = '1';
                tr.dataset.precioAuto = '0';
            }
            aplicarVisibilidadLote(found.controla_lote);
            if (hintEl) hintEl.textContent = found.sublabel || '';
            recalcularTotales();
        }
    }

    function leerLineasCompra() {
        const rows = lineasBody.querySelectorAll('tr[data-cmp-row]');
        return Array.from(rows).map((tr) => {
            const und = obtenerOpcionUnidadActiva(tr);
            return {
                item_id: Number(tr.querySelector('[data-cmp-field="item_id"]')?.value || 0),
                unidad_id: und ? und.unidadId : 0,
                item_unidad_id: und ? und.itemUnidadId : null,
                cantidad: tr.querySelector('[data-cmp-field="cantidad"]')?.value ?? '',
                precio_unitario: tr.querySelector('[data-cmp-field="precio_unitario"]')?.value ?? '0',
                lote_codigo: tr.querySelector('[data-cmp-field="lote_codigo"]')?.value?.trim() ?? '',
                fecha_vencimiento: tr.querySelector('[data-cmp-field="fecha_vencimiento"]')?.value ?? '',
            };
        });
    }

    // Selectores remotos de proveedor (filtro y modal)
    createRemoteSelect(filterProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Filtrar por proveedor...',
        wrapperClass: 'erp-ts-filter-wide',
    });

    const tsModalProveedor = createRemoteSelect(selectProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Buscar proveedor por RUC o nombre...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
        onChange: async (val) => {
            isDirty = true;
            await cargarUltimosPreciosProveedor(Number(val || 0));
            const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
            rows.forEach((tr) => {
                const itemOpt = rowItemMeta.get(tr);
                if (!itemOpt) return;
                const undActual = obtenerOpcionUnidadActiva(tr);
                poblarUnidadesLinea(tr, itemOpt, {
                    selectedItemUnidadId: undActual?.itemUnidadId ?? null,
                    selectedUnidadId: undActual?.unidadId ?? null,
                });
                if (tr.dataset.precioManual !== '1') {
                    aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: true });
                }
            });
            recalcularTotales();
        },
    });

    selectMoneda?.addEventListener('change', () => {
        isDirty = true;
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
        rows.forEach((tr) => {
            if (tr.dataset.precioManual !== '1') {
                aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: false });
            }
        });
        actualizarMonedaUi();
    });

    selectModoIgv?.addEventListener('change', () => {
        isDirty = true;
        const rows = lineasBody?.querySelectorAll('tr[data-cmp-row]') ?? [];
        rows.forEach((tr) => {
            if (tr.dataset.precioManual !== '1') {
                aplicarSugerenciaProveedorEnFila(tr, { cambiarUnidad: false });
            }
        });
        recalcularTotales();
    });

    btnAgregarLinea?.addEventListener('click', () => {
        agregarLineaCompra();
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

    lineasBody?.addEventListener('input', () => {
        isDirty = true;
        recalcularTotales();
    });
    lineasBody?.addEventListener('change', () => {
        isDirty = true;
        recalcularTotales();
    });
    lineasBody?.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-remove-cmp-row="true"]');
        if (!btn) return;
        const rows = lineasBody.querySelectorAll('tr[data-cmp-row]');
        if (rows.length <= 1) {
            mostrarToast({ mensaje: 'La compra debe tener al menos una línea.', tipo: 'advertencia' });
            return;
        }
        const tr = btn.closest('tr');
        const sel = tr?.querySelector('[data-cmp-field="item_id"]');
        if (sel?.tomselect) sel.tomselect.destroy();
        tr?.remove();
        renumerarFilas();
        sincronizarColumnaLote();
        recalcularTotales();
    });

    form?.addEventListener('input', () => { isDirty = true; });
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios sin guardar en el borrador de compra. ¿Deseas descartarlos?',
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

    // -------------------------------------------------------------------------
    // Modal Confirmar Compra (Multi-almacén + Fecha recepción + Pago rápido)
    // -------------------------------------------------------------------------
    function sincronizarMetodosPorCuenta() {
        if (!confCuentaId || !confMetodoPago) return;
        const ctaId = Number(confCuentaId.value || 0);
        const cta = confState.cuentas.find((c) => Number(c.id) === ctaId) || null;
        const metodos = Array.isArray(cta?.metodos_pago_permitidos) && cta.metodos_pago_permitidos.length > 0
            ? cta.metodos_pago_permitidos
            : ['EFECTIVO', 'YAPE_PLIN', 'TRANSFERENCIA', 'DEPOSITO', 'TARJETA', 'CHEQUE'];
        const prev = confMetodoPago.value;
        confMetodoPago.innerHTML = metodos
            .map((m) => `<option value="${escapeHtml(m)}">${escapeHtml(METODO_LABELS[m] || m)}</option>`)
            .join('');
        if (metodos.includes(prev)) confMetodoPago.value = prev;
    }

    confRegistrarPago?.addEventListener('change', () => {
        const activo = Boolean(confRegistrarPago.checked);
        confPagoFieldsWrap?.classList.toggle('d-none', !activo);
        if (activo && confCuentaId && !confCuentaId.value && confState.cuentas.length > 0) {
            const principal = confState.cuentas.find((c) => Number(c.es_principal) === 1) || confState.cuentas[0];
            confCuentaId.value = String(principal.id);
            sincronizarMetodosPorCuenta();
        }
    });

    confCuentaId?.addEventListener('change', sincronizarMetodosPorCuenta);

    function renderConfirmarLineas() {
        if (!confLineasBody) return;
        const htmlRows = [];
        let tieneError = false;
        let errorMsg = '';

        if (confState.lineas.length === 0) {
            confLineasBody.innerHTML = '<tr><td colspan="5" class="text-center py-3 small text-secondary">Gasto / Servicio sin ítems de almacén — <strong>No mueve Kardex</strong>.</td></tr>';
            confAlert?.classList.add('d-none');
            if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = false;
            return;
        }

        confState.lineas.forEach((ln, idx) => {
            if (!ln.controla_stock) {
                htmlRows.push(`
                    <tr>
                        <td class="text-center small text-muted erp-mono">${idx + 1}</td>
                        <td>
                            <div class="small fw-semibold">${escapeHtml(ln.item_nombre)}</div>
                            <div class="small text-muted erp-mono">${escapeHtml(ln.sku)} · Servicio</div>
                        </td>
                        <td class="text-end erp-mono small">${formatQty(ln.cantidad)} ${escapeHtml(ln.unidad_abrev)}</td>
                        <td colspan="2" class="small text-muted">No mueve Kardex</td>
                    </tr>
                `);
                return;
            }

            const asigs = confState.asignaciones.filter((a) => a.detalle_id === ln.detalle_id);
            const suma = asigs.reduce((acc, a) => acc + Number(a.cantidad || 0), 0);
            const cuadra = Math.abs(suma - Number(ln.cantidad)) <= 0.0001;
            const haySinAlm = asigs.some((a) => !a.almacen_id);
            if (!cuadra) {
                tieneError = true;
                errorMsg = `La suma asignada para ${ln.item_nombre} debe coincidir con ${formatQty(ln.cantidad)} ${ln.unidad_abrev}.`;
            } else if (haySinAlm) {
                tieneError = true;
                errorMsg = 'Selecciona el almacén destino en todas las líneas con stock.';
            }

            const loteInfo = ln.lote_codigo
                ? ` · Lote: ${escapeHtml(ln.lote_codigo)}${ln.fecha_vencimiento ? ` (${escapeHtml(formatDateUi(ln.fecha_vencimiento))})` : ''}`
                : '';

            asigs.forEach((asig, sIdx) => {
                const esPrimera = sIdx === 0;
                const opcionesAlm = confState.almacenes.map((alm) => {
                    const sel = Number(asig.almacen_id) === Number(alm.id) ? ' selected' : '';
                    return `<option value="${alm.id}"${sel}>${escapeHtml(alm.codigo)} — ${escapeHtml(alm.nombre)}</option>`;
                }).join('');

                const cantControl = asigs.length > 1
                    ? `<input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end" data-conf-cant="${asig.key}" value="${escapeHtml(String(asig.cantidad))}">`
                    : `<span class="erp-mono fw-semibold">${formatQty(ln.cantidad)}</span> <span class="small text-muted">${escapeHtml(ln.unidad_abrev)}</span>`;

                const actionBtn = esPrimera
                    ? (confState.almacenes.length > 1
                        ? `<button type="button" class="btn btn-sm btn-outline-primary px-2 py-1" data-conf-split="${ln.detalle_id}" title="Dividir en otro almacén">${renderIcon('crear')}</button>`
                        : '')
                    : `<button type="button" class="btn btn-sm btn-outline-danger px-2 py-1" data-conf-remove="${asig.key}" title="Quitar sub-línea">${renderIcon('eliminar')}</button>`;

                htmlRows.push(`
                    <tr class="${!cuadra ? 'table-warning' : ''}">
                        <td class="text-center small text-muted erp-mono">${esPrimera ? idx + 1 : '↳'}</td>
                        <td>
                            ${esPrimera
                                ? `<div class="small fw-semibold">${escapeHtml(ln.item_nombre)}</div>
                                   <div class="small text-muted erp-mono">${escapeHtml(ln.sku)}${loteInfo}</div>`
                                : `<span class="small text-muted">Parte de ${escapeHtml(ln.sku)}</span>`}
                        </td>
                        <td class="text-end">${cantControl}</td>
                        <td>
                            <select class="form-select form-select-sm" data-conf-alm="${asig.key}">
                                <option value="">Selecciona almacén...</option>
                                ${opcionesAlm}
                            </select>
                        </td>
                        <td class="text-end">${actionBtn}</td>
                    </tr>
                `);
            });
        });

        confLineasBody.innerHTML = htmlRows.join('');
        if (confAlert && confAlertText) {
            confAlert.classList.toggle('d-none', !tieneError);
            if (tieneError) confAlertText.textContent = errorMsg;
        }
        if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = tieneError;
    }

    confLineasBody?.addEventListener('change', (ev) => {
        const sel = ev.target.closest('select[data-conf-alm]');
        if (sel) {
            const key = Number(sel.dataset.confAlm);
            const asig = confState.asignaciones.find((a) => a.key === key);
            if (asig) {
                asig.almacen_id = Number(sel.value || 0) || null;
                renderConfirmarLineas();
            }
        }
    });

    confLineasBody?.addEventListener('input', (ev) => {
        const inp = ev.target.closest('input[data-conf-cant]');
        if (!inp) return;
        const key = Number(inp.dataset.confCant);
        const asig = confState.asignaciones.find((a) => a.key === key);
        if (asig) {
            asig.cantidad = Number(inp.value || 0);
            const ln = confState.lineas.find((l) => l.detalle_id === asig.detalle_id);
            if (ln) {
                const asigs = confState.asignaciones.filter((a) => a.detalle_id === ln.detalle_id);
                const suma = asigs.reduce((acc, a) => acc + Number(a.cantidad || 0), 0);
                const cuadra = Math.abs(suma - Number(ln.cantidad)) <= 0.0001;
                const haySinAlm = asigs.some((a) => !a.almacen_id);
                if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = !cuadra || haySinAlm;
                if (confAlert && confAlertText) {
                    confAlert.classList.toggle('d-none', cuadra && !haySinAlm);
                    if (!cuadra) confAlertText.textContent = `La suma asignada para ${ln.item_nombre} debe ser ${formatQty(ln.cantidad)} ${ln.unidad_abrev}.`;
                }
            }
        }
    });

    confLineasBody?.addEventListener('click', (ev) => {
        const splitBtn = ev.target.closest('button[data-conf-split]');
        if (splitBtn) {
            const detId = Number(splitBtn.dataset.confSplit);
            const ln = confState.lineas.find((l) => l.detalle_id === detId);
            if (!ln) return;
            const usados = new Set(confState.asignaciones.filter((a) => a.detalle_id === detId).map((a) => Number(a.almacen_id)));
            const libre = confState.almacenes.find((a) => !usados.has(Number(a.id)));
            const idxExist = confState.asignaciones.filter((a) => a.detalle_id === detId);
            const primera = idxExist[0];
            if (idxExist.length === 1 && primera && Number(primera.cantidad) > 1) {
                const mitad = Math.floor(Number(primera.cantidad) / 2);
                primera.cantidad = mitad;
                confState.asignaciones.push({
                    key: ++confAsigSeq,
                    detalle_id: detId,
                    almacen_id: libre ? Number(libre.id) : null,
                    cantidad: Number(ln.cantidad) - mitad,
                });
            } else {
                confState.asignaciones.push({
                    key: ++confAsigSeq,
                    detalle_id: detId,
                    almacen_id: libre ? Number(libre.id) : null,
                    cantidad: 0,
                });
            }
            renderConfirmarLineas();
            return;
        }
        const remBtn = ev.target.closest('button[data-conf-remove]');
        if (remBtn) {
            const key = Number(remBtn.dataset.confRemove);
            const target = confState.asignaciones.find((a) => a.key === key);
            if (!target) return;
            confState.asignaciones = confState.asignaciones.filter((a) => a.key !== key);
            const restantes = confState.asignaciones.filter((a) => a.detalle_id === target.detalle_id);
            const ln = confState.lineas.find((l) => l.detalle_id === target.detalle_id);
            if (restantes.length === 1 && ln) {
                restantes[0].cantidad = ln.cantidad;
            }
            renderConfirmarLineas();
        }
    });

    btnConfEditarBorrador?.addEventListener('click', () => {
        const cid = confState.compraId;
        modalConf?.hide();
        if (cid > 0) abrirModalEditar(cid);
    });

    async function abrirModalConfirmar(compraId) {
        confLineasBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 small text-secondary">Cargando líneas...</td></tr>';
        confAlert?.classList.add('d-none');
        if (confRegistrarPago) confRegistrarPago.checked = false;
        confPagoFieldsWrap?.classList.add('d-none');
        if (confNumeroOperacion) confNumeroOperacion.value = '';
        btnConfEditarBorrador?.classList.add('d-none');
        btnConfEditarBorrador?.classList.remove('d-inline-flex');
        if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = true;
        modalConf?.show();

        try {
            const res = await apiFetch(`${baseUrl}/compras/contexto-confirmacion?id=${compraId}`, { method: 'GET' });
            if (!res.ok || !res.data?.compra) {
                modalConf?.hide();
                await mostrarAlerta({ titulo: 'No se pudo abrir confirmación', texto: res.message, icono: 'warning' });
                return;
            }
            const c = res.data.compra;
            confState.compraId = Number(c.id);
            confState.codigo = String(c.codigo_compra);
            confState.fechaEmision = String(c.fecha_emision);
            confState.condicionPago = String(c.condicion_pago || 'CONTADO');
            confState.moneda = String(c.moneda || 'PEN');
            confState.total = Number(c.total || 0);
            confState.almacenes = Array.isArray(res.data.almacenes) ? res.data.almacenes : [];
            confState.cuentas = Array.isArray(res.data.cuentas_tesoreria) ? res.data.cuentas_tesoreria : [];
            confState.lineas = Array.isArray(res.data.lineas) ? res.data.lineas : [];
            confState.asignaciones = [];

            confState.lineas.forEach((ln) => {
                if (!ln.controla_stock) return;
                confState.asignaciones.push({
                    key: ++confAsigSeq,
                    detalle_id: ln.detalle_id,
                    almacen_id: ln.almacen_sugerido_id ? Number(ln.almacen_sugerido_id) : null,
                    cantidad: Number(ln.cantidad),
                });
            });

            if (confTitleText) confTitleText.textContent = `Confirmar Compra ${c.codigo_compra}`;
            if (confProveedorEl) confProveedorEl.textContent = abreviarRazonSocial(c.proveedor_nombre) || c.proveedor_nombre;
            if (confFechaEmisionEl) confFechaEmisionEl.textContent = formatDateUi(c.fecha_emision);
            if (confTotalEl) confTotalEl.textContent = formatMoneyMoneda(c.total, confState.moneda);

            if (confFechaRecepcion) {
                confFechaRecepcion.classList.remove('is-invalid');
                confFechaRecepcion.min = c.fecha_emision || '';
                const hoy = hoyIso();
                confFechaRecepcion.value = (c.fecha_emision && hoy < c.fecha_emision)
                    ? c.fecha_emision
                    : (c.fecha_recepcion_sugerida || hoy);
            }

            if (confCuentaId) {
                confCuentaId.innerHTML = '<option value="">Selecciona cuenta...</option>' +
                    confState.cuentas.map((cta) => (
                        `<option value="${cta.id}">${escapeHtml(cta.codigo)} — ${escapeHtml(cta.nombre)} (${escapeHtml(cta.moneda)})</option>`
                    )).join('');
            }
            const mostrarPago = !c.es_bonificacion && confState.condicionPago === 'CONTADO' && Boolean(perms.pago_rapido) && confState.cuentas.length > 0;
            confPagoSwitchWrap?.classList.toggle('d-none', !mostrarPago);

            if (btnConfEditarBorrador && perms.editar) {
                btnConfEditarBorrador.classList.remove('d-none');
                btnConfEditarBorrador.classList.add('d-inline-flex');
            }

            renderConfirmarLineas();
        } catch {
            modalConf?.hide();
            mostrarToast({ mensaje: 'Error de conexión al preparar confirmación.', tipo: 'error' });
        }
    }

    formConf?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        confFechaRecepcion?.classList.remove('is-invalid');
        const fbFecha = formConf.querySelector('[data-error-for="fecha_recepcion"]');
        if (fbFecha) fbFecha.textContent = '';

        const fechaRecepcion = (confFechaRecepcion?.value || '').trim();
        if (!fechaRecepcion) {
            confFechaRecepcion?.classList.add('is-invalid');
            if (fbFecha) fbFecha.textContent = 'La fecha de recepción es obligatoria.';
            return;
        }
        if (confState.fechaEmision && fechaRecepcion < confState.fechaEmision) {
            confFechaRecepcion?.classList.add('is-invalid');
            if (fbFecha) fbFecha.textContent = 'No puede ser anterior a la fecha de emisión.';
            return;
        }

        const registrarPago = Boolean(confRegistrarPago?.checked);
        const metodoPago = registrarPago ? (confMetodoPago?.value || 'EFECTIVO') : 'EFECTIVO';
        const confVoucherInput = document.getElementById('conf_cmp_voucher');
        confVoucherInput?.classList.remove('is-invalid');
        const fileVoucher = confVoucherInput?.files?.[0] || null;
        if (fileVoucher && fileVoucher.size > 4 * 1024 * 1024) {
            confVoucherInput?.classList.add('is-invalid');
            const fbV = formConf?.querySelector('[data-error-for="voucher"]');
            if (fbV) fbV.textContent = 'El voucher supera el tamaño máximo de 4 MB.';
            return;
        }

        const fd = new FormData();
        fd.append('id', String(confState.compraId));
        fd.append('fecha_recepcion', fechaRecepcion);
        fd.append('lineas_almacen', JSON.stringify(confState.asignaciones.map((a) => ({
            detalle_id: a.detalle_id,
            almacen_id: a.almacen_id,
            cantidad: a.cantidad,
        }))));
        fd.append('registrar_pago', registrarPago ? '1' : '0');
        if (registrarPago && Number(confCuentaId?.value || 0) > 0) {
            fd.append('cuenta_id', String(Number(confCuentaId.value)));
        }
        fd.append('metodo_pago', metodoPago);
        fd.append('numero_operacion', registrarPago ? (confNumeroOperacion?.value || '').trim().toUpperCase() : '');
        if (registrarPago && fileVoucher) {
            fd.append('voucher', fileVoucher);
        }

        if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = true;
        try {
            const res = await apiFetch(`${baseUrl}/compras/confirmar`, {
                method: 'POST',
                body: fd,
            });
            if (!res.ok) {
                await mostrarAlerta({ titulo: 'No se pudo confirmar', texto: res.message, icono: 'warning' });
                return;
            }
            modalConf?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al confirmar.', tipo: 'error' });
        } finally {
            if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = false;
        }
    });

    // -------------------------------------------------------------------------
    // Tabla principal
    // -------------------------------------------------------------------------
    const tabla = createServerTable({
        endpoint: `${baseUrl}/compras/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'tercero_id', element: filterProveedor },
            { name: 'tipo_compra', element: filterTipo },
            { name: 'estado', element: filterEstado },
            { name: 'fecha_desde', element: filterDesde },
            { name: 'fecha_hasta', element: filterHasta },
        ],
        emptyTitle: 'Sin compras registradas',
        emptyMessage: 'Registra una compra en borrador y confírmala para generar automáticamente el ingreso al Kardex.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total_docs ?? 0);
            if (kpiBorradores) kpiBorradores.textContent = String(r.borradores ?? 0);
            if (kpiConfirmadas) kpiConfirmadas.textContent = String(r.confirmadas_mes ?? 0);
            if (kpiMonto) kpiMonto.textContent = formatMoneyPen(r.monto_mes ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const estadoCls = ESTADO_BADGE[item.estado] ?? 'erp-badge-info';
            const esBorrador = item.estado === 'BORRADOR';
            const esConfirmada = item.estado === 'CONFIRMADO';

            const btns = [];
            if (esBorrador) {
                if (perms.confirmar) {
                    btns.push(`<button type="button" class="btn btn-outline-success" data-action="confirmar" data-id="${id}" title="Confirmar compra e ingresar a Kardex">${renderIcon('confirmar')}</button>`);
                }
                if (perms.editar) {
                    btns.push(`<button type="button" class="btn btn-outline-primary" data-action="editar" data-id="${id}" title="Editar borrador">${renderIcon('editar')}</button>`);
                }
            } else {
                btns.push(`<button type="button" class="btn btn-outline-secondary" data-action="ver" data-id="${id}" title="Ver detalle">${renderIcon('ver')}</button>`);
                btns.push(`<button type="button" class="btn btn-outline-dark" data-action="imprimir" data-id="${id}" title="Imprimir comprobante">${renderIcon('imprimir')}</button>`);
            }

            const menuItems = [];
            if (esBorrador) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="ver" data-id="${id}">${renderIcon('ver')}Ver detalle</button></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="imprimir" data-id="${id}">${renderIcon('imprimir')}Imprimir</button></li>`);
                if (perms.adjuntos_ver) {
                    const adjCount = Number(item.adjuntos_count || 0);
                    const adjTxt = adjCount > 0 ? `Adjuntos / Evidencias (${adjCount})` : 'Adjuntos / Evidencias';
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${id}">${renderIcon('adjunto')}${escapeHtml(adjTxt)}</button></li>`);
                }
                if (perms.completar_comprobante) {
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="completar_comp" data-id="${id}">${renderIcon('comprobante')}Completar comprobante</button></li>`);
                }
                if (perms.eliminar) {
                    menuItems.push('<li><hr class="dropdown-divider"></li>');
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${id}">${renderIcon('eliminar')}Eliminar borrador</button></li>`);
                }
            } else if (esConfirmada) {
                if (perms.adjuntos_ver) {
                    const adjCount = Number(item.adjuntos_count || 0);
                    const adjTxt = adjCount > 0 ? `Adjuntos / Evidencias (${adjCount})` : 'Adjuntos / Evidencias';
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${id}">${renderIcon('adjunto')}${escapeHtml(adjTxt)}</button></li>`);
                }
                if (perms.completar_comprobante) {
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="completar_comp" data-id="${id}">${renderIcon('comprobante')}Completar comprobante</button></li>`);
                }
                if (item.estado_pago !== 'PAGADO' && perms.cxp_pagar) {
                    menuItems.push(`<li><a class="dropdown-item d-flex align-items-center gap-2 text-success fw-semibold" href="${baseUrl}/tesoreria/cxp?q=${encodeURIComponent(item.codigo_compra)}">${renderIcon('moneda')}Registrar Pago</a></li>`);
                }
                if (perms.anular) {
                    menuItems.push('<li><hr class="dropdown-divider"></li>');
                    menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="anular" data-id="${id}">${renderIcon('anular')}Anular compra</button></li>`);
                }
            }

            if (menuItems.length > 0) {
                btns.push(`
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Más acciones">
                            ${renderIcon('mas_acciones')}
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">${menuItems.join('')}</ul>
                    </div>
                `);
            }

            const accionesHtml = `<div class="btn-group btn-group-sm" role="group">${btns.join('')}</div>`;

            const docPendiente = item.estado_documental === 'PENDIENTE_COMPROBANTE';
            const docBadge = docPendiente
                ? `<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" title="Falta completar comprobante">${renderIcon('pendiente', 'me-1')}Pend.</span>`
                : '';
            const guiaTxt = item.nro_guia_referencia
                ? `<div class="small text-muted erp-mono">Guía: ${escapeHtml(item.nro_guia_referencia)}</div>`
                : '';

            const provRaw = String(item.proveedor_nombre || '').trim();
            const provVis = abreviarRazonSocial(provRaw) || '—';
            const provTitleAttr = provRaw !== '' && provRaw !== provVis
                ? ` title="${escapeHtml(provRaw)}"`
                : '';

            const almLabel = Number(item.almacenes_count || 0) > 1
                ? `<span class="badge bg-info-subtle text-info-emphasis border">${Number(item.almacenes_count)} almacenes</span>`
                : (item.almacen_nombre ? escapeHtml(item.almacen_nombre) : '<span class="text-muted">Solo servicios</span>');
            const kxTxt = item.kardex_codigos || item.kardex_codigo || '';

            return `
                <tr class="${item.estado === 'ANULADO' ? 'opacity-75' : ''}">
                    <td>
                        <div class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo_compra)}</div>
                        <div class="small text-muted">${escapeHtml(item.condicion_pago)} · <span class="${item.estado_pago === 'PAGADO' ? 'text-success fw-semibold' : 'text-warning-emphasis'}">${escapeHtml(item.estado_pago || 'PENDIENTE')}</span></div>
                    </td>
                    <td class="small erp-mono text-nowrap text-secondary">
                        <div>${escapeHtml(formatDateUi(item.fecha_emision))}</div>
                        ${item.fecha_recepcion ? `<div class="text-success" title="Fecha de recepción">Rec: ${escapeHtml(formatDateUi(item.fecha_recepcion))}</div>` : ''}
                    </td>
                    <td>
                        <div class="fw-semibold text-dark small"${provTitleAttr}>${escapeHtml(provVis)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(item.proveedor_documento)}</div>
                    </td>
                    <td>
                        <div class="small">${escapeHtml(item.tipo_etiqueta)}${docBadge}</div>
                        <div class="small erp-mono text-secondary">${escapeHtml(item.comprobante_texto)}</div>
                        ${guiaTxt}
                    </td>
                    <td>
                        <div class="small fw-medium">${item.tipo_compra === 'GASTO_SERVICIO' ? `<span class="badge bg-info-subtle text-info-emphasis me-1">Gasto / Servicio</span>${escapeHtml(item.concepto_nombre || '')}` : almLabel}</div>
                        ${item.tipo_compra === 'GASTO_SERVICIO' && item.descripcion_gasto ? `<div class="small text-secondary text-truncate" style="max-width: 220px;" title="${escapeHtml(item.descripcion_gasto)}">${escapeHtml(item.descripcion_gasto)}</div>` : (kxTxt ? `<div class="small erp-mono text-success">${renderIcon('kardex', 'me-1')}${escapeHtml(kxTxt)}</div>` : '')}
                    </td>
                    <td class="text-end erp-mono fw-bold text-dark text-nowrap">
                        ${formatMoneyMoneda(item.total, item.moneda || 'PEN')}
                        ${(item.moneda || 'PEN') === 'USD' ? `<div class="small fw-normal text-muted">${formatMoneyPen(item.total_pen || 0)}</div>` : ''}
                    </td>
                    <td class="text-center"><span class="badge ${estadoCls}">${escapeHtml(item.estado)}</span></td>
                    <td class="text-end text-nowrap">${accionesHtml}</td>
                </tr>
            `;
        },
    });

    function limpiarLineasModal() {
        lineasBody.querySelectorAll('[data-cmp-field="item_id"]').forEach((s) => s.tomselect?.destroy());
        lineasBody.innerHTML = '';
        sincronizarColumnaLote();
    }

    async function abrirModalEditar(id) {
        try {
            const res = await apiFetch(`${baseUrl}/compras/detalle?id=${id}`, { method: 'GET' });
            if (!res.ok || !res.data?.compra) {
                mostrarToast({ mensaje: res.message || 'No se pudo cargar el borrador.', tipo: 'error' });
                return;
            }
            const c = res.data.compra;
            const dets = Array.isArray(res.data.detalles) ? res.data.detalles : [];

            form.reset();
            clearErrors();
            document.getElementById('cmp_id').value = String(c.id);
            if (selectTipoCompra) selectTipoCompra.value = c.tipo_compra || 'MERCADERIA';
            if (selectConceptoGasto) selectConceptoGasto.value = c.concepto_id ? String(c.concepto_id) : '';
            if (inputDescGasto) inputDescGasto.value = c.descripcion_gasto || '';
            if (inputMontoGasto) {
                if (c.tipo_compra === 'GASTO_SERVICIO') {
                    inputMontoGasto.value = c.modo_igv === 'MAS_IGV'
                        ? Number(c.subtotal_neto || 0).toFixed(2)
                        : Number(c.total || 0).toFixed(2);
                } else {
                    inputMontoGasto.value = '';
                }
            }
            document.getElementById('cmp_fecha_emision').value = c.fecha_emision;
            if (selectMoneda) selectMoneda.value = c.moneda || 'PEN';
            if (inputTc) inputTc.value = Number(c.tipo_cambio_snapshot || 1).toFixed(4);
            actualizarMonedaUi();
            document.getElementById('cmp_nro_guia_referencia').value = c.nro_guia_referencia || '';
            if (selectModoIgv) selectModoIgv.value = c.modo_igv;
            document.getElementById('cmp_observaciones').value = c.observaciones || '';

            if (tsModalProveedor) {
                tsModalProveedor.clear(true);
                tsModalProveedor.addOption({
                    value: String(c.tercero_id),
                    label: c.proveedor_nombre,
                    sublabel: c.proveedor_documento,
                });
                tsModalProveedor.setValue(String(c.tercero_id), true);
            }
            await cargarUltimosPreciosProveedor(Number(c.tercero_id || 0));

            limpiarLineasModal();
            if ((c.tipo_compra || 'MERCADERIA') !== 'GASTO_SERVICIO') {
                modoIgvPrevMercaderia = c.modo_igv || 'INCLUYE_IGV';
                for (const d of dets) {
                    await agregarLineaCompra(d);
                }
            } else {
                modoIgvPrevMercaderia = 'INCLUYE_IGV';
            }
            sincronizarTipoCompraModal(false);
            if (origenInput) origenInput.value = c.origen || 'MANUAL';
            compraIaCtrl.reset();
            compraIaCtrl.setVisible(false);
            if (modalTitleText) modalTitleText.textContent = `Editar Borrador — ${c.codigo_compra}`;
            isDirty = false;
            modal?.show();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al cargar el borrador.', tipo: 'error' });
        }
    }

    btnNueva?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('cmp_id').value = '';
        if (selectTipoCompra) selectTipoCompra.value = 'MERCADERIA';
        if (selectConceptoGasto) selectConceptoGasto.value = '';
        if (inputDescGasto) inputDescGasto.value = '';
        if (inputMontoGasto) inputMontoGasto.value = '';
        document.getElementById('cmp_fecha_emision').value = hoyIso();
        if (selectMoneda) selectMoneda.value = 'PEN';
        if (inputTc) inputTc.value = '1.0000';
        modoIgvPrevMercaderia = 'INCLUYE_IGV';
        if (selectModoIgv) selectModoIgv.value = 'INCLUYE_IGV';
        actualizarMonedaUi();
        if (tsModalProveedor) tsModalProveedor.clear(true);
        proveedorPreloadToken++;
        ultimosPreciosProveedorMap.clear();
        limpiarLineasModal();
        agregarLineaCompra();
        sincronizarTipoCompraModal(false);
        if (modalTitleText) modalTitleText.textContent = 'Nueva Compra (Borrador)';
        if (origenInput) origenInput.value = 'MANUAL';
        compraIaCtrl.reset();
        compraIaCtrl.setVisible(true);
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('cmp_id').value || 0);
        const esEdicion = id > 0;

        // No enviar tipo/serie/numero_comprobante aquí para no sobrescribir datos completados vía "Completar Comprobante"
        const esGasto = esGastoServicioModal();
        const payload = {
            id,
            tipo_compra: esGasto ? 'GASTO_SERVICIO' : 'MERCADERIA',
            concepto_id: esGasto ? Number(selectConceptoGasto?.value || 0) : null,
            descripcion_gasto: esGasto ? String(inputDescGasto?.value || '').trim() : '',
            monto_gasto: esGasto ? Number(inputMontoGasto?.value || 0) : 0,
            tercero_id: Number(selectProveedor.value || 0),
            fecha_emision: document.getElementById('cmp_fecha_emision').value,
            moneda: selectMoneda?.value || 'PEN',
            tipo_cambio_snapshot: Number(inputTc?.value || 1),
            nro_guia_referencia: esGasto ? '' : String(inputNroGuia?.value || '').trim().toUpperCase(),
            modo_igv: selectModoIgv.value,
            observaciones: document.getElementById('cmp_observaciones').value.trim(),
            origen: origenInput?.value || 'MANUAL',
            lineas: esGasto ? [] : leerLineasCompra(),
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/compras/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                mostrarToast({ mensaje: res.message || 'No se pudo guardar el borrador.', tipo: 'error' });
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la compra.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const row = cache.get(id);
        if (!row) return;

        if (btn.dataset.action === 'imprimir') {
            abrirModalImpresion(id, row.codigo_compra);
            return;
        }

        if (btn.dataset.action === 'ver') {
            detalleActual = row;
            detTitulo.textContent = `Compra ${row.codigo_compra}`;
            detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
            modalDet?.show();

            try {
                const res = await apiFetch(`${baseUrl}/compras/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.compra) {
                    detBody.innerHTML = `<div class="alert alert-danger small mb-0">${escapeHtml(res.message || 'No se pudo cargar la compra.')}</div>`;
                    return;
                }
                const c = res.data.compra;
                const dets = Array.isArray(res.data.detalles) ? res.data.detalles : [];
                const badgeCls = ESTADO_BADGE[c.estado] ?? 'erp-badge-info';
                const compTxt = [c.serie_comprobante, c.numero_comprobante].filter(Boolean).join('-') || '—';
                const kxTxt = c.kardex_codigos || c.kardex_codigo || '';
                const mon = c.moneda || 'PEN';

                const anuladoAlert = c.estado === 'ANULADO'
                    ? `<div class="alert alert-danger small py-2 mb-3">
                           <strong>Compra ANULADA</strong> el ${escapeHtml(c.anulado_at || '')} por ${escapeHtml(c.anulado_usuario || '—')}.
                           <br>Motivo: ${escapeHtml(c.motivo_anulacion)}
                       </div>`
                    : '';

                const confInfo = c.confirmado_at
                    ? ` · Confirmado: ${escapeHtml(c.confirmado_at)} (${escapeHtml(c.confirmado_usuario || '—')})`
                    : '';

                detBody.innerHTML = `
                    ${anuladoAlert}
                    <div class="row g-3 mb-3 small">
                        <div class="col-6 col-md-3"><div class="text-muted">Código</div><div class="erp-mono fw-bold text-primary">${escapeHtml(c.codigo_compra)}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Estado</div><span class="badge ${badgeCls}">${escapeHtml(c.estado)}</span> <span class="badge bg-light text-secondary border">${escapeHtml(c.origen)}</span></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Emisión / Recepción</div><div class="erp-mono">${escapeHtml(formatDateUi(c.fecha_emision))}${c.fecha_recepcion ? ` · <span class="text-success">${escapeHtml(formatDateUi(c.fecha_recepcion))}</span>` : ''}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Kardex vinculado</div><div class="erp-mono fw-semibold text-success">${escapeHtml(kxTxt || 'Pendiente (Borrador)')}</div></div>
                        <div class="col-12 col-md-6"><div class="text-muted">Proveedor</div><div class="fw-semibold" title="${escapeHtml(c.proveedor_nombre || '')}">${escapeHtml(abreviarRazonSocial(c.proveedor_nombre) || '—')} <span class="erp-mono text-secondary">(${escapeHtml(c.proveedor_documento)})</span></div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Comprobante</div><div class="erp-mono">${escapeHtml(c.tipo_etiqueta)} · ${escapeHtml(compTxt)}${c.estado_documental === 'PENDIENTE_COMPROBANTE' ? ' <span class="badge bg-warning-subtle text-warning-emphasis border">Pendiente</span>' : ''}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Moneda / Pago</div><div>${escapeHtml(mon)}${mon === 'USD' ? ` (TC ${Number(c.tipo_cambio_snapshot || 1).toFixed(4)})` : ''} · ${escapeHtml(c.condicion_pago)} (${escapeHtml(c.estado_pago || 'PENDIENTE')})</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">Guía remisión (ref.)</div><div class="erp-mono">${escapeHtml(c.nro_guia_referencia || '—')}</div></div>
                        <div class="col-6 col-md-3"><div class="text-muted">IGV</div><div>${escapeHtml(c.modo_igv_etiqueta)}</div></div>
                        <div class="col-12 col-md-6"><div class="text-muted">Observaciones / Trazabilidad</div><div>${escapeHtml(c.observaciones || '—')}${confInfo}</div></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 180px;">Ítem</th>
                                    <th>Almacén</th>
                                    <th>Unidad</th>
                                    <th class="text-end text-nowrap">Cantidad</th>
                                    <th class="text-end text-nowrap">Precio Unit.</th>
                                    <th class="text-end text-nowrap">Cant. Base</th>
                                    <th class="text-end text-nowrap">Costo Base (Neto)</th>
                                    <th class="text-end text-nowrap">Total Línea</th>
                                    <th>Lote / Venc.</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${dets.map((d) => {
                                    const presTxt = d.presentacion_etiqueta
                                        ? `${d.unidad_nombre} — ${d.presentacion_etiqueta} (×${d.factor_conversion})`
                                        : (Number(d.factor_conversion) !== 1 ? `${d.unidad_nombre} (×${d.factor_conversion})` : d.unidad_nombre);
                                    return `
                                        <tr>
                                            <td style="min-width: 180px;"><div class="fw-semibold">${escapeHtml(d.item_nombre)}</div></td>
                                            <td class="small">${d.almacen_codigo ? escapeHtml(`${d.almacen_codigo} — ${d.almacen_nombre}`) : '—'}</td>
                                            <td>${escapeHtml(presTxt)}</td>
                                            <td class="text-end erp-mono text-nowrap">${formatQty(d.cantidad)}</td>
                                            <td class="text-end erp-mono text-nowrap">${formatUnitPriceMoneda(d.precio_unitario_ingresado, mon)}</td>
                                            <td class="text-end erp-mono fw-semibold text-nowrap">${formatQty(d.cantidad_base)} ${escapeHtml(d.unidad_base_abrev)}</td>
                                            <td class="text-end erp-mono text-nowrap">${formatUnitPriceMoneda(d.costo_unitario_base, mon)}</td>
                                            <td class="text-end erp-mono fw-semibold text-nowrap">${formatMoneyMoneda(d.total_linea, mon)}</td>
                                            <td class="erp-mono text-secondary text-nowrap">${d.lote_codigo ? `${escapeHtml(d.lote_codigo)}${d.fecha_vencimiento ? ` · ${escapeHtml(formatDateUi(d.fecha_vencimiento))}` : ''}` : '—'}</td>
                                        </tr>
                                    `;
                                }).join('')}
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <td colspan="7" class="text-end">Subtotal neto:</td>
                                    <td class="text-end erp-mono fw-semibold">${formatMoneyMoneda(c.subtotal_neto, mon)}</td>
                                    <td></td>
                                </tr>
                                <tr class="table-light">
                                    <td colspan="7" class="text-end">IGV (18%):</td>
                                    <td class="text-end erp-mono fw-semibold">${formatMoneyMoneda(c.igv_monto, mon)}</td>
                                    <td></td>
                                </tr>
                                <tr class="table-light fw-bold">
                                    <td colspan="7" class="text-end">Total (${escapeHtml(mon)}):</td>
                                    <td class="text-end erp-mono text-primary">${formatMoneyMoneda(c.total, mon)}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="mt-3 pt-3 border-top">
                        <h3 class="h6 fw-bold mb-2">${renderIcon('moneda', 'me-1 text-primary')}Pagos / Vouchers Aplicados</h3>
                        <div id="cmpDetVouchersBox" class="small text-secondary">Cargando vouchers...</div>
                    </div>

                    <div class="mt-3 pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 class="h6 fw-bold mb-0">${renderIcon('adjunto', 'me-1 text-primary')}Evidencia / Documentos Adjuntos</h3>
                        </div>
                        <div id="cmpDetAdjuntosBox" class="small text-secondary">Cargando adjuntos...</div>
                    </div>
                `;

                cargarVouchersEnContenedor(document.getElementById('cmpDetVouchersBox'), 'COMPRA', c.id, baseUrl);

                const adjBox = document.getElementById('cmpDetAdjuntosBox');
                if (adjBox && perms.adjuntos_ver) {
                    cargarAdjuntosEntidad('COMPRA', c.id, baseUrl).then((rAdj) => {
                        adjBox.innerHTML = rAdj.success
                            ? renderListaAdjuntosHtml(rAdj.data?.items ?? [], baseUrl, { allowDelete: false })
                            : escapeHtml(rAdj.message || 'No se pudieron cargar los adjuntos.');
                    }).catch(() => {
                        adjBox.textContent = 'No se pudieron cargar los adjuntos.';
                    });
                } else if (adjBox) {
                    adjBox.textContent = 'Sin permiso para visualizar adjuntos.';
                }
            } catch {
                detBody.innerHTML = '<div class="alert alert-danger small mb-0">Error de conexión al cargar la compra.</div>';
            }
            return;
        }

        if (btn.dataset.action === 'adjuntos') {
            adjuntosCtrl?.open('COMPRA', id, row.codigo_compra);
            return;
        }

        if (btn.dataset.action === 'completar_comp') {
            formComp?.reset();
            formComp?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
            formComp?.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
            document.getElementById('cmp_comp_id').value = String(id);
            document.getElementById('cmp_comp_tipo').value = row.tipo_comprobante || '';
            const compParts = (row.comprobante_texto && row.comprobante_texto !== '—') ? row.comprobante_texto.split('-') : [];
            document.getElementById('cmp_comp_serie').value = compParts[0] || '';
            document.getElementById('cmp_comp_numero').value = compParts.slice(1).join('-') || '';
            document.getElementById('cmp_comp_guia').value = row.nro_guia_referencia || '';
            if (cmpCompTitulo) cmpCompTitulo.textContent = `Completar Comprobante — ${row.codigo_compra}`;
            modalComp?.show();
            return;
        }

        if (btn.dataset.action === 'editar') {
            await abrirModalEditar(id);
            return;
        }

        if (btn.dataset.action === 'confirmar') {
            await abrirModalConfirmar(id);
            return;
        }

        if (btn.dataset.action === 'anular') {
            if (typeof window.Swal === 'undefined') return;
            const resSwal = await window.Swal.fire({
                title: `¿Anular compra ${row.codigo_compra}?`,
                text: 'Se revertirán automáticamente todos los ingresos en Kardex (validando que el almacén no quede con stock negativo).',
                icon: 'warning',
                input: 'text',
                inputLabel: 'Motivo de anulación (obligatorio)',
                inputPlaceholder: 'Ej. Comprobante emitido con error de proveedor',
                showCancelButton: true,
                confirmButtonText: 'Sí, anular compra',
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
                const res = await apiFetch(`${baseUrl}/compras/anular`, {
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
                mostrarToast({ mensaje: 'Error de conexión al anular.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: `¿Eliminar borrador ${row.codigo_compra}?`,
                texto: 'El borrador será retirado mediante borrado lógico auditable.',
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/compras/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar.', tipo: 'error' });
            }
        }
    });

    btnExcel?.addEventListener('click', () => {
        const p = new URLSearchParams();
        const q = searchInput?.value?.trim() ?? '';
        if (q) p.set('q', q);
        if (filterProveedor?.value) p.set('tercero_id', filterProveedor.value);
        if (filterEstado?.value) p.set('estado', filterEstado.value);
        if (filterDesde?.value) p.set('fecha_desde', filterDesde.value);
        if (filterHasta?.value) p.set('fecha_hasta', filterHasta.value);
        const qs = p.toString();
        window.location.href = `${baseUrl}/compras/excel${qs ? `?${qs}` : ''}`;
    });

    formComp?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        formComp.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        formComp.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });

        const payload = {
            id: Number(document.getElementById('cmp_comp_id')?.value || 0),
            tipo_comprobante: document.getElementById('cmp_comp_tipo')?.value || '',
            serie_comprobante: (document.getElementById('cmp_comp_serie')?.value || '').trim().toUpperCase(),
            numero_comprobante: (document.getElementById('cmp_comp_numero')?.value || '').trim().toUpperCase(),
            nro_guia_referencia: (document.getElementById('cmp_comp_guia')?.value || '').trim().toUpperCase(),
        };

        if (btnGuardarComp) btnGuardarComp.disabled = true;
        try {
            const res = await apiFetch(`${baseUrl}/compras/completar-comprobante`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                if (res.errors && typeof res.errors === 'object') {
                    for (const [k, msg] of Object.entries(res.errors)) {
                        const inp = formComp.querySelector(`[name="${k}"]`);
                        if (inp) inp.classList.add('is-invalid');
                        const fb = formComp.querySelector(`[data-error-for="${k}"]`);
                        if (fb) fb.textContent = String(msg);
                    }
                }
                mostrarToast({ mensaje: res.message || 'No se pudo actualizar el comprobante.', tipo: 'error' });
                return;
            }
            modalComp?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al actualizar comprobante.', tipo: 'error' });
        } finally {
            if (btnGuardarComp) btnGuardarComp.disabled = false;
        }
    });

    tabla.load();
}
