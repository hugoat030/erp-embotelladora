/**
 * Módulo Tesorería — Cuentas por Cobrar (Ventas).
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi } from '../core/formatters.js';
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

    const kpiPen = document.getElementById('kpiCxcPen');
    const kpiUsd = document.getElementById('kpiCxcUsd');
    const kpiVencido = document.getElementById('kpiCxcVencido');
    const btnMulti = document.getElementById('btnCobrarSeleccionados');
    const selCountEl = document.getElementById('cxcSelCount');
    const checkAll = document.getElementById('cxcCheckAll');
    const filterCliente = document.getElementById('cxcFilterCliente');

    const modalEl = document.getElementById('modalCobroCxc');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formCobroCxc');
    const selectCuenta = document.getElementById('cxc_cuenta_id');
    const docsBody = document.getElementById('cxcModalDocsBody');
    const modalTotalEl = document.getElementById('cxcModalTotal');
    const btnConfirmar = document.getElementById('btnConfirmarCobro');

    const clienteFilter = filterCliente ? createRemoteSelect(filterCliente, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Todos los clientes',
        wrapperClass: 'erp-ts-filter-wide',
        onChange: () => tableCtrl.reload(),
    }) : null;

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/cxc/listar`,
        tbody: document.getElementById('cxcTableBody'),
        tableWrapper: document.getElementById('cxcTableWrapper'),
        stateContainer: document.getElementById('cxcTableState'),
        summaryEl: document.getElementById('cxcSummary'),
        paginationEl: document.getElementById('cxcPagination'),
        perPageSelect: document.getElementById('cxcPerPage'),
        searchInput: document.getElementById('cxcSearch'),
        filters: {
            tercero_id: filterCliente,
            estado_pago: document.getElementById('cxcFilterEstado'),
        },
        clearBtn: document.getElementById('btnLimpiarCxc'),
        colSpan: 9,
        onDataLoaded: (data) => {
            cacheRows.clear();
            seleccion.clear();
            actualizarBtnMulti();
            if (checkAll) checkAll.checked = false;

            const kpis = data?.kpis || {};
            if (kpiPen) kpiPen.textContent = formatCurrency(kpis.por_cobrar_pen ?? 0, 'PEN');
            if (kpiUsd) kpiUsd.textContent = formatCurrency(kpis.por_cobrar_usd ?? 0, 'USD');
            if (kpiVencido) kpiVencido.textContent = formatCurrency(kpis.vencido_pen ?? 0, 'PEN');
        },
        renderRow: (v) => {
            cacheRows.set(Number(v.id), v);
            const tr = document.createElement('tr');
            const saldo = Number(v.saldo_pendiente || 0);
            const pendiente = saldo > 0 && v.estado_pago !== 'PAGADO';
            const comp = [v.serie_comprobante, v.numero_comprobante].filter(Boolean).join('-') || v.tipo_comprobante;
            const diasVenc = Number(v.dias_vencido || 0);

            const badgePago = v.estado_pago === 'PAGADO'
                ? `<span class="erp-badge-success">PAGADO</span>`
                : (v.estado_pago === 'PARCIAL'
                    ? `<span class="erp-badge-warning">PARCIAL</span>`
                    : `<span class="erp-badge-danger">PENDIENTE</span>`);

            const vencBadge = diasVenc > 0
                ? `<span class="badge bg-danger-subtle text-danger ms-1">Vencido ${diasVenc}d</span>`
                : '';

            const chk = (perms.cobrar && pendiente)
                ? `<input type="checkbox" class="form-check-input chk-cxc" value="${v.id}">`
                : '';

            const btnCobrar = (perms.cobrar && pendiente)
                ? `<button type="button" class="btn btn-sm btn-outline-success btn-cobrar-uno" data-id="${v.id}">${renderIcon('moneda', 'me-1')}Cobrar</button>`
                : '';

            tr.innerHTML = `
                <td>${chk}</td>
                <td>
                    <div class="erp-mono fw-semibold">${escapeHtml(v.codigo_venta)}</div>
                    <div class="small text-secondary">${escapeHtml(comp)}</div>
                </td>
                <td class="small">
                    <div class="fw-semibold">${escapeHtml(v.tercero_nombre || '—')}</div>
                    ${(v.tercero_tipo_doc === 'SIN_DOC' || Number(v.tercero_sin_doc) === 1)
                        ? `<div class="mt-1"><span class="badge erp-badge-warning me-1">Sin RUC/DNI</span><span class="erp-mono text-secondary">${escapeHtml(v.tercero_codigo_interno || v.tercero_documento || '')}</span></div>
                           ${(v.tercero_telefono || v.tercero_direccion) ? `<div class="text-muted">${escapeHtml([v.tercero_telefono, v.tercero_direccion].filter(Boolean).join(' · '))}</div>` : ''}`
                        : `<div class="erp-mono text-secondary">${escapeHtml(v.tercero_documento || '')}</div>`}
                </td>
                <td class="small">
                    <div>${escapeHtml(formatDateUi(v.fecha_emision))}</div>
                    <div class="text-secondary">${v.fecha_vencimiento ? escapeHtml(formatDateUi(v.fecha_vencimiento)) : '—'}${vencBadge}</div>
                </td>
                <td class="text-end erp-mono">${formatCurrency(v.total, v.moneda)}</td>
                <td class="text-end erp-mono text-success">${formatCurrency(v.monto_pagado, v.moneda)}</td>
                <td class="text-end erp-mono fw-bold text-danger">${formatCurrency(saldo, v.moneda)}</td>
                <td class="text-center">${badgePago}</td>
                <td class="text-end">${btnCobrar}</td>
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
            mostrarAlerta('warning', 'Monedas mixtas', 'Selecciona documentos de una sola moneda (PEN o USD) por cada cobro.');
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
                    <td class="erp-mono fw-semibold">${escapeHtml(d.codigo_venta)}</td>
                    <td class="small">${escapeHtml(d.tercero_nombre || '')}</td>
                    <td class="text-end erp-mono">${formatCurrency(saldo, moneda)}</td>
                    <td>
                        <input type="number" step="0.01" min="0.01" max="${saldo}" class="form-control form-control-sm erp-mono text-end inp-monto-cxc" value="${saldo}" required>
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
                mostrarAlerta('error', 'No se pudo registrar el cobro', res.message || '');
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

    document.getElementById('btnLimpiarCxc')?.addEventListener('click', () => {
        clienteFilter?.clear(true);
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
