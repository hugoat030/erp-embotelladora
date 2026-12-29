/**
 * Módulo Tesorería — Cuentas por Cobrar (Ventas).
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial, formatDateUi } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesCxcApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cuentas = parseJsonSafe(rootEl.dataset.cuentas, []);
    const cacheRows = new Map();
    const seleccion = new Set();

    const kpiContadoPen = document.getElementById('kpiCxcContadoPen');
    const kpiCreditoPen = document.getElementById('kpiCxcCreditoPen');
    const kpiVencido = document.getElementById('kpiCxcVencido');
    const btnMulti = document.getElementById('btnCobrarSeleccionados');
    const selCountEl = document.getElementById('cxcSelCount');
    const checkAll = document.getElementById('cxcCheckAll');
    const filterCliente = document.getElementById('cxcFilterCliente');
    const filterCondicion = document.getElementById('cxcFilterCondicion');
    const filterEstado = document.getElementById('cxcFilterEstado');

    const modalEl = document.getElementById('modalCobroCxc');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formCobroCxc');
    const selectCuenta = document.getElementById('cxc_cuenta_id');
    const selectMetodo = document.getElementById('cxc_metodo');
    const inputFecha = document.getElementById('cxc_fecha');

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

    function resolverMetodosCuentaCxc(cta) {
        if (!cta) return ['EFECTIVO'];
        const raw = Array.isArray(cta.metodos_pago_permitidos) ? cta.metodos_pago_permitidos : [];
        const validos = raw
            .map((m) => String(m || '').toUpperCase())
            .filter((m, idx, arr) => Boolean(METODO_PAGO_LABELS[m]) && arr.indexOf(m) === idx);
        if (validos.length > 0) return validos;
        return METODOS_POR_TIPO[String(cta.tipo || '').toUpperCase()] || ['EFECTIVO'];
    }

    function sincronizarVoucherCxc() {
        const voucherEl = document.getElementById('cxc_voucher');
        const reqEl = document.getElementById('cxc_voucher_req');
        const obligatorio = String(selectMetodo?.value || 'EFECTIVO').toUpperCase() !== 'EFECTIVO';
        if (voucherEl) voucherEl.required = obligatorio;
        if (reqEl) {
            reqEl.textContent = obligatorio ? '(obligatorio *)' : '(opcional)';
            reqEl.className = obligatorio ? 'text-danger fw-semibold' : 'text-secondary fw-normal';
        }
    }

    function sincronizarMetodosCuentaCxc() {
        if (!selectMetodo) return;
        const cta = cuentas.find((c) => String(c.id) === String(selectCuenta?.value || '')) || null;
        const permitidos = resolverMetodosCuentaCxc(cta);
        selectMetodo.innerHTML = permitidos
            .map((cod) => `<option value="${cod}">${escapeHtml(METODO_PAGO_LABELS[cod] || cod)}</option>`)
            .join('');
        selectMetodo.value = permitidos[0] || '';
        sincronizarVoucherCxc();
    }

    selectCuenta?.addEventListener('change', sincronizarMetodosCuentaCxc);
    selectMetodo?.addEventListener('change', sincronizarVoucherCxc);
    const inputNumOp = document.getElementById('cxc_num_op');
    const inputObs = document.getElementById('cxc_obs');
    const docsBody = document.getElementById('cxcModalDocsBody');
    const modalTotalEl = document.getElementById('cxcModalTotal');
    const btnConfirmar = document.getElementById('btnConfirmarCobro');

    if (filterCliente) {
        createRemoteSelect(filterCliente, {
            endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
            placeholder: 'Todos los clientes',
            wrapperClass: 'erp-ts-filter-wide',
        });
    }

    modalEl?.addEventListener('show.bs.modal', () => {
        const idempInput = document.getElementById('cxc_idempotency_key');
        if (idempInput) {
            idempInput.value = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : `cxc-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        }

        if (inputFecha) inputFecha.value = ahoraLocalDatetime();
    });

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/cxc/listar`,
        tbody: document.getElementById('cxcTableBody'),
        tableWrapper: document.getElementById('cxcTableWrapper'),
        stateEl: document.getElementById('cxcTableState'),
        summaryEl: document.getElementById('cxcSummary'),
        paginationEl: document.getElementById('cxcPagination'),
        perPageSelect: document.getElementById('cxcPerPage'),
        searchInput: document.getElementById('cxcSearch'),
        extraFilters: [
            { name: 'tercero_id', element: filterCliente },
            { name: 'condicion_pago', element: filterCondicion },
            { name: 'estado_pago', element: filterEstado },
        ],
        clearFiltersBtn: document.getElementById('btnLimpiarCxc'),
        onClearFilters: () => {
            if (filterEstado) filterEstado.value = 'PENDIENTES';
        },
        onLoaded: ({ items, data }) => {
            cacheRows.clear();
            (items || []).forEach((v) => cacheRows.set(Number(v.id), v));
            seleccion.clear();
            actualizarBtnMulti();
            if (checkAll) checkAll.checked = false;

            const kpis = data?.kpis || {};
            if (kpiContadoPen) kpiContadoPen.textContent = formatCurrency(kpis.cobranza_contado_pen ?? 0, 'PEN');
            if (kpiCreditoPen) kpiCreditoPen.textContent = formatCurrency(kpis.cartera_credito_pen ?? 0, 'PEN');
            if (kpiVencido) kpiVencido.textContent = formatCurrency(kpis.vencido_pen ?? 0, 'PEN');
        },
        renderRow: (v) => {
            cacheRows.set(Number(v.id), v);
            const saldo = Number(v.saldo_pendiente || 0);
            const pendiente = saldo > 0 && v.estado_pago !== 'PAGADO';
            const comp = [v.serie_comprobante, v.numero_comprobante].filter(Boolean).join('-') || v.tipo_comprobante;
            const diasVenc = Number(v.dias_vencido || 0);
            const condicion = String(v.condicion_pago || 'CONTADO').toUpperCase();

            const badgeCondicion = condicion === 'CREDITO'
                ? '<span class="erp-badge-warning">CRÉDITO</span>'
                : '<span class="erp-badge-info">CONTADO</span>';

            const badgePago = v.estado_pago === 'PAGADO'
                ? '<span class="erp-badge-success">PAGADO</span>'
                : (v.estado_pago === 'PARCIAL'
                    ? '<span class="erp-badge-warning">PARCIAL</span>'
                    : '<span class="erp-badge-danger">PENDIENTE</span>');

            const vencBadge = diasVenc > 0
                ? `<span class="badge bg-danger-subtle text-danger ms-1">Vencido ${diasVenc}d</span>`
                : '';

            const chk = (perms.cobrar && pendiente)
                ? `<input type="checkbox" class="form-check-input chk-cxc" value="${Number(v.id)}">`
                : '';

            const btnCobrar = (perms.cobrar && pendiente)
                ? `<button type="button" class="btn btn-sm btn-outline-success btn-cobrar-uno" data-id="${Number(v.id)}">${renderIcon('moneda', 'me-1')}Cobrar</button>`
                : '';

            const cliRaw = String(v.tercero_nombre || '').trim();
            const cliVis = abreviarRazonSocial(cliRaw) || '—';
            const cliTitleAttr = cliRaw !== '' && cliRaw !== cliVis
                ? ` title="${escapeHtml(cliRaw)}"`
                : '';

            return `
                <tr>
                    <td>${chk}</td>
                    <td>
                        <div class="erp-mono fw-semibold">${escapeHtml(v.codigo_venta)}</div>
                        <div class="small text-secondary">${escapeHtml(comp)}</div>
                    </td>
                    <td class="small">
                        <div class="fw-semibold"${cliTitleAttr}>${escapeHtml(cliVis)}</div>
                        ${(v.tercero_tipo_doc === 'SIN_DOC' || Number(v.tercero_sin_doc) === 1)
                            ? `<div class="mt-1"><span class="badge erp-badge-warning me-1">Sin RUC/DNI</span><span class="erp-mono text-secondary">${escapeHtml(v.tercero_codigo_interno || v.tercero_documento || '')}</span></div>
                               ${(v.tercero_telefono || v.tercero_direccion) ? `<div class="text-muted">${escapeHtml([v.tercero_telefono, v.tercero_direccion].filter(Boolean).join(' · '))}</div>` : ''}`
                            : `<div class="erp-mono text-secondary">${escapeHtml(v.tercero_documento || '')}</div>`}
                    </td>
                    <td class="text-center">${badgeCondicion}</td>
                    <td class="small">
                        <div>${escapeHtml(formatDateUi(v.fecha_emision))}</div>
                        <div class="text-secondary">${v.fecha_vencimiento ? escapeHtml(formatDateUi(v.fecha_vencimiento)) : '—'}${vencBadge}</div>
                    </td>
                    <td class="text-end erp-mono">${formatCurrency(v.total, v.moneda)}</td>
                    <td class="text-end erp-mono text-success">${formatCurrency(v.monto_pagado, v.moneda)}</td>
                    <td class="text-end erp-mono fw-bold text-danger">${formatCurrency(saldo, v.moneda)}</td>
                    <td class="text-center">${badgePago}</td>
                    <td class="text-end">${btnCobrar}</td>
                </tr>
            `;
        },
    });

    function actualizarBtnMulti() {
        if (!btnMulti || !selCountEl) return;
        const visible = seleccion.size > 0;
        selCountEl.textContent = String(seleccion.size);
        btnMulti.classList.toggle('d-none', !visible);
        btnMulti.classList.toggle('d-inline-flex', visible);
    }

    checkAll?.addEventListener('change', () => {
        document.querySelectorAll('.chk-cxc').forEach((chk) => {
            chk.checked = checkAll.checked;
            const id = Number(chk.value);
            if (checkAll.checked) seleccion.add(id);
            else seleccion.delete(id);
        });
        actualizarBtnMulti();
    });

    document.getElementById('cxcTableBody')?.addEventListener('change', (e) => {
        const chk = e.target.closest('.chk-cxc');
        if (!chk) return;
        const id = Number(chk.value);
        if (chk.checked) seleccion.add(id);
        else seleccion.delete(id);
        actualizarBtnMulti();
    });

    document.getElementById('cxcTableBody')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-cobrar-uno');
        if (!btn) return;
        const doc = cacheRows.get(Number(btn.dataset.id));
        if (doc) abrirModalCobro([doc]);
    });

    btnMulti?.addEventListener('click', () => {
        const docs = Array.from(seleccion).map((id) => cacheRows.get(id)).filter(Boolean);
        if (docs.length) abrirModalCobro(docs);
    });

    function abrirModalCobro(docs) {
        const monedas = new Set(docs.map((d) => d.moneda));
        if (monedas.size > 1) {
            mostrarAlerta({
                titulo: 'Monedas mixtas',
                texto: 'Selecciona documentos de una sola moneda (PEN o USD) por cada cobro.',
                icono: 'warning',
            });
            return;
        }
        const moneda = docs[0].moneda || 'PEN';
        const cuentasMoneda = cuentas.filter((c) => c.moneda === moneda);
        if (!cuentasMoneda.length) {
            mostrarAlerta({
                titulo: `Sin cuenta en ${moneda}`,
                texto: `Crea primero una caja o cuenta bancaria activa en ${moneda}.`,
                icono: 'warning',
            });
            return;
        }

        if (selectCuenta) {
            selectCuenta.innerHTML = cuentasMoneda.map((c) =>
                `<option value="${Number(c.id)}">${escapeHtml(c.nombre)} (${escapeHtml(c.moneda)} ${Number(c.saldo_actual).toFixed(2)})</option>`
            ).join('');
            const principal = cuentasMoneda.find((c) => Number(c.es_principal) === 1);
            if (principal) {
                selectCuenta.value = String(principal.id);
            }
            sincronizarMetodosCuentaCxc();
        }

        const idempInput = document.getElementById('cxc_idempotency_key');
        if (idempInput) {
            idempInput.value = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : `cxc-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        }

        if (inputFecha) inputFecha.value = ahoraLocalDatetime();
        if (inputNumOp) inputNumOp.value = '';
        if (inputObs) inputObs.value = '';
        const voucherEl = document.getElementById('cxc_voucher');
        if (voucherEl) {
            voucherEl.value = '';
            voucherEl.classList.remove('is-invalid');
        }
        sincronizarVoucherCxc();

        docsBody.innerHTML = docs.map((d) => {
            const saldo = Number(d.saldo_pendiente || 0).toFixed(2);
            return `
                <tr data-doc-id="${Number(d.id)}">
                    <td class="erp-mono fw-semibold">${escapeHtml(d.codigo_venta)}</td>
                    <td class="small" title="${escapeHtml(d.tercero_nombre || '')}">${escapeHtml(abreviarRazonSocial(d.tercero_nombre) || '—')}</td>
                    <td class="text-end erp-mono">${formatCurrency(saldo, moneda)}</td>
                    <td>
                        <input type="number" step="0.01" min="0.01" max="${saldo}" class="form-control form-control-sm erp-mono text-end inp-monto-cxc" value="${saldo}" onfocus="this.select()" required>
                    </td>
                </tr>
            `;
        }).join('');

        recalcularTotalModal(moneda);
        modal?.show();
    }

    docsBody?.addEventListener('input', () => {
        const moneda = cuentas.find((c) => String(c.id) === selectCuenta?.value)?.moneda || 'PEN';
        recalcularTotalModal(moneda);
    });

    function recalcularTotalModal(moneda) {
        let total = 0;
        docsBody?.querySelectorAll('.inp-monto-cxc').forEach((inp) => {
            total += Number(inp.value || 0);
        });
        if (modalTotalEl) modalTotalEl.textContent = formatCurrency(total, moneda);
    }

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const voucherInput = document.getElementById('cxc_voucher');
        voucherInput?.classList.remove('is-invalid');
        const metodoSel = String(selectMetodo?.value || 'EFECTIVO').toUpperCase();
        const fileVoucher = voucherInput?.files?.[0] || null;
        if (metodoSel !== 'EFECTIVO' && !fileVoucher) {
            voucherInput?.classList.add('is-invalid');
            const fb = voucherInput?.parentElement?.querySelector('.invalid-feedback');
            if (fb) fb.textContent = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            mostrarToast({ mensaje: 'Adjunta el voucher para este método de pago.', tipo: 'advertencia' });
            return;
        }
        if (fileVoucher && fileVoucher.size > 4 * 1024 * 1024) {
            voucherInput?.classList.add('is-invalid');
            const fb = voucherInput?.parentElement?.querySelector('.invalid-feedback');
            if (fb) fb.textContent = 'El voucher supera el tamaño máximo de 4 MB.';
            return;
        }

        const aplicaciones = [];
        docsBody?.querySelectorAll('tr[data-doc-id]').forEach((tr) => {
            const monto = Number(tr.querySelector('.inp-monto-cxc')?.value || 0);
            if (monto > 0) {
                aplicaciones.push({ documento_id: Number(tr.dataset.docId), monto });
            }
        });

        const fd = new FormData(form);
        fd.append('aplicaciones', JSON.stringify(aplicaciones));
        if (btnConfirmar) btnConfirmar.disabled = true;

        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/cxc/cobrar`, { method: 'POST', body: fd });
            if (!res.success) {
                await mostrarAlerta({
                    titulo: 'No se pudo registrar el cobro',
                    texto: res.message || '',
                    icono: 'error',
                });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Cobro registrado correctamente.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        } finally {
            if (btnConfirmar) btnConfirmar.disabled = false;
        }
    });

    tableCtrl.reload();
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
