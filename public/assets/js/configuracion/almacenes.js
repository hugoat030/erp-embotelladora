/**
 * Módulo Configuración — Gestión de Almacenes Físicos.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createSearchSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpAlmacenesApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiAlmacenesTotal');
    const kpiActivos = document.getElementById('kpiAlmacenesActivos');
    const kpiDespacho = document.getElementById('kpiAlmacenesDespacho');
    const kpiInactivos = document.getElementById('kpiAlmacenesInactivos');

    const tbody = document.getElementById('almacenesTableBody');
    const tableWrapper = document.getElementById('almacenesTableWrapper');
    const stateEl = document.getElementById('almacenesTableState');
    const summaryEl = document.getElementById('almacenesSummary');
    const paginationEl = document.getElementById('almacenesPagination');
    const perPageSelect = document.getElementById('almacenesPerPage');
    const searchInput = document.getElementById('almacenesSearch');
    const filterSucursal = document.getElementById('almacenesFilterSucursal');
    const filterTipo = document.getElementById('almacenesFilterTipo');
    const filterEstado = document.getElementById('almacenesFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosAlmacenes');
    const btnNuevo = document.getElementById('btnNuevoAlmacen');

    const modalEl = document.getElementById('modalAlmacen');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formAlmacen');
    const modalTitle = document.getElementById('modalAlmacenTitleText');
    const inputAlmCodigo = document.getElementById('alm_codigo');
    const almCodigoHelp = document.getElementById('almCodigoHelp');
    const btnGuardar = document.getElementById('btnGuardarAlmacen');

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
    });

    let isDirty = false;

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
    }

    function applyErrors(errors) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            const inp = form.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = form.querySelector(`[data-error-for="${k}"]`);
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

    form?.addEventListener('input', () => { isDirty = true; });
    form?.addEventListener('change', () => { isDirty = true; });
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes. ¿Deseas descartarlos?',
            textoConfirmar: 'Descartar',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        }).then((ok) => {
            if (ok) {
                isDirty = false;
                modal?.hide();
            }
        });
    });

    window.addEventListener('erp:force-close-modals', () => {
        isDirty = false;
    });

    createSearchSelect(filterSucursal, {
        placeholder: 'Todas las sucursales',
        wrapperClass: 'erp-ts-filter',
    });

    const tabla = createServerTable({
        endpoint: `${baseUrl}/configuracion/almacenes/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'sucursal_id', element: filterSucursal },
            { name: 'tipo_industrial', element: filterTipo },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin almacenes registrados',
        emptyMessage: 'Crea almacenes físicos para gestionar stock y Kardex.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total ?? 0);
            if (kpiActivos) kpiActivos.textContent = String(r.activos ?? 0);
            if (kpiDespacho) kpiDespacho.textContent = String(r.despacho ?? 0);
            if (kpiInactivos) kpiInactivos.textContent = String(r.inactivos ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const activo = item.estado === 'ACTIVO';
            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;
            const badgeTipoCls = BADGE_MAP[item.tipo_badge] ?? 'erp-badge-info';
            const badgeDespacho = item.permite_despacho
                ? '<span class="badge erp-badge-success">Sí</span>'
                : '<span class="badge bg-light text-secondary border">No</span>';

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-org-action-btn" data-action="editar" data-id="${id}" title="Editar almacén">${renderIcon('editar')}</button>`);
            }
            const usuariosAsignados = Number(item.usuarios_asignados ?? 0);
            if (perms.estado) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar almacén">${renderIcon('inactivo')}</button>`);
                } else {
                    btns.push(`<button type="button" class="btn btn-outline-success erp-org-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar almacén">${renderIcon('activo')}</button>`);
                }
            }
            if (perms.eliminar && usuariosAsignados === 0) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar almacén sin usuarios asignados">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.nombre)}</div>
                        ${item.ubicacion ? `<div class="small text-secondary">${escapeHtml(item.ubicacion)}</div>` : ''}
                    </td>
                    <td>
                        <div class="small fw-medium text-dark">${escapeHtml(item.sucursal_nombre)}</div>
                        <div class="small erp-mono text-muted">${escapeHtml(item.sucursal_codigo)}</div>
                    </td>
                    <td><span class="badge ${badgeTipoCls}">${escapeHtml(item.tipo_etiqueta)}</span></td>
                    <td class="small text-secondary">${item.responsable ? escapeHtml(item.responsable) : '<span class="text-muted">—</span>'}</td>
                    <td class="text-center">${badgeDespacho}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-org-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNuevo?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('alm_id').value = '';
        if (inputAlmCodigo) inputAlmCodigo.readOnly = false;
        if (almCodigoHelp) {
            almCodigoHelp.textContent = 'Editable únicamente mientras no tenga usuarios ni movimientos operativos vinculados.';
        }
        modalTitle.textContent = 'Nuevo almacén';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('alm_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            sucursal_id: Number(document.getElementById('alm_sucursal_id').value || 0),
            codigo: document.getElementById('alm_codigo').value.trim().toUpperCase(),
            nombre: document.getElementById('alm_nombre').value.trim(),
            tipo_industrial: document.getElementById('alm_tipo').value,
            responsable: document.getElementById('alm_responsable').value.trim(),
            ubicacion: document.getElementById('alm_ubicacion').value.trim(),
            permite_despacho: document.getElementById('alm_permite_despacho').checked,
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const url = `${baseUrl}/configuracion/almacenes/${esEdicion ? 'editar' : 'crear'}`;
            const res = await apiFetch(url, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar el almacén.', tipo: 'error' });
                }
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el almacén.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const item = cache.get(id);
        if (!item) return;

        if (btn.dataset.action === 'editar') {
            form.reset();
            clearErrors();
            document.getElementById('alm_id').value = String(item.id);
            document.getElementById('alm_sucursal_id').value = String(item.sucursal_id);
            document.getElementById('alm_codigo').value = item.codigo;
            const usuariosAsignados = Number(item.usuarios_asignados ?? 0);
            if (inputAlmCodigo) inputAlmCodigo.readOnly = usuariosAsignados > 0;
            if (almCodigoHelp) {
                if (usuariosAsignados > 0) {
                    almCodigoHelp.textContent = `Código bloqueado: este almacén tiene ${usuariosAsignados} usuario(s) asignado(s). Solo puedes editar sus demás datos.`;
                } else {
                    almCodigoHelp.textContent = 'Editable mientras el almacén tenga 0 usuarios asignados ni movimientos operativos.';
                }
            }
            document.getElementById('alm_nombre').value = item.nombre;
            document.getElementById('alm_tipo').value = item.tipo_industrial;
            document.getElementById('alm_responsable').value = item.responsable ?? '';
            document.getElementById('alm_ubicacion').value = item.ubicacion ?? '';
            document.getElementById('alm_permite_despacho').checked = Boolean(item.permite_despacho);
            modalTitle.textContent = `Editar almacén — ${item.codigo}`;
            isDirty = false;
            modal?.show();
            return;
        }

        if (btn.dataset.action === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar almacén?' : '¿Activar almacén?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${item.nombre}" (${item.codigo}).`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/configuracion/almacenes/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: next },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: '¿Eliminar almacén?',
                texto: `Se retirará "${item.nombre}" (${item.codigo}) del catálogo (borrado lógico auditable) y su código quedará libre. Esta acción solo está disponible porque no tiene usuarios asignados ni historial operativo.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/configuracion/almacenes/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar el almacén.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}
