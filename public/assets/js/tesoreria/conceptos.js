/**
 * Módulo Tesorería — Catálogo CRUD de Conceptos de Tesorería / Gastos Operativos.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpTesConceptosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});

    const modalEl = document.getElementById('modalConcepto');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitleText = document.getElementById('modalConceptoTitleText');
    const form = document.getElementById('formConcepto');
    const inputId = document.getElementById('con_id');
    const inputCodigo = document.getElementById('con_codigo');
    const inputNombre = document.getElementById('con_nombre');
    const selectFlujo = document.getElementById('con_tipo_flujo');
    const btnNuevo = document.getElementById('btnNuevoConcepto');
    const btnGuardar = document.getElementById('btnGuardarConcepto');

    const FLUJO_BADGE = Object.freeze({
        EGRESO: '<span class="erp-badge-danger">EGRESO</span>',
        INGRESO: '<span class="erp-badge-success">INGRESO</span>',
        AMBOS: '<span class="erp-badge-info">AMBOS</span>',
    });

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/tesoreria/conceptos/listar`,
        tbody: document.getElementById('conTableBody'),
        tableWrapper: document.getElementById('conTableWrapper'),
        stateEl: document.getElementById('conTableState'),
        summaryEl: document.getElementById('conSummary'),
        paginationEl: document.getElementById('conPagination'),
        perPageSelect: document.getElementById('conPerPage'),
        searchInput: document.getElementById('conSearch'),
        extraFilters: [
            { name: 'tipo_flujo', element: document.getElementById('conFilterFlujo') },
            { name: 'estado', element: document.getElementById('conFilterEstado') },
        ],
        clearFiltersBtn: document.getElementById('btnLimpiarConceptos'),
        renderRow: (c) => {
            const esActivo = c.estado === 'ACTIVO';
            const esSistema = Boolean(c.es_sistema);
            const refs = Number(c.total_referencias || 0);
            const estadoBadge = esActivo
                ? '<span class="erp-badge-success">ACTIVO</span>'
                : '<span class="erp-badge-danger">INACTIVO</span>';
            const sisBadge = esSistema
                ? ' <span class="badge bg-secondary-subtle text-secondary ms-1">Sistema</span>'
                : '';

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-primary btn-editar-con" data-id="${Number(c.id)}" title="Editar">${renderIcon('editar')}</button>`);
            }
            if (perms.estado && !esSistema) {
                const nextEstado = esActivo ? 'INACTIVO' : 'ACTIVO';
                const btnCls = esActivo ? 'btn-outline-warning' : 'btn-outline-success';
                const iconName = esActivo ? 'inactivo' : 'activo';
                const titleTxt = esActivo ? 'Desactivar' : 'Activar';
                btns.push(`<button type="button" class="btn btn-sm ${btnCls} btn-estado-con" data-id="${Number(c.id)}" data-estado="${nextEstado}" data-nombre="${escapeHtml(c.nombre)}" title="${titleTxt}">${renderIcon(iconName)}</button>`);
            }
            if (perms.eliminar && c.puede_eliminar) {
                btns.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-con" data-id="${Number(c.id)}" data-nombre="${escapeHtml(c.nombre)}" title="Eliminar">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold">${escapeHtml(c.codigo)}${sisBadge}</td>
                    <td>${escapeHtml(c.nombre)}</td>
                    <td>${FLUJO_BADGE[c.tipo_flujo] || escapeHtml(c.tipo_flujo)}</td>
                    <td class="text-center small text-secondary">${refs}</td>
                    <td class="text-center">${estadoBadge}</td>
                    <td class="text-end"><div class="btn-group btn-group-sm">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNuevo?.addEventListener('click', () => {
        form?.reset();
        limpiarErrores();
        if (inputId) inputId.value = '';
        if (inputCodigo) inputCodigo.readOnly = false;
        if (selectFlujo) selectFlujo.disabled = false;
        if (modalTitleText) modalTitleText.textContent = 'Nuevo Concepto';
        modal?.show();
    });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        limpiarErrores();
        const idVal = Number(inputId?.value || 0);
        const esEdicion = idVal > 0;
        const fd = new FormData(form);
        if (selectFlujo?.disabled) {
            fd.set('tipo_flujo', selectFlujo.value);
        }
        if (btnGuardar) btnGuardar.disabled = true;

        try {
            const url = `${baseUrl}/tesoreria/conceptos/${esEdicion ? 'editar' : 'crear'}`;
            const res = await apiFetch(url, { method: 'POST', body: fd });
            if (!res.success) {
                Object.entries(res.errors || {}).forEach(([field, msg]) => {
                    const input = form.querySelector(`[name="${field}"]`);
                    if (input) {
                        input.classList.add('is-invalid');
                        const fb = input.parentElement?.querySelector('.invalid-feedback');
                        if (fb) fb.textContent = String(msg);
                    }
                });
                mostrarToast({ mensaje: res.message || 'Revisa los datos del concepto.', tipo: 'error' });
                return;
            }
            modal?.hide();
            mostrarToast({ mensaje: res.message || 'Concepto guardado.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'No se pudo guardar el concepto.', icono: 'error' });
        } finally {
            if (btnGuardar) btnGuardar.disabled = false;
        }
    });

    document.getElementById('conTableBody')?.addEventListener('click', async (e) => {
        const btnEdit = e.target.closest('.btn-editar-con');
        if (btnEdit) {
            await abrirEdicion(Number(btnEdit.dataset.id));
            return;
        }
        const btnEst = e.target.closest('.btn-estado-con');
        if (btnEst) {
            await cambiarEstado(Number(btnEst.dataset.id), String(btnEst.dataset.estado), String(btnEst.dataset.nombre || ''));
            return;
        }
        const btnDel = e.target.closest('.btn-eliminar-con');
        if (btnDel) {
            await eliminar(Number(btnDel.dataset.id), String(btnDel.dataset.nombre || ''));
        }
    });

    async function abrirEdicion(id) {
        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/conceptos/obtener?id=${id}`);
            if (!res.success || !res.data) {
                mostrarToast({ mensaje: res.message || 'No se pudo cargar el concepto.', tipo: 'error' });
                return;
            }
            limpiarErrores();
            const c = res.data;
            if (inputId) inputId.value = String(c.id);
            if (inputCodigo) {
                inputCodigo.value = String(c.codigo || '');
                inputCodigo.readOnly = !c.codigo_editable;
            }
            if (inputNombre) inputNombre.value = String(c.nombre || '');
            if (selectFlujo) {
                selectFlujo.value = String(c.tipo_flujo || 'EGRESO');
                selectFlujo.disabled = Boolean(c.es_sistema);
            }
            if (modalTitleText) modalTitleText.textContent = 'Editar Concepto';
            modal?.show();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        }
    }

    async function cambiarEstado(id, estado, nombre) {
        const activar = estado === 'ACTIVO';
        const ok = await confirmarAccion({
            titulo: activar ? 'Activar concepto' : 'Desactivar concepto',
            texto: `¿Deseas ${activar ? 'activar' : 'desactivar'} el concepto "${nombre}"?`,
            confirmarTexto: activar ? 'Sí, activar' : 'Sí, desactivar',
            icono: 'warning',
        });
        if (!ok) return;

        const fd = new FormData();
        fd.append('id', String(id));
        fd.append('estado', estado);
        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/conceptos/estado`, { method: 'POST', body: fd });
            if (!res.success) {
                mostrarToast({ mensaje: res.message || 'No se pudo cambiar el estado.', tipo: 'error' });
                return;
            }
            mostrarToast({ mensaje: res.message || 'Estado actualizado.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        }
    }

    async function eliminar(id, nombre) {
        const ok = await confirmarAccion({
            titulo: 'Eliminar concepto',
            texto: `¿Eliminar lógicamente "${nombre}"? Esta acción solo procede porque no tiene movimientos ni compras registradas.`,
            confirmarTexto: 'Sí, eliminar',
            icono: 'warning',
        });
        if (!ok) return;

        const fd = new FormData();
        fd.append('id', String(id));
        try {
            const res = await apiFetch(`${baseUrl}/tesoreria/conceptos/eliminar`, { method: 'POST', body: fd });
            if (!res.success) {
                mostrarToast({ mensaje: res.message || 'No se pudo eliminar.', tipo: 'error' });
                return;
            }
            mostrarToast({ mensaje: res.message || 'Concepto eliminado.', tipo: 'exito' });
            tableCtrl.reload();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || '', icono: 'error' });
        }
    }

    function limpiarErrores() {
        form?.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    }

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }
}
