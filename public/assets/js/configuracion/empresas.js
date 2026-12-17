/**
 * Módulo Configuración — Gestión de Empresas (Razones Sociales).
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpEmpresasApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiEmpresasTotal');
    const kpiActivas = document.getElementById('kpiEmpresasActivas');
    const kpiInactivas = document.getElementById('kpiEmpresasInactivas');

    const tbody = document.getElementById('empresasTableBody');
    const tableWrapper = document.getElementById('empresasTableWrapper');
    const stateEl = document.getElementById('empresasTableState');
    const summaryEl = document.getElementById('empresasSummary');
    const paginationEl = document.getElementById('empresasPagination');
    const perPageSelect = document.getElementById('empresasPerPage');
    const searchInput = document.getElementById('empresasSearch');
    const filterEstado = document.getElementById('empresasFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosEmpresas');
    const btnNueva = document.getElementById('btnNuevaEmpresa');

    const modalEl = document.getElementById('modalEmpresa');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formEmpresa');
    const modalTitle = document.getElementById('modalEmpresaTitleText');
    const inputEmpRuc = document.getElementById('emp_ruc');
    const empRucHelp = document.getElementById('empRucHelp');
    const btnGuardar = document.getElementById('btnGuardarEmpresa');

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
        endpoint: `${baseUrl}/configuracion/empresas/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [{ name: 'estado', element: filterEstado }],
        emptyTitle: 'Sin empresas registradas',
        emptyMessage: 'Registra la empresa principal para estructurar sucursales y almacenes.',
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

            const contacto = [];
            if (item.direccion_fiscal) contacto.push(`<div class="text-dark">${escapeHtml(item.direccion_fiscal)}</div>`);
            if (item.telefono || item.correo) {
                contacto.push(`<div class="text-secondary erp-mono">${escapeHtml([item.telefono, item.correo].filter(Boolean).join(' · '))}</div>`);
            }

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-org-action-btn" data-action="editar" data-id="${id}" title="Editar empresa">${renderIcon('editar')}</button>`);
            }
            const refsTotal = Number(item.referencias_total ?? 0);
            if (perms.estado && !item.es_principal) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar empresa">${renderIcon('inactivo')}</button>`);
                } else {
                    btns.push(`<button type="button" class="btn btn-outline-success erp-org-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar empresa">${renderIcon('activo')}</button>`);
                }
            }
            if (perms.eliminar && !item.es_principal && refsTotal === 0) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar empresa sin registros vinculados">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">
                        ${escapeHtml(item.ruc)}${badgePrincipal}
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.razon_social)}</div>
                        <div class="small text-secondary">${escapeHtml(item.nombre_comercial)}</div>
                    </td>
                    <td class="small">${contacto.length ? contacto.join('') : '<span class="text-muted">Sin dirección</span>'}</td>
                    <td class="text-center"><span class="badge bg-light text-dark border erp-mono">${escapeHtml(item.moneda_base)}</span></td>
                    <td class="text-center small erp-mono">
                        <span class="badge bg-light text-secondary border" title="Sucursales / Almacenes">
                            ${Number(item.sucursales_total ?? 0)} suc. · ${Number(item.almacenes_total ?? 0)} alm.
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
        document.getElementById('emp_id').value = '';
        if (inputEmpRuc) inputEmpRuc.readOnly = false;
        if (empRucHelp) {
            empRucHelp.textContent = 'RUC peruano de 11 dígitos. Editable únicamente mientras no tenga sucursales, almacenes ni usuarios vinculados.';
        }
        modalTitle.textContent = 'Nueva empresa';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('emp_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            ruc: document.getElementById('emp_ruc').value.trim(),
            razon_social: document.getElementById('emp_razon_social').value.trim(),
            nombre_comercial: document.getElementById('emp_nombre_comercial').value.trim(),
            direccion_fiscal: document.getElementById('emp_direccion').value.trim(),
            telefono: document.getElementById('emp_telefono').value.trim(),
            correo: document.getElementById('emp_correo').value.trim(),
            moneda_base: document.getElementById('emp_moneda').value,
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const url = `${baseUrl}/configuracion/empresas/${esEdicion ? 'editar' : 'crear'}`;
            const res = await apiFetch(url, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar la empresa.', tipo: 'error' });
                }
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la empresa.', tipo: 'error' });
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
            document.getElementById('emp_id').value = String(item.id);
            document.getElementById('emp_ruc').value = item.ruc;
            const refsTotal = Number(item.referencias_total ?? 0);
            const rucBloqueado = Boolean(item.es_principal) || refsTotal > 0;
            if (inputEmpRuc) inputEmpRuc.readOnly = rucBloqueado;
            if (empRucHelp) {
                if (item.es_principal) {
                    empRucHelp.textContent = 'RUC protegido: la empresa principal del ERP no puede modificar su RUC.';
                } else if (refsTotal > 0) {
                    empRucHelp.textContent = `RUC bloqueado: esta empresa tiene ${refsTotal} registro(s) vinculado(s). Solo puedes editar sus demás datos.`;
                } else {
                    empRucHelp.textContent = 'Editable mientras la empresa tenga 0 registros vinculados.';
                }
            }
            document.getElementById('emp_razon_social').value = item.razon_social;
            document.getElementById('emp_nombre_comercial').value = item.nombre_comercial;
            document.getElementById('emp_direccion').value = item.direccion_fiscal ?? '';
            document.getElementById('emp_telefono').value = item.telefono ?? '';
            document.getElementById('emp_correo').value = item.correo ?? '';
            document.getElementById('emp_moneda').value = item.moneda_base ?? 'PEN';
            modalTitle.textContent = `Editar empresa — ${item.ruc}`;
            isDirty = false;
            modal?.show();
            return;
        }

        if (btn.dataset.action === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar empresa?' : '¿Activar empresa?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${item.nombre_comercial}" (${item.ruc}).`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/configuracion/empresas/estado`, {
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
                titulo: '¿Eliminar empresa?',
                texto: `Se retirará "${item.nombre_comercial}" (RUC ${item.ruc}) del catálogo (borrado lógico auditable) y su RUC quedará libre. Esta acción solo está disponible porque no tiene registros vinculados.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/configuracion/empresas/eliminar`, {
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
                mostrarToast({ mensaje: 'Error de conexión al eliminar la empresa.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}
