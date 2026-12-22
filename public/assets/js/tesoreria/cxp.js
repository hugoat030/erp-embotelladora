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
    const docsBody = document.getElementById('cxpModalDocsBody');
    const modalTotalEl = document.getElementById('cxpModalTotal');
    const btnConfirmar = document.getElementById('btnConfirmarPago');

    const proveedorFilter = filterProveedor ? createRemoteSelect(filterProveedor, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
        placeholder: 'Todos los proveedores',
        wrapperClass: 'erp-ts-filter-wide',
        onChange: () => tableCtrl.reload(),
    }) : null;

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/cxp/listar`,
        tbody: document.getElementById('cxpTableBody'),
        tableWrapper: document.getElementById('cxpTableWrapper'),
        stateContainer: document.getElementById('cxpTableState'),
        summaryEl: document.getElementById('cxpSummary'),
        paginationEl: document.getElementById('cxpPagination'),
        perPageSelect: document.getElementById('cxpPerPage'),
        searchInput: document.getElementById('cxpSearch'),
        filters: {
            tercero_id: filterProveedor,
            estado_pago: document.getElementById('cxpFilterEstado'),
        },
        clearBtn: document.getElementById('btnLimpiarCxp'),
        colSpan: 9,
        onDataLoaded: (data) => {
            cacheRows.clear();
            seleccion.clear();
            actualizarBtnMulti();
            if (checkAll) checkAll.checked = false;

            const kpis = data?.kpis || {};
            if (kpiPen) kpiPen.textContent = formatCurrency(kpis.por_pagar_pen ?? 0, 'PEN');
            if (kpiUsd) kpiUsd.textContent = formatCurrency(kpis.por_pagar_usd ?? 0, 'USD');
            if (kpiVencido) kpiVencido.textContent = formatCurrency(kpis.vencido_pen ?? 0, 'PEN');
        },
        renderRow: (c) => {
            cacheRows.set(Number(c.id), c);
            const tr = document.createElement('tr');
            const saldo = Number(c.saldo_pendiente || 0);
            const pendiente = saldo > 0 && c.estado_pago !== 'PAGADO';
            const comp = [c.serie_comprobante, c.numero_comprobante].filter(Boolean).join('-') || c.tipo_comprobante;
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
                ? `<input type="checkbox" class="form-check-input chk-cxp" value="${c.id}">`
                : '';

            const btnPagar = (perms.pagar && pendiente)
                ? `<button type="button" class="btn btn-sm btn-outline-primary btn-pagar-uno" data-id="${c.id}">${renderIcon('moneda', 'me-1')}Pagar</button>`
                : '';

            tr.innerHTML = `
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
            `;
            return tr;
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
            mostrarAlerta('warning', 'Monedas mixtas', 'Selecciona documentos de una sola moneda (PEN o USD) por cada pago.');
            return;
        }
        const moneda = docs[0].moneda || 'PEN';
        const cuentasMoneda = cuentas.filter((c) => c.moneda === moneda);
        if (!cuentasMoneda.length) {
            mostrarAlerta('warning', 'Sin cuenta en ' + moneda, `Crea primero una caja o cuenta bancaria activa en ${moneda}.`);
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
                mostrarAlerta('error', 'No se pudo registrar el pago', res.message || '');
                return;
            }
            modal?.hide();
            mostrarToast('success', res.message);
            tableCtrl.reload();
        } catch (err) {
            mostrarAlerta('error', 'Error', err.message || '');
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
