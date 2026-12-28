/**
 * Módulo Tesorería — Cajas, Cuentas Bancarias y Billeteras Digitales.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesCuentasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});

    const kpiPen = document.getElementById('kpiSaldoPen');
    const kpiUsd = document.getElementById('kpiSaldoUsd');
    const kpiActivas = document.getElementById('kpiCuentasActivas');

    const modalEl = document.getElementById('modalCuenta');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitle = document.getElementById('modalCuentaTitle');
    const form = document.getElementById('formCuenta');
    const btnNueva = document.getElementById('btnNuevaCuenta');
    const btnGuardar = document.getElementById('btnGuardarCuenta');

    const inputId = document.getElementById('cta_id');
    const inputCodigo = document.getElementById('cta_codigo');
    const codigoHelp = document.getElementById('cta_codigo_help');
    const inputNombre = document.getElementById('cta_nombre');
    const selectTipo = document.getElementById('cta_tipo');
    const selectMoneda = document.getElementById('cta_moneda');
    const selectSucursal = document.getElementById('cta_sucursal_id');
    const inputBanco = document.getElementById('cta_banco_nombre');
    const inputNumCta = document.getElementById('cta_numero_cuenta');
    const inputCci = document.getElementById('cta_cci');
    const saldoGroup = document.getElementById('ctaSaldoInicialGroup');
    const inputSaldoIni = document.getElementById('cta_saldo_inicial');
    const checkPrincipal = document.getElementById('cta_es_principal');
    const metodosWrap = document.getElementById('ctaMetodosWrap');
    const metodosError = document.getElementById('ctaMetodosError');
    const metodosChecks = Array.from(document.querySelectorAll('.cta-metodo-chk'));

    const TIPO_LABELS = {
        CAJA_EFECTIVO: 'Caja Efectivo',
        CUENTA_BANCARIA: 'Cuenta Bancaria',
        BILLETERA_DIGITAL: 'Yape / Plin',
        POS_TARJETA: 'POS Tarjeta',
    };

    const METODOS_DEFAULT_POR_TIPO = Object.freeze({
        CAJA_EFECTIVO: ['EFECTIVO'],
        BILLETERA_DIGITAL: ['YAPE_PLIN'],
        CUENTA_BANCARIA: ['TRANSFERENCIA', 'DEPOSITO', 'YAPE_PLIN', 'CHEQUE'],
        POS_TARJETA: ['TARJETA'],
    });

    function limpiarErrorMetodos() {
        metodosWrap?.classList.remove('border-danger');
        if (metodosError) {
            metodosError.textContent = '';
            metodosError.classList.add('d-none');
        }
    }

    function mostrarErrorMetodos(msg) {
        metodosWrap?.classList.add('border-danger');
        if (metodosError) {
            metodosError.textContent = msg;
            metodosError.classList.remove('d-none');
        }
    }

    function aplicarMetodosCheckboxes(metodos) {
        const set = new Set((Array.isArray(metodos) ? metodos : []).map((m) => String(m).toUpperCase()));
        metodosChecks.forEach((chk) => {
            chk.checked = set.has(chk.value);
        });
        limpiarErrorMetodos();
    }

    selectTipo?.addEventListener('change', () => {
        const sugeridos = METODOS_DEFAULT_POR_TIPO[selectTipo.value] || ['EFECTIVO'];
        aplicarMetodosCheckboxes(sugeridos);
    });

    metodosChecks.forEach((chk) => {
        chk.addEventListener('change', () => {
            if (metodosChecks.some((c) => c.checked)) {
                limpiarErrorMetodos();
            }
        });
    });

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/cuentas/listar`,
        tbody: document.getElementById('cuentasTableBody'),
        tableWrapper: document.getElementById('cuentasTableWrapper'),
        stateEl: document.getElementById('cuentasTableState'),
        summaryEl: document.getElementById('cuentasSummary'),
        paginationEl: document.getElementById('cuentasPagination'),
        perPageSelect: document.getElementById('cuentasPerPage'),
        searchInput: document.getElementById('cuentasSearch'),
        extraFilters: [
            { name: 'tipo', element: document.getElementById('cuentasFilterTipo') },
            { name: 'moneda', element: document.getElementById('cuentasFilterMoneda') },
            { name: 'estado', element: document.getElementById('cuentasFilterEstado') },
        ],
        clearFiltersBtn: document.getElementById('btnLimpiarCuentas'),
        onLoaded: ({ data }) => {
            const kpis = data?.kpis || {};
            if (kpiPen) kpiPen.textContent = formatCurrency(kpis.saldo_pen ?? 0, 'PEN');
            if (kpiUsd) kpiUsd.textContent = formatCurrency(kpis.saldo_usd ?? 0, 'USD');
            if (kpiActivas) kpiActivas.textContent = String(kpis.activas ?? 0);
        },
        renderRow: (c) => {
            const esActivo = c.estado === 'ACTIVO';
            const esPrincipal = Boolean(Number(c.es_principal));
            const totalMovs = Number(c.total_movimientos || 0);
            const bancoInfo = [c.banco_nombre, c.numero_cuenta].filter(Boolean).join(' · ') || '—';

            const badgeEstado = esActivo
                ? `<span class="erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;

            const badgePrincipal = esPrincipal
                ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">Principal</span>'
                : '';

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-primary btn-editar-cta" data-id="${Number(c.id)}" title="Editar">${renderIcon('editar')}</button>`);
            }
            if (perms.estado && !(esPrincipal && esActivo)) {
                const nextEst = esActivo ? 'INACTIVO' : 'ACTIVO';
                const cls = esActivo ? 'btn-outline-warning' : 'btn-outline-success';
                const ico = esActivo ? 'inactivo' : 'activo';
                const tit = esActivo ? 'Desactivar' : 'Activar';
                btns.push(`<button type="button" class="btn btn-sm ${cls} btn-estado-cta" data-id="${Number(c.id)}" data-estado="${nextEst}" title="${tit}">${renderIcon(ico)}</button>`);
            }
            if (perms.eliminar && !esPrincipal && totalMovs === 0) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-cta" data-id="${Number(c.id)}" data-nombre="${escapeHtml(c.nombre)}" title="Eliminar">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold">${escapeHtml(c.codigo)}</td>
                    <td>
                        <span class="fw-semibold">${escapeHtml(c.nombre)}</span>
                        ${badgePrincipal}
                    </td>
                    <td><span class="small">${escapeHtml(TIPO_LABELS[c.tipo] || c.tipo)}</span></td>
                    <td class="small text-secondary">${escapeHtml(bancoInfo)}</td>
                    <td class="small">${escapeHtml(c.sucursal_nombre || 'Central')}</td>
                    <td class="text-center"><span class="badge bg-light text-dark border erp-mono">${escapeHtml(c.moneda)}</span></td>
                    <td class="text-end erp-mono fw-bold">${formatCurrency(c.saldo_actual, c.moneda)}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="btn-group btn-group-sm">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNueva?.addEventListener('click', () => {
        limpiarErrores(form);
        limpiarErrorMetodos();
        form?.reset();
        inputId.value = '';
        modalTitle.textContent = 'Nueva Cuenta de Tesorería';
        inputCodigo.readOnly = false;
        codigoHelp.textContent = 'Código único interno (ej. BCP-PEN-01).';
        selectMoneda.disabled = false;
        saldoGroup?.classList.remove('d-none');
        if (inputSaldoIni) inputSaldoIni.value = '0.00';
        aplicarMetodosCheckboxes(METODOS_DEFAULT_POR_TIPO[selectTipo?.value || 'CAJA_EFECTIVO'] || ['EFECTIVO']);
        modal?.show();
    });

    document.getElementById('cuentasTableBody')?.addEventListener('click', async (e) => {
        const btnEdit = e.target.closest('.btn-editar-cta');
        if (btnEdit) {
            await abrirEditar(Number(btnEdit.dataset.id));
            return;
        }
        const btnEst = e.target.closest('.btn-estado-cta');
        if (btnEst) {
            await cambiarEstado(Number(btnEst.dataset.id), String(btnEst.dataset.estado));
            return;
        }
        const btnDel = e.target.closest('.btn-eliminar-cta');
        if (btnDel) {
            await eliminarCuenta(Number(btnDel.dataset.id), String(btnDel.dataset.nombre || ''));
        }
    });

    async function abrirEditar(id) {
        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/cuentas/obtener?id=${id}`);
            if (!res.success || !res.data) {
                await mostrarAlerta({ titulo: 'No se pudo cargar la cuenta', texto: res.message || '', icono: 'error' });
                return;
            }
            const c = res.data;
            limpiarErrores(form);
            modalTitle.textContent = `Editar Cuenta ${c.codigo}`;
            inputId.value = String(c.id);
            inputCodigo.value = c.codigo || '';
            const bloqueado = Boolean(Number(c.es_principal)) || Number(c.total_movimientos || 0) > 0;
            inputCodigo.readOnly = bloqueado;
            codigoHelp.textContent = bloqueado
                ? 'Código bloqueado porque es cuenta principal o ya tiene movimientos.'
                : 'Editable mientras no tenga movimientos ni sea principal.';
            inputNombre.value = c.nombre || '';
            selectTipo.value = c.tipo || 'CAJA_EFECTIVO';
            selectMoneda.value = c.moneda || 'PEN';
            selectMoneda.disabled = true;
            selectSucursal.value = c.sucursal_id ? String(c.sucursal_id) : '';
            inputBanco.value = c.banco_nombre || '';
            inputNumCta.value = c.numero_cuenta || '';
            inputCci.value = c.cci || '';
            checkPrincipal.checked = Boolean(Number(c.es_principal));
            const metodosGuardados = Array.isArray(c.metodos_pago_permitidos) && c.metodos_pago_permitidos.length > 0
                ? c.metodos_pago_permitidos
                : (METODOS_DEFAULT_POR_TIPO[c.tipo] || ['EFECTIVO']);
            aplicarMetodosCheckboxes(metodosGuardados);
            saldoGroup?.classList.add('d-none');
            modal?.show();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error de conexión', texto: err.message || '', icono: 'error' });
        }
    }

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        limpiarErrores(form);
        limpiarErrorMetodos();

        if (!metodosChecks.some((chk) => chk.checked)) {
            mostrarErrorMetodos('Selecciona al menos un método de pago permitido.');
            return;
        }

        const esEdicion = Boolean(inputId.value);
        const fd = new FormData(form);
        if (esEdicion) {
            fd.set('moneda', selectMoneda.value);
        }
        const url = esEdicion ? `${baseUrl}/tesoreria/cuentas/editar` : `${baseUrl}/tesoreria/cuentas/crear`;

        setBtnLoading(btnGuardar, true);
        try {
            const res = await apiFetch(url, { method: 'POST', body: fd });
            if (!res.success) {
                mostrarErroresCampos(form, res.errors || {});
                if (res.errors?.metodos_pago_permitidos) {
                    mostrarErrorMetodos(String(res.errors.metodos_pago_permitidos));
                }
                mostrarToast({ mensaje: res.message || 'No se pudo guardar la cuenta.', tipo: 'error' });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Cuenta guardada.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error inesperado', texto: err.message || '', icono: 'error' });
        } finally {
            setBtnLoading(btnGuardar, false);
        }
    });

    async function cambiarEstado(id, estado) {
        const verb = estado === 'ACTIVO' ? 'activar' : 'desactivar';
        const ok = await confirmarAccion({
            titulo: `¿Deseas ${verb} esta cuenta de tesorería?`,
            textoConfirmar: 'Sí, continuar',
            icono: 'warning',
        });
        if (!ok) return;

        const fd = new FormData();
        fd.append('id', String(id));
        fd.append('estado', estado);

        const res = await apiFetch(`${baseUrl}/tesoreria/cuentas/estado`, { method: 'POST', body: fd });
        if (res.success) {
            mostrarToast({ mensaje: res.message || 'Estado actualizado.', tipo: 'exito' });
            tableCtrl.reload();
        } else {
            await mostrarAlerta({ titulo: 'No se pudo cambiar el estado', texto: res.message || '', icono: 'error' });
        }
    }

    async function eliminarCuenta(id, nombre) {
        const ok = await confirmarAccion({
            titulo: '¿Eliminar cuenta?',
            texto: `Se eliminará lógicamente "${nombre}". Esta acción solo es posible porque no tiene movimientos.`,
            textoConfirmar: 'Sí, eliminar',
            icono: 'warning',
            peligro: true,
        });
        if (!ok) return;

        const fd = new FormData();
        fd.append('id', String(id));

        const res = await apiFetch(`${baseUrl}/tesoreria/cuentas/eliminar`, { method: 'POST', body: fd });
        if (res.success) {
            mostrarToast({ mensaje: res.message || 'Cuenta eliminada.', tipo: 'exito' });
            tableCtrl.reload();
        } else {
            await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || '', icono: 'error' });
        }
    }

    const btnTcUsd = document.getElementById('btnTipoCambioUsd');
    const lblTcUsd = document.getElementById('lblTcUsdActual');
    const modalTcEl = document.getElementById('modalTipoCambio');
    const modalTc = modalTcEl ? new window.bootstrap.Modal(modalTcEl) : null;
    const formTc = document.getElementById('formTipoCambio');

    async function cargarTcActual() {
        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/tipo-cambio/actual?moneda=USD`);
            if (res.success && res.data && lblTcUsd) {
                lblTcUsd.textContent = Number(res.data.tipo_cambio_venta || 3.75).toFixed(4);
                if (formTc) {
                    formTc.querySelector('#tc_fecha').value = res.data.fecha || new Date().toISOString().slice(0, 10);
                    formTc.querySelector('#tc_compra').value = Number(res.data.tipo_cambio_compra || 3.7).toFixed(4);
                    formTc.querySelector('#tc_venta').value = Number(res.data.tipo_cambio_venta || 3.75).toFixed(4);
                }
            }
        } catch { /* silenciar si no aplica */ }
    }

    btnTcUsd?.addEventListener('click', async () => {
        await cargarTcActual();
        modalTc?.show();
    });

    formTc?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(formTc);
        const res = await apiFetch(`${baseUrl}/tesoreria/tipo-cambio/guardar`, { method: 'POST', body: fd });
        if (res.success) {
            mostrarToast({ mensaje: res.message || 'Tipo de cambio actualizado.', tipo: 'exito' });
            if (lblTcUsd && res.data) {
                lblTcUsd.textContent = Number(res.data.tipo_cambio_venta || 3.75).toFixed(4);
            }
            modalTc?.hide();
        } else {
            await mostrarAlerta({ titulo: 'Error', texto: res.message || 'No se pudo actualizar el tipo de cambio.', icono: 'error' });
        }
    });

    cargarTcActual();
    tableCtrl.reload();
}

function formatCurrency(val, moneda = 'PEN') {
    const num = Number(val || 0);
    const prefix = moneda === 'USD' ? 'US$ ' : 'S/ ';
    return prefix + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function limpiarErrores(formEl) {
    formEl?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
}

function mostrarErroresCampos(formEl, errors) {
    if (!formEl || !errors) return;
    Object.entries(errors).forEach(([field, msg]) => {
        const input = formEl.querySelector(`[name="${field}"]`);
        if (input) {
            input.classList.add('is-invalid');
            const fb = input.parentElement?.querySelector('.invalid-feedback');
            if (fb) fb.textContent = String(msg);
        }
    });
}

function setBtnLoading(btn, loading) {
    if (!btn) return;
    btn.disabled = loading;
}

function parseJsonSafe(raw, fallback) {
    try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
}
