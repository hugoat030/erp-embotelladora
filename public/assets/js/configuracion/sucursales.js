/**
 * Módulo Configuración — Gestión de Sucursales y Plantas.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpSucursalesApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiSucursalesTotal');
    const kpiActivas = document.getElementById('kpiSucursalesActivas');
    const kpiInactivas = document.getElementById('kpiSucursalesInactivas');

    const tbody = document.getElementById('sucursalesTableBody');
    const tableWrapper = document.getElementById('sucursalesTableWrapper');
    const stateEl = document.getElementById('sucursalesTableState');
    const summaryEl = document.getElementById('sucursalesSummary');
    const paginationEl = document.getElementById('sucursalesPagination');
    const perPageSelect = document.getElementById('sucursalesPerPage');
    const searchInput = document.getElementById('sucursalesSearch');
    const filterTipo = document.getElementById('sucursalesFilterTipo');
    const filterEstado = document.getElementById('sucursalesFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosSucursales');
    const btnNueva = document.getElementById('btnNuevaSucursal');

    const modalEl = document.getElementById('modalSucursal');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formSucursal');
    const modalTitle = document.getElementById('modalSucursalTitleText');
    const btnGuardar = document.getElementById('btnGuardarSucursal');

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

    const tabla = createServerTable({
        endpoint: `${baseUrl}/configuracion/sucursales/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'tipo', element: filterTipo },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin sucursales registradas',
        emptyMessage: 'Crea una planta o sucursal para asociar almacenes físicos.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total ?? 0);
            if (kpiActivas) kpiActivas.textContent = String(r.activos ?? 0);
            if (kpiInactivas) kpiInactivas.textContent = String(r.inactivos ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const activo = item.estado === 'ACTIVO';
            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;
            const badgePrincipal = item.es_principal
                ? '<span class="badge erp-badge-info ms-1">Principal</span>'
                : '';

            const ubicacion = [];
            if (item.direccion) ubicacion.push(`<div class="text-dark">${escapeHtml(item.direccion)}</div>`);
            if (item.telefono) ubicacion.push(`<div class="erp-mono text-secondary">${escapeHtml(item.telefono)}</div>`);

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-org-action-btn" data-action="editar" data-id="${id}" title="Editar sucursal">${renderIcon('editar')}</button>`);
            }
            if (perms.estado && !item.es_principal) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar sucursal">${renderIcon('inactivo')}</button>`);
                } else {
                    btns.push(`<button type="button" class="btn btn-outline-success erp-org-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar sucursal">${renderIcon('activo')}</button>`);
                }
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">
                        ${escapeHtml(item.codigo)}${badgePrincipal}
                    </td>
                    <td class="fw-semibold text-dark">${escapeHtml(item.nombre)}</td>
                    <td><span class="badge erp-badge-info">${escapeHtml(item.tipo_etiqueta)}</span></td>
                    <td class="small">${ubicacion.length ? ubicacion.join('') : '<span class="text-muted">Sin dirección</span>'}</td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border erp-mono" title="Activos / Total">
                            ${Number(item.almacenes_activos ?? 0)} / ${Number(item.almacenes_total ?? 0)}
                        </span>
                    </td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-org-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNueva?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('suc_id').value = '';
        modalTitle.textContent = 'Nueva sucursal';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('suc_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            codigo: document.getElementById('suc_codigo').value.trim().toUpperCase(),
            nombre: document.getElementById('suc_nombre').value.trim(),
            tipo: document.getElementById('suc_tipo').value,
            direccion: document.getElementById('suc_direccion').value.trim(),
            telefono: document.getElementById('suc_telefono').value.trim(),
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const url = `${baseUrl}/configuracion/sucursales/${esEdicion ? 'editar' : 'crear'}`;
            const res = await apiFetch(url, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar la sucursal.', tipo: 'error' });
                }
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la sucursal.', tipo: 'error' });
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
            document.getElementById('suc_id').value = String(item.id);
            document.getElementById('suc_codigo').value = item.codigo;
            document.getElementById('suc_nombre').value = item.nombre;
            document.getElementById('suc_tipo').value = item.tipo;
            document.getElementById('suc_direccion').value = item.direccion ?? '';
            document.getElementById('suc_telefono').value = item.telefono ?? '';
            modalTitle.textContent = `Editar sucursal — ${item.codigo}`;
            isDirty = false;
            modal?.show();
            return;
        }

        if (btn.dataset.action === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar sucursal?' : '¿Activar sucursal?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${item.nombre}".`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/configuracion/sucursales/estado`, {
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
        }
    });

    tabla.load();
}
