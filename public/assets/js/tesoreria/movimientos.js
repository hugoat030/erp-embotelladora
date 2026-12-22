/**
 * Módulo Tesorería — Movimientos de Caja y Bancos.
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesMovApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const conceptos = parseJsonSafe(rootEl.dataset.conceptos, []);

    const kpiIngresos = document.getElementById('kpiMovIngresos');
    const kpiEgresos = document.getElementById('kpiMovEgresos');
    const kpiNeto = document.getElementById('kpiMovNeto');

    const modalEl = document.getElementById('modalMovimiento');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formMovimiento');
    const btnNuevo = document.getElementById('btnNuevoMovimiento');
    const btnGuardar = document.getElementById('btnGuardarMovimiento');

    const selectTipo = document.getElementById('mov_tipo');
    const selectCuenta = document.getElementById('mov_cuenta_id');
    const destGroup = document.getElementById('movCuentaDestinoGroup');
    const conceptoGroup = document.getElementById('movConceptoGroup');
    const selectConcepto = document.getElementById('mov_concepto_id');
    const selectTercero = document.getElementById('mov_tercero_id');

    const modalDetEl = document.getElementById('modalMovimientoDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detBody = document.getElementById('movDetalleBody');

    const terceroSelectCtrl = selectTercero ? createRemoteSelect(selectTercero, {
        endpoint: `${baseUrl}/directorio/terceros/buscar`,
        placeholder: 'Buscar tercero (opcional)...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
    }) : null;

    function poblarConceptos() {
        if (!selectConcepto) return;
        const tipo = selectTipo?.value || 'INGRESO';
        const isTransf = tipo === 'TRANSFERENCIA_INTERNA';
        destGroup?.classList.toggle('d-none', !isTransf);
        conceptoGroup?.classList.toggle('d-none', isTransf);

        if (isTransf) return;

        const filtrados = conceptos.filter((c) => c.tipo_flujo === 'AMBOS' || c.tipo_flujo === tipo);
        selectConcepto.innerHTML = '<option value="">Selecciona concepto...</option>' +
            filtrados.map((c) => `<option value="${c.id}">${escapeHtml(c.nombre)}</option>`).join('');
    }

    selectTipo?.addEventListener('change', poblarConceptos);
    poblarConceptos();

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/movimientos/listar`,
        tbody: document.getElementById('movTableBody'),
        tableWrapper: document.getElementById('movTableWrapper'),
        stateContainer: document.getElementById('movTableState'),
        summaryEl: document.getElementById('movSummary'),
        paginationEl: document.getElementById('movPagination'),
        perPageSelect: document.getElementById('movPerPage'),
        searchInput: document.getElementById('movSearch'),
        filters: {
            cuenta_id: document.getElementById('movFilterCuenta'),
            tipo_movimiento: document.getElementById('movFilterTipo'),
            estado: document.getElementById('movFilterEstado'),
            fecha_desde: document.getElementById('movFilterDesde'),
            fecha_hasta: document.getElementById('movFilterHasta'),
        },
        clearBtn: document.getElementById('btnLimpiarMov'),
        colSpan: 9,
        onDataLoaded: (data) => {
            const res = data?.resumen || {};
            const ing = Number(res.ingresos_pen || 0);
            const egr = Number(res.egresos_pen || 0);
            if (kpiIngresos) kpiIngresos.textContent = formatCurrency(ing, 'PEN');
            if (kpiEgresos) kpiEgresos.textContent = formatCurrency(egr, 'PEN');
            if (kpiNeto) kpiNeto.textContent = formatCurrency(ing - egr, 'PEN');
        },
        renderRow: (m) => {
            const tr = document.createElement('tr');
            const esAnulado = m.estado === 'ANULADO';
            const tipoBadge = m.tipo_movimiento === 'INGRESO'
                ? `<span class="erp-badge-success">${renderIcon('entrada', 'me-1')}INGRESO</span>`
                : (m.tipo_movimiento === 'EGRESO'
                    ? `<span class="erp-badge-danger">${renderIcon('salida', 'me-1')}EGRESO</span>`
                    : `<span class="erp-badge-info">${renderIcon('transferencia', 'me-1')}TRANSF.</span>`);

            const estadoBadge = esAnulado
                ? `<span class="erp-badge-danger">ANULADO</span>`
                : `<span class="erp-badge-success">CONFIRMADO</span>`;

            const cuentaTxt = m.tipo_movimiento === 'TRANSFERENCIA_INTERNA'
                ? `${escapeHtml(m.cuenta_nombre)} → ${escapeHtml(m.cuenta_destino_nombre || '')}`
                : escapeHtml(m.cuenta_nombre);

            const signo = m.tipo_movimiento === 'INGRESO' ? '+' : (m.tipo_movimiento === 'EGRESO' ? '-' : '');
            const montoCls = m.tipo_movimiento === 'INGRESO' ? 'text-success' : (m.tipo_movimiento === 'EGRESO' ? 'text-danger' : 'text-info');

            const btns = [
                `<button type="button" class="btn btn-sm btn-outline-secondary btn-ver-mov" data-id="${m.id}" title="Ver detalle">${renderIcon('ver')}</button>`,
            ];
            if (perms.anular && !esAnulado) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-anular-mov" data-id="${m.id}" data-codigo="${escapeHtml(m.codigo_movimiento)}" title="Anular">${renderIcon('anular')}</button>`);
            }

            tr.innerHTML = `
                <td class="erp-mono fw-semibold">${escapeHtml(m.codigo_movimiento)}</td>
                <td class="small">${escapeHtml(formatDateUi(m.fecha_movimiento))}</td>
                <td>${tipoBadge}</td>
                <td class="small">${cuentaTxt}</td>
                <td class="small">
                    <div class="fw-semibold">${escapeHtml(m.concepto_nombre || '')}</div>
                    <div class="text-secondary">${escapeHtml(m.tercero_nombre || '—')}</div>
                </td>
                <td class="small">
                    <span>${escapeHtml(m.metodo_pago)}</span>
                    ${m.numero_operacion ? `<div class="erp-mono text-secondary">${escapeHtml(m.numero_operacion)}</div>` : ''}
                </td>
                <td class="text-end erp-mono fw-bold ${esAnulado ? 'text-decoration-line-through text-muted' : montoCls}">
                    ${signo}${formatCurrency(m.monto, m.moneda)}
                </td>
                <td class="text-center">${estadoBadge}</td>
                <td class="text-end"><div class="btn-group btn-group-sm">${btns.join('')}</div></td>
            `;
            return tr;
        },
    });

    btnNuevo?.addEventListener('click', () => {
        form?.reset();
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        terceroSelectCtrl?.clear(true);
        poblarConceptos();
        modal?.show();
    });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        const fd = new FormData(form);
        if (btnGuardar) btnGuardar.disabled = true;

        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/movimientos/crear`, { method: 'POST', body: fd });
            if (!res.success) {
                Object.entries(res.errors || {}).forEach(([field, msg]) => {
                    const input = form.querySelector(`[name="${field}"]`);
                    if (input) {
                        input.classList.add('is-invalid');
                        const fb = input.parentElement?.querySelector('.invalid-feedback');
                        if (fb) fb.textContent = String(msg);
                    }
                });
                mostrarToast('error', res.message || 'No se pudo registrar el movimiento.');
                return;
            }
            modal?.hide();
            mostrarToast('success', res.message);
            tableCtrl.reload();
        } catch (err) {
            mostrarAlerta('error', 'Error', err.message || '');
        } finally {
            if (btnGuardar) btnGuardar.disabled = false;
        }
    });

    document.getElementById('movTableBody')?.addEventListener('click', async (e) => {
        const btnVer = e.target.closest('.btn-ver-mov');
        if (btnVer) {
            await verDetalle(Number(btnVer.dataset.id));
            return;
        }
        const btnAnular = e.target.closest('.btn-anular-mov');
        if (btnAnular) {
            await anularMovimiento(Number(btnAnular.dataset.id), String(btnAnular.dataset.codigo || ''));
        }
    });

    async function verDetalle(id) {
        const res = await apiFetch(`${baseUrl}/tesoreria/movimientos/detalle?id=${id}`);
        if (!res.success || !res.data?.movimiento) {
            mostrarAlerta('error', 'Error', res.message || 'No se pudo cargar el detalle.');
            return;
        }
        const m = res.data.movimiento;
        const apls = res.data.aplicaciones || [];
        const aplHtml = apls.length
            ? `<h6 class="fw-bold mt-3 mb-2">Documentos Aplicados</h6>
               <table class="table table-sm border mb-0">
                 <thead><tr><th>Tipo</th><th>Código</th><th>Comprobante</th><th class="text-end">Monto Aplicado</th></tr></thead>
                 <tbody>${apls.map((a) => `
                    <tr>
                      <td>${escapeHtml(a.documento_tipo)}</td>
                      <td class="erp-mono">${escapeHtml(a.documento_codigo)}</td>
                      <td class="erp-mono">${escapeHtml(a.comprobante || '—')}</td>
                      <td class="text-end erp-mono fw-semibold">${formatCurrency(a.monto_aplicado, m.moneda)}</td>
                    </tr>`).join('')}
                 </tbody>
               </table>`
            : '';

        detBody.innerHTML = `
            <div class="row g-2 small">
                <div class="col-md-4"><strong>Código:</strong> <span class="erp-mono">${escapeHtml(m.codigo_movimiento)}</span></div>
                <div class="col-md-4"><strong>Fecha:</strong> ${escapeHtml(formatDateUi(m.fecha_movimiento))}</div>
                <div class="col-md-4"><strong>Estado:</strong> ${escapeHtml(m.estado)}</div>
                <div class="col-md-6"><strong>Cuenta:</strong> ${escapeHtml(m.cuenta_nombre)}</div>
                <div class="col-md-6"><strong>Monto:</strong> <span class="erp-mono fw-bold">${formatCurrency(m.monto, m.moneda)}</span></div>
                <div class="col-md-6"><strong>Concepto:</strong> ${escapeHtml(m.concepto_nombre || '—')}</div>
                <div class="col-md-6"><strong>Tercero:</strong> ${escapeHtml(m.tercero_nombre || '—')}</div>
                <div class="col-md-6"><strong>Método:</strong> ${escapeHtml(m.metodo_pago)} ${m.numero_operacion ? `(${escapeHtml(m.numero_operacion)})` : ''}</div>
                <div class="col-md-6"><strong>Origen / Usuario:</strong> ${escapeHtml(m.origen)} · ${escapeHtml(m.creado_por_usuario || '')}</div>
                <div class="col-12"><strong>Observaciones:</strong> ${escapeHtml(m.observaciones || '—')}</div>
                ${m.estado === 'ANULADO' ? `<div class="col-12 text-danger"><strong>Motivo anulación:</strong> ${escapeHtml(m.motivo_anulacion || '')}</div>` : ''}
            </div>
            ${aplHtml}
        `;
        modalDet?.show();
    }

    async function anularMovimiento(id, codigo) {
        const result = await window.Swal.fire({
            title: `Anular ${codigo}`,
            text: 'Se revertirá el saldo de la cuenta y el estado de pago de los documentos aplicados.',
            input: 'text',
            inputLabel: 'Motivo de anulación (obligatorio)',
            inputPlaceholder: 'Ej. Error de digitación / Voucher rechazado',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#b91c1c',
            inputValidator: (val) => (!val || val.trim().length < 5 ? 'Ingresa al menos 5 caracteres.' : null),
        });
        if (!result.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', String(id));
        fd.append('motivo', String(result.value).trim());

        const res = await apiFetch(`${baseUrl}/tesoreria/movimientos/anular`, { method: 'POST', body: fd });
        if (res.success) {
            mostrarToast('success', res.message);
            tableCtrl.reload();
        } else {
            mostrarAlerta('error', 'No se pudo anular', res.message || '');
        }
    }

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
