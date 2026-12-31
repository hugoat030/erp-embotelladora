/**
 * Módulo compartido para Cuentas por Cobrar (CxC) y Cuentas por Pagar (CxP).
 * Implementa registro de voucher único por tercero y moneda con distribución FIFO
 * e historial de vouchers 1-a-N sin duplicidad.
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial, formatDateUi } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarAlerta, mostrarToast } from '../core/ui.js';

const METODO_PAGO_LABELS = Object.freeze({
    EFECTIVO: 'EFECTIVO',
    YAPE_PLIN: 'YAPE / PLIN',
    TRANSFERENCIA: 'TRANSFERENCIA',
    DEPOSITO: 'DEPÓSITO',
    TARJETA: 'TARJETA',
    CHEQUE: 'CHEQUE',
});

const METODOS_POR_TIPO = Object.freeze({
    CAJA_EFECTIVO: ['EFECTIVO'],
    BILLETERA_DIGITAL: ['YAPE_PLIN'],
    CUENTA_BANCARIA: ['TRANSFERENCIA', 'DEPOSITO', 'YAPE_PLIN', 'CHEQUE'],
    POS_TARJETA: ['TARJETA'],
});

export function initCarteraModule(cfg) {
    const rootEl = document.getElementById(cfg.rootId);
    if (!rootEl) return;

    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cuentas = parseJsonSafe(rootEl.dataset.cuentas, []);
    const cacheRows = new Map();
    const cacheHist = new Map();

    const prefix = cfg.prefix;
    const puedeOperar = Boolean(perms[cfg.permKey]);
    const puedeAnular = Boolean(perms.anular);

    const filterTerceroEl = document.getElementById(cfg.filterTerceroId);
    const filterMonedaEl = document.getElementById(`${prefix}FilterMoneda`);
    const filterCondicionEl = document.getElementById(`${prefix}FilterCondicion`);
    const filterEstadoEl = document.getElementById(`${prefix}FilterEstado`);

    const histTerceroEl = document.getElementById(cfg.histTerceroId);
    const histMonedaEl = document.getElementById(`${prefix}HistMoneda`);
    const histEstadoEl = document.getElementById(`${prefix}HistEstado`);
    const histDesdeEl = document.getElementById(`${prefix}HistDesde`);
    const histHastaEl = document.getElementById(`${prefix}HistHasta`);

    const filterTerceroCtrl = filterTerceroEl ? createRemoteSelect(filterTerceroEl, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=${cfg.rolTercero}`,
        placeholder: cfg.placeholderTodosTerceros,
        wrapperClass: 'erp-ts-filter-wide',
    }) : null;

    const histTerceroCtrl = histTerceroEl ? createRemoteSelect(histTerceroEl, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=${cfg.rolTercero}`,
        placeholder: cfg.placeholderTodosTerceros,
        wrapperClass: 'erp-ts-filter-wide',
    }) : null;

    const modalEl = document.getElementById(cfg.modalId);
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById(cfg.formId);
    const selectTerceroModal = document.getElementById(`${prefix}_tercero_id`);
    const selectMoneda = document.getElementById(`${prefix}_moneda`);
    const inputMonto = document.getElementById(`${prefix}_monto`);
    const selectCuenta = document.getElementById(`${prefix}_cuenta_id`);
    const selectMetodo = document.getElementById(`${prefix}_metodo`);
    const inputFecha = document.getElementById(`${prefix}_fecha`);
    const inputNumOp = document.getElementById(`${prefix}_num_op`);
    const inputVoucher = document.getElementById(`${prefix}_voucher`);
    const voucherReqEl = document.getElementById(`${prefix}_voucher_req`);
    const inputObs = document.getElementById(`${prefix}_obs`);
    const previewBody = document.getElementById(`${prefix}FifoPreviewBody`);
    const previewResumen = document.getElementById(`${prefix}PreviewResumen`);
    const previewExcedente = document.getElementById(`${prefix}PreviewExcedente`);
    const btnConfirmar = document.getElementById(cfg.btnConfirmarId);

    const modalDetEl = document.getElementById(cfg.modalDetalleId);
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detBody = document.getElementById(`${prefix}VoucherDetBody`);

    const modalTerceroCtrl = selectTerceroModal ? createRemoteSelect(selectTerceroModal, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=${cfg.rolTercero}`,
        placeholder: cfg.placeholderBuscarTercero,
    }) : null;

    // --- Sincronización cuentas / métodos / voucher ---
    function resolverMetodosCuenta(cta) {
        if (!cta) return ['EFECTIVO'];
        const raw = Array.isArray(cta.metodos_pago_permitidos) ? cta.metodos_pago_permitidos : [];
        const validos = raw
            .map((m) => String(m || '').toUpperCase())
            .filter((m, idx, arr) => Boolean(METODO_PAGO_LABELS[m]) && arr.indexOf(m) === idx);
        if (validos.length > 0) return validos;
        return METODOS_POR_TIPO[String(cta.tipo || '').toUpperCase()] || ['EFECTIVO'];
    }

    function sincronizarVoucherReq() {
        const obligatorio = String(selectMetodo?.value || 'EFECTIVO').toUpperCase() !== 'EFECTIVO';
        if (inputVoucher) inputVoucher.required = obligatorio;
        if (voucherReqEl) {
            voucherReqEl.textContent = obligatorio ? '(obligatorio *)' : '(opcional)';
            voucherReqEl.className = obligatorio ? 'text-danger fw-semibold' : 'text-secondary fw-normal';
        }
    }

    function sincronizarMetodosCuenta() {
        if (!selectMetodo) return;
        const cta = cuentas.find((c) => String(c.id) === String(selectCuenta?.value || '')) || null;
        const permitidos = resolverMetodosCuenta(cta);
        selectMetodo.innerHTML = permitidos
            .map((cod) => `<option value="${cod}">${escapeHtml(METODO_PAGO_LABELS[cod] || cod)}</option>`)
            .join('');
        selectMetodo.value = permitidos[0] || '';
        sincronizarVoucherReq();
    }

    function poblarCuentasPorMoneda(moneda) {
        if (!selectCuenta) return;
        const cuentasMon = cuentas.filter((c) => c.moneda === moneda);
        if (!cuentasMon.length) {
            selectCuenta.innerHTML = `<option value="">Sin cuentas activas en ${escapeHtml(moneda)}</option>`;
            sincronizarMetodosCuenta();
            return;
        }
        selectCuenta.innerHTML = cuentasMon
            .map((c) => `<option value="${Number(c.id)}">${escapeHtml(c.nombre)} (${escapeHtml(c.moneda)} ${Number(c.saldo_actual).toFixed(2)})</option>`)
            .join('');
        const principal = cuentasMon.find((c) => Number(c.es_principal) === 1);
        if (principal) selectCuenta.value = String(principal.id);
        sincronizarMetodosCuenta();
    }

    selectCuenta?.addEventListener('change', sincronizarMetodosCuenta);
    selectMetodo?.addEventListener('change', sincronizarVoucherReq);

    // --- Simulación FIFO en vivo ---
    let previewTimer = null;
    function programarPreviewFifo() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(cargarPreviewFifo, 220);
    }

    async function cargarPreviewFifo() {
        if (!previewBody) return;
        const terceroId = Number(selectTerceroModal?.value || 0);
        const moneda = String(selectMoneda?.value || 'PEN').toUpperCase();
        const monto = Number(inputMonto?.value || 0);

        previewExcedente?.classList.add('d-none');
        if (previewResumen) previewResumen.textContent = '';

        if (terceroId <= 0) {
            previewBody.innerHTML = `<tr><td colspan="5" class="text-center text-secondary small py-3">${escapeHtml(cfg.textoSinTercero)}</td></tr>`;
            return;
        }

        previewBody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary small py-3">Calculando distribución FIFO...</td></tr>';
        try {
            const url = `${baseUrl}${cfg.previewEndpoint}?tercero_id=${terceroId}&moneda=${encodeURIComponent(moneda)}&monto=${encodeURIComponent(String(monto))}`;
            const res = await apiFetch(url);
            if (!res.success || !res.data) {
                previewBody.innerHTML = `<tr><td colspan="5" class="text-center text-danger small py-3">${escapeHtml(res.message || 'No se pudo simular.')}</td></tr>`;
                return;
            }
            const d = res.data;
            const apps = Array.isArray(d.aplicaciones) ? d.aplicaciones : [];
            if (previewResumen) {
                previewResumen.textContent = `Deuda: ${formatCurrency(d.total_deuda, moneda)} · Aplicará: ${formatCurrency(d.total_aplicado, moneda)}`;
            }
            if (!apps.length) {
                previewBody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary small py-3">No hay documentos abiertos en esta moneda. El monto total quedará como saldo a favor.</td></tr>';
            } else {
                previewBody.innerHTML = apps.map((a) => {
                    const comp = a.comprobante ? `<div class="text-secondary">${escapeHtml(a.comprobante)}</div>` : '';
                    const aplicado = Number(a.monto_a_aplicar || 0);
                    const trCls = aplicado > 0 ? '' : 'text-muted';
                    return `
                        <tr class="${trCls}">
                            <td class="small"><div class="erp-mono fw-semibold">${escapeHtml(a.codigo_documento)}</div>${comp}</td>
                            <td class="small"><div>${escapeHtml(formatDateUi(a.fecha_emision))}</div><div class="text-secondary">${a.fecha_vencimiento ? escapeHtml(formatDateUi(a.fecha_vencimiento)) : '—'}</div></td>
                            <td class="text-end erp-mono small">${formatCurrency(a.saldo_pendiente, moneda)}</td>
                            <td class="text-end erp-mono small fw-semibold ${aplicado > 0 ? 'text-success' : ''}">${formatCurrency(aplicado, moneda)}</td>
                            <td class="text-end erp-mono small fw-semibold">${formatCurrency(a.saldo_resultante, moneda)}</td>
                        </tr>
                    `;
                }).join('');
            }
            const excedente = Number(d.excedente || 0);
            if (excedente > 0 && previewExcedente) {
                previewExcedente.innerHTML = `<strong>Saldo a favor (Anticipo):</strong> ${escapeHtml(formatCurrency(excedente, moneda))} quedará registrado a favor del ${escapeHtml(cfg.labelTerceroMin)} para futuras operaciones en ${escapeHtml(moneda)}.`;
                previewExcedente.classList.remove('d-none');
            }
        } catch (err) {
            previewBody.innerHTML = `<tr><td colspan="5" class="text-center text-danger small py-3">${escapeHtml(err.message || 'Error al simular.')}</td></tr>`;
        }
    }

    selectTerceroModal?.addEventListener('change', programarPreviewFifo);
    selectMoneda?.addEventListener('change', () => {
        poblarCuentasPorMoneda(String(selectMoneda.value || 'PEN'));
        programarPreviewFifo();
    });
    inputMonto?.addEventListener('input', programarPreviewFifo);

    // --- Abrir modal ---
    function abrirModalVoucher(preset = null) {
        form?.reset();
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

        const idempInput = document.getElementById(`${prefix}_idempotency_key`);
        if (idempInput) {
            idempInput.value = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        }

        const moneda = preset?.moneda || 'PEN';
        if (selectMoneda) selectMoneda.value = moneda;
        poblarCuentasPorMoneda(moneda);

        if (inputFecha) inputFecha.value = ahoraLocalDatetime();
        if (inputNumOp) inputNumOp.value = '';
        if (inputObs) inputObs.value = '';
        if (inputVoucher) inputVoucher.value = '';

        if (preset?.tercero_id) {
            if (modalTerceroCtrl?.setValue) {
                modalTerceroCtrl.setValue(String(preset.tercero_id), preset.tercero_nombre || `Tercero #${preset.tercero_id}`);
            } else if (selectTerceroModal) {
                selectTerceroModal.innerHTML = `<option value="${Number(preset.tercero_id)}" selected>${escapeHtml(preset.tercero_nombre || '')}</option>`;
            }
            if (inputMonto && preset.saldo_pendiente) {
                inputMonto.value = Number(preset.saldo_pendiente).toFixed(2);
            }
        } else {
            modalTerceroCtrl?.clear?.(true);
            if (inputMonto) inputMonto.value = '';
        }

        sincronizarVoucherReq();
        modal?.show();
        cargarPreviewFifo();
    }

    document.getElementById(cfg.btnNuevoId)?.addEventListener('click', () => abrirModalVoucher(null));

    // --- Tabla 1: Documentos pendientes (SIN checkboxes) ---
    const docsTable = createServerTable({
        endpoint: `${baseUrl}${cfg.docsEndpoint}`,
        tbody: document.getElementById(`${prefix}TableBody`),
        tableWrapper: document.getElementById(`${prefix}TableWrapper`),
        stateEl: document.getElementById(`${prefix}TableState`),
        summaryEl: document.getElementById(`${prefix}Summary`),
        paginationEl: document.getElementById(`${prefix}Pagination`),
        perPageSelect: document.getElementById(`${prefix}PerPage`),
        searchInput: document.getElementById(`${prefix}Search`),
        extraFilters: [
            { name: 'tercero_id', element: filterTerceroEl },
            { name: 'moneda', element: filterMonedaEl },
            { name: 'condicion_pago', element: filterCondicionEl },
            { name: 'estado_pago', element: filterEstadoEl },
        ],
        clearFiltersBtn: document.getElementById(cfg.btnLimpiarDocsId),
        onClearFilters: () => {
            filterTerceroCtrl?.clear?.(true);
            if (filterEstadoEl) filterEstadoEl.value = 'PENDIENTES';
        },
        onLoaded: ({ items, data }) => {
            cacheRows.clear();
            (items || []).forEach((r) => cacheRows.set(Number(r.id), r));
            cfg.updateKpis(data?.kpis || {}, formatCurrency);
        },
        renderRow: (r) => {
            const saldo = Number(r.saldo_pendiente || 0);
            const pendiente = saldo > 0 && r.estado_pago !== 'PAGADO';
            const codigo = r[cfg.codigoField] || '';
            const comp = [r.serie_comprobante, r.numero_comprobante].filter(Boolean).join('-') || r.tipo_comprobante || '—';
            const diasVenc = Number(r.dias_vencido || 0);
            const condicion = String(r.condicion_pago || 'CONTADO').toUpperCase();

            const badgeCond = condicion === 'CREDITO'
                ? '<span class="erp-badge-warning">CRÉDITO</span>'
                : '<span class="erp-badge-info">CONTADO</span>';
            const badgePago = r.estado_pago === 'PAGADO'
                ? '<span class="erp-badge-success">PAGADO</span>'
                : (r.estado_pago === 'PARCIAL'
                    ? '<span class="erp-badge-warning">PARCIAL</span>'
                    : '<span class="erp-badge-danger">PENDIENTE</span>');
            const vencBadge = diasVenc > 0
                ? `<span class="badge bg-danger-subtle text-danger ms-1">Vencido ${diasVenc}d</span>`
                : '';

            const btnAccion = (puedeOperar && pendiente)
                ? `<button type="button" class="btn btn-sm ${cfg.btnRowClass} btn-fifo-doc" data-id="${Number(r.id)}">${renderIcon('moneda', 'me-1')}${escapeHtml(cfg.labelAccionRow)}</button>`
                : '';

            const terRaw = String(r.tercero_nombre || '').trim();
            const terVis = abreviarRazonSocial(terRaw) || '—';

            return `
                <tr>
                    <td>
                        <div class="erp-mono fw-semibold">${escapeHtml(codigo)}</div>
                        <div class="small text-secondary">${escapeHtml(comp)}</div>
                    </td>
                    <td class="small">
                        <div class="fw-semibold" title="${escapeHtml(terRaw)}">${escapeHtml(terVis)}</div>
                        <div class="erp-mono text-secondary">${escapeHtml(r.tercero_documento || '')}</div>
                    </td>
                    <td class="text-center">${badgeCond}</td>
                    <td class="small">
                        <div>${escapeHtml(formatDateUi(r.fecha_emision))}</div>
                        <div class="text-secondary">${r.fecha_vencimiento ? escapeHtml(formatDateUi(r.fecha_vencimiento)) : '—'}${vencBadge}</div>
                    </td>
                    <td class="text-end erp-mono">${formatCurrency(r.total, r.moneda)}</td>
                    <td class="text-end erp-mono text-success">${formatCurrency(r.monto_pagado, r.moneda)}</td>
                    <td class="text-end erp-mono fw-bold text-danger">${formatCurrency(saldo, r.moneda)}</td>
                    <td class="text-center">${badgePago}</td>
                    <td class="text-end">${btnAccion}</td>
                </tr>
            `;
        },
    });

    document.getElementById(`${prefix}TableBody`)?.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-fifo-doc');
        if (!btn) return;
        const row = cacheRows.get(Number(btn.dataset.id));
        if (row) abrirModalVoucher(row);
    });

    // --- Tabla 2: Historial de vouchers (1 fila por voucher con desglose 1-a-N) ---
    let histCargado = false;
    const histTable = createServerTable({
        endpoint: `${baseUrl}${cfg.histEndpoint}`,
        tbody: document.getElementById(`${prefix}HistBody`),
        tableWrapper: document.getElementById(`${prefix}HistWrapper`),
        stateEl: document.getElementById(`${prefix}HistState`),
        summaryEl: document.getElementById(`${prefix}HistSummary`),
        paginationEl: document.getElementById(`${prefix}HistPagination`),
        perPageSelect: document.getElementById(`${prefix}HistPerPage`),
        searchInput: document.getElementById(`${prefix}HistSearch`),
        extraFilters: [
            { name: 'tercero_id', element: histTerceroEl },
            { name: 'moneda', element: histMonedaEl },
            { name: 'estado', element: histEstadoEl },
            { name: 'fecha_desde', element: histDesdeEl },
            { name: 'fecha_hasta', element: histHastaEl },
        ],
        clearFiltersBtn: document.getElementById(cfg.btnLimpiarHistId),
        onClearFilters: () => {
            histTerceroCtrl?.clear?.(true);
        },
        onLoaded: ({ items }) => {
            cacheHist.clear();
            (items || []).forEach((m) => cacheHist.set(Number(m.id), m));
        },
        renderRow: (m) => {
            const esAnulado = m.estado === 'ANULADO';
            const estadoBadge = esAnulado
                ? '<span class="erp-badge-danger">ANULADO</span>'
                : '<span class="erp-badge-success">CONFIRMADO</span>';
            const terRaw = String(m.tercero_nombre || '').trim();
            const terVis = abreviarRazonSocial(terRaw) || '—';
            const apps = Array.isArray(m.aplicaciones) ? m.aplicaciones : [];
            const antOrig = Number(m.anticipo_original || 0);
            const antDisp = Number(m.anticipo_disponible || 0);

            const resumenDesglose = apps.length
                ? apps.map((a) => `<span class="badge bg-light text-dark border erp-mono me-1 mb-1">${escapeHtml(a.documento_codigo)}: ${escapeHtml(formatCurrency(a.monto_aplicado, m.moneda))}</span>`).join('')
                : '<span class="text-secondary small">Sin documentos aplicados</span>';
            const antBadge = antOrig > 0
                ? `<div class="small mt-1"><span class="badge bg-success-subtle text-success">Anticipo: ${escapeHtml(formatCurrency(antOrig, m.moneda))} (disp: ${escapeHtml(formatCurrency(antDisp, m.moneda))})</span></div>`
                : '';

            const btns = [
                `<button type="button" class="btn btn-sm btn-outline-secondary btn-ver-voucher" data-id="${Number(m.id)}" title="Ver desglose">${renderIcon('ver')}</button>`,
            ];
            if (m.voucher_path) {
                btns.push(`<a href="${baseUrl}/tesoreria/movimientos/voucher?id=${Number(m.id)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary" title="Ver archivo">${renderIcon('adjunto') || '<i class="bi bi-paperclip"></i>'}</a>`);
            }
            if (puedeAnular && !esAnulado) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-anular-voucher" data-id="${Number(m.id)}" data-codigo="${escapeHtml(m.codigo_movimiento)}" title="Anular voucher">${renderIcon('anular')}</button>`);
            }

            return `
                <tr>
                    <td>
                        <div class="erp-mono fw-semibold">${escapeHtml(m.codigo_movimiento)}</div>
                        <div class="small text-secondary">${escapeHtml(formatDateUi(m.fecha_movimiento))}</div>
                    </td>
                    <td class="small">
                        <div class="fw-semibold" title="${escapeHtml(terRaw)}">${escapeHtml(terVis)}</div>
                        <div class="erp-mono text-secondary">${escapeHtml(m.tercero_documento || '')}</div>
                    </td>
                    <td class="small">
                        <div>${escapeHtml(m.cuenta_nombre || '')}</div>
                        <div class="text-secondary">${escapeHtml(m.metodo_pago)}${m.numero_operacion ? ` · <span class="erp-mono">${escapeHtml(m.numero_operacion)}</span>` : ''}</div>
                    </td>
                    <td class="text-end erp-mono fw-bold ${esAnulado ? 'text-decoration-line-through text-muted' : ''}">${formatCurrency(m.monto, m.moneda)}</td>
                    <td class="small">${resumenDesglose}${antBadge}</td>
                    <td class="text-center">${estadoBadge}</td>
                    <td class="text-end"><div class="btn-group btn-group-sm">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    document.getElementById(cfg.tabHistBtnId)?.addEventListener('shown.bs.tab', () => {
        if (!histCargado) {
            histCargado = true;
            histTable.reload();
        }
    });

    document.getElementById(`${prefix}HistBody`)?.addEventListener('click', async (e) => {
        const btnVer = e.target.closest('.btn-ver-voucher');
        if (btnVer) {
            const m = cacheHist.get(Number(btnVer.dataset.id));
            if (m) mostrarDetalleVoucher(m);
            return;
        }
        const btnAnular = e.target.closest('.btn-anular-voucher');
        if (btnAnular) {
            await anularVoucher(Number(btnAnular.dataset.id), String(btnAnular.dataset.codigo || ''));
        }
    });

    function mostrarDetalleVoucher(m) {
        if (!detBody) return;
        const apps = Array.isArray(m.aplicaciones) ? m.aplicaciones : [];
        const antOrig = Number(m.anticipo_original || 0);
        const antDisp = Number(m.anticipo_disponible || 0);

        const appsHtml = apps.length
            ? `<div class="table-responsive border rounded mt-2">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th>Documento</th><th>Comprobante</th><th>Fecha aplicación</th><th class="text-end">Monto aplicado</th><th class="text-center">Estado</th></tr>
                    </thead>
                    <tbody>
                        ${apps.map((a) => `
                            <tr>
                                <td class="erp-mono fw-semibold">${escapeHtml(a.documento_codigo)}</td>
                                <td class="erp-mono">${escapeHtml(a.comprobante || '—')}</td>
                                <td class="small">${escapeHtml(formatDateUi(a.fecha_aplicacion))}</td>
                                <td class="text-end erp-mono fw-semibold">${formatCurrency(a.monto_aplicado, m.moneda)}</td>
                                <td class="text-center">${a.estado === 'ANULADO' ? '<span class="erp-badge-danger">ANULADO</span>' : '<span class="erp-badge-success">ACTIVO</span>'}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
               </div>`
            : '<div class="small text-secondary mt-2">Sin documentos aplicados (registrado íntegramente como anticipo).</div>';

        const antHtml = antOrig > 0
            ? `<div class="alert alert-success py-2 px-3 small mt-3 mb-0">
                <strong>Excedente / Saldo a favor generado:</strong> ${escapeHtml(formatCurrency(antOrig, m.moneda))}
                · Disponible: <strong>${escapeHtml(formatCurrency(antDisp, m.moneda))}</strong>
                · Estado: ${escapeHtml(m.anticipo_estado || '')}
               </div>`
            : '';

        detBody.innerHTML = `
            <div class="row g-2 small">
                <div class="col-md-4"><strong>Voucher:</strong> <span class="erp-mono">${escapeHtml(m.codigo_movimiento)}</span></div>
                <div class="col-md-4"><strong>Fecha real:</strong> ${escapeHtml(formatDateUi(m.fecha_movimiento))}</div>
                <div class="col-md-4"><strong>Estado:</strong> ${escapeHtml(m.estado)}</div>
                <div class="col-md-6"><strong>${escapeHtml(cfg.labelTercero)}:</strong> ${escapeHtml(m.tercero_nombre || '—')}</div>
                <div class="col-md-6"><strong>Monto total:</strong> <span class="erp-mono fw-bold">${formatCurrency(m.monto, m.moneda)}</span></div>
                <div class="col-md-6"><strong>Cuenta:</strong> ${escapeHtml(m.cuenta_nombre || '—')}</div>
                <div class="col-md-6"><strong>Método:</strong> ${escapeHtml(m.metodo_pago)} ${m.numero_operacion ? `(${escapeHtml(m.numero_operacion)})` : ''}</div>
                <div class="col-12"><strong>Observaciones:</strong> ${escapeHtml(m.observaciones || '—')}</div>
                ${m.voucher_path ? `<div class="col-12"><strong>Archivo:</strong> <a href="${baseUrl}/tesoreria/movimientos/voucher?id=${Number(m.id)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary ms-1">Abrir voucher</a></div>` : ''}
                ${m.estado === 'ANULADO' ? `<div class="col-12 text-danger"><strong>Motivo anulación:</strong> ${escapeHtml(m.motivo_anulacion || '')}</div>` : ''}
            </div>
            <h6 class="fw-bold mt-3 mb-1">Desglose de aplicaciones</h6>
            ${appsHtml}
            ${antHtml}
        `;
        modalDet?.show();
    }

    async function anularVoucher(id, codigo) {
        const result = await window.Swal.fire({
            title: `Anular ${codigo}`,
            text: 'Se revertirán todas las aplicaciones de este voucher, el saldo de la cuenta y cualquier anticipo no consumido.',
            input: 'text',
            inputLabel: 'Motivo de anulación (obligatorio)',
            inputPlaceholder: 'Ej. Error de digitación / Voucher rechazado',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            focusCancel: true,
            buttonsStyling: false,
            customClass: {
                popup: 'erp-swal-popup',
                title: 'erp-swal-title',
                htmlContainer: 'erp-swal-html',
                actions: 'erp-swal-actions',
                confirmButton: 'btn btn-danger px-4',
                cancelButton: 'btn btn-outline-secondary px-4',
            },
            inputValidator: (val) => (!val || val.trim().length < 5 ? 'Ingresa al menos 5 caracteres.' : null),
        });
        if (!result.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', String(id));
        fd.append('motivo', String(result.value || '').trim());

        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/movimientos/anular`, { method: 'POST', body: fd });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No se pudo anular', texto: res.message || '', icono: 'error' });
                return;
            }
            mostrarToast({ mensaje: res.message || 'Voucher anulado correctamente.', tipo: 'exito' });
            docsTable.reload();
            histTable.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        }
    }

    // --- Submit voucher FIFO ---
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

        const metodoSel = String(selectMetodo?.value || 'EFECTIVO').toUpperCase();
        const fileVoucher = inputVoucher?.files?.[0] || null;
        if (metodoSel !== 'EFECTIVO' && !fileVoucher) {
            inputVoucher?.classList.add('is-invalid');
            const fb = inputVoucher?.parentElement?.querySelector('.invalid-feedback');
            if (fb) fb.textContent = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            mostrarToast({ mensaje: 'Adjunta el voucher para este método de pago.', tipo: 'advertencia' });
            return;
        }
        if (fileVoucher && fileVoucher.size > 4 * 1024 * 1024) {
            inputVoucher?.classList.add('is-invalid');
            const fb = inputVoucher?.parentElement?.querySelector('.invalid-feedback');
            if (fb) fb.textContent = 'El voucher supera el tamaño máximo de 4 MB.';
            return;
        }

        const fd = new FormData(form);
        if (btnConfirmar) btnConfirmar.disabled = true;

        try {
            const res = await apiFetch(`${baseUrl}${cfg.submitEndpoint}`, { method: 'POST', body: fd });
            if (!res.success) {
                Object.entries(res.errors || {}).forEach(([field, msg]) => {
                    const inp = form.querySelector(`[name="${field}"]`);
                    if (inp) {
                        inp.classList.add('is-invalid');
                        const fb = inp.parentElement?.querySelector('.invalid-feedback');
                        if (fb) fb.textContent = String(msg);
                    }
                });
                await mostrarAlerta({ titulo: 'No se pudo registrar', texto: res.message || '', icono: 'error' });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Voucher registrado correctamente.', tipo: 'exito' });
            docsTable.reload();
            if (histCargado) histTable.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        } finally {
            if (btnConfirmar) btnConfirmar.disabled = false;
        }
    });

    docsTable.reload();
}

function ahoraLocalDatetime() {
    const d = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function formatCurrency(val, moneda = 'PEN') {
    const num = Number(val || 0);
    const prefix = moneda === 'USD' ? 'US$ ' : 'S/ ';
    return prefix + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function parseJsonSafe(raw, fallback) {
    try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
}
