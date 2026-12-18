/**
 * Módulo Almacén — Gestión de Unidades de Medida (SUNAT).
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpUnidadesApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiUndTotal');
    const kpiActivas = document.getElementById('kpiUndActivas');
    const kpiSistema = document.getElementById('kpiUndSistema');
    const kpiInactivas = document.getElementById('kpiUndInactivas');

    const tbody = document.getElementById('unidadesTableBody');
    const tableWrapper = document.getElementById('unidadesTableWrapper');
    const stateEl = document.getElementById('unidadesTableState');
    const summaryEl = document.getElementById('unidadesSummary');
    const paginationEl = document.getElementById('unidadesPagination');
    const perPageSelect = document.getElementById('unidadesPerPage');
    const searchInput = document.getElementById('unidadesSearch');
    const filterEstado = document.getElementById('unidadesFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosUnidades');
    const btnNueva = document.getElementById('btnNuevaUnidad');

    const modalEl = document.getElementById('modalUnidad');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formUnidad');
    const modalTitle = document.getElementById('modalUnidadTitleText');
    const inputCodigo = document.getElementById('und_codigo');
    const codigoHelp = document.getElementById('undCodigoHelp');
    const btnGuardar = document.getElementById('btnGuardarUnidad');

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
    window.addEventListener('erp:force-close-modals', () => { isDirty = false; });

    const tabla = createServerTable({
        endpoint: `${baseUrl}/almacen/unidades/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [{ name: 'estado', element: filterEstado }],
        emptyTitle: 'Sin unidades de medida',
        emptyMessage: 'Registra unidades de medida con su código SUNAT para usarlas en el catálogo de ítems.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total ?? 0);
            if (kpiActivas) kpiActivas.textContent = String(r.activos ?? 0);
            if (kpiSistema) kpiSistema.textContent = String(r.sistema ?? 0);
            if (kpiInactivas) kpiInactivas.textContent = String(r.inactivos ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const activo = item.estado === 'ACTIVO';
            const refs = Number(item.referencias_total ?? 0);
            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;
            const badgeSistema = item.es_sistema
                ? '<span class="badge erp-badge-info ms-1">Sistema</span>'
                : '';

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-action="editar" data-id="${id}" title="Editar unidad">${renderIcon('editar')}</button>`);
            }
            if (perms.estado && !(item.es_sistema && activo)) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar unidad">${renderIcon('inactivo')}</button>`);
                } else {
                    btns.push(`<button type="button" class="btn btn-outline-success erp-alm-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar unidad">${renderIcon('activo')}</button>`);
                }
            }
            if (perms.eliminar && !item.es_sistema && refs === 0) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar unidad sin referencias">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.codigo)}${badgeSistema}</td>
                    <td><span class="badge erp-badge-info erp-mono">${escapeHtml(item.codigo_sunat)}</span></td>
                    <td class="fw-semibold text-dark">${escapeHtml(item.nombre)}</td>
                    <td class="erp-mono text-secondary">${escapeHtml(item.abreviatura)}</td>
                    <td class="text-center">${item.permite_decimales ? '<span class="badge erp-badge-success">Sí</span>' : '<span class="badge bg-light text-secondary border">Enteros</span>'}</td>
                    <td class="text-center erp-mono small text-secondary" title="Ítems base: ${item.items_base_count} · Conversiones: ${item.conversiones_count} · Movimientos: ${item.movimientos_count}">${refs}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNueva?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('und_id').value = '';
        if (inputCodigo) inputCodigo.readOnly = false;
        if (codigoHelp) codigoHelp.textContent = 'Editable solo mientras no sea unidad de sistema ni tenga referencias.';
        modalTitle.textContent = 'Nueva unidad de medida';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('und_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            codigo: document.getElementById('und_codigo').value.trim().toUpperCase(),
            codigo_sunat: document.getElementById('und_codigo_sunat').value.trim().toUpperCase(),
            nombre: document.getElementById('und_nombre').value.trim(),
            abreviatura: document.getElementById('und_abreviatura').value.trim(),
            permite_decimales: document.getElementById('und_permite_decimales').checked,
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/almacen/unidades/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar la unidad.', tipo: 'error' });
                }
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la unidad.', tipo: 'error' });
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
            document.getElementById('und_id').value = String(item.id);
            document.getElementById('und_codigo').value = item.codigo;
            document.getElementById('und_codigo_sunat').value = item.codigo_sunat;
            document.getElementById('und_nombre').value = item.nombre;
            document.getElementById('und_abreviatura').value = item.abreviatura;
            document.getElementById('und_permite_decimales').checked = Boolean(item.permite_decimales);

            const bloqueado = Boolean(item.es_sistema) || Number(item.referencias_total ?? 0) > 0;
            if (inputCodigo) inputCodigo.readOnly = bloqueado;
            if (codigoHelp) {
                if (item.es_sistema) {
                    codigoHelp.textContent = 'Código bloqueado: unidad protegida del sistema.';
                } else if (Number(item.referencias_total ?? 0) > 0) {
                    codigoHelp.textContent = `Código bloqueado: tiene ${item.referencias_total} referencia(s) activa(s).`;
                } else {
                    codigoHelp.textContent = 'Editable mientras no tenga ítems, conversiones ni movimientos vinculados.';
                }
            }
            modalTitle.textContent = `Editar unidad — ${item.codigo}`;
            isDirty = false;
            modal?.show();
            return;
        }

        if (btn.dataset.action === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar unidad?' : '¿Activar unidad?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${item.nombre}" (${item.codigo}).`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/unidades/estado`, {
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
                titulo: '¿Eliminar unidad de medida?',
                texto: `Se retirará "${item.nombre}" (${item.codigo}) del catálogo mediante borrado lógico auditable.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/unidades/eliminar`, {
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
                mostrarToast({ mensaje: 'Error de conexión al eliminar.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}
