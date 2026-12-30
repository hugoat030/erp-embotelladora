/**
 * Módulo Ventas — Registro en Borrador, Confirmación con Salida en Kardex y Anulación.
 */
import { apiFetch } from '../core/api.js';
import { cargarAdjuntosEntidad, createAdjuntosController, renderListaAdjuntosHtml } from '../core/adjuntos.js';
import { abreviarRazonSocial, formatDateUi, formatMoneyPen, formatQty } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, refreshRemoteSelectExcluded } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';
import { createVentaIAController } from './venta_ia.js';

const rootEl = document.getElementById('erpVentasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiVentasTotal');
    const kpiBorradores = document.getElementById('kpiVentasBorradores');
    const kpiConfirmadas = document.getElementById('kpiVentasConfirmadas');
    const kpiMonto = document.getElementById('kpiVentasMonto');

    const tbody = document.getElementById('ventasTableBody');
    const tableWrapper = document.getElementById('ventasTableWrapper');
    const stateEl = document.getElementById('ventasTableState');
    const summaryEl = document.getElementById('ventasSummary');
    const paginationEl = document.getElementById('ventasPagination');
    const perPageSelect = document.getElementById('ventasPerPage');
    const searchInput = document.getElementById('ventasSearch');
    const filterCliente = document.getElementById('ventasFilterCliente');
    const filterEstado = document.getElementById('ventasFilterEstado');
    const filterDesde = document.getElementById('ventasFilterDesde');
    const filterHasta = document.getElementById('ventasFilterHasta');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosVentas');
    const btnNueva = document.getElementById('btnNuevaVenta');
    const btnExcel = document.getElementById('btnExportVentasExcel');

    // Modal Crear / Editar Borrador
    const modalEl = document.getElementById('modalVenta');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalVentaTitleText');
    const form = document.getElementById('formVenta');
    const selectCliente = document.getElementById('vnt_tercero_id');
    const selectMoneda = document.getElementById('vnt_moneda');
    const inputTc = document.getElementById('vnt_tc');
    const selectModoIgv = document.getElementById('vnt_modo_igv');
    const colPrecioLabel = document.getElementById('vntColPrecioLabel');
    const lineasBody = document.getElementById('vntLineasBody');
    const btnAgregarLinea = document.getElementById('btnAgregarLineaVenta');
    const errorBox = document.getElementById('vntLineasErrorBox');
    const totalLineasEl = document.getElementById('vntTotalLineas');
    const subtotalNetoEl = document.getElementById('vntSubtotalNeto');
    const igvMontoEl = document.getElementById('vntIgvMonto');
    const totalDocEl = document.getElementById('vntTotalDoc');
    const btnGuardar = document.getElementById('btnGuardarVenta');

    // Modal Detalle
    const modalDetEl = document.getElementById('modalVentaDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detTitulo = document.getElementById('vntDetTitulo');
    const detBody = document.getElementById('vntDetBody');
    const btnDetImprimir = document.getElementById('btnVentaDetImprimir');
    const modalPrintEl = document.getElementById('modalVentaPrint');
    const modalPrint = modalPrintEl ? new window.bootstrap.Modal(modalPrintEl) : null;
    const modalPrintTitle = document.getElementById('modalVentaPrintTitleText');
    const formPrint = document.getElementById('formVentaPrint');
    const selectPrintTipo = document.getElementById('vntPrintTipo');
    const selectPrintFormato = document.getElementById('vntPrintFormato');
    const inputPrintCopias = document.getElementById('vntPrintCopias');
    const clienteRequeridoHint = document.getElementById('vntClienteRequeridoHint');
    const lineasSection = document.getElementById('vntLineasSection');

    const printState = { ventaId: 0, codigo: '', estado: '' };

    function abrirVistaPreviaImpresion(ventaId, codigo = '', estado = '') {
        printState.ventaId = Number(ventaId);
        printState.codigo = codigo;
        printState.estado = estado;

        if (!modalPrint || !selectPrintTipo || !selectPrintFormato || !inputPrintCopias) {
            const tipoDef = (estado === 'BORRADOR' || estado === 'PROFORMA') ? 'proforma' : 'nota_venta';
            window.open(`${baseUrl}/ventas/imprimir?id=${ventaId}&tipo=${tipoDef}&formato=a4&copias=1`, '_blank', 'noopener');
            return;
        }

        const esBorrador = estado === 'BORRADOR' || estado === 'PROFORMA';
        selectPrintTipo.innerHTML = '';

        const optDespacho = document.createElement('option');
        optDespacho.value = 'despacho';
        optDespacho.textContent = 'Orden de Despacho';
        selectPrintTipo.appendChild(optDespacho);

        const optComprobante = document.createElement('option');
        optComprobante.value = esBorrador ? 'proforma' : 'nota_venta';
        optComprobante.textContent = esBorrador ? 'Proforma / Cotización' : 'Nota de Venta';
        selectPrintTipo.appendChild(optComprobante);

        selectPrintTipo.value = optDespacho.value;
        selectPrintFormato.value = 'a4';
        inputPrintCopias.value = '1';

        if (modalPrintTitle) {
            modalPrintTitle.textContent = codigo ? `Imprimir ${codigo}` : 'Imprimir documento';
        }
        modalPrint.show();
    }

    selectPrintTipo?.addEventListener('change', () => {
        if (!inputPrintCopias) return;
        inputPrintCopias.value = '1';
    });

    formPrint?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!printState.ventaId) return;
        const tipo = selectPrintTipo?.value || 'proforma';
        const formato = selectPrintFormato?.value || 'a4';
        const copias = Math.max(1, Math.min(10, Number(inputPrintCopias?.value || 1)));
        const url = `${baseUrl}/ventas/imprimir?id=${printState.ventaId}&tipo=${encodeURIComponent(tipo)}&formato=${encodeURIComponent(formato)}&copias=${copias}`;
        modalPrint?.hide();
        window.open(url, '_blank', 'noopener');
    });

    function tieneClienteOProspecto() {
        if (chkProspecto?.checked) {
            return (inputProspectoNombre?.value ?? '').trim() !== '';
        }
        return Number(clienteModalSelect?.getValue() || selectCliente?.value || 0) > 0;
    }

    function syncBloqueoLineasPorCliente() {
        const habilitado = tieneClienteOProspecto();
        if (btnAgregarLinea) btnAgregarLinea.disabled = !habilitado;
        clienteRequeridoHint?.classList.toggle('d-none', habilitado);
        lineasSection?.classList.toggle('opacity-75', !habilitado);
        lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
            const selItem = tr.querySelector('[data-vnt-field="item_id"]');
            if (selItem?.tomselect) {
                if (habilitado) selItem.tomselect.enable();
                else selItem.tomselect.disable();
            }
            tr.querySelectorAll('input, select, button[data-remove-vnt-row="true"]').forEach((ctrl) => {
                if (ctrl === selItem) return;
                if (ctrl.dataset.vntField === 'unidad_id' && !selItem?.value) {
                    ctrl.disabled = true;
                    return;
                }
                ctrl.disabled = !habilitado;
            });
        });
    }
    const btnDetDespacho = document.getElementById('btnVentaDetDespacho');
    const tcWrap = document.getElementById('vntTcWrap');
    const clienteWrap = document.getElementById('vntClienteWrap');
    const clienteSelectWrap = document.getElementById('vntClienteSelectWrap');
    const chkProspecto = document.getElementById('vnt_es_prospecto');
    const prospectoWrap = document.getElementById('vntProspectoWrap');
    const selectProspectoTipoDoc = document.getElementById('vnt_prospecto_tipo_doc');
    const prospectoDocCol = document.getElementById('vntProspectoDocCol');
    const prospectoNombreCol = document.getElementById('vntProspectoNombreCol');
    const prospectoContactoWrap = document.getElementById('vntProspectoContactoWrap');
    const inputProspectoDoc = document.getElementById('vnt_prospecto_documento');
    const btnBuscarProspectoDoc = document.getElementById('btnBuscarProspectoDoc');
    const inputProspectoNombre = document.getElementById('vnt_prospecto_nombre');
    const inputProspectoTel = document.getElementById('vnt_prospecto_telefono');
    const inputProspectoDir = document.getElementById('vnt_prospecto_direccion');
    const inputProspectoDatosJson = document.getElementById('vnt_prospecto_datos_json');
    const obsWrap = document.getElementById('vntObsWrap');
    const thLote = document.getElementById('vntThLote');
    const btnGuardarText = document.getElementById('btnGuardarVentaText');
    const pesoTotalEl = document.getElementById('vntPesoTotal');
    const pesoAlertaEl = document.getElementById('vntPesoAlerta');
    const almacenesDisponibles = parseJsonSafe(modalEl?.dataset?.almacenes, []);

    // Modal rápido de Cliente Prospecto al confirmar venta
    const modalCpEl = document.getElementById('modalClienteProspecto');
    const modalCp = modalCpEl ? new window.bootstrap.Modal(modalCpEl) : null;
    const formCp = document.getElementById('formClienteProspecto');
    const cpVentaId = document.getElementById('cp_venta_id');
    const cpEstadoSunat = document.getElementById('cp_estado_sunat');
    const cpCondicionSunat = document.getElementById('cp_condicion_sunat');
    const cpTipoDoc = document.getElementById('cp_tipo_documento');
    const cpNumDocCol = document.getElementById('cpNumDocCol');
    const cpSinDocAliasCol = document.getElementById('cpSinDocAliasCol');
    const cpNombreComercial = document.getElementById('cp_nombre_comercial');
    const cpNumDoc = document.getElementById('cp_numero_documento');
    const cpJuridicaWrap = document.getElementById('cpJuridicaWrap');
    const cpNaturalWrap = document.getElementById('cpNaturalWrap');
    const cpRazonSocial = document.getElementById('cp_razon_social');
    const cpNombres = document.getElementById('cp_nombres');
    const cpApePat = document.getElementById('cp_ape_pat');
    const cpApeMat = document.getElementById('cp_ape_mat');
    const cpTelefono = document.getElementById('cp_telefono');
    const cpCorreo = document.getElementById('cp_correo');
    const cpDireccion = document.getElementById('cp_direccion');
    const btnGuardarCp = document.getElementById('btnGuardarClienteProspecto');
    let prospectoLookupCache = null;
    let pendienteConfirmarItem = null;

    // Modal Confirmar Venta (Multi-almacén + Fecha de despacho)
    const modalConfEl = document.getElementById('modalConfirmarVenta');
    const modalConf = modalConfEl ? new window.bootstrap.Modal(modalConfEl) : null;
    const formConf = document.getElementById('formConfirmarVenta');
    const confTitleText = document.getElementById('confVentaTitleText');
    const confCliente = document.getElementById('confVentaCliente');
    const confFechaEmision = document.getElementById('confVentaFechaEmision');
    const confTotal = document.getElementById('confVentaTotal');
    const confFechaDespacho = document.getElementById('conf_fecha_despacho');
    const confCobroSwitchWrap = document.getElementById('confCobroSwitchWrap');
    const confRegistrarCobro = document.getElementById('conf_registrar_cobro');
    const confCobroFieldsWrap = document.getElementById('confCobroFieldsWrap');
    const confCuentaId = document.getElementById('conf_cuenta_id');
    const confMetodoPago = document.getElementById('conf_metodo_pago');
    const confNumeroOperacion = document.getElementById('conf_numero_operacion');
    const confVoucher = document.getElementById('conf_voucher');
    const confVoucherReq = document.getElementById('conf_voucher_req');
    function sincronizarVoucherConfVenta() {
        const obligatorio = Boolean(confRegistrarCobro?.checked) && String(confMetodoPago?.value || 'EFECTIVO').toUpperCase() !== 'EFECTIVO';
        if (confVoucher) confVoucher.required = obligatorio;
        if (confVoucherReq) {
            confVoucherReq.textContent = obligatorio ? '(obligatorio *)' : '(opcional)';
            confVoucherReq.className = obligatorio ? 'text-danger fw-semibold' : 'text-secondary fw-normal';
        }
    }
    confMetodoPago?.addEventListener('change', sincronizarVoucherConfVenta);
    confCuentaId?.addEventListener('change', () => setTimeout(sincronizarVoucherConfVenta, 0));
    confRegistrarCobro?.addEventListener('change', () => {
        if (confVoucher && !confRegistrarCobro.checked) {
            confVoucher.value = '';
            confVoucher.classList.remove('is-invalid');
        }
        sincronizarVoucherConfVenta();
    });
    const confStockAlert = document.getElementById('confStockAlert');
    const confStockAlertText = document.getElementById('confStockAlertText');
    const confLineasBody = document.getElementById('confLineasBody');
    const btnConfEditarBorrador = document.getElementById('btnConfEditarBorrador');
    const btnEjecutarConfirmar = document.getElementById('btnEjecutarConfirmarVenta');
    const confState = {
        ventaId: 0,
        fechaEmision: '',
        condicionPago: 'CONTADO',
        moneda: 'PEN',
        cuentasTesoreria: [],
        terceroIdOverride: null,
        modoPrecio: 'MANTENER',
        lineas: [],
        almacenes: [],
        // [{ key, detalle_id, almacen_id, cantidad, es_subfila }]
        asignaciones: [],
        splitSeq: 0,
    };

    const METODO_PAGO_LABELS = Object.freeze({
        EFECTIVO: 'EFECTIVO',
        YAPE_PLIN: 'YAPE / PLIN',
        TRANSFERENCIA: 'TRANSFERENCIA',
        DEPOSITO: 'DEPÓSITO',
        TARJETA: 'TARJETA',
        CHEQUE: 'CHEQUE',
    });

    const METODOS_CUENTA_FALLBACK = Object.freeze({
        CAJA_EFECTIVO: ['EFECTIVO'],
        BILLETERA_DIGITAL: ['YAPE_PLIN'],
        CUENTA_BANCARIA: ['TRANSFERENCIA', 'DEPOSITO', 'YAPE_PLIN', 'CHEQUE'],
        POS_TARJETA: ['TARJETA'],
    });

    function resolverMetodosCuentaConfirmacion(cta) {
        if (!cta) return [];
        const raw = Array.isArray(cta.metodos_pago_permitidos) ? cta.metodos_pago_permitidos : [];
        const validos = raw
            .map((m) => String(m || '').toUpperCase())
            .filter((m, idx, arr) => Boolean(METODO_PAGO_LABELS[m]) && arr.indexOf(m) === idx);
        if (validos.length > 0) return validos;
        return METODOS_CUENTA_FALLBACK[String(cta.tipo || '').toUpperCase()] || ['EFECTIVO'];
    }

    function sincronizarMetodosCobroConfirmacion() {
        if (!confMetodoPago) return;
        const ctaId = Number(confCuentaId?.value || 0);
        const cta = confState.cuentasTesoreria.find((c) => Number(c.id) === ctaId) || null;
        if (!cta) {
            confMetodoPago.innerHTML = '<option value="">Selecciona primero una cuenta...</option>';
            confMetodoPago.disabled = true;
            return;
        }
        const permitidos = resolverMetodosCuentaConfirmacion(cta);
        confMetodoPago.innerHTML = permitidos
            .map((cod) => `<option value="${cod}">${escapeHtml(METODO_PAGO_LABELS[cod] || cod)}</option>`)
            .join('');
        confMetodoPago.disabled = false;
        confMetodoPago.value = permitidos[0] || '';
    }

    function limpiarErroresCobroConfirmacion() {
        [confCuentaId, confMetodoPago, confNumeroOperacion].forEach((ctrl) => ctrl?.classList.remove('is-invalid'));
        ['cuenta_id', 'metodo_pago', 'numero_operacion'].forEach((field) => {
            const fb = formConf?.querySelector(`[data-error-for="${field}"]`);
            if (fb) fb.textContent = '';
        });
    }

    confRegistrarCobro?.addEventListener('change', () => {
        const activo = Boolean(confRegistrarCobro.checked);
        confCobroFieldsWrap?.classList.toggle('d-none', !activo);
        if (activo) {
            sincronizarMetodosCobroConfirmacion();
        }
        limpiarErroresCobroConfirmacion();
    });

    confCuentaId?.addEventListener('change', () => {
        confCuentaId.classList.remove('is-invalid');
        const fb = formConf?.querySelector('[data-error-for="cuenta_id"]');
        if (fb) fb.textContent = '';
        sincronizarMetodosCobroConfirmacion();
    });

    const adjuntosCtrl = createAdjuntosController({
        baseUrl,
        onChanged: () => tableCtrl?.reload(),
    });

    async function aplicarSugerenciaIA(data) {
        const terceroId = Number(data?.tercero_id || 0);
        const obs = String(data?.observaciones || '').trim();
        const lineas = Array.isArray(data?.lineas) ? data.lineas : [];

        if (terceroId > 0 && clienteModalSelect) {
            try {
                const queryCli = String(data?.tercero_nombre || '').trim();
                const resCli = await apiFetch(
                    `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE&q=${encodeURIComponent(queryCli)}&limit=20`,
                    { method: 'GET' }
                );
                const foundCli = (resCli?.data?.items ?? []).find((c) => Number(c.value ?? c.id) === terceroId);
                if (foundCli) {
                    clienteModalSelect.addOption(foundCli);
                    clienteModalSelect.setValue(String(foundCli.value), true);
                } else if (data?.tercero_nombre) {
                    clienteModalSelect.addOption({
                        value: String(terceroId),
                        label: String(data.tercero_nombre),
                        sublabel: '',
                    });
                    clienteModalSelect.setValue(String(terceroId), true);
                }
                await cargarPreciosCliente(terceroId);
                syncBloqueoLineasPorCliente();
                isDirty = true;
            } catch {
                // Si falla la precarga del cliente, el usuario puede elegirlo manualmente.
            }
        }

        const chkVntEsBonif = document.getElementById('vnt_es_bonificacion');
    const vntMotivoBonifWrap = document.getElementById('vntMotivoBonifWrap');
    const inpVntMotivoBonif = document.getElementById('vnt_motivo_bonificacion');
    chkVntEsBonif?.addEventListener('change', () => {
        const activo = Boolean(chkVntEsBonif.checked);
        vntMotivoBonifWrap?.classList.toggle('d-none', !activo);
        if (!activo && inpVntMotivoBonif) {
            inpVntMotivoBonif.value = '';
            inpVntMotivoBonif.classList.remove('is-invalid');
        }
    });

    const obsInput = document.getElementById('vnt_observaciones');
        if (obsInput && obs) {
            obsInput.value = obs;
            isDirty = true;
        }

        if (lineas.length > 0) {
            // Consolidar defensivamente por item_id para evitar filas duplicadas
            const mapaUnico = new Map();
            for (const ln of lineas) {
                const itemId = Number(ln?.item_id || 0);
                const cant = Number(ln?.cantidad || 0);
                if (itemId <= 0 || cant <= 0) continue;
                if (mapaUnico.has(itemId)) {
                    const prev = mapaUnico.get(itemId);
                    prev.cantidad = Math.round((prev.cantidad + cant) * 10000) / 10000;
                } else {
                    mapaUnico.set(itemId, {
                        item_id: itemId,
                        sku: String(ln.sku || ''),
                        cantidad: Math.round(cant * 10000) / 10000,
                    });
                }
            }

            const lineasUnicas = Array.from(mapaUnico.values());
            if (lineasUnicas.length > 0) {
                limpiarLineas();
                for (const ln of lineasUnicas) {
                    await agregarFilaLinea({
                        item_id: ln.item_id,
                        sku: ln.sku,
                        cantidad: ln.cantidad,
                        precio_unitario_ingresado: '0',
                    });
                    const lastRow = lineasBody?.querySelector('tr[data-vnt-row]:last-child');
                    if (lastRow) {
                        // Resolver precio y reglas estrictamente desde catálogo / lista / tarifa cliente del ERP
                        actualizarEstadoPrecioFila(lastRow, { forzarSugerido: true });
                    }
                }
                // Sincronizar exclusiones en todos los selectores Tom Select tras precarga silenciosa
                sincronizarExclusionesLineas();
                isDirty = true;
                recalcularTotales();
            }
        }
    }

    const ventaIaCtrl = createVentaIAController({
        baseUrl,
        onApplySuggestion: aplicarSugerenciaIA,
    });

    const ESTADO_BADGE = Object.freeze({
        BORRADOR: 'erp-badge-warning',
        PROFORMA: 'erp-badge-info',
        CONFIRMADO: 'erp-badge-success',
        ANULADO: 'erp-badge-danger',
        RECHAZADA: 'erp-badge-danger',
    });

    let isDirty = false;
    let lineaSeq = 0;
    const rowItemMeta = new WeakMap();
    const preciosClienteMap = new Map();
    const listaPreciosMap = new Map();
    const listaTramosMap = new Map();
    const defaultTramosMap = new Map();
    let listaNombreCliente = null;
    let defaultListaCargada = false;

    function buscarTramoPorCantidad(mapaTramos, itemId, cantidad) {
        const tramos = mapaTramos.get(Number(itemId));
        if (!Array.isArray(tramos) || tramos.length === 0) return null;
        const cant = Math.max(0.0001, Number(cantidad || 1));
        let elegido = null;
        for (const t of tramos) {
            if (Number(t.cantidad_minima) <= cant) {
                elegido = t;
            }
        }
        return elegido;
    }

    async function cargarListaDefault() {
        if (defaultListaCargada) return;
        try {
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/default`, { method: 'GET' });
            defaultTramosMap.clear();
            const tramosObj = res?.data?.tramos || {};
            Object.entries(tramosObj).forEach(([itemId, arr]) => {
                if (Array.isArray(arr)) {
                    defaultTramosMap.set(Number(itemId), arr);
                }
            });
            defaultListaCargada = true;
        } catch {
            // Silencioso si no hay lista default configurada
        }
    }

    async function cargarPreciosCliente(terceroId) {
        preciosClienteMap.clear();
        listaPreciosMap.clear();
        listaTramosMap.clear();
        listaNombreCliente = null;
        if (!terceroId) return;
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/precios?tercero_id=${terceroId}`, { method: 'GET' });
            const items = res?.data?.items || [];
            items.forEach((it) => {
                preciosClienteMap.set(Number(it.item_id), Number(it.precio_pactado));
            });
            listaNombreCliente = res?.data?.lista_nombre || null;
            const listaPreciosObj = res?.data?.lista_precios || {};
            Object.entries(listaPreciosObj).forEach(([itemId, precio]) => {
                listaPreciosMap.set(Number(itemId), Number(precio));
            });
            const listaTramosObj = res?.data?.lista_tramos || {};
            Object.entries(listaTramosObj).forEach(([itemId, arr]) => {
                if (Array.isArray(arr)) {
                    listaTramosMap.set(Number(itemId), arr);
                }
            });
        } catch {
            // Silencioso si no hay tarifas
        }
    }

    function actualizarEstadoPrecioFila(tr, { forzarSugerido = false } = {}) {
        const inpPrecio = tr.querySelector('[data-vnt-field="precio_unitario"]');
        const badgeEl = tr.querySelector('[data-vnt-precio-badge]');
        const warnEl = tr.querySelector('[data-vnt-precio-warn]');
        const updWrap = tr.querySelector('[data-vnt-precio-upd-wrap]');
        const updChk = tr.querySelector('[data-vnt-field="actualizar_precio_cliente"]');
        if (!inpPrecio) return;

        const itemId = Number(tr.querySelector('[data-vnt-field="item_id"]')?.value || 0);
        const cantidad = Number(tr.querySelector('[data-vnt-field="cantidad"]')?.value || 1);
        const costoRef = Number(tr.dataset.costoRef || 0);
        const precioCat = Number(tr.dataset.precioRef || 0);
        const precioCliente = preciosClienteMap.has(itemId) ? preciosClienteMap.get(itemId) : null;
        const tramoLista = buscarTramoPorCantidad(listaTramosMap, itemId, cantidad);
        const tramoDefault = buscarTramoPorCantidad(defaultTramosMap, itemId, cantidad);
        const precioListaSimple = listaPreciosMap.has(itemId) ? listaPreciosMap.get(itemId) : null;

        let origen = 'CATALOGO';
        let precioSugerido = precioCat;
        let cantMinAplicada = null;

        if (precioCliente !== null && precioCliente > 0) {
            origen = 'CLIENTE';
            precioSugerido = precioCliente;
        } else if (tramoLista && Number(tramoLista.precio_unitario) > 0) {
            origen = 'LISTA';
            precioSugerido = Number(tramoLista.precio_unitario);
            cantMinAplicada = Number(tramoLista.cantidad_minima);
        } else if (precioListaSimple !== null && precioListaSimple > 0) {
            origen = 'LISTA';
            precioSugerido = precioListaSimple;
        } else if (tramoDefault && Number(tramoDefault.precio_unitario) > 0) {
            origen = 'DEFAULT';
            precioSugerido = Number(tramoDefault.precio_unitario);
            cantMinAplicada = Number(tramoDefault.cantidad_minima);
        }

        if (forzarSugerido && precioSugerido > 0) {
            inpPrecio.value = precioSugerido.toFixed(2);
        }

        const cantTxt = cantMinAplicada !== null ? ` (≥${Number(cantMinAplicada.toFixed(4))})` : '';
        let origenTitle = '';
        if (itemId > 0) {
            if (origen === 'CLIENTE') {
                origenTitle = 'Origen: Tarifa cliente';
            } else if (origen === 'LISTA') {
                origenTitle = listaNombreCliente
                    ? `Origen: Lista ${listaNombreCliente}${cantTxt}`
                    : `Origen: Lista de precios${cantTxt}`;
            } else if (origen === 'DEFAULT') {
                origenTitle = `Origen: Tarifa general${cantTxt}`;
            } else {
                origenTitle = 'Origen: Catálogo';
            }
        }
        inpPrecio.title = origenTitle;
        if (badgeEl) {
            badgeEl.innerHTML = '';
        }

        const valActual = Number(inpPrecio.value || 0);
        if (warnEl) {
            const bajoCosto = itemId > 0 && costoRef > 0 && valActual > 0 && valActual < costoRef;
            warnEl.classList.toggle('d-none', !bajoCosto);
        }

        const clienteActivo = Number(selectCliente?.value || 0) > 0 && !chkProspecto?.checked;
        const modificado = itemId > 0 && clienteActivo && valActual > 0 && Math.abs(valActual - precioSugerido) > 0.0001;
        if (updWrap) {
            updWrap.classList.toggle('d-none', !modificado);
            if (!modificado && updChk) updChk.checked = false;
        }
    }

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function hoyIso() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    }

    function simboloMoneda(moneda = null) {
        const m = moneda || selectMoneda?.value || 'PEN';
        return m === 'USD' ? '$ ' : 'S/ ';
    }

    function formatMontoMoneda(val, moneda = null) {
        const num = Number(val || 0);
        return `${simboloMoneda(moneda)}${num.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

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

    function fechaMasDiasIso(baseIso, dias) {
        const dt = new Date(`${baseIso}T00:00:00`);
        if (Number.isNaN(dt.getTime())) return hoyIso();
        dt.setDate(dt.getDate() + dias);
        const pad = (n) => String(n).padStart(2, '0');
        return `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}`;
    }

    function syncProspectoUi() {
        const esProspecto = Boolean(chkProspecto?.checked);
        clienteSelectWrap?.classList.toggle('d-none', esProspecto);
        prospectoWrap?.classList.toggle('d-none', !esProspecto);
        if (esProspecto) {
            clearErrors();
            preciosClienteMap.clear();
            listaPreciosMap.clear();
            listaNombreCliente = null;
            syncProspectoDocInput();
        }
    }

    function syncTipoPersonaCp() {
        const tipo = cpTipoDoc?.value || 'DNI';
        const esSinDoc = tipo === 'SIN_DOC';
        const num = (cpNumDoc?.value || '').trim();
        const esJuridica = tipo === 'RUC' && num.startsWith('20');

        cpNumDocCol?.classList.toggle('d-none', esSinDoc);
        cpSinDocAliasCol?.classList.toggle('d-none', !esSinDoc);
        if (cpNumDoc) {
            cpNumDoc.required = !esSinDoc;
            if (esSinDoc) cpNumDoc.value = '';
        }
        if (cpNombreComercial) {
            cpNombreComercial.required = esSinDoc;
        }
        cpJuridicaWrap?.classList.toggle('d-none', esSinDoc || !esJuridica);
        cpNaturalWrap?.classList.toggle('d-none', esSinDoc || esJuridica);
    }

    function abrirModalClienteProspecto(item) {
        if (!modalCp || !formCp) return;
        formCp.reset();
        formCp.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        formCp.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });

        pendienteConfirmarItem = item;
        if (cpVentaId) cpVentaId.value = String(item.id);
        const tipoRaw = String(item.prospecto_tipo_doc || '').toUpperCase();
        const tipoDoc = ['DNI', 'RUC', 'CE', 'PASAPORTE', 'SIN_DOC'].includes(tipoRaw)
            ? tipoRaw
            : ((String(item.prospecto_documento || '').length === 11) ? 'RUC' : 'DNI');
        const numDoc = tipoDoc === 'SIN_DOC' ? '' : String(item.prospecto_documento || '').trim();
        const nombre = String(item.prospecto_nombre || item.cliente_nombre || '').trim();
        const datosJson = (item.prospecto_datos_json && typeof item.prospecto_datos_json === 'object')
            ? item.prospecto_datos_json
            : null;
        prospectoLookupCache = datosJson;
        const esJuridica = tipoDoc === 'RUC' && numDoc.startsWith('20');

        if (cpTipoDoc) cpTipoDoc.value = tipoDoc;
        if (cpNumDoc) cpNumDoc.value = numDoc;
        if (cpNombreComercial) cpNombreComercial.value = nombre;
        if (cpEstadoSunat) cpEstadoSunat.value = String(datosJson?.estado_sunat || '');
        if (cpCondicionSunat) cpCondicionSunat.value = String(datosJson?.condicion_sunat || '');
        if (cpTelefono) cpTelefono.value = String(datosJson?.telefono || '');
        if (cpDireccion) cpDireccion.value = String(datosJson?.direccion || '');
        syncTipoPersonaCp();

        if (esJuridica) {
            if (cpRazonSocial) cpRazonSocial.value = String(datosJson?.razon_social || nombre);
        } else if (datosJson && (datosJson.nombres || datosJson.apellido_paterno)) {
            if (cpNombres) cpNombres.value = String(datosJson.nombres || '');
            if (cpApePat) cpApePat.value = String(datosJson.apellido_paterno || '');
            if (cpApeMat) cpApeMat.value = String(datosJson.apellido_materno || '');
        } else {
            const partes = nombre.split(/\s+/).filter(Boolean);
            if (cpNombres) cpNombres.value = partes.length >= 3 ? partes.slice(0, partes.length - 2).join(' ') : (partes[0] || '');
            if (cpApePat) cpApePat.value = partes.length >= 3 ? partes[partes.length - 2] : (partes[1] || '');
            if (cpApeMat) cpApeMat.value = partes.length >= 3 ? partes[partes.length - 1] : '';
        }
        modalCp.show();
    }

    function syncProspectoDocInput() {
        const tipoDoc = selectProspectoTipoDoc?.value || 'DNI';
        const esSinDoc = tipoDoc === 'SIN_DOC';

        prospectoDocCol?.classList.toggle('d-none', esSinDoc);
        prospectoContactoWrap?.classList.toggle('d-none', !esSinDoc);
        if (prospectoNombreCol) {
            prospectoNombreCol.classList.toggle('col-sm-5', !esSinDoc);
            prospectoNombreCol.classList.toggle('col-sm-9', esSinDoc);
        }
        if (inputProspectoNombre) {
            inputProspectoNombre.placeholder = esSinDoc
                ? 'Nombre / Alias comercial *'
                : 'Nombre o Razón Social *';
        }
        if (btnBuscarProspectoDoc) {
            btnBuscarProspectoDoc.disabled = esSinDoc;
            btnBuscarProspectoDoc.classList.toggle('d-none', esSinDoc || !['DNI', 'RUC'].includes(tipoDoc));
        }

        if (!inputProspectoDoc) return;
        inputProspectoDoc.disabled = esSinDoc;
        if (esSinDoc) {
            inputProspectoDoc.value = '';
            return;
        }
        if (tipoDoc === 'DNI') {
            inputProspectoDoc.maxLength = 8;
            inputProspectoDoc.setAttribute('inputmode', 'numeric');
            inputProspectoDoc.placeholder = 'DNI (8 dígitos)';
            inputProspectoDoc.value = inputProspectoDoc.value.replace(/\D+/g, '').slice(0, 8);
        } else if (tipoDoc === 'RUC') {
            inputProspectoDoc.maxLength = 11;
            inputProspectoDoc.setAttribute('inputmode', 'numeric');
            inputProspectoDoc.placeholder = 'RUC (11 dígitos)';
            inputProspectoDoc.value = inputProspectoDoc.value.replace(/\D+/g, '').slice(0, 11);
        } else {
            inputProspectoDoc.maxLength = 20;
            inputProspectoDoc.setAttribute('inputmode', 'text');
            inputProspectoDoc.placeholder = 'Nro. documento';
        }
    }

    async function buscarDocumentoProspecto() {
        const tipoDoc = selectProspectoTipoDoc?.value || 'DNI';
        if (tipoDoc === 'SIN_DOC') {
            return;
        }
        const numero = (inputProspectoDoc?.value || '').replace(/\D+/g, '').trim();
        if (inputProspectoDoc) inputProspectoDoc.value = numero;
        if (!['DNI', 'RUC'].includes(tipoDoc)) {
            mostrarToast({ mensaje: 'La búsqueda SUNAT/RENIEC aplica para DNI o RUC.', tipo: 'info' });
            return;
        }
        if (tipoDoc === 'DNI' && !/^\d{8}$/.test(numero)) {
            mostrarToast({ mensaje: 'El DNI debe tener exactamente 8 dígitos numéricos.', tipo: 'advertencia' });
            inputProspectoDoc?.focus();
            return;
        }
        if (tipoDoc === 'RUC' && !/^(10|15|17|20)\d{9}$/.test(numero)) {
            mostrarToast({ mensaje: 'El RUC debe tener 11 dígitos y empezar con 10, 15, 17 o 20.', tipo: 'advertencia' });
            inputProspectoDoc?.focus();
            return;
        }
        if (btnBuscarProspectoDoc) btnBuscarProspectoDoc.disabled = true;
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/consultar-documento`, {
                method: 'POST',
                bodyJson: { tipo_documento: tipoDoc, numero_documento: numero },
            });
            const data = res?.data ?? {};
            if (data.estado_consulta === 'YA_REGISTRADO' && data.existente) {
                const ex = data.existente;
                if (chkProspecto) chkProspecto.checked = false;
                syncProspectoUi();
                if (clienteModalSelect) {
                    clienteModalSelect.addOption({
                        value: String(ex.id),
                        label: String(ex.nombre_completo || ''),
                        sublabel: `${ex.tipo_documento || ''} ${ex.numero_documento || ''}`.trim(),
                    });
                    clienteModalSelect.setValue(String(ex.id), true);
                    await cargarPreciosCliente(Number(ex.id));
                }
                mostrarToast({ mensaje: 'Este cliente ya está registrado', tipo: 'info' });
                return;
            }
            if (data.estado_consulta === 'ENCONTRADO' && data.datos) {
                prospectoLookupCache = data.datos;
                if (inputProspectoDatosJson) {
                    inputProspectoDatosJson.value = JSON.stringify(data.datos);
                }
                const nombre = String(data.datos.razon_social || data.datos.nombre_completo || [data.datos.nombres, data.datos.apellido_paterno, data.datos.apellido_materno].filter(Boolean).join(' ')).trim();
                if (inputProspectoNombre && nombre) {
                    inputProspectoNombre.value = nombre;
                    inputProspectoNombre.classList.remove('is-invalid');
                    const fbProspecto = form?.querySelector('[data-error-for="prospecto_nombre"]');
                    if (fbProspecto) fbProspecto.textContent = '';
                    inputProspectoNombre.dispatchEvent(new Event('input', { bubbles: true }));
                }
                syncBloqueoLineasPorCliente();
                isDirty = true;
                mostrarToast({ mensaje: 'Datos encontrados en el padrón.', tipo: 'exito' });
                return;
            }
            mostrarToast({ mensaje: data.mensaje || 'No se encontraron datos automáticos. Ingrésalos manualmente.', tipo: 'info' });
        } catch {
            mostrarToast({ mensaje: 'No se pudo consultar SUNAT/RENIEC en este momento.', tipo: 'advertencia' });
        } finally {
            if (btnBuscarProspectoDoc) btnBuscarProspectoDoc.disabled = false;
        }
    }

    if (inputProspectoNombre) {
        inputProspectoNombre.addEventListener('input', () => {
            inputProspectoNombre.classList.remove('is-invalid');
            const fbProspecto = form?.querySelector('[data-error-for="prospecto_nombre"]');
            if (fbProspecto) fbProspecto.textContent = '';
            syncBloqueoLineasPorCliente();
        });
    }

    function obtenerAlmacenesConStockPositivo(ln) {
        return confState.almacenes.filter((a) => {
            const stk = ln.stocks?.[a.id];
            return stk && Number(stk.stock_base || 0) > 0.00001;
        });
    }

    function renderTablaConfirmacion() {
        if (!confLineasBody) return;
        if (confState.lineas.length === 0) {
            confLineasBody.innerHTML = '<tr><td colspan="5" class="text-center py-3 small text-secondary">Esta venta no tiene líneas de detalle.</td></tr>';
            actualizarEstadoValidacionConfirmacion();
            return;
        }

        const html = [];
        confState.lineas.forEach((ln, idx) => {
            const detId = Number(ln.detalle_id);
            const cantTotal = Number(ln.cantidad_fisica_total || 0);
            const bonif = Number(ln.cantidad_bonificada || 0);
            const bonifTxt = bonif > 0
                ? `<div class="small text-muted">(incl. +${escapeHtml(formatQty(bonif))} bonif.)</div>`
                : '';

            if (!ln.requiere_almacen) {
                html.push(`
                    <tr data-conf-det-id="${detId}">
                        <td class="text-center small erp-mono text-secondary">${idx + 1}</td>
                        <td><div class="fw-semibold small">${escapeHtml(ln.item_nombre)}</div></td>
                        <td class="text-end erp-mono small fw-semibold">${escapeHtml(formatQty(cantTotal))} ${escapeHtml(ln.unidad_abrev)}${bonifTxt}</td>
                        <td class="small text-secondary">Servicio (no requiere almacén)</td>
                        <td></td>
                    </tr>
                `);
                return;
            }

            const almPositivos = obtenerAlmacenesConStockPositivo(ln);
            const asigs = confState.asignaciones.filter((a) => a.detalle_id === detId);
            const esDividida = asigs.length > 1;
            const puedeAgregarSplit = almPositivos.length > asigs.length;

            asigs.forEach((asig, subIdx) => {
                const esPrincipal = subIdx === 0;
                const otrosAlms = asigs
                    .filter((o) => o.key !== asig.key && Number(o.almacen_id) > 0)
                    .map((o) => Number(o.almacen_id));

                let selectHtml = '';
                if (almPositivos.length === 0) {
                    selectHtml = `
                        <select class="form-select form-select-sm" data-conf-almacen data-conf-key="${asig.key}" disabled aria-label="Sin stock disponible para ${escapeHtml(ln.item_nombre)}">
                            <option value="" disabled selected>Sin stock disponible</option>
                        </select>
                    `;
                } else {
                    const opts = almPositivos.map((a) => {
                        const aid = Number(a.id);
                        const stk = ln.stocks?.[aid] ?? { stock_en_unidad: 0 };
                        const dispTxt = formatQty(stk.stock_en_unidad ?? 0);
                        const selected = Number(asig.almacen_id) === aid ? ' selected' : '';
                        const disabled = otrosAlms.includes(aid) ? ' disabled' : '';
                        return `<option value="${aid}"${selected}${disabled}>${escapeHtml(a.nombre)} — Disp: ${escapeHtml(dispTxt)} ${escapeHtml(ln.unidad_abrev)}</option>`;
                    }).join('');
                    selectHtml = `
                        <select class="form-select form-select-sm" data-conf-almacen data-conf-key="${asig.key}" aria-label="Almacén de salida para ${escapeHtml(ln.item_nombre)}">
                            <option value="">Selecciona almacén...</option>
                            ${opts}
                        </select>
                    `;
                }

                const cantColHtml = esDividida
                    ? `<div class="input-group input-group-sm">
                            <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end erp-mono" data-conf-cant data-conf-key="${asig.key}" value="${escapeHtml(String(asig.cantidad ?? ''))}" aria-label="Cantidad">
                            <span class="input-group-text">${escapeHtml(ln.unidad_abrev)}</span>
                       </div>`
                    : `<div class="erp-mono small fw-semibold">${escapeHtml(formatQty(cantTotal))} ${escapeHtml(ln.unidad_abrev)}</div>${bonifTxt}`;

                const actionBtn = esPrincipal
                    ? (puedeAgregarSplit
                        ? `<button type="button" class="btn btn-sm btn-outline-primary px-2 py-1" data-conf-split="${detId}" title="Dividir entre almacenes" aria-label="Dividir ${escapeHtml(ln.item_nombre)} entre almacenes">${renderIcon('crear')}</button>`
                        : '')
                    : `<button type="button" class="btn btn-sm btn-outline-danger px-2 py-1" data-conf-remove="${asig.key}" title="Quitar sub-línea" aria-label="Quitar sub-línea">${renderIcon('eliminar')}</button>`;

                html.push(`
                    <tr data-conf-det-id="${detId}" data-conf-key="${asig.key}"${!esPrincipal ? ' class="bg-light-subtle"' : ''}>
                        <td class="text-center small erp-mono text-secondary">${esPrincipal ? idx + 1 : '↳'}</td>
                        <td>
                            ${esPrincipal
                                ? `<div class="fw-semibold small">${escapeHtml(ln.item_nombre)}</div>`
                                : `<div class="small text-secondary">${escapeHtml(ln.item_nombre)} <span class="text-muted">(parte ${subIdx + 1})</span></div>`}
                            ${esPrincipal && esDividida ? `<div class="small text-muted">Total físico: <strong class="erp-mono">${escapeHtml(formatQty(cantTotal))} ${escapeHtml(ln.unidad_abrev)}</strong>${bonif > 0 ? ` (+${escapeHtml(formatQty(bonif))} bonif.)` : ''}</div>` : ''}
                            <div class="mt-1" data-conf-status></div>
                        </td>
                        <td class="text-end">${cantColHtml}</td>
                        <td>${selectHtml}</td>
                        <td class="text-end">${actionBtn}</td>
                    </tr>
                `);
            });
        });

        confLineasBody.innerHTML = html.join('');

        confLineasBody.querySelectorAll('select[data-conf-almacen]').forEach((sel) => {
            sel.addEventListener('change', () => {
                const key = sel.dataset.confKey || '';
                const asig = confState.asignaciones.find((a) => a.key === key);
                if (asig) {
                    asig.almacen_id = Number(sel.value || 0);
                }
                renderTablaConfirmacion();
            });
        });

        confLineasBody.querySelectorAll('input[data-conf-cant]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const key = inp.dataset.confKey || '';
                const asig = confState.asignaciones.find((a) => a.key === key);
                if (asig) {
                    asig.cantidad = inp.value === '' ? '' : Number(inp.value);
                }
                actualizarEstadoValidacionConfirmacion();
            });
        });

        confLineasBody.querySelectorAll('button[data-conf-split]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const detId = Number(btn.dataset.confSplit || 0);
                const ln = confState.lineas.find((x) => Number(x.detalle_id) === detId);
                if (!ln) return;
                const existentes = confState.asignaciones.filter((a) => a.detalle_id === detId);
                const usados = new Set(existentes.map((a) => Number(a.almacen_id)).filter((id) => id > 0));
                const almPos = obtenerAlmacenesConStockPositivo(ln);
                const libre = almPos.find((a) => !usados.has(Number(a.id)));
                if (!libre) return;

                const totalFisico = Number(ln.cantidad_fisica_total || 0);
                if (existentes.length === 1) {
                    const prim = existentes[0];
                    const dispPrim = prim.almacen_id > 0 ? Number(ln.stocks?.[prim.almacen_id]?.stock_en_unidad || 0) : totalFisico;
                    const cantPrim = Math.max(0, Math.min(totalFisico, dispPrim > 0 && dispPrim < totalFisico ? dispPrim : totalFisico));
                    prim.cantidad = Math.round(cantPrim * 10000) / 10000;
                }

                const sumaAct = existentes.reduce((acc, a) => acc + Math.max(0, Number(a.cantidad || 0)), 0);
                const restante = Math.max(0, Math.round((totalFisico - sumaAct) * 10000) / 10000);
                const dispLibre = Number(ln.stocks?.[Number(libre.id)]?.stock_en_unidad || 0);

                confState.splitSeq += 1;
                confState.asignaciones.push({
                    key: `s-${detId}-${confState.splitSeq}`,
                    detalle_id: detId,
                    almacen_id: Number(libre.id),
                    cantidad: restante > 0 ? Math.min(restante, dispLibre) : '',
                });
                renderTablaConfirmacion();
            });
        });

        confLineasBody.querySelectorAll('button[data-conf-remove]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.confRemove || '';
                const target = confState.asignaciones.find((a) => a.key === key);
                if (!target) return;
                confState.asignaciones = confState.asignaciones.filter((a) => a.key !== key);
                const rest = confState.asignaciones.filter((a) => a.detalle_id === target.detalle_id);
                const ln = confState.lineas.find((x) => Number(x.detalle_id) === target.detalle_id);
                if (rest.length === 1 && ln) {
                    rest[0].cantidad = Number(ln.cantidad_fisica_total || 0);
                }
                renderTablaConfirmacion();
            });
        });

        actualizarEstadoValidacionConfirmacion();
    }

    function actualizarEstadoValidacionConfirmacion() {
        if (!confLineasBody) return;
        let hayErrorStock = false;
        let hayErrorCantidad = false;
        let haySinAlmacenElegido = false;
        let hayErrorDuplicado = false;

        confState.lineas.forEach((ln) => {
            if (!ln.requiere_almacen) return;
            const detId = Number(ln.detalle_id);
            const totalFisico = Number(ln.cantidad_fisica_total || 0);
            const almPositivos = obtenerAlmacenesConStockPositivo(ln);
            const asigs = confState.asignaciones.filter((a) => a.detalle_id === detId);
            const esDividida = asigs.length > 1;
            const sinStockEnTodos = almPositivos.length === 0;

            const vistos = new Set();
            let suma = 0;
            let hayDupLinea = false;

            asigs.forEach((asig) => {
                const almId = Number(asig.almacen_id || 0);
                const cant = Number(asig.cantidad || 0);
                if (almId > 0) {
                    if (vistos.has(almId)) hayDupLinea = true;
                    vistos.add(almId);
                }
                suma += Math.max(0, cant);
            });
            suma = Math.round(suma * 10000) / 10000;
            const sumaNoCoincide = esDividida && Math.abs(suma - totalFisico) > 0.0001;

            asigs.forEach((asig) => {
                const tr = confLineasBody.querySelector(`tr[data-conf-key="${asig.key}"]`);
                if (!tr) return;
                const almId = Number(asig.almacen_id || 0);
                const cant = Number(asig.cantidad || 0);
                const disp = almId > 0 ? Number(ln.stocks?.[almId]?.stock_en_unidad || 0) : 0;
                const superaStock = almId > 0 && cant > disp + 0.00001;
                const cantInvalida = esDividida && cant <= 0;

                const esErrorFila = sinStockEnTodos || superaStock || cantInvalida || sumaNoCoincide || hayDupLinea;
                tr.classList.toggle('table-danger', esErrorFila);

                const statusBadge = tr.querySelector('[data-conf-status]');
                if (statusBadge) {
                    if (sinStockEnTodos) {
                        statusBadge.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Sin stock en almacenes</span>';
                    } else if (hayDupLinea) {
                        statusBadge.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Almacén repetido</span>';
                    } else if (superaStock) {
                        statusBadge.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Supera disponible (${escapeHtml(formatQty(disp))} ${escapeHtml(ln.unidad_abrev)})</span>`;
                    } else if (cantInvalida) {
                        statusBadge.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Cantidad mayor a 0</span>';
                    } else if (sumaNoCoincide) {
                        statusBadge.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Suma: ${escapeHtml(formatQty(suma))} / ${escapeHtml(formatQty(totalFisico))} ${escapeHtml(ln.unidad_abrev)}</span>`;
                    } else if (almId > 0) {
                        statusBadge.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle">Disponible</span>';
                    } else {
                        statusBadge.innerHTML = '';
                    }
                }

                if (sinStockEnTodos || superaStock) hayErrorStock = true;
                if (cantInvalida || sumaNoCoincide) hayErrorCantidad = true;
                if (almId <= 0) haySinAlmacenElegido = true;
                if (hayDupLinea) hayErrorDuplicado = true;
            });
        });

        const mostrarAlerta = hayErrorStock || hayErrorCantidad || hayErrorDuplicado;
        confStockAlert?.classList.toggle('d-none', !mostrarAlerta);
        if (confStockAlertText && mostrarAlerta) {
            if (hayErrorDuplicado) {
                confStockAlertText.textContent = 'No puedes asignar el mismo almacén dos veces para el mismo ítem.';
            } else if (hayErrorCantidad) {
                confStockAlertText.textContent = 'La suma de las sub-líneas debe coincidir exactamente con la cantidad física total del ítem.';
            } else {
                confStockAlertText.textContent = 'Hay ítems sin stock suficiente. Divide entre almacenes o edita el borrador para ajustar cantidades.';
            }
        }

        if (btnConfEditarBorrador) {
            const mostrarEditar = hayErrorStock && Boolean(perms.editar);
            btnConfEditarBorrador.classList.toggle('d-none', !mostrarEditar);
            btnConfEditarBorrador.classList.toggle('d-inline-flex', mostrarEditar);
        }

        if (btnEjecutarConfirmar) {
            btnEjecutarConfirmar.disabled = hayErrorStock || hayErrorCantidad || haySinAlmacenElegido || hayErrorDuplicado;
        }
    }

    btnConfEditarBorrador?.addEventListener('click', async () => {
        const ventaId = confState.ventaId;
        modalConf?.hide();
        if (ventaId > 0) {
            await abrirEdicion(ventaId);
        }
    });

    formConf?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!confState.ventaId) return;

        confFechaDespacho?.classList.remove('is-invalid');
        const fbFecha = formConf.querySelector('[data-error-for="fecha_despacho"]');
        if (fbFecha) fbFecha.textContent = '';
        limpiarErroresCobroConfirmacion();

        const fechaDespacho = (confFechaDespacho?.value || '').trim();
        if (!fechaDespacho) {
            confFechaDespacho?.classList.add('is-invalid');
            if (fbFecha) fbFecha.textContent = 'La fecha de despacho es obligatoria.';
            return;
        }
        if (confState.fechaEmision && fechaDespacho < confState.fechaEmision) {
            confFechaDespacho?.classList.add('is-invalid');
            if (fbFecha) fbFecha.textContent = 'La fecha de despacho no puede ser anterior a la fecha de emisión.';
            return;
        }

        const registrarCobro = confState.condicionPago === 'CONTADO' && Boolean(confRegistrarCobro?.checked);
        let cuentaIdCobro = null;
        let metodoPagoCobro = null;
        let numeroOperacionCobro = null;

        if (registrarCobro) {
            const ctaVal = Number(confCuentaId?.value || 0);
            if (ctaVal <= 0) {
                confCuentaId?.classList.add('is-invalid');
                const fbCuenta = formConf.querySelector('[data-error-for="cuenta_id"]');
                if (fbCuenta) fbCuenta.textContent = 'Selecciona la cuenta destino para el cobro.';
                confCuentaId?.focus();
                return;
            }
            cuentaIdCobro = ctaVal;
            metodoPagoCobro = (confMetodoPago?.value || 'EFECTIVO').trim();
            numeroOperacionCobro = (confNumeroOperacion?.value || '').trim();
        }

        const lineasAlmacen = [];
        let faltaAlmacen = false;
        confState.asignaciones.forEach((asig) => {
            const almId = Number(asig.almacen_id || 0);
            const cant = Number(asig.cantidad || 0);
            if (almId <= 0 || cant <= 0) {
                faltaAlmacen = true;
            } else {
                lineasAlmacen.push({
                    detalle_id: Number(asig.detalle_id),
                    almacen_id: almId,
                    cantidad: cant,
                });
            }
        });

        if (faltaAlmacen) {
            await mostrarAlerta({
                titulo: 'Almacén y cantidad requeridos',
                texto: 'Selecciona un almacén con stock disponible y una cantidad válida para cada línea.',
                icono: 'warning',
            });
            return;
        }

        const confVoucherInput = document.getElementById('conf_voucher');
        confVoucherInput?.classList.remove('is-invalid');
        const fileVoucher = confVoucherInput?.files?.[0] || null;
        if (registrarCobro && String(metodoPagoCobro || 'EFECTIVO').toUpperCase() !== 'EFECTIVO' && !fileVoucher) {
            confVoucherInput?.classList.add('is-invalid');
            const fbV = formConf?.querySelector('[data-error-for="voucher"]');
            if (fbV) fbV.textContent = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            return;
        }
        if (fileVoucher && fileVoucher.size > 4 * 1024 * 1024) {
            confVoucherInput?.classList.add('is-invalid');
            const fbV = formConf?.querySelector('[data-error-for="voucher"]');
            if (fbV) fbV.textContent = 'El voucher supera el tamaño máximo de 4 MB.';
            return;
        }

        const originalHtml = btnEjecutarConfirmar?.innerHTML || '';
        if (btnEjecutarConfirmar) {
            btnEjecutarConfirmar.disabled = true;
            btnEjecutarConfirmar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Confirmando...</span>`;
        }

        try {
            const fd = new FormData();
            fd.append('id', String(confState.ventaId));
            fd.append('fecha_despacho', fechaDespacho);
            fd.append('lineas_almacen', JSON.stringify(lineasAlmacen));
            if (confState.terceroIdOverride) fd.append('tercero_id', String(confState.terceroIdOverride));
            if (confState.modoPrecio) fd.append('modo_precio', String(confState.modoPrecio));
            fd.append('registrar_cobro', registrarCobro ? '1' : '0');
            if (cuentaIdCobro) fd.append('cuenta_id', String(cuentaIdCobro));
            fd.append('metodo_pago', String(metodoPagoCobro || 'EFECTIVO'));
            fd.append('numero_operacion', String(numeroOperacionCobro || ''));
            if (registrarCobro && fileVoucher) fd.append('voucher', fileVoucher);

            const res = await apiFetch(`${baseUrl}/ventas/confirmar`, {
                method: 'POST',
                body: fd,
            });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No se pudo confirmar', texto: res.message || 'Verifica el stock disponible en el almacén.', icono: 'warning' });
                return;
            }
            modalConf?.hide();
            mostrarToast({ mensaje: res.message || 'Venta confirmada.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo confirmar la venta.', icono: 'error' });
        } finally {
            if (btnEjecutarConfirmar) {
                btnEjecutarConfirmar.innerHTML = originalHtml;
                actualizarEstadoValidacionConfirmacion();
            }
        }
    });

    async function ejecutarConfirmacionVenta(item, terceroIdOverride = null) {
        let modoPrecio = 'MANTENER';
        try {
            const preRes = await apiFetch(`${baseUrl}/ventas/prevalidar-proforma?id=${item.id}`, { method: 'GET' });
            if (preRes?.success) {
                const cambios = Array.isArray(preRes.data?.cambios_precio) ? preRes.data.cambios_precio : [];
                if (cambios.length > 0 && window.Swal) {
                    const listaHtml = cambios
                        .map((c) => `<li><strong>${escapeHtml(c.sku)}</strong>: ${Number(c.precio_cotizado).toFixed(2)} → ${Number(c.precio_actual).toFixed(2)}</li>`)
                        .join('');
                    const sw = await window.Swal.fire({
                        icon: 'warning',
                        title: `Cambios de precio en ${item.codigo_venta}`,
                        html: `<p class="small text-start mb-2">Los siguientes ítems variaron respecto a la tarifa vigente:</p><ul class="small text-start mb-0">${listaHtml}</ul>`,
                        showCancelButton: true,
                        showDenyButton: true,
                        confirmButtonText: 'Actualizar a precios actuales',
                        denyButtonText: 'Mantener precio anterior',
                        cancelButtonText: 'Cancelar',
                    });
                    if (sw.isDismissed) return;
                    modoPrecio = sw.isConfirmed ? 'ACTUALIZAR' : 'MANTENER';
                }
            }
        } catch {
            // Si no se pudo prevalidar tarifas, continuar con confirmación normal
        }

        if (!modalConf || !confLineasBody) {
            await mostrarAlerta({ titulo: 'Error', texto: 'No se encontró el modal de confirmación de venta.', icono: 'error' });
            return;
        }

        confState.ventaId = Number(item.id);
        confState.condicionPago = String(item.condicion_pago || 'CONTADO').toUpperCase();
        confState.moneda = String(item.moneda || 'PEN').toUpperCase();
        confState.cuentasTesoreria = [];
        confState.terceroIdOverride = terceroIdOverride;
        confState.modoPrecio = modoPrecio;
        confState.lineas = [];
        confState.almacenes = [];
        confState.asignaciones = [];
        confState.splitSeq = 0;

        if (confRegistrarCobro) confRegistrarCobro.checked = false;
        confCobroSwitchWrap?.classList.add('d-none');
        confCobroFieldsWrap?.classList.add('d-none');
        if (confCuentaId) confCuentaId.innerHTML = '<option value="">Selecciona cuenta...</option>';
        sincronizarMetodosCobroConfirmacion();
        if (confNumeroOperacion) confNumeroOperacion.value = '';
        limpiarErroresCobroConfirmacion();

        if (confTitleText) confTitleText.textContent = `Confirmar ${item.codigo_venta}`;
        if (confCliente) confCliente.textContent = abreviarRazonSocial(item.cliente_nombre || '') || '—';
        if (confFechaEmision) confFechaEmision.textContent = formatDateUi(item.fecha_emision || '');
        if (confTotal) confTotal.textContent = formatMontoMoneda(item.total || 0, item.moneda || 'PEN');
        confStockAlert?.classList.add('d-none');
        btnConfEditarBorrador?.classList.add('d-none');
        btnConfEditarBorrador?.classList.remove('d-inline-flex');
        if (btnEjecutarConfirmar) btnEjecutarConfirmar.disabled = true;
        confLineasBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 small text-secondary">Cargando disponibilidad por almacén...</td></tr>';
        modalConf.show();

        try {
            const ctxRes = await apiFetch(`${baseUrl}/ventas/contexto-confirmacion?id=${item.id}`, { method: 'GET' });
            if (!ctxRes?.success) {
                modalConf.hide();
                await mostrarAlerta({ titulo: 'No disponible', texto: ctxRes?.message || 'No se pudo cargar la disponibilidad.', icono: 'warning' });
                return;
            }

            const v = ctxRes.data.venta;
            const almacenes = Array.isArray(ctxRes.data.almacenes) ? ctxRes.data.almacenes : [];
            const cuentasTes = Array.isArray(ctxRes.data.cuentas_tesoreria) ? ctxRes.data.cuentas_tesoreria : [];
            const lineas = Array.isArray(ctxRes.data.lineas) ? ctxRes.data.lineas : [];

            confState.fechaEmision = v.fecha_emision || '';
            confState.condicionPago = String(v.condicion_pago || item.condicion_pago || 'CONTADO').toUpperCase();
            confState.moneda = String(v.moneda || item.moneda || 'PEN').toUpperCase();
            confState.cuentasTesoreria = cuentasTes;
            confState.almacenes = almacenes;
            confState.lineas = lineas;
            confState.asignaciones = [];

            if (confTotal) {
                confTotal.textContent = formatMontoMoneda(v.total ?? item.total ?? 0, confState.moneda);
            }

            if (confCuentaId) {
                if (cuentasTes.length === 0) {
                    confCuentaId.innerHTML = `<option value="">Sin cuentas activas en ${escapeHtml(confState.moneda)}</option>`;
                } else {
                    const optsCta = cuentasTes.map((c) => {
                        const saldoTxt = Number(c.saldo_actual || 0).toLocaleString('es-PE', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2,
                        });
                        const tagPrinc = Number(c.es_principal) === 1 ? ' ★' : '';
                        return `<option value="${Number(c.id)}">${escapeHtml(c.nombre)}${tagPrinc} (${escapeHtml(c.moneda)} ${saldoTxt})</option>`;
                    }).join('');
                    confCuentaId.innerHTML = `<option value="">Selecciona cuenta...</option>${optsCta}`;
                    const cuentaPrincipal = cuentasTes.find((c) => Number(c.es_principal) === 1);
                    confCuentaId.value = cuentaPrincipal ? String(cuentaPrincipal.id) : '';
                }
                sincronizarMetodosCobroConfirmacion();
            }
            confCobroSwitchWrap?.classList.toggle('d-none', Boolean(v.es_bonificacion) || confState.condicionPago !== 'CONTADO');

            lineas.forEach((ln) => {
                if (!ln.requiere_almacen) return;
                confState.splitSeq += 1;
                confState.asignaciones.push({
                    key: `s-${Number(ln.detalle_id)}-${confState.splitSeq}`,
                    detalle_id: Number(ln.detalle_id),
                    almacen_id: ln.almacen_sugerido_id ? Number(ln.almacen_sugerido_id) : 0,
                    cantidad: Number(ln.cantidad_fisica_total || 0),
                });
            });

            if (confFechaEmision) confFechaEmision.textContent = formatDateUi(v.fecha_emision || '');
            if (confFechaDespacho) {
                confFechaDespacho.classList.remove('is-invalid');
                confFechaDespacho.min = v.fecha_emision || '';
                const hoy = hoyIso();
                confFechaDespacho.value = (v.fecha_emision && hoy < v.fecha_emision)
                    ? v.fecha_emision
                    : (v.fecha_despacho_sugerida || hoy);
            }

            renderTablaConfirmacion();
        } catch (err) {
            modalConf.hide();
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo cargar la disponibilidad de almacenes.', icono: 'error' });
        }
    }

    function syncColumnaLote() {
        const rows = Array.from(lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? []);
        const mostrarLote = rows.some((tr) => tr.dataset.controlaLote === '1');
        thLote?.classList.toggle('d-none', !mostrarLote);
        rows.forEach((tr) => {
            const tdLote = tr.querySelector('td[data-vnt-col="lote"]');
            tdLote?.classList.toggle('d-none', !mostrarLote);
        });
    }

    async function pedirAlmacenConfirmacion(titulo, texto) {
        if (!window.Swal) return null;
        if (!Array.isArray(almacenesDisponibles) || almacenesDisponibles.length === 0) {
            await mostrarAlerta({
                titulo: 'Sin almacenes disponibles',
                texto: 'No tienes almacenes activos autorizados para despachar esta venta.',
                icono: 'warning',
            });
            return null;
        }
        if (almacenesDisponibles.length === 1) {
            const alm = almacenesDisponibles[0];
            const ok = await confirmarAccion({
                titulo,
                texto: `${texto} Almacén asignado: ${alm.codigo} — ${alm.nombre}.`,
                textoConfirmar: 'Confirmar y emitir salida',
                icono: 'question',
            });
            return ok ? Number(alm.id) : null;
        }
        const optionsHtml = almacenesDisponibles
            .map((a) => `<option value="${Number(a.id)}">${escapeHtml(a.codigo)} — ${escapeHtml(a.nombre)}</option>`)
            .join('');
        const resSwal = await window.Swal.fire({
            icon: 'question',
            title: titulo,
            html: `
                <p class="small text-secondary mb-2">${escapeHtml(texto)}</p>
                <label for="swalAlmacenOrigen" class="form-label small fw-semibold text-start d-block mb-1">Almacén de salida (Kardex)</label>
                <select id="swalAlmacenOrigen" class="form-select">
                    <option value="">Selecciona un almacén...</option>
                    ${optionsHtml}
                </select>
            `,
            showCancelButton: true,
            confirmButtonText: 'Confirmar y emitir salida',
            cancelButtonText: 'Cancelar',
            preConfirm: () => {
                const val = Number(document.getElementById('swalAlmacenOrigen')?.value || 0);
                if (val <= 0) {
                    window.Swal.showValidationMessage('Debes seleccionar un almacén de salida.');
                    return false;
                }
                return val;
            },
        });
        return resSwal.isConfirmed ? Number(resSwal.value || 0) : null;
    }

    async function actualizarEstadoTipoCambio() {
        if (!selectMoneda || !inputTc) return;
        const esUsd = selectMoneda.value === 'USD';
        tcWrap?.classList.toggle('d-none', !esUsd);
        inputTc.readOnly = !esUsd;
        if (!esUsd) {
            inputTc.value = '1.0000';
        } else if (!Number(inputTc.value) || Number(inputTc.value) === 1) {
            try {
                const res = await apiFetch(`${baseUrl}/tesoreria/tipo-cambio/actual?moneda=USD`, { method: 'GET' });
                const tcVenta = Number(res?.data?.tipo_cambio_venta || 0);
                inputTc.value = (tcVenta > 0 ? tcVenta : 3.75).toFixed(4);
            } catch {
                inputTc.value = '3.7500';
            }
        }
        recalcularTotales();
    }

    function obtenerOpcionUnidadActiva(tr) {
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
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

    function poblarUnidadesLinea(tr, itemOpt, { selectedItemUnidadId = null, selectedUnidadId = null } = {}) {
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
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

    function recalcularTotales() {
        const modoIgv = selectModoIgv?.value || 'EXONERADO';
        const sim = simboloMoneda();
        const mostrarDesgloseIgv = modoIgv !== 'EXONERADO';
        document.getElementById('vntSubtotalWrap')?.classList.toggle('d-none', !mostrarDesgloseIgv);
        document.getElementById('vntIgvWrapSummary')?.classList.toggle('d-none', !mostrarDesgloseIgv);
        if (colPrecioLabel) {
            colPrecioLabel.textContent = modoIgv === 'MAS_IGV'
                ? `Valor unit. (${sim.trim()})`
                : `Precio unit. (${sim.trim()})`;
        }

        let subtotalDoc = 0;
        let igvDoc = 0;
        let totalDoc = 0;
        let pesoTotalDoc = 0;
        let haySinPeso = false;
        const rows = lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? [];

        rows.forEach((tr, idx) => {
            const numEl = tr.querySelector('[data-vnt-row-num]');
            if (numEl) numEl.textContent = String(idx + 1);
            const und = obtenerOpcionUnidadActiva(tr);
            const abrev = tr.dataset.unidadBaseAbrev || 'und';
            const cant = Number(tr.querySelector('[data-vnt-field="cantidad"]')?.value || 0);
            const cantBonif = Number(tr.querySelector('[data-vnt-field="cantidad_bonificada"]')?.value || 0);
            const precio = Number(tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0);
            const pesoUnitKg = Number(tr.dataset.pesoUnitKg || 0);
            const hasItem = Boolean(tr.querySelector('[data-vnt-field="item_id"]')?.value);
            const factor = und?.factor || 1;
            const cantBase = cant > 0 ? cant * factor : 0;
            const cantFisicaBase = (cant > 0 || cantBonif > 0) ? (Math.max(0, cant) + Math.max(0, cantBonif)) * factor : 0;
            const pesoLineaKg = Math.round(cantFisicaBase * pesoUnitKg * 10000) / 10000;

            if (hasItem && pesoUnitKg <= 0) {
                haySinPeso = true;
            }

            let subLinea = 0;
            let igvLinea = 0;
            let totalLinea = 0;
            if (cantBase > 0 && precio >= 0) {
                if (modoIgv === 'INCLUYE_IGV') {
                    totalLinea = Math.round(cantBase * precio * 100) / 100;
                    subLinea = Math.round((totalLinea / 1.18) * 100) / 100;
                    igvLinea = Math.round((totalLinea - subLinea) * 100) / 100;
                } else if (modoIgv === 'MAS_IGV') {
                    subLinea = Math.round(cantBase * precio * 100) / 100;
                    igvLinea = Math.round(subLinea * 0.18 * 100) / 100;
                    totalLinea = Math.round((subLinea + igvLinea) * 100) / 100;
                } else {
                    subLinea = Math.round(cantBase * precio * 100) / 100;
                    igvLinea = 0;
                    totalLinea = subLinea;
                }
            }

            subtotalDoc += subLinea;
            igvDoc += igvLinea;
            totalDoc += totalLinea;
            pesoTotalDoc += pesoLineaKg;

            const cantBaseEl = tr.querySelector('[data-vnt-calc="cant_base"]');
            const totalLineaEl = tr.querySelector('[data-vnt-calc="total_linea"]');
            if (cantBaseEl) {
                const mostrarEquiv = hasItem && Math.abs(factor - 1) > 0.0001 && cantBase > 0;
                cantBaseEl.textContent = mostrarEquiv ? `= ${formatQty(cantBase)} ${abrev}` : '';
                cantBaseEl.classList.toggle('d-none', !mostrarEquiv);
            }
            if (totalLineaEl) {
                totalLineaEl.textContent = formatMontoMoneda(totalLinea);
            }
        });

        if (totalLineasEl) totalLineasEl.textContent = `${rows.length} ${rows.length === 1 ? 'línea' : 'líneas'}`;
        if (pesoTotalEl) pesoTotalEl.textContent = `Peso: ${pesoTotalDoc.toFixed(2)} kg`;
        if (pesoAlertaEl) pesoAlertaEl.classList.toggle('d-none', !haySinPeso);
        if (subtotalNetoEl) subtotalNetoEl.textContent = formatMontoMoneda(subtotalDoc);
        if (igvMontoEl) igvMontoEl.textContent = formatMontoMoneda(igvDoc);
        if (totalDocEl) totalDocEl.textContent = formatMontoMoneda(totalDoc);
    }

    async function agregarFilaLinea(prefill = null) {
        if (!lineasBody) return;
        lineaSeq += 1;
        const rowId = `vnt-row-${lineaSeq}`;
        const tr = document.createElement('tr');
        tr.dataset.vntRow = rowId;
        tr.dataset.pesoUnitKg = String(prefill?.peso_unitario_kg ?? 0);
        tr.dataset.controlaLote = prefill?.controla_lote ? '1' : '0';
        if (perms.bonificar) {
            tr.classList.add('has-bonif');
        }
        const colBonifHtml = perms.bonificar
            ? `<td data-vnt-col="bonif" data-label="Bonif."><input type="number" step="0.0001" min="0" class="form-control form-control-sm text-end erp-mono" data-vnt-field="cantidad_bonificada" value="${prefill?.cantidad_bonificada ?? '0'}" placeholder="0" onfocus="this.select()"></td>`
            : '';

        tr.innerHTML = `
            <td data-vnt-col="num" class="text-center small erp-mono text-secondary" data-vnt-row-num></td>
            <td data-vnt-col="item" data-label="Ítem">
                <select class="form-select form-select-sm" id="${rowId}-item" data-vnt-field="item_id" aria-label="Ítem"></select>
            </td>
            <td data-vnt-col="unidad" data-label="Unidad">
                <select class="form-select form-select-sm" data-vnt-field="unidad_id" aria-label="Unidad" disabled>
                    <option value="">—</option>
                </select>
                <div class="small text-muted erp-mono mt-1 d-none" data-vnt-calc="cant_base"></div>
            </td>
            <td data-vnt-col="cantidad" data-label="Cantidad">
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end erp-mono" data-vnt-field="cantidad" value="${prefill?.cantidad ?? ''}" placeholder="0">
            </td>
            ${colBonifHtml}
            <td data-vnt-col="precio" data-label="Precio unit.">
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm text-end erp-mono" data-vnt-field="precio_unitario" value="${prefill?.precio_unitario_ingresado ?? '0'}" placeholder="0.00" onfocus="this.select()">
                <div class="small text-warning-emphasis mt-1 d-none" data-vnt-precio-warn title="Precio por debajo del costo referencial">⚠ Bajo costo</div>
                <div class="form-check mt-1 d-none" data-vnt-precio-upd-wrap>
                    <input class="form-check-input" type="checkbox" id="${rowId}-upd-cli" data-vnt-field="actualizar_precio_cliente" value="1">
                    <label class="form-check-label small text-muted" for="${rowId}-upd-cli">Actualizar tarifa cliente</label>
                </div>
            </td>
            <td data-vnt-col="total" data-label="Total línea" class="text-end small erp-mono fw-semibold" data-vnt-calc="total_linea">S/ 0.00</td>
            <td data-vnt-col="lote" data-label="Lote" class="d-none">
                <input type="text" class="form-control form-control-sm erp-mono text-uppercase" data-vnt-field="lote_codigo" value="${escapeHtml(prefill?.lote_codigo ?? '')}" placeholder="Lote" maxlength="50">
            </td>
            <td data-vnt-col="remove" class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" data-vnt-remove title="Quitar línea" aria-label="Quitar línea">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        lineasBody.appendChild(tr);

        const selItem = tr.querySelector('[data-vnt-field="item_id"]');
        const selUnd = tr.querySelector('[data-vnt-field="unidad_id"]');
        const inpLote = tr.querySelector('[data-vnt-field="lote_codigo"]');
        const inpPrecio = tr.querySelector('[data-vnt-field="precio_unitario"]');

        const obtenerItemsExcluidos = (trActual) => {
            const ids = [];
            lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((otraTr) => {
                if (otraTr === trActual) return;
                const inst = rowItemMeta.get(otraTr);
                const val = String(inst?.getValue?.() || otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '');
                if (val !== '') ids.push(val);
            });
            return ids;
        };

        const refrescarSelectoresLineas = () => {
            sincronizarExclusionesLineas();
        };

        const itemSelect = createRemoteSelect(selItem, {
            endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
            placeholder: 'Buscar producto...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            formatLabel: (it) => String(it?.nombre || '').trim() || String(it?.label || '').replace(/^[^—]+—\s*/, ''),
            getExcludedValues: () => obtenerItemsExcluidos(tr),
            onChange: (val, optParam) => {
                isDirty = true;
                const opt = optParam || itemSelect?.options?.[val] || null;
                if (!val || !opt) {
                    tr.dataset.unidadBaseAbrev = 'und';
                    tr.dataset.pesoUnitKg = '0';
                    tr.dataset.controlaLote = '0';
                    poblarUnidadesLinea(tr, null);
                    syncColumnaLote();
                    recalcularTotales();
                    refrescarSelectoresLineas();
                    return;
                }

                // Evitar seleccionar el mismo ítem en más de una línea
                let filaDuplicada = null;
                lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((otraTr) => {
                    if (otraTr === tr) return;
                    const otroVal = otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '';
                    if (String(otroVal) === String(val)) {
                        filaDuplicada = otraTr;
                    }
                });
                if (filaDuplicada) {
                    mostrarToast({
                        mensaje: 'Este ítem ya fue agregado; ajusta la cantidad en la línea existente.',
                        tipo: 'advertencia',
                    });
                    itemSelect.clear(true);
                    tr.dataset.unidadBaseAbrev = 'und';
                    tr.dataset.pesoUnitKg = '0';
                    tr.dataset.controlaLote = '0';
                    poblarUnidadesLinea(tr, null);
                    syncColumnaLote();
                    recalcularTotales();
                    filaDuplicada.querySelector('[data-vnt-field="cantidad"]')?.focus();
                    return;
                }

                tr.dataset.unidadBaseAbrev = opt.unidad_abrev || opt.unidad_base_abrev || 'und';
                tr.dataset.pesoUnitKg = String(opt.peso_unitario_kg ?? 0);
                tr.dataset.costoRef = String(opt.costo_referencial ?? 0);
                tr.dataset.precioRef = String(opt.precio_referencial ?? 0);
                tr.dataset.controlaLote = opt.controla_lote ? '1' : '0';
                tr.dataset.precioManual = '0';
                poblarUnidadesLinea(tr, opt);
                actualizarEstadoPrecioFila(tr, { forzarSugerido: true });
                if (inpLote) {
                    inpLote.placeholder = opt.controla_lote ? 'Requerido' : 'Opcional';
                }
                syncColumnaLote();
                recalcularTotales();
                refrescarSelectoresLineas();
            },
        });

        rowItemMeta.set(tr, itemSelect);

        selUnd?.addEventListener('change', () => {
            isDirty = true;
            recalcularTotales();
        });
        tr.querySelectorAll('input').forEach((inp) => {
            inp.addEventListener('input', () => {
                isDirty = true;
                if (inp.dataset.vntField === 'precio_unitario') {
                    tr.dataset.precioManual = '1';
                    actualizarEstadoPrecioFila(tr, { forzarSugerido: false });
                } else if (inp.dataset.vntField === 'cantidad') {
                    const forzarPorVolumen = tr.dataset.precioManual !== '1';
                    actualizarEstadoPrecioFila(tr, { forzarSugerido: forzarPorVolumen });
                }
                recalcularTotales();
            });
        });
        tr.querySelector('[data-vnt-remove]')?.addEventListener('click', () => {
            if (lineasBody.querySelectorAll('tr[data-vnt-row]').length <= 1) {
                mostrarToast({ mensaje: 'La venta debe tener al menos una línea.', tipo: 'advertencia' });
                return;
            }
            isDirty = true;
            itemSelect?.destroy?.();
            tr.remove();
            syncColumnaLote();
            recalcularTotales();
            refrescarSelectoresLineas();
        });

        if (prefill?.item_id && prefill?.item_nombre) {
            const unidadesPrefill = Array.isArray(prefill.unidades) && prefill.unidades.length > 0
                ? prefill.unidades
                : [{
                    item_unidad_id: prefill.item_unidad_id ? Number(prefill.item_unidad_id) : null,
                    unidad_id: Number(prefill.unidad_id || 0),
                    nombre: prefill.presentacion_etiqueta || prefill.unidad_nombre || prefill.unidad_abrev || 'UND',
                    abreviatura: prefill.unidad_abrev || prefill.unidad_base_abrev || 'und',
                    factor: Number(prefill.factor_conversion || 1),
                    es_base: !prefill.item_unidad_id,
                }];
            const found = {
                value: String(prefill.item_id),
                id: Number(prefill.item_id),
                label: String(prefill.item_nombre),
                sku: String(prefill.sku || ''),
                sublabel: String(prefill.sku || ''),
                unidad_abrev: prefill.unidad_base_abrev || prefill.unidad_abrev || 'und',
                unidad_base_abrev: prefill.unidad_base_abrev || prefill.unidad_abrev || 'und',
                peso_unitario_kg: Number(prefill.peso_unitario_kg ?? 0),
                costo_referencial: Number(prefill.costo_referencial ?? 0),
                precio_referencial: Number(prefill.precio_referencial ?? 0),
                controla_lote: Boolean(prefill.controla_lote),
                unidades: unidadesPrefill,
            };
            if (itemSelect) {
                itemSelect.addOption(found);
                itemSelect.setValue(String(found.value), true);
            }
            tr.dataset.unidadBaseAbrev = found.unidad_base_abrev;
            tr.dataset.pesoUnitKg = String(found.peso_unitario_kg);
            tr.dataset.costoRef = String(found.costo_referencial);
            tr.dataset.precioRef = String(found.precio_referencial);
            tr.dataset.controlaLote = found.controla_lote ? '1' : '0';
            poblarUnidadesLinea(tr, found, {
                selectedItemUnidadId: prefill.item_unidad_id ?? null,
                selectedUnidadId: prefill.unidad_id ?? null,
            });
            actualizarEstadoPrecioFila(tr, { forzarSugerido: false });
            if (inpLote) {
                inpLote.placeholder = found.controla_lote ? 'Requerido' : 'Opcional';
            }
        } else if (prefill?.item_id && prefill?.sku) {
            try {
                const resItem = await apiFetch(`${baseUrl}/almacen/items/buscar?solo_vendibles=1&q=${encodeURIComponent(prefill.sku)}&limit=10`, { method: 'GET' });
                const found = (resItem.data?.items ?? []).find((it) => Number(it.value ?? it.id) === Number(prefill.item_id));
                if (found && itemSelect) {
                    itemSelect.addOption(found);
                    itemSelect.setValue(String(found.value), true);
                    tr.dataset.unidadBaseAbrev = found.unidad_abrev || found.unidad_base_abrev || 'und';
                    tr.dataset.pesoUnitKg = String(found.peso_unitario_kg ?? prefill.peso_unitario_kg ?? 0);
                    tr.dataset.costoRef = String(found.costo_referencial ?? 0);
                    tr.dataset.precioRef = String(found.precio_referencial ?? 0);
                    tr.dataset.controlaLote = found.controla_lote ? '1' : '0';
                    poblarUnidadesLinea(tr, found, {
                        selectedItemUnidadId: prefill.item_unidad_id ?? null,
                        selectedUnidadId: prefill.unidad_id ?? null,
                    });
                    actualizarEstadoPrecioFila(tr, { forzarSugerido: false });
                    if (inpLote) {
                        inpLote.placeholder = found.controla_lote ? 'Requerido' : 'Opcional';
                    }
                }
            } catch {
                // El usuario puede volver a seleccionar el ítem si falló la precarga.
            }
        }

        syncColumnaLote();
        recalcularTotales();
    }

    function limpiarLineas() {
        lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
            rowItemMeta.get(tr)?.destroy?.();
        });
        if (lineasBody) lineasBody.innerHTML = '';
        syncColumnaLote();
    }

    function sincronizarExclusionesLineas() {
        const rows = Array.from(lineasBody?.querySelectorAll('tr[data-vnt-row]') ?? []);
        rows.forEach((trActual) => {
            const inst = rowItemMeta.get(trActual);
            if (!inst) return;
            const ids = [];
            rows.forEach((otraTr) => {
                if (otraTr === trActual) return;
                const otraInst = rowItemMeta.get(otraTr);
                const val = String(otraInst?.getValue?.() || otraTr.querySelector('[data-vnt-field="item_id"]')?.value || '');
                if (val !== '') ids.push(val);
            });
            refreshRemoteSelectExcluded(inst, ids);
        });
    }

    const clienteFilterSelect = createRemoteSelect(filterCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Todos los clientes',
        wrapperClass: 'erp-ts-filter-wide',
        onChange: () => tableCtrl?.reload(),
    });

    const clienteModalSelect = createRemoteSelect(selectCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Buscar cliente por RUC, DNI o nombre...',
        dropdownParent: 'body',
        onChange: async (val) => {
            isDirty = true;
            await cargarPreciosCliente(Number(val || 0));
            const esEdicion = Number(document.getElementById('vnt_id')?.value || 0) > 0;
            lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
                actualizarEstadoPrecioFila(tr, { forzarSugerido: !esEdicion });
            });
            recalcularTotales();
            syncBloqueoLineasPorCliente();
        },
    });

    function renderAcciones(v) {
        const esBorrador = v.estado === 'BORRADOR' || v.estado === 'PROFORMA';
        const btns = [];

        if (esBorrador) {
            if (perms.confirmar) {
                btns.push(`<button type="button" class="btn btn-outline-success" data-action="confirmar" data-id="${v.id}" title="Confirmar Venta">${renderIcon('confirmar')}</button>`);
            }
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary" data-action="editar" data-id="${v.id}" title="Editar borrador">${renderIcon('editar')}</button>`);
            }
        } else {
            btns.push(`<button type="button" class="btn btn-outline-secondary" data-action="ver" data-id="${v.id}" title="Ver detalle">${renderIcon('ver')}</button>`);
            btns.push(`<button type="button" class="btn btn-outline-dark" data-action="imprimir" data-id="${v.id}" title="Imprimir Nota de Venta">${renderIcon('imprimir')}</button>`);
        }

        const menuItems = [];
        if (esBorrador) {
            menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="ver" data-id="${v.id}">${renderIcon('ver')}Ver detalle</button></li>`);
            menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="imprimir" data-id="${v.id}">${renderIcon('imprimir')}Imprimir</button></li>`);
            if (perms.adjuntos_ver) {
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${v.id}">${renderIcon('adjunto')}Adjuntos / Evidencias</button></li>`);
            }
            if (perms.eliminar) {
                menuItems.push(`<li><hr class="dropdown-divider"></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${v.id}">${renderIcon('eliminar')}Eliminar borrador</button></li>`);
            }
        } else if (v.estado === 'CONFIRMADO') {
            if (perms.adjuntos_ver) {
                const adjCount = Number(v.adjuntos_count || 0);
                const adjTxt = adjCount > 0 ? `Adjuntos / Evidencias (${adjCount})` : 'Adjuntos / Evidencias';
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="adjuntos" data-id="${v.id}">${renderIcon('adjunto')}${adjTxt}</button></li>`);
            }
            if (perms.cxc_cobrar && (v.estado_pago || 'PENDIENTE') !== 'PAGADO') {
                menuItems.push(`<li><a class="dropdown-item d-flex align-items-center gap-2 text-success fw-semibold" href="${baseUrl}/tesoreria/cxc?q=${encodeURIComponent(v.codigo_venta)}">${renderIcon('moneda')}Registrar Cobro</a></li>`);
            }
            if (perms.anular) {
                menuItems.push(`<li><hr class="dropdown-divider"></li>`);
                menuItems.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="anular" data-id="${v.id}">${renderIcon('anular')}Anular venta</button></li>`);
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

        return `<div class="btn-group btn-group-sm" role="group">${btns.join('')}</div>`;
    }

    function renderRow(v) {
        cache.set(Number(v.id), v);
        const badgeCls = ESTADO_BADGE[v.estado] ?? 'erp-badge-muted';
        const vencBadge = v.proforma_vencida
            ? '<div class="mt-1"><span class="badge bg-danger-subtle text-danger border">Vencida</span></div>'
            : '';
        const almacenesCount = Number(v.almacenes_count || 0);
        const kxTxt = v.kardex_codigos || v.kardex_codigo || 'Pendiente Kardex';
        let almTxt = '<span class="small text-secondary">Pend. despacho</span>';
        if (almacenesCount > 1) {
            almTxt = `<div class="small fw-semibold">Varios almacenes (${almacenesCount})</div><div class="small text-secondary erp-mono">${escapeHtml(kxTxt)}</div>`;
        } else if (v.almacen_codigo) {
            almTxt = `<div class="small fw-semibold erp-mono">${escapeHtml(v.almacen_codigo)}</div><div class="small text-secondary erp-mono">${escapeHtml(kxTxt)}</div>`;
        }

        const clienteRaw = String(v.cliente_nombre || '').trim();
        const clienteVis = abreviarRazonSocial(clienteRaw) || '—';
        const clienteTitleAttr = clienteRaw !== '' && clienteRaw !== clienteVis
            ? ` title="${escapeHtml(clienteRaw)}"`
            : '';
        const sinDocBadge = v.cliente_sin_doc
            ? '<span class="badge erp-badge-warning ms-1">Sin RUC/DNI</span>'
            : '';
        const obsRaw = String(v.observaciones || '').trim();
        const obsLinea = obsRaw.replace(/\s+/g, ' ');
        const obsSubtituloHtml = obsRaw !== ''
            ? `<div class="small text-secondary text-truncate mt-1" style="max-width: 260px;" title="${escapeHtml(obsRaw)}">${escapeHtml(obsLinea)}</div>`
            : '';

        return `
            <tr>
                <td>
                    <div class="fw-semibold erp-mono">${escapeHtml(v.codigo_venta)}</div>
                    <div class="small text-secondary">${escapeHtml(v.condicion_pago)} · ${escapeHtml(v.estado_pago || 'PENDIENTE')} · ${escapeHtml(v.moneda)}</div>
                </td>
                <td class="erp-mono small">${escapeHtml(formatDateUi(v.fecha_emision))}</td>
                <td>
                    <div class="fw-semibold"${clienteTitleAttr}>${escapeHtml(clienteVis)}${sinDocBadge}</div>
                    ${obsSubtituloHtml}
                </td>
                <td>
                    ${(v.estado === 'BORRADOR' || v.estado === 'PROFORMA')
                        ? '<div class="small fw-semibold">Proforma</div>'
                        : `<div class="small fw-semibold">${escapeHtml(v.tipo_etiqueta)}</div>
                           <div class="small text-secondary erp-mono">${escapeHtml(v.comprobante_texto)}</div>`}
                </td>
                <td>${almTxt}</td>
                <td class="text-center">
                    <span class="badge bg-light text-dark border erp-mono">${Number(v.total_items || 0)}</span>
                    ${Number(v.peso_total_kg || 0) > 0 ? `<div class="small text-muted erp-mono">${Number(v.peso_total_kg).toFixed(2)} kg</div>` : ''}
                </td>
                <td class="text-end erp-mono fw-semibold">${escapeHtml(formatMontoMoneda(v.total, v.moneda))}</td>
                <td class="text-center"><span class="badge erp-badge ${badgeCls}">${escapeHtml(v.estado)}</span>${vencBadge}</td>
                <td class="text-end">${renderAcciones(v)}</td>
            </tr>
        `;
    }

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/ventas/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'estado', element: filterEstado },
            { name: 'tercero_id', element: filterCliente },
            { name: 'fecha_desde', element: filterDesde },
            { name: 'fecha_hasta', element: filterHasta },
        ],
        emptyTitle: 'Sin ventas registradas',
        emptyMessage: 'No hay ventas registradas para los filtros actuales.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            (items ?? []).forEach((it) => cache.set(Number(it.id), it));
            const res = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(res.total_docs ?? 0);
            if (kpiBorradores) kpiBorradores.textContent = String(res.borradores ?? 0);
            if (kpiConfirmadas) kpiConfirmadas.textContent = String(res.confirmadas_mes ?? 0);
            if (kpiMonto) kpiMonto.textContent = formatMoneyPen(res.monto_mes ?? 0);
        },
        renderRow,
    });

    btnLimpiar?.addEventListener('click', () => {
        clienteFilterSelect?.clear(true);
    });

    async function abrirNuevaVenta() {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);
        prospectoLookupCache = null;
        if (inputProspectoTel) inputProspectoTel.value = '';
        if (inputProspectoDir) inputProspectoDir.value = '';
        if (inputProspectoDatosJson) inputProspectoDatosJson.value = '';
        if (chkProspecto) chkProspecto.checked = false;
        syncProspectoUi();
        document.getElementById('vnt_id').value = '';
        document.getElementById('vnt_fecha_emision').value = hoyIso();
        document.getElementById('vnt_tipo_comprobante').value = 'NOTA_VENTA';
        if (selectMoneda) selectMoneda.value = 'PEN';
        if (selectModoIgv) selectModoIgv.value = 'EXONERADO';
        syncProspectoDocInput();
        await actualizarEstadoTipoCambio();
        await cargarListaDefault();
        if (modalTitleText) modalTitleText.textContent = 'Nueva Venta (Borrador)';
        if (btnGuardarText) btnGuardarText.textContent = 'Guardar borrador';
        ventaIaCtrl.setVisible(true);
        ventaIaCtrl.reset();
        await agregarFilaLinea();
        syncBloqueoLineasPorCliente();
        isDirty = false;
        modal?.show();
    }

    btnNueva?.addEventListener('click', () => { abrirNuevaVenta(); });
    btnAgregarLinea?.addEventListener('click', () => {
        isDirty = true;
        agregarFilaLinea();
        const ultimaFila = lineasBody?.lastElementChild;
        if (ultimaFila) {
            ultimaFila.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const tsControl = ultimaFila.querySelector('.ts-control input, select');
            if (tsControl && typeof tsControl.focus === 'function') {
                setTimeout(() => tsControl.focus({ preventScroll: true }), 120);
            }
        }
    });
    selectModoIgv?.addEventListener('change', () => {
        isDirty = true;
        recalcularTotales();
    });
    selectMoneda?.addEventListener('change', () => {
        isDirty = true;
        actualizarEstadoTipoCambio();
    });
    form?.querySelectorAll('input, select').forEach((el) => {
        el.addEventListener('change', () => { isDirty = true; });
    });

    modalEl?.addEventListener('hide.bs.modal', async (ev) => {
        if (!isDirty) return;
        ev.preventDefault();
        const ok = await confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes datos modificados en este borrador de venta. ¿Deseas salir y descartar los cambios?',
            textoConfirmar: 'Descartar cambios',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        });
        if (ok) {
            isDirty = false;
            modal?.hide();
        }
    });

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        clearErrors();

        const id = Number(document.getElementById('vnt_id')?.value || 0);
        const esEdicion = id > 0;
        const lineas = [];

        lineasBody?.querySelectorAll('tr[data-vnt-row]').forEach((tr) => {
            const itemVal = tr.querySelector('[data-vnt-field="item_id"]')?.value || '';
            const und = obtenerOpcionUnidadActiva(tr);
            lineas.push({
                item_id: Number(itemVal || 0),
                unidad_id: und?.unidadId ?? 0,
                item_unidad_id: und?.itemUnidadId ?? null,
                cantidad: tr.querySelector('[data-vnt-field="cantidad"]')?.value || 0,
                cantidad_bonificada: tr.querySelector('[data-vnt-field="cantidad_bonificada"]')?.value || 0,
                precio_unitario: tr.querySelector('[data-vnt-field="precio_unitario"]')?.value || 0,
                lote_codigo: tr.querySelector('[data-vnt-field="lote_codigo"]')?.value || '',
                actualizar_precio_cliente: Boolean(tr.querySelector('[data-vnt-field="actualizar_precio_cliente"]')?.checked),
            });
        });

        const esProspecto = Boolean(chkProspecto?.checked);
        const prospectoTipoDoc = esProspecto ? (selectProspectoTipoDoc?.value || '') : '';
        const esProspectoSinDoc = esProspecto && prospectoTipoDoc === 'SIN_DOC';
        const payload = {
            id,
            es_prospecto: esProspecto,
            tercero_id: esProspecto ? null : Number(selectCliente?.value || 0),
            prospecto_tipo_doc: prospectoTipoDoc,
            prospecto_documento: (esProspecto && !esProspectoSinDoc) ? (inputProspectoDoc?.value?.trim() || '') : '',
            prospecto_nombre: esProspecto ? (inputProspectoNombre?.value?.trim() || '') : '',
            prospecto_telefono: esProspectoSinDoc ? (inputProspectoTel?.value?.trim() || '') : '',
            prospecto_direccion: esProspectoSinDoc ? (inputProspectoDir?.value?.trim() || '') : '',
            prospecto_datos_json: esProspecto ? (inputProspectoDatosJson?.value || '') : '',
            fecha_emision: document.getElementById('vnt_fecha_emision')?.value || '',
            tipo_comprobante: document.getElementById('vnt_tipo_comprobante')?.value || 'NOTA_VENTA',
            condicion_pago: 'CONTADO',
            marcar_pagado: false,
            estado_objetivo: 'BORRADOR',
            moneda: selectMoneda?.value || 'PEN',
            tipo_cambio_snapshot: selectMoneda?.value === 'USD' ? (inputTc?.value || '1') : '1',
            modo_igv: selectModoIgv?.value || 'EXONERADO',
            observaciones: document.getElementById('vnt_observaciones')?.value || '',
            es_bonificacion: Boolean(document.getElementById('vnt_es_bonificacion')?.checked),
            motivo_bonificacion: document.getElementById('vnt_es_bonificacion')?.checked
                ? (document.getElementById('vnt_motivo_bonificacion')?.value || '').trim()
                : '',
            lineas,
        };

        setBusy(true, 'Guardando borrador...');
        try {
            const res = await apiFetch(`${baseUrl}/ventas/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });

            if (!res.success) {
                applyErrors(res.errors);
                await mostrarAlerta({ titulo: 'Revisa el formulario', texto: res.message || 'No se pudo guardar la venta.', icono: 'warning' });
                return;
            }

            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Borrador guardado correctamente.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Ocurrió un problema al guardar la venta.', icono: 'error' });
        } finally {
            setBusy(false);
        }
    });

    async function abrirDetalle(id) {
        if (!detBody) return;
        detBody.innerHTML = '<div class="text-center py-4 small text-secondary">Cargando detalle...</div>';
        btnDetImprimir?.classList.add('d-none');
        btnDetDespacho?.classList.add('d-none');
        modalDet?.show();

        try {
            const res = await apiFetch(`${baseUrl}/ventas/detalle?id=${id}`, { method: 'GET' });
            if (!res.success) {
                detBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(res.message)}</div>`;
                return;
            }

            const v = res.data.venta;
            const dets = res.data.detalles ?? [];
            if (detTitulo) detTitulo.textContent = `Venta ${v.codigo_venta} — ${v.estado}`;
            if (btnDetImprimir && (v.estado === 'CONFIRMADO' || v.estado === 'PROFORMA')) {
                btnDetImprimir.href = `${baseUrl}/ventas/imprimir?id=${v.id}`;
                btnDetImprimir.classList.remove('d-none');
            }
            if (btnDetDespacho) {
                btnDetDespacho.href = `${baseUrl}/ventas/despacho?id=${v.id}`;
                btnDetDespacho.classList.remove('d-none');
            }

            const comp = [v.serie_comprobante, v.numero_comprobante].filter(Boolean).join('-') || '—';
            const filas = dets.map((d, idx) => `
                <tr>
                    <td class="text-center small text-secondary">${idx + 1}</td>
                    <td class="erp-mono small">${escapeHtml(d.sku)}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(d.item_nombre)}</div>
                        ${d.lote_codigo ? `<div class="small text-secondary erp-mono">Lote: ${escapeHtml(d.lote_codigo)}</div>` : ''}
                    </td>
                    <td class="small">${escapeHtml(d.unidad_nombre)}${d.presentacion_etiqueta ? ` (${escapeHtml(d.presentacion_etiqueta)})` : ''}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatQty(d.cantidad))}${d.tipo_linea === 'PROMO_BONIFICACION' ? `<div class="small"><span class="badge bg-info-subtle text-info-emphasis border">PROMO</span></div>` : (Number(d.cantidad_bonificada || 0) > 0 ? `<div class="small text-success">+${escapeHtml(formatQty(d.cantidad_bonificada))} bonif.</div>` : '')}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatQty(d.cantidad_base))} ${escapeHtml(d.unidad_base_abrev)}</td>
                    <td class="text-end erp-mono">${escapeHtml(formatMontoMoneda(d.precio_unitario_ingresado, v.moneda))}</td>
                    <td class="text-end erp-mono fw-semibold">${escapeHtml(formatMontoMoneda(d.total_linea, v.moneda))}</td>
                </tr>
            `).join('');

            detBody.innerHTML = `
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6"><strong>Cliente:</strong> <span title="${escapeHtml(v.cliente_nombre || '')}">${escapeHtml(abreviarRazonSocial(v.cliente_nombre) || '—')}</span> (${escapeHtml(v.cliente_documento || '—')})</div>
                    <div class="col-md-6"><strong>Comprobante:</strong> ${escapeHtml(v.tipo_etiqueta)} · <span class="erp-mono">${escapeHtml(comp)}</span></div>
                    <div class="col-md-6"><strong>Almacén origen:</strong> ${Number(v.almacenes_count || 0) > 1 ? `Varios almacenes (${Number(v.almacenes_count)})` : (v.almacen_nombre ? escapeHtml(`${v.almacen_codigo} — ${v.almacen_nombre}`) : 'Solo servicios')}</div>
                    <div class="col-md-6"><strong>Fecha emisión:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_emision))}</span>${v.fecha_despacho ? ` · <strong>Despacho:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_despacho))}</span>` : ''}${v.fecha_vencimiento ? ` · <strong>Vigencia/Venc.:</strong> <span class="erp-mono">${escapeHtml(formatDateUi(v.fecha_vencimiento))}</span>` : ''} · <strong>Condición:</strong> ${escapeHtml(v.condicion_pago)} (${escapeHtml(v.estado_pago || 'PENDIENTE')}) · <strong>Moneda:</strong> ${escapeHtml(v.moneda)}</div>
                    <div class="col-md-6"><strong>Modo IGV:</strong> ${escapeHtml(v.modo_igv_etiqueta)} · <strong>Peso Total:</strong> <span class="erp-mono">${Number(v.peso_total_kg || 0).toFixed(2)} kg</span></div>
                    <div class="col-md-6"><strong>Kardex:</strong> <span class="erp-mono">${escapeHtml(v.kardex_codigos || v.kardex_codigo || 'Sin movimiento aún')}</span></div>
                    ${v.observaciones ? `<div class="col-12"><strong>Observaciones:</strong> ${escapeHtml(v.observaciones)}</div>` : ''}
                    ${v.motivo_anulacion ? `<div class="col-12 text-danger"><strong>Motivo anulación:</strong> ${escapeHtml(v.motivo_anulacion)}</div>` : ''}
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-3">
                        <thead class="table-light small">
                            <tr>
                                <th class="text-center">#</th><th>SKU</th><th>Ítem</th><th>Unidad</th>
                                <th class="text-end">Cant.</th><th class="text-end">Cant. Base</th>
                                <th class="text-end">Precio Unit.</th><th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>${filas}</tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end gap-4 small">
                    <span>Subtotal neto: <strong class="erp-mono">${escapeHtml(formatMontoMoneda(v.subtotal_neto, v.moneda))}</strong></span>
                    <span>IGV: <strong class="erp-mono">${escapeHtml(formatMontoMoneda(v.igv_monto, v.moneda))}</strong></span>
                    <span class="h6 mb-0">Total: <strong class="erp-mono text-primary">${escapeHtml(formatMontoMoneda(v.total, v.moneda))}</strong></span>
                </div>
                <div class="mt-3 pt-3 border-top">
                    <h3 class="h6 fw-bold mb-2">${renderIcon('adjunto', 'me-1 text-primary')}Evidencia / Documentos Adjuntos</h3>
                    <div id="vntDetAdjuntosBox" class="small text-secondary">Cargando adjuntos...</div>
                </div>
            `;

            const adjBox = document.getElementById('vntDetAdjuntosBox');
            if (adjBox && perms.adjuntos_ver) {
                cargarAdjuntosEntidad('VENTA', v.id, baseUrl).then((rAdj) => {
                    adjBox.innerHTML = rAdj.success
                        ? renderListaAdjuntosHtml(rAdj.data?.items ?? [], baseUrl, { allowDelete: false })
                        : escapeHtml(rAdj.message || 'No se pudieron cargar los adjuntos.');
                }).catch(() => {
                    adjBox.textContent = 'No se pudieron cargar los adjuntos.';
                });
            } else if (adjBox) {
                adjBox.textContent = 'Sin permiso para visualizar adjuntos.';
            }
        } catch (err) {
            detBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(err.message || 'No se pudo cargar el detalle.')}</div>`;
        }
    }

    async function abrirEdicion(id) {
        clearErrors();
        form?.reset();
        limpiarLineas();
        clienteModalSelect?.clear(true);
        ventaIaCtrl.setVisible(false);

        try {
            const res = await apiFetch(`${baseUrl}/ventas/detalle?id=${id}`, { method: 'GET' });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No disponible', texto: res.message || 'No se pudo cargar la venta.', icono: 'error' });
                return;
            }
            const v = res.data.venta;
            const dets = res.data.detalles ?? [];

            document.getElementById('vnt_id').value = String(v.id);
            document.getElementById('vnt_fecha_emision').value = v.fecha_emision || hoyIso();
            document.getElementById('vnt_tipo_comprobante').value = v.tipo_comprobante || 'NOTA_VENTA';
            if (selectMoneda) selectMoneda.value = v.moneda || 'PEN';
            if (inputTc) inputTc.value = String(v.tipo_cambio_snapshot || 1);
            const tareasIniciales = [
                actualizarEstadoTipoCambio(),
                cargarListaDefault(),
            ];
            const esProspecto = !v.tercero_id;
            if (!esProspecto && v.tercero_id) {
                tareasIniciales.push(cargarPreciosCliente(Number(v.tercero_id)));
            }
            await Promise.all(tareasIniciales);

            document.getElementById('vnt_modo_igv').value = v.modo_igv || 'INCLUYE_IGV';
            document.getElementById('vnt_observaciones').value = v.observaciones || '';
            const chkVntBonif = document.getElementById('vnt_es_bonificacion');
            const wrapVntBonif = document.getElementById('vntMotivoBonifWrap');
            const inpVntBonif = document.getElementById('vnt_motivo_bonificacion');
            if (chkVntBonif) chkVntBonif.checked = Boolean(v.es_bonificacion);
            if (inpVntBonif) inpVntBonif.value = v.motivo_bonificacion || '';
            wrapVntBonif?.classList.toggle('d-none', !v.es_bonificacion);

            if (chkProspecto) chkProspecto.checked = esProspecto;
            syncProspectoUi();
            if (esProspecto) {
                if (selectProspectoTipoDoc) selectProspectoTipoDoc.value = v.prospecto_tipo_doc || 'DNI';
                if (inputProspectoDoc) inputProspectoDoc.value = v.prospecto_documento || '';
                if (inputProspectoNombre) inputProspectoNombre.value = v.prospecto_nombre || v.cliente_nombre || '';
                prospectoLookupCache = (v.prospecto_datos_json && typeof v.prospecto_datos_json === 'object') ? v.prospecto_datos_json : null;
                if (inputProspectoTel) inputProspectoTel.value = String(prospectoLookupCache?.telefono || '');
                if (inputProspectoDir) inputProspectoDir.value = String(prospectoLookupCache?.direccion || '');
                if (inputProspectoDatosJson) {
                    inputProspectoDatosJson.value = prospectoLookupCache ? JSON.stringify(prospectoLookupCache) : '';
                }
                syncProspectoDocInput();
            } else if (clienteModalSelect && v.tercero_id) {
                const cliOpt = {
                    value: String(v.tercero_id),
                    label: v.cliente_nombre,
                    sublabel: v.cliente_documento || '',
                };
                clienteModalSelect.addOption(cliOpt);
                clienteModalSelect.setValue(String(v.tercero_id), true);
            }
            syncBloqueoLineasPorCliente();

            if (modalTitleText) {
                modalTitleText.textContent = `Editar Borrador — ${v.codigo_venta}`;
            }
            if (dets.length) {
                for (const d of dets) {
                    await agregarFilaLinea(d);
                }
            } else {
                await agregarFilaLinea();
            }

            isDirty = false;
            modal?.show();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo cargar el borrador.', icono: 'error' });
        }
    }

    tbody?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('button[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id || 0);
        const item = cache.get(id);
        if (!id || !item) return;

        if (action === 'ver') {
            await abrirDetalle(id);
            return;
        }

        if (action === 'imprimir') {
            abrirVistaPreviaImpresion(id, item.codigo_venta || '', item.estado || '');
            return;
        }

        if (action === 'adjuntos') {
            adjuntosCtrl?.open('VENTA', id, item.codigo_venta);
            return;
        }

        if (action === 'editar') {
            await abrirEdicion(id);
            return;
        }

        if (action === 'confirmar') {
            if (!item.tercero_id) {
                const numDoc = String(item.prospecto_documento || '').trim();
                const tipoDoc = String(item.prospecto_tipo_doc || '').trim().toUpperCase();
                if (numDoc !== '' && tipoDoc !== 'SIN_DOC') {
                    try {
                        const resBusq = await apiFetch(
                            `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE&q=${encodeURIComponent(numDoc)}&limit=10`,
                            { method: 'GET' }
                        );
                        const candidatos = Array.isArray(resBusq?.data?.items) ? resBusq.data.items : [];
                        const match = candidatos.find((c) => {
                            const docParte = String(c.sublabel || '').split('·')[0].trim().toUpperCase();
                            if (tipoDoc !== '') {
                                return docParte === `${tipoDoc} ${numDoc}`.toUpperCase();
                            }
                            return docParte.endsWith(` ${numDoc}`.toUpperCase()) || docParte === numDoc.toUpperCase();
                        });
                        if (match && Number(match.value) > 0) {
                            mostrarToast({ mensaje: 'Cliente ya registrado en Terceros. Continuando confirmación...', tipo: 'info' });
                            await ejecutarConfirmacionVenta(item, Number(match.value));
                            return;
                        }
                    } catch {
                        // Si falla la verificación rápida, abrir modal de registro normal
                    }
                }
                abrirModalClienteProspecto(item);
                return;
            }
            await ejecutarConfirmacionVenta(item);
            return;
        }

        if (action === 'anular') {
            if (!window.Swal) return;
            const resSwal = await window.Swal.fire({
                icon: 'warning',
                title: `Anular ${item.codigo_venta}`,
                text: 'Se generará un contra-movimiento automático en Kardex para devolver el stock.',
                input: 'textarea',
                inputPlaceholder: 'Indica el motivo obligatorio de la anulación (mínimo 5 caracteres)...',
                showCancelButton: true,
                confirmButtonText: 'Anular venta',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#b42318',
                inputValidator: (v) => {
                    const txt = (v || '').trim();
                    if (txt.length < 5) return 'Ingresa un motivo de al menos 5 caracteres.';
                    return undefined;
                },
            });
            if (!resSwal.isConfirmed) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/anular`, {
                    method: 'POST',
                    bodyJson: { id, motivo: String(resSwal.value || '').trim() },
                });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo anular', texto: res.message || 'No fue posible anular la venta.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Venta anulada.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al anular la venta.', icono: 'error' });
            }
            return;
        }

        if (action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: `Eliminar borrador ${item.codigo_venta}`,
                texto: 'El borrador se eliminará lógicamente y no afectará Kardex.',
                textoConfirmar: 'Eliminar borrador',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/ventas/eliminar`, { method: 'POST', bodyJson: { id } });
                if (!res.success) {
                    await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || 'Error al eliminar borrador.', icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message || 'Borrador eliminado.', tipo: 'exito' });
                tableCtrl.reload();
            } catch (err) {
                await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo eliminar el borrador.', icono: 'error' });
            }
        }
    });

    btnExcel?.addEventListener('click', () => {
        const p = new URLSearchParams();
        const q = (searchInput?.value ?? '').trim();
        if (q) p.set('q', q);
        if (filterEstado?.value) p.set('estado', filterEstado.value);
        if (filterCliente?.value) p.set('tercero_id', filterCliente.value);
        if (filterDesde?.value) p.set('fecha_desde', filterDesde.value);
        if (filterHasta?.value) p.set('fecha_hasta', filterHasta.value);
        const qs = p.toString();
        window.location.href = `${baseUrl}/ventas/excel${qs ? `?${qs}` : ''}`;
    });

    chkProspecto?.addEventListener('change', () => {
        isDirty = true;
        syncProspectoUi();
        syncProspectoDocInput();
        syncBloqueoLineasPorCliente();
    });
    selectProspectoTipoDoc?.addEventListener('change', syncProspectoDocInput);
    inputProspectoDoc?.addEventListener('input', () => {
        const tipoDoc = selectProspectoTipoDoc?.value || 'DNI';
        if (tipoDoc === 'DNI' || tipoDoc === 'RUC') {
            const maxLen = tipoDoc === 'DNI' ? 8 : 11;
            const clean = inputProspectoDoc.value.replace(/\D+/g, '').slice(0, maxLen);
            if (inputProspectoDoc.value !== clean) inputProspectoDoc.value = clean;
        }
    });
    btnBuscarProspectoDoc?.addEventListener('click', () => {
        void buscarDocumentoProspecto();
    });
    cpTipoDoc?.addEventListener('change', syncTipoPersonaCp);
    cpNumDoc?.addEventListener('input', syncTipoPersonaCp);
    async function enviarClienteProspecto(confirmarDuplicado = false) {
        if (!formCp) return;
        formCp.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        formCp.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });

        const tipoDoc = cpTipoDoc?.value || 'DNI';
        const esSinDoc = tipoDoc === 'SIN_DOC';
        const numDoc = esSinDoc ? '' : (cpNumDoc?.value || '').trim();
        const esJuridica = !esSinDoc && tipoDoc === 'RUC' && numDoc.startsWith('20');
        const payload = {
            tipo_documento: tipoDoc,
            numero_documento: numDoc,
            tipo_persona: esJuridica ? 'JURIDICA' : 'NATURAL',
            razon_social: esJuridica ? (cpRazonSocial?.value?.trim() || '') : '',
            nombres: (esJuridica || esSinDoc) ? '' : (cpNombres?.value?.trim() || ''),
            apellido_paterno: (esJuridica || esSinDoc) ? '' : (cpApePat?.value?.trim() || ''),
            apellido_materno: (esJuridica || esSinDoc) ? '' : (cpApeMat?.value?.trim() || ''),
            nombre_comercial: esSinDoc ? (cpNombreComercial?.value?.trim() || '') : '',
            telefono: cpTelefono?.value?.trim() || '',
            correo: cpCorreo?.value?.trim() || '',
            direccion: cpDireccion?.value?.trim() || '',
            estado_sunat: esSinDoc ? '' : (cpEstadoSunat?.value?.trim() || ''),
            condicion_sunat: esSinDoc ? '' : (cpCondicionSunat?.value?.trim() || ''),
            origen_datos: (!esSinDoc && prospectoLookupCache) ? (tipoDoc === 'RUC' ? 'API_RUC' : 'API_DNI') : 'MANUAL',
            roles: ['CLIENTE'],
            confirmar_duplicado_sin_doc: confirmarDuplicado,
        };

        if (btnGuardarCp) btnGuardarCp.disabled = true;
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/crear`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                if (res.data?.requiere_confirmacion_duplicado && Array.isArray(res.data?.posibles_duplicados)) {
                    const lista = res.data.posibles_duplicados
                        .map((d) => {
                            const idTxt = d.tipo_documento === 'SIN_DOC'
                                ? `Sin RUC/DNI · ${d.codigo_interno || ''}`
                                : `${d.tipo_documento} ${d.numero_documento || ''}`;
                            const extra = [d.telefono, d.direccion].filter(Boolean).join(' · ');
                            return `• ${d.nombre_completo} (${idTxt}${extra ? ' · ' + extra : ''})`;
                        })
                        .join('\n');
                    const confirmar = await confirmarAccion({
                        titulo: 'Posibles duplicados encontrados',
                        texto: `${res.message}\n\n${lista}\n\n¿Deseas crear este cliente de todas formas?`,
                        textoConfirmar: 'Sí, crear igual',
                        textoCancelar: 'Cancelar y revisar',
                        icono: 'warning',
                        peligro: false,
                    });
                    if (confirmar) {
                        await enviarClienteProspecto(true);
                    }
                    return;
                }
                const existenteId = Number(res.data?.existente_id || 0);
                if (existenteId > 0) {
                    const itemPend = pendienteConfirmarItem;
                    pendienteConfirmarItem = null;
                    modalCp?.hide();
                    mostrarToast({ mensaje: 'Este cliente ya está registrado en Terceros. Continuando confirmación...', tipo: 'info' });
                    if (itemPend) {
                        await ejecutarConfirmacionVenta(itemPend, existenteId);
                    }
                    return;
                }
                if (res.errors && typeof res.errors === 'object') {
                    Object.entries(res.errors).forEach(([k, msg]) => {
                        const fb = formCp.querySelector(`[data-error-for="${k}"]`);
                        if (fb) fb.textContent = String(msg);
                    });
                }
                mostrarToast({ mensaje: res.message || 'No se pudo registrar el cliente.', tipo: 'error' });
                return;
            }
            const nuevoId = Number(res.data?.id || res.data?.tercero?.id || 0);
            const itemPend = pendienteConfirmarItem;
            pendienteConfirmarItem = null;
            modalCp?.hide();
            mostrarToast({ mensaje: 'Cliente registrado en Terceros. Continuando confirmación...', tipo: 'exito' });
            if (itemPend && nuevoId > 0) {
                await ejecutarConfirmacionVenta(itemPend, nuevoId);
            }
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al registrar el cliente.', tipo: 'error' });
        } finally {
            if (btnGuardarCp) btnGuardarCp.disabled = false;
        }
    }

    formCp?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        await enviarClienteProspecto(false);
    });

    tableCtrl.load();
}
