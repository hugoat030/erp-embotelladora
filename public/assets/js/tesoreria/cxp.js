/**
 * Módulo Tesorería — Cuentas por Pagar (Compras).
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesCxpApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cuentas = parseJsonSafe(rootEl.dataset.cuentas, []);
    const cacheRows = new Map();
    const seleccion = new Set();

    const kpiPen = document.getElementById('kpiCxpPen');
    const kpiUsd = document.getElementById('kpiCxpUsd');
    const kpiVencido = document.getElementById('kpiCxpVencido');
    const btnMulti = document.getElementById('btnPagarSeleccionados');
    const selCountEl = document.getElementById('cxpSelCount');
    const checkAll = document.getElementById('cxpCheckAll');
    const filterProveedor = document.getElementById('cxpFilterProveedor');

    const modalEl = document.getElementById('modalPagoCxp');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formPagoCxp');
    const selectCuenta = document.getElementById('cxp_cuenta_id');
    const selectMetodo = document.getElementById('cxp_metodo');
    const inputVoucher = document.getElementById('cxp_voucher');
    const voucherReqEl = document.getElementById('cxp_voucher_req');
    const docsBody = document.getElementById('cxpModalDocsBody');
    const modalTotalEl = document.getElementById('cxpModalTotal');
    const btnConfirmar = document.getElementById('btnConfirmarPago');

    function sincronizarVoucherCxp() {
        const obligatorio = String(selectMetodo?.value || 'EFECTIVO').toUpperCase() !== 'EFECTIVO';
        if (inputVoucher) inputVoucher.required = obligatorio;
        if (voucherReqEl) {
            voucherReqEl.textContent = obligatorio ? '(obligatorio *)' : '(opcional)';
            voucherReqEl.className = obligatorio ? 'text-danger fw-semibold' : 'text-secondary fw-normal';
        }
    }
    selectMetodo?.addEventListener('change', sincronizarVoucherCxp);

    const proveedorFilter = filterProveedor ? createRemoteSelect(filterProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Todos los proveedores',
        wrapperClass: 'erp-ts-filter-wide',
    }) : null;

    const filterEstado = document.getElementById('cxpFilterEstado');

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/cxp/listar`,
        tbody: document.getElementById('cxpTableBody'),
        tableWrapper: document.getElementById('cxpTableWrapper'),
        stateEl: document.getElementById('cxpTableState'),
        summaryEl: document.getElementById('cxpSummary'),
        paginationEl: document.getElementById('cxpPagination'),
        perPageSelect: document.getElementById('cxpPerPage'),
        searchInput: document.getElementById('cxpSearch'),
        extraFilters: [
            { name: 'tercero_id', element: filterProveedor },
            { name: 'estado_pago', element: filterEstado },
        ],
        clearFiltersBtn: document.getElementById('btnLimpiarCxp'),
        onLoaded: ({ items, data }) => {
            cacheRows.clear();
            (items || []).forEach((c) => cacheRows.set(Number(c.id), c));
            seleccion.clear();
            actualizarBtnMulti();
            if (checkAll) checkAll.checked = false;

            const kpis = data?.kpis || {};
            if (kpiPen) kpiPen.textContent = formatCurrency(kpis.por_pagar_pen ?? 0, 'PEN');
            if (kpiUsd) kpiUsd.textContent = formatCurrency(kpis.por_pagar_usd ?? 0, 'USD');
            if (kpiVencido) kpiVencido.textContent = formatCurrency(kpis.vencido_pen ?? 0, 'PEN');
        },
        renderRow: (c) => {
            const saldo = Number(c.saldo_pendiente || 0);
            const pendiente = saldo > 0 && c.estado_pago !== 'PAGADO';
            const comp = [c.serie_comprobante, c.numero_comprobante].filter(Boolean).join('-') || c.tipo_comprobante || '—';
            const diasVenc = Number(c.dias_vencido || 0);

            const badgePago = c.estado_pago === 'PAGADO'
                ? `<span class="erp-badge-success">PAGADO</span>`
                : (c.estado_pago === 'PARCIAL'
                    ? `<span class="erp-badge-warning">PARCIAL</span>`
                    : `<span class="erp-badge-danger">PENDIENTE</span>`);

            const vencBadge = diasVenc > 0
                ? `<span class="badge bg-danger-subtle text-danger ms-1">Vencido ${diasVenc}d</span>`
                : '';

            const chk = (perms.pagar && pendiente)
                ? `<input type="checkbox" class="form-check-input chk-cxp" value="${Number(c.id)}">`
                : '';

            const btnPagar = (perms.pagar && pendiente)
                ? `<button type="button" class="btn btn-sm btn-outline-primary btn-pagar-uno" data-id="${Number(c.id)}">${renderIcon('moneda', 'me-1')}Pagar</button>`
                : '';

            return `
                <tr>
                    <td>${chk}</td>
                    <td>
                        <div class="erp-mono fw-semibold">${escapeHtml(c.codigo_compra)}</div>
                        <div class="small text-secondary">${escapeHtml(comp)}</div>
                    </td>
                    <td class="small">
                        <div class="fw-semibold">${escapeHtml(c.tercero_nombre || '—')}</div>
                        <div class="erp-mono text-secondary">${escapeHtml(c.tercero_documento || '')}</div>
                    </td>
                    <td class="small">
                        <div>${escapeHtml(formatDateUi(c.fecha_emision))}</div>
                        <div class="text-secondary">${c.fecha_vencimiento ? escapeHtml(formatDateUi(c.fecha_vencimiento)) : '—'}${vencBadge}</div>
                    </td>
                    <td class="text-end erp-mono">${formatCurrency(c.total, c.moneda)}</td>
                    <td class="text-end erp-mono text-success">${formatCurrency(c.monto_pagado, c.moneda)}</td>
                    <td class="text-end erp-mono fw-bold text-danger">${formatCurrency(saldo, c.moneda)}</td>
                    <td class="text-center">${badgePago}</td>
                    <td class="text-end">${btnPagar}</td>
                </tr>
            `;
        },
    });

    function actualizarBtnMulti() {
        if (!btnMulti || !selCountEl) return;
        selCountEl.textContent = String(seleccion.size);
        btnMulti.classList.toggle('d-none', seleccion.size === 0);
    }

    checkAll?.addEventListener('change', () => {
        document.querySelectorAll('.chk-cxp').forEach((chk) => {
            chk.checked = checkAll.checked;
            const id = Number(chk.value);
            if (checkAll.checked) seleccion.add(id);
            else seleccion.delete(id);
        });
        actualizarBtnMulti();
    });

    document.getElementById('cxpTableBody')?.addEventListener('change', (e) => {
        const chk = e.target.closest('.chk-cxp');
        if (!chk) return;
        const id = Number(chk.value);
        if (chk.checked) seleccion.add(id);
        else seleccion.delete(id);
        actualizarBtnMulti();
    });

    document.getElementById('cxpTableBody')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-pagar-uno');
        if (!btn) return;
        const doc = cacheRows.get(Number(btn.dataset.id));
        if (doc) abrirModalPago([doc]);
    });

    btnMulti?.addEventListener('click', () => {
        const docs = Array.from(seleccion).map((id) => cacheRows.get(id)).filter(Boolean);
        if (docs.length) abrirModalPago(docs);
    });

    function abrirModalPago(docs) {
        const monedas = new Set(docs.map((d) => d.moneda));
        if (monedas.size > 1) {
            mostrarAlerta({
                titulo: 'Monedas mixtas',
                texto: 'Selecciona documentos de una sola moneda (PEN o USD) por cada pago.',
                icono: 'warning',
            });
            return;
        }
        const moneda = docs[0].moneda || 'PEN';
        const cuentasMoneda = cuentas.filter((c) => c.moneda === moneda);
        if (!cuentasMoneda.length) {
            mostrarAlerta({
                titulo: 'Sin cuenta en ' + moneda,
                texto: `Crea primero una caja o cuenta bancaria activa en ${moneda}.`,
                icono: 'warning',
            });
            return;
        }

        selectCuenta.innerHTML = cuentasMoneda.map((c) =>
            `<option value="${c.id}">${escapeHtml(c.nombre)} (${escapeHtml(c.moneda)} ${Number(c.saldo_actual).toFixed(2)})</option>`
        ).join('');

        docsBody.innerHTML = docs.map((d) => {
            const saldo = Number(d.saldo_pendiente || 0).toFixed(2);
            return `
                <tr data-doc-id="${d.id}">
                    <td class="erp-mono fw-semibold">${escapeHtml(d.codigo_compra)}</td>
                    <td class="small">${escapeHtml(d.tercero_nombre || '')}</td>
                    <td class="text-end erp-mono">${formatCurrency(saldo, moneda)}</td>
                    <td>
                        <input type="number" step="0.01" min="0.01" max="${saldo}" class="form-control form-control-sm erp-mono text-end inp-monto-cxp" value="${saldo}" required>
                    </td>
                </tr>
            `;
        }).join('');

        const idempInput = document.getElementById('cxp_idempotency_key');
        if (idempInput) {
            idempInput.value = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : `cxp-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        }

        if (inputVoucher) {
            inputVoucher.value = '';
            inputVoucher.classList.remove('is-invalid');
        }
        sincronizarVoucherCxp();

        recalcularTotalModal(moneda);
        modal?.show();
    }

    docsBody?.addEventListener('input', () => {
        const moneda = cuentas.find((c) => String(c.id) === selectCuenta?.value)?.moneda || 'PEN';
        recalcularTotalModal(moneda);
    });

    function recalcularTotalModal(moneda) {
        let total = 0;
        docsBody?.querySelectorAll('.inp-monto-cxp').forEach((inp) => {
            total += Number(inp.value || 0);
        });
        if (modalTotalEl) modalTotalEl.textContent = formatCurrency(total, moneda);
    }

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        inputVoucher?.classList.remove('is-invalid');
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

        const aplicaciones = [];
        docsBody?.querySelectorAll('tr[data-doc-id]').forEach((tr) => {
            const monto = Number(tr.querySelector('.inp-monto-cxp')?.value || 0);
            if (monto > 0) {
                aplicaciones.push({ documento_id: Number(tr.dataset.docId), monto });
            }
        });

        const fd = new FormData(form);
        fd.append('aplicaciones', JSON.stringify(aplicaciones));
        if (btnConfirmar) btnConfirmar.disabled = true;

        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/cxp/pagar`, { method: 'POST', body: fd });
            if (!res.success) {
                mostrarAlerta({
                    titulo: 'No se pudo registrar el pago',
                    texto: res.message || '',
                    icono: 'error',
                });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Pago registrado correctamente.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            mostrarAlerta({
                titulo: 'Error',
                texto: err.message || '',
                icono: 'error',
            });
        } finally {
            if (btnConfirmar) btnConfirmar.disabled = false;
        }
    });

    document.getElementById('btnLimpiarCxp')?.addEventListener('click', () => {
        proveedorFilter?.clear(true);
    });

    tableCtrl.reload();
}

function formatCurrency(val, moneda = 'PEN') {
    const num = Number(val || 0);
    const prefix = moneda === 'USD' ? 'US$ ' : 'S/ ';
    return prefix + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function parseJsonSafe(raw, fallback) {
    try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
}
