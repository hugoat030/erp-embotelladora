/**
 * Componente reutilizable de Evidencia Documental / Adjuntos (Compras y Ventas).
 */
import { apiFetch } from './api.js';
import { renderIcon } from './icons.js';
import { escapeHtml } from './table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from './ui.js';

function formatBytes(bytes) {
    const n = Number(bytes || 0);
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
    return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

export function renderListaAdjuntosHtml(items, baseUrl, { allowDelete = false } = {}) {
    if (!Array.isArray(items) || items.length === 0) {
        return `<div class="text-center py-3 small text-secondary">${renderIcon('vacio', 'me-1')}No hay archivos adjuntos registrados.</div>`;
    }

    return `<div class="list-group list-group-flush border rounded">` + items.map((a) => {
        const iconKey = a.es_pdf ? 'exportar_pdf' : 'documento';
        const iconCls = a.es_pdf ? 'text-danger' : 'text-primary';
        const verUrl = `${baseUrl}/adjuntos/ver?id=${a.id}`;
        const descUrl = `${baseUrl}/adjuntos/descargar?id=${a.id}`;
        const delBtn = allowDelete
            ? `<button type="button" class="btn btn-outline-danger" data-adj-delete="${a.id}" title="Eliminar archivo">${renderIcon('eliminar')}</button>`
            : '';

        return `
            <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="fs-5 ${iconCls}">${renderIcon(iconKey)}</span>
                    <div class="min-w-0">
                        <div class="small fw-semibold text-truncate">${escapeHtml(a.nombre_original)}</div>
                        <div class="small text-secondary">
                            <span class="badge bg-light text-dark border me-1">${escapeHtml(a.tipo_etiqueta)}</span>
                            ${escapeHtml(formatBytes(a.tamano_bytes))} · ${escapeHtml(a.actor_nombre || 'Sistema')} · <span class="erp-mono">${escapeHtml(a.created_at)}</span>
                        </div>
                    </div>
                </div>
                <div class="btn-group btn-group-sm" role="group">
                    <a href="${verUrl}" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="Previsualizar">${renderIcon('ver')}</a>
                    <a href="${descUrl}" class="btn btn-outline-primary" title="Descargar">${renderIcon('descargar')}</a>
                    ${delBtn}
                </div>
            </div>
        `;
    }).join('') + `</div>`;
}

export async function cargarAdjuntosEntidad(entidadTipo, entidadId, baseUrl) {
    const res = await apiFetch(
        `${baseUrl}/adjuntos/listar?entidad_tipo=${encodeURIComponent(entidadTipo)}&entidad_id=${encodeURIComponent(entidadId)}`,
        { method: 'GET' }
    );
    return res;
}

export function createAdjuntosController({ baseUrl, onChanged = null } = {}) {
    const modalEl = document.getElementById('modalAdjuntos');
    if (!modalEl) return null;

    const modal = new window.bootstrap.Modal(modalEl);
    const tituloEl = document.getElementById('adjModalTitulo');
    const form = document.getElementById('formSubirAdjunto');
    const inpTipo = document.getElementById('adj_entidad_tipo');
    const inpId = document.getElementById('adj_entidad_id');
    const inpFile = document.getElementById('adj_archivo');
    const btnSubir = document.getElementById('btnSubirAdjunto');
    const listaEl = document.getElementById('adjListaContainer');

    let perms = { ver: false, subir: false, eliminar: false };
    try {
        perms = JSON.parse(modalEl.dataset.adjPerms || '{}');
    } catch {
        perms = { ver: false, subir: false, eliminar: false };
    }

    let currentTipo = '';
    let currentId = 0;

    async function recargarLista() {
        if (!listaEl || !currentTipo || !currentId) return;
        listaEl.innerHTML = '<div class="text-center py-3 small text-secondary">Cargando adjuntos...</div>';
        try {
            const res = await cargarAdjuntosEntidad(currentTipo, currentId, baseUrl);
            if (!res.success) {
                listaEl.innerHTML = `<div class="alert alert-danger mb-0 small">${escapeHtml(res.message)}</div>`;
                return;
            }
            listaEl.innerHTML = renderListaAdjuntosHtml(res.data?.items ?? [], baseUrl, {
                allowDelete: Boolean(perms.eliminar),
            });
        } catch (err) {
            listaEl.innerHTML = `<div class="alert alert-danger mb-0 small">${escapeHtml(err.message || 'Error al cargar adjuntos.')}</div>`;
        }
    }

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!inpFile?.files?.length) {
            mostrarToast({ mensaje: 'Selecciona un archivo primero.', tipo: 'advertencia' });
            return;
        }

        const fd = new FormData(form);
        if (btnSubir) {
            btnSubir.disabled = true;
            btnSubir.dataset.orig = btnSubir.innerHTML;
            btnSubir.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Subiendo...</span>`;
        }

        try {
            const res = await apiFetch(`${baseUrl}/adjuntos/subir`, {
                method: 'POST',
                body: fd,
            });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No se pudo subir', texto: res.message || 'Verifica el formato o tamaño.', icono: 'warning' });
                return;
            }
            form.reset();
            if (inpTipo) inpTipo.value = currentTipo;
            if (inpId) inpId.value = String(currentId);
            mostrarToast({ mensaje: res.message || 'Archivo adjuntado.', tipo: 'exito' });
            await recargarLista();
            onChanged?.();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al subir archivo.', icono: 'error' });
        } finally {
            if (btnSubir) {
                btnSubir.disabled = false;
                if (btnSubir.dataset.orig) btnSubir.innerHTML = btnSubir.dataset.orig;
            }
        }
    });

    listaEl?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('button[data-adj-delete]');
        if (!btn) return;
        const adjId = Number(btn.dataset.adjDelete || 0);
        if (!adjId) return;

        const ok = await confirmarAccion({
            titulo: 'Eliminar archivo adjunto',
            texto: 'El archivo será eliminado permanentemente de este documento.',
            textoConfirmar: 'Eliminar',
            icono: 'warning',
            peligro: true,
        });
        if (!ok) return;

        try {
            const res = await apiFetch(`${baseUrl}/adjuntos/eliminar`, {
                method: 'POST',
                bodyJson: { id: adjId },
            });
            if (!res.success) {
                await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || 'Error al eliminar adjunto.', icono: 'warning' });
                return;
            }
            mostrarToast({ mensaje: res.message || 'Adjunto eliminado.', tipo: 'exito' });
            await recargarLista();
            onChanged?.();
        } catch (err) {
            await mostrarAlerta({ titulo: 'Error', texto: err.message || 'Error al eliminar adjunto.', icono: 'error' });
        }
    });

    return {
        open(entidadTipo, entidadId, labelDoc = '') {
            currentTipo = entidadTipo;
            currentId = Number(entidadId);
            if (inpTipo) inpTipo.value = currentTipo;
            if (inpId) inpId.value = String(currentId);
            if (tituloEl) {
                tituloEl.textContent = labelDoc
                    ? `Evidencia / Adjuntos — ${labelDoc}`
                    : 'Evidencia / Documentos Adjuntos';
            }
            form?.reset();
            if (inpTipo) inpTipo.value = currentTipo;
            if (inpId) inpId.value = String(currentId);
            modal.show();
            recargarLista();
        },
    };
}
