/**
 * Módulo Tesorería — Movimientos de Caja y Bancos.
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial, formatDateUi } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesMovApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cuentas = parseJsonSafe(rootEl.dataset.cuentas, []);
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
    const selectCuentaDestino = document.getElementById('mov_cuenta_destino_id');
    const selectMetodo = document.getElementById('mov_metodo_pago');
    const destGroup = document.getElementById('movCuentaDestinoGroup');
    const conceptoGroup = document.getElementById('movConceptoGroup');
    const selectConcepto = document.getElementById('mov_concepto_id');
    const selectTercero = document.getElementById('mov_tercero_id');
    const inputFecha = document.getElementById('mov_fecha');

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

    function resolverMetodosCuentaMov(cta) {
        if (!cta) return [];
        const raw = Array.isArray(cta.metodos_pago_permitidos) ? cta.metodos_pago_permitidos : [];
        const validos = raw
            .map((m) => String(m || '').toUpperCase())
            .filter((m, idx, arr) => Boolean(METODO_PAGO_LABELS[m]) && arr.indexOf(m) === idx);
        if (validos.length > 0) return validos;
        return METODOS_POR_TIPO[String(cta.tipo || '').toUpperCase()] || ['EFECTIVO'];
    }

    function sincronizarCuentaDestinoMovimiento() {
        if (!selectCuentaDestino) return;
        const isTransf = (selectTipo?.value || 'INGRESO') === 'TRANSFERENCIA_INTERNA';
        const origenId = String(selectCuenta?.value || '');

        Array.from(selectCuentaDestino.options).forEach((opt) => {
            if (opt.value === '') return;
            const mismaCuenta = isTransf && origenId !== '' && opt.value === origenId;
            opt.disabled = mismaCuenta;
            opt.hidden = mismaCuenta;
        });

        if (isTransf && origenId !== '' && selectCuentaDestino.value === origenId) {
            selectCuentaDestino.value = '';
        }
    }

    function sincronizarMetodosMovimiento() {
        if (!selectMetodo) return;
        const origenId = String(selectCuenta?.value || '');
        const ctaOrigen = cuentas.find((c) => String(c.id) === origenId) || null;
        if (!ctaOrigen) {
            selectMetodo.innerHTML = '<option value="">Selecciona primero una cuenta...</option>';
            selectMetodo.disabled = true;
            return;
        }

        let permitidos = [...resolverMetodosCuentaMov(ctaOrigen)];
        if ((selectTipo?.value || 'INGRESO') === 'TRANSFERENCIA_INTERNA') {
            const destId = String(selectCuentaDestino?.value || '');
            const ctaDestino = cuentas.find((c) => String(c.id) === destId) || null;
            if (ctaDestino) {
                resolverMetodosCuentaMov(ctaDestino).forEach((cod) => {
                    if (!permitidos.includes(cod)) {
                        permitidos.push(cod);
                    }
                });
            }
        }

        selectMetodo.innerHTML = permitidos
            .map((cod) => `<option value="${cod}">${escapeHtml(METODO_PAGO_LABELS[cod] || cod)}</option>`)
            .join('');
        selectMetodo.disabled = false;
        selectMetodo.value = permitidos[0] || '';
    }

    selectCuenta?.addEventListener('change', () => {
        sincronizarCuentaDestinoMovimiento();
        sincronizarMetodosMovimiento();
        sincronizarVoucherMov();
    });

    selectCuentaDestino?.addEventListener('change', () => {
        if ((selectTipo?.value || 'INGRESO') === 'TRANSFERENCIA_INTERNA') {
            sincronizarMetodosMovimiento();
        }
    });

    const modalDetEl = document.getElementById('modalMovimientoDetalle');
    const modalDet = modalDetEl ? new window.bootstrap.Modal(modalDetEl) : null;
    const detBody = document.getElementById('movDetalleBody');

    const terceroSelectCtrl = selectTercero ? createRemoteSelect(selectTercero, {
        endpoint: `${baseUrl}/directorio/terceros/buscar`,
        placeholder: 'Buscar tercero (opcional)...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
    }) : null;

    modalEl?.addEventListener('show.bs.modal', () => {
        if (inputFecha) inputFecha.value = ahoraLocalDatetime();
    });

    function poblarConceptos() {
        sincronizarCuentaDestinoMovimiento();
        sincronizarMetodosMovimiento();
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
        stateEl: document.getElementById('movTableState'),
        summaryEl: document.getElementById('movSummary'),
        paginationEl: document.getElementById('movPagination'),
        perPageSelect: document.getElementById('movPerPage'),
        searchInput: document.getElementById('movSearch'),
        extraFilters: [
            { name: 'cuenta_id', element: document.getElementById('movFilterCuenta') },
            { name: 'concepto_id', element: document.getElementById('movFilterConcepto') },
            { name: 'tipo_movimiento', element: document.getElementById('movFilterTipo') },
            { name: 'estado', element: document.getElementById('movFilterEstado') },
            { name: 'fecha_desde', element: document.getElementById('movFilterDesde') },
            { name: 'fecha_hasta', element: document.getElementById('movFilterHasta') },
        ],
        clearFiltersBtn: document.getElementById('btnLimpiarMov'),
        onLoaded: ({ data }) => {
            const res = data?.resumen || {};
            const ing = Number(res.ingresos_pen || 0);
            const egr = Number(res.egresos_pen || 0);
            if (kpiIngresos) kpiIngresos.textContent = formatCurrency(ing, 'PEN');
            if (kpiEgresos) kpiEgresos.textContent = formatCurrency(egr, 'PEN');
            if (kpiNeto) kpiNeto.textContent = formatCurrency(ing - egr, 'PEN');
        },
        renderRow: (m) => {
            const esAnulado = m.estado === 'ANULADO';
            const tipoBadge = m.tipo_movimiento === 'INGRESO'
                ? `<span class="erp-badge-success">${renderIcon('entrada', 'me-1')}INGRESO</span>`
                : (m.tipo_movimiento === 'EGRESO'
                    ? `<span class="erp-badge-danger">${renderIcon('salida', 'me-1')}EGRESO</span>`
                    : `<span class="erp-badge-info">${renderIcon('transferencia', 'me-1')}TRANSF.</span>`);

            const estadoBadge = esAnulado
                ? '<span class="erp-badge-danger">ANULADO</span>'
                : '<span class="erp-badge-success">CONFIRMADO</span>';

            const cuentaTxt = m.tipo_movimiento === 'TRANSFERENCIA_INTERNA'
                ? `${escapeHtml(m.cuenta_nombre)} → ${escapeHtml(m.cuenta_destino_nombre || '')}`
                : escapeHtml(m.cuenta_nombre);

            const signo = m.tipo_movimiento === 'INGRESO' ? '+' : (m.tipo_movimiento === 'EGRESO' ? '-' : '');
            const montoCls = m.tipo_movimiento === 'INGRESO' ? 'text-success' : (m.tipo_movimiento === 'EGRESO' ? 'text-danger' : 'text-info');

            const btns = [
                `<button type="button" class="btn btn-sm btn-outline-secondary btn-ver-mov" data-id="${Number(m.id)}" title="Ver detalle">${renderIcon('ver')}</button>`,
            ];
            if (m.voucher_path) {
                btns.push(`<a href="${baseUrl}/tesoreria/movimientos/voucher?id=${Number(m.id)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary" title="Ver voucher">${renderIcon('adjunto') || '<i class="bi bi-paperclip"></i>'}</a>`);
            }
            if (perms.anular && !esAnulado) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-anular-mov" data-id="${Number(m.id)}" data-codigo="${escapeHtml(m.codigo_movimiento)}" title="Anular">${renderIcon('anular')}</button>`);
            }

            const terRaw = String(m.tercero_nombre || '').trim();
            const terVis = abreviarRazonSocial(terRaw) || '—';
            const terTitleAttr = terRaw !== '' && terRaw !== terVis
                ? ` title="${escapeHtml(terRaw)}"`
                : '';

            return `
                <tr>
                    <td class="erp-mono fw-semibold">${escapeHtml(m.codigo_movimiento)}</td>
                    <td class="small">${escapeHtml(formatDateUi(m.fecha_movimiento))}</td>
                    <td>${tipoBadge}</td>
                    <td class="small">${cuentaTxt}</td>
                    <td class="small">
                        <div class="fw-semibold">${escapeHtml(m.concepto_nombre || '')}</div>
                        <div class="text-secondary"${terTitleAttr}>${escapeHtml(terVis)}</div>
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
                </tr>
            `;
        },
    });

    function sincronizarVoucherMov() {
        const metodoEl = document.getElementById('mov_metodo_pago');
        const voucherEl = document.getElementById('mov_voucher');
        const reqEl = document.getElementById('mov_voucher_req');
        const obligatorio = String(metodoEl?.value || 'EFECTIVO').toUpperCase() !== 'EFECTIVO';
        if (voucherEl) voucherEl.required = obligatorio;
        if (reqEl) {
            reqEl.textContent = obligatorio ? '(obligatorio *)' : '(opcional)';
            reqEl.className = obligatorio ? 'text-danger fw-semibold' : 'text-secondary fw-normal';
        }
    }
    document.getElementById('mov_metodo_pago')?.addEventListener('change', sincronizarVoucherMov);

    btnNuevo?.addEventListener('click', () => {
        form?.reset();
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        const idempInput = document.getElementById('mov_idempotency_key');
        if (idempInput) {
            idempInput.value = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : `mov-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        }
        terceroSelectCtrl?.clear(true);
        poblarConceptos();
        sincronizarVoucherMov();
        if (inputFecha) inputFecha.value = ahoraLocalDatetime();
        modal?.show();
    });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        const metodoSel = String(document.getElementById('mov_metodo_pago')?.value || 'EFECTIVO').toUpperCase();
        const voucherInput = document.getElementById('mov_voucher');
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
                mostrarToast({ mensaje: res.message || 'No se pudo registrar el movimiento.', tipo: 'error' });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Movimiento registrado.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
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
            await mostrarAlerta({ titulo: 'Error', texto: res.message || 'No se pudo cargar el detalle.', icono: 'error' });
            return;
        }
        const m = res.data.movimiento;
        const apls = res.data.aplicaciones || [];
        const totalAplicado = apls.reduce((acc, a) => acc + (a.estado === 'ACTIVO' ? Number(a.monto_aplicado || 0) : 0), 0);
        const excedente = Math.max(0, Math.round((Number(m.monto || 0) - totalAplicado) * 100) / 100);
        const aplHtml = apls.length
            ? `<h6 class="fw-bold mt-3 mb-2">Documentos Aplicados</h6>
               <div class="table-responsive">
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
               </table>
               </div>`
            : '';
        const excHtml = (apls.length > 0 && excedente > 0 && m.estado === 'CONFIRMADO')
            ? `<div class="alert alert-success py-2 px-3 small mt-2 mb-0"><strong>Excedente / Saldo a favor:</strong> ${escapeHtml(formatCurrency(excedente, m.moneda))}</div>`
            : '';

        detBody.innerHTML = `
            <div class="row g-2 small">
                <div class="col-md-4"><strong>Código:</strong> <span class="erp-mono">${escapeHtml(m.codigo_movimiento)}</span></div>
                <div class="col-md-4"><strong>Fecha:</strong> ${escapeHtml(formatDateUi(m.fecha_movimiento))}</div>
                <div class="col-md-4"><strong>Estado:</strong> ${escapeHtml(m.estado)}</div>
                <div class="col-md-6"><strong>Cuenta:</strong> ${escapeHtml(m.cuenta_nombre)}</div>
                <div class="col-md-6"><strong>Monto:</strong> <span class="erp-mono fw-bold">${formatCurrency(m.monto, m.moneda)}</span></div>
                <div class="col-md-6"><strong>Concepto:</strong> ${escapeHtml(m.concepto_nombre || '—')}</div>
                <div class="col-md-6"><strong>Tercero:</strong> <span title="${escapeHtml(m.tercero_nombre || '')}">${escapeHtml(abreviarRazonSocial(m.tercero_nombre) || '—')}</span></div>
                <div class="col-md-6"><strong>Método:</strong> ${escapeHtml(m.metodo_pago)} ${m.numero_operacion ? `(${escapeHtml(m.numero_operacion)})` : ''}</div>
                <div class="col-md-6"><strong>Origen / Usuario:</strong> ${escapeHtml(m.origen)} · ${escapeHtml(m.creado_por_usuario || '')}</div>
                <div class="col-12"><strong>Observaciones:</strong> ${escapeHtml(m.observaciones || '—')}</div>
                ${m.voucher_path ? `<div class="col-12"><strong>Voucher:</strong> <a href="${baseUrl}/tesoreria/movimientos/voucher?id=${Number(m.id)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary ms-1">Ver voucher</a></div>` : ''}
                ${m.estado === 'ANULADO' ? `<div class="col-12 text-danger"><strong>Motivo anulación:</strong> ${escapeHtml(m.motivo_anulacion || '')}</div>` : ''}
            </div>
            ${aplHtml}
            ${excHtml}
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
        fd.append('motivo', String(result.value).trim());

        const res = await apiFetch(`${baseUrl}/tesoreria/movimientos/anular`, { method: 'POST', body: fd });
        if (res.success) {
            mostrarToast({ mensaje: res.message || 'Movimiento anulado.', tipo: 'exito' });
            tableCtrl.reload();
        } else {
            await mostrarAlerta({ titulo: 'No se pudo anular', texto: res.message || '', icono: 'error' });
        }
    }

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
