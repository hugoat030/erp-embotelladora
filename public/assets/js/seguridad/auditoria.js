/**
 * Módulo Seguridad — Bitácora Forense (Auditoría) con filtros, visor Diff Antes vs. Después y exportación CSV.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, createSearchSelect, replaceSelectOptions } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpAuditoriaApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';

    const kpiTotal = document.getElementById('kpiAuditTotal');
    const kpiHoy = document.getElementById('kpiAuditHoy');
    const kpiAlertas = document.getElementById('kpiAuditAlertas');
    const kpiCriticos = document.getElementById('kpiAuditCriticos');

    const tbody = document.getElementById('auditTableBody');
    const tableWrapper = document.getElementById('auditTableWrapper');
    const stateEl = document.getElementById('auditTableState');
    const summaryEl = document.getElementById('auditSummary');
    const paginationEl = document.getElementById('auditPagination');
    const perPageSelect = document.getElementById('auditPerPage');

    const searchInput = document.getElementById('auditSearch');
    const filterEntidad = document.getElementById('auditFilterEntidad');
    const filterAccion = document.getElementById('auditFilterAccion');
    const filterUsuario = document.getElementById('auditFilterUsuario');
    const filterFechaDesde = document.getElementById('auditFechaDesde');
    const filterFechaHasta = document.getElementById('auditFechaHasta');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosAudit');
    const btnRecargar = document.getElementById('btnRecargarAuditoria');
    const btnExportar = document.getElementById('btnExportarAuditoria');

    // Modal detalle forense
    const modalEl = document.getElementById('modalDetalleAuditoria');
    const modalDetalle = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const modalTitulo = document.getElementById('auditModalTitulo');
    const modalSubtitulo = document.getElementById('auditModalSubtitulo');
    const modalBody = document.getElementById('auditModalBody');

    const accionesMapa = (() => {
        try {
            const raw = rootEl.dataset.accionesMapa;
            return raw ? JSON.parse(raw) : { todas: [], por_entidad: {} };
        } catch {
            return { todas: [], por_entidad: {} };
        }
    })();

    function mapearAccionesUi(lista) {
        return (Array.isArray(lista) ? lista : []).map((a) => ({
            value: String(a.valor ?? ''),
            label: String(a.etiqueta ?? a.valor ?? ''),
        }));
    }

    function sincronizarAccionesPorEntidad(entidadValor) {
        const entidad = String(entidadValor ?? '').trim();
        const porEntidad = accionesMapa.por_entidad ?? {};
        const fuente = entidad !== '' && Array.isArray(porEntidad[entidad])
            ? porEntidad[entidad]
            : (accionesMapa.todas ?? []);

        replaceSelectOptions(filterAccion, mapearAccionesUi(fuente), {
            emptyLabel: 'Todas las acciones',
            preserveValue: true,
            silent: true,
        });
    }

    // Selectores escalables (Tom Select local con cascada Entidad -> Acción y búsqueda remota de Usuarios)
    createSearchSelect(filterEntidad, {
        placeholder: 'Todas las entidades',
        wrapperClass: 'erp-ts-filter',
    });
    createSearchSelect(filterAccion, {
        placeholder: 'Todas las acciones',
        wrapperClass: 'erp-ts-filter',
    });
    createRemoteSelect(filterUsuario, {
        endpoint: `${baseUrl}/seguridad/auditoria/usuarios`,
        placeholder: 'Buscar usuario...',
        wrapperClass: 'erp-ts-filter-wide',
        limit: 20,
    });

    // Garantizar que la cascada actualice `#auditFilterAccion` antes de que `table.js` dispare la recarga
    filterEntidad?.addEventListener('change', () => {
        sincronizarAccionesPorEntidad(filterEntidad.value);
    });

    const BADGE_CLASS_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
    });

    function badgePorNivel(nivel, etiqueta) {
        const cls = BADGE_CLASS_MAP[nivel] ?? 'erp-badge-info';
        return `<span class="badge ${cls}">${escapeHtml(etiqueta)}</span>`;
    }

    function actualizarUrlExportacion() {
        if (!btnExportar) {
            return;
        }
        const params = new URLSearchParams();
        const valores = {
            q: searchInput?.value.trim() ?? '',
            entidad: filterEntidad?.value.trim() ?? '',
            accion: filterAccion?.value.trim() ?? '',
            usuario_id: filterUsuario?.value.trim() ?? '',
            fecha_desde: filterFechaDesde?.value.trim() ?? '',
            fecha_hasta: filterFechaHasta?.value.trim() ?? '',
        };
        for (const [k, v] of Object.entries(valores)) {
            if (v !== '') {
                params.set(k, v);
            }
        }
        const qs = params.toString();
        btnExportar.href = `${baseUrl}/seguridad/auditoria/exportar${qs ? `?${qs}` : ''}`;
    }

    const tablaAuditoria = createServerTable({
        endpoint: `${baseUrl}/seguridad/auditoria/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'entidad', element: filterEntidad },
            { name: 'accion', element: filterAccion },
            { name: 'usuario_id', element: filterUsuario },
            { name: 'fecha_desde', element: filterFechaDesde },
            { name: 'fecha_hasta', element: filterFechaHasta },
        ],
        onClearFilters: () => {
            sincronizarAccionesPorEntidad('');
        },
        emptyTitle: 'Sin eventos en el rango seleccionado',
        emptyMessage: 'Aún no se han registrado eventos de auditoría.',
        emptyFilteredMessage: 'No se encontraron eventos con los filtros aplicados. Prueba ampliar el rango de fechas o limpiar filtros.',
        onLoaded: ({ data }) => {
            const resumen = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(resumen.total ?? 0);
            if (kpiHoy) kpiHoy.textContent = String(resumen.hoy ?? 0);
            if (kpiAlertas) kpiAlertas.textContent = String(resumen.alertas_acceso ?? 0);
            if (kpiCriticos) kpiCriticos.textContent = String(resumen.cambios_criticos ?? 0);
            actualizarUrlExportacion();
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const entidadIdHtml = item.entidad_id !== null && item.entidad_id !== undefined
                ? `<span class="badge bg-light text-secondary border erp-mono ms-1">#${Number(item.entidad_id)}</span>`
                : '';

            const usuarioSub = item.actor_usuario
                ? `${escapeHtml(item.actor_usuario)} · ${escapeHtml(item.ip_address)}`
                : escapeHtml(item.ip_address);

            return `
                <tr>
                    <td class="erp-mono small text-nowrap">
                        <div class="fw-medium text-dark">${escapeHtml(item.fecha_ui)}</div>
                        <div class="text-muted">ID #${id}</div>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.actor_nombre)}</div>
                        <div class="small erp-mono text-secondary">${usuarioSub}</div>
                    </td>
                    <td>
                        <div>${badgePorNivel(item.nivel, item.accion_etiqueta)}</div>
                        <div class="small erp-mono text-muted mt-1">${escapeHtml(item.accion)}</div>
                    </td>
                    <td>
                        <span class="fw-medium text-dark">${escapeHtml(item.entidad_etiqueta)}</span>${entidadIdHtml}
                        <div class="small text-secondary">${escapeHtml(item.dispositivo)}</div>
                    </td>
                    <td class="small text-secondary erp-audit-summary-cell">
                        ${escapeHtml(item.resumen)}
                    </td>
                    <td class="text-end">
                        <button
                            type="button"
                            class="btn btn-outline-primary erp-seg-action-btn"
                            data-action="detalle"
                            data-id="${id}"
                            title="Ver comparador Antes vs. Después"
                        >
                            ${renderIcon('ver')}<span>Ver detalle</span>
                        </button>
                    </td>
                </tr>
            `;
        },
    });

    btnRecargar?.addEventListener('click', () => {
        tablaAuditoria.reload();
    });

    // Sincronizar URL de exportación cuando cambie cualquier filtro
    [searchInput, filterEntidad, filterAccion, filterUsuario, filterFechaDesde, filterFechaHasta].forEach((el) => {
        el?.addEventListener('change', actualizarUrlExportacion);
        el?.addEventListener('input', actualizarUrlExportacion);
    });
    btnLimpiar?.addEventListener('click', () => {
        window.setTimeout(actualizarUrlExportacion, 0);
    });

    // Abrir modal de detalle forense + comparador Diff
    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action="detalle"]');
        if (!btn) return;

        const id = Number(btn.dataset.id);
        if (id <= 0 || !modalDetalle || !modalBody) return;

        modalTitulo.textContent = `Evento forense #${id}`;
        modalSubtitulo.textContent = 'Cargando información del registro...';
        modalBody.innerHTML = `
            <div class="erp-table-state">
                <span class="fs-4 text-primary">${renderIcon('cargando', 'erp-spin')}</span>
                <div class="small text-secondary mt-2">Cargando detalle forense...</div>
            </div>
        `;
        modalDetalle.show();

        try {
            const res = await apiFetch(`${baseUrl}/seguridad/auditoria/detalle?id=${id}`, { method: 'GET' });
            if (!res.ok) {
                modalBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(res.message || 'No se pudo cargar el detalle.')}</div>`;
                return;
            }

            renderDetalleModal(res.data);
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al consultar el detalle de auditoría.', tipo: 'error' });
            modalBody.innerHTML = '<div class="alert alert-danger mb-0">Error de conexión con el servidor.</div>';
        }
    });

    function renderDetalleModal(data) {
        const reg = data.registro ?? {};
        const diff = Array.isArray(data.diff) ? data.diff : [];
        const permisosDelta = data.permisos_delta ?? null;

        modalTitulo.textContent = `Evento #${reg.id} — ${reg.accion_etiqueta ?? reg.accion}`;
        modalSubtitulo.textContent = `${reg.fecha_ui ?? ''} · ${reg.entidad_etiqueta ?? reg.entidad}${reg.entidad_id ? ` #${reg.entidad_id}` : ''}`;

        const metaGridHtml = `
            <div class="erp-audit-meta-grid mb-4">
                <div class="erp-audit-meta-item">
                    <div class="erp-audit-meta-label">Usuario actor</div>
                    <div class="fw-semibold text-dark">${escapeHtml(reg.actor_nombre)}</div>
                    <div class="small erp-mono text-secondary">
                        ${reg.actor_usuario ? `${escapeHtml(reg.actor_usuario)}` : 'Sistema'}${reg.actor_cargo ? ` · ${escapeHtml(reg.actor_cargo)}` : ''}
                    </div>
                </div>
                <div class="erp-audit-meta-item">
                    <div class="erp-audit-meta-label">Acción ejecutada</div>
                    <div class="mb-1">${badgePorNivel(reg.nivel, reg.accion_etiqueta)}</div>
                    <div class="small erp-mono text-secondary">${escapeHtml(reg.accion)}</div>
                </div>
                <div class="erp-audit-meta-item">
                    <div class="erp-audit-meta-label">Entidad afectada</div>
                    <div class="fw-semibold text-dark">${escapeHtml(reg.entidad_etiqueta)}</div>
                    <div class="small erp-mono text-secondary">${escapeHtml(reg.entidad)}${reg.entidad_id ? ` · ID #${Number(reg.entidad_id)}` : ''}</div>
                </div>
                <div class="erp-audit-meta-item">
                    <div class="erp-audit-meta-label">Origen / Dispositivo</div>
                    <div class="erp-mono fw-medium text-dark">${escapeHtml(reg.ip_address)}</div>
                    <div class="small text-secondary" title="${escapeHtml(reg.user_agent)}">${escapeHtml(reg.dispositivo)}</div>
                </div>
            </div>
        `;

        // Bloque especializado para delta de matriz RBAC
        let permisosDeltaHtml = '';
        if (permisosDelta) {
            const agregados = Array.isArray(permisosDelta.agregados) ? permisosDelta.agregados : [];
            const retirados = Array.isArray(permisosDelta.retirados) ? permisosDelta.retirados : [];

            const addPills = agregados.length > 0
                ? agregados.map((p) => `<span class="badge erp-badge-success erp-mono">+ ${escapeHtml(p)}</span>`).join(' ')
                : '<span class="small text-muted">Ninguno</span>';

            const remPills = retirados.length > 0
                ? retirados.map((p) => `<span class="badge erp-badge-danger erp-mono">- ${escapeHtml(p)}</span>`).join(' ')
                : '<span class="small text-muted">Ninguno</span>';

            permisosDeltaHtml = `
                <div class="erp-card p-3 mb-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h3 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            ${renderIcon('permisos', 'text-primary')}
                            <span>Cambios en Matriz de Permisos RBAC</span>
                        </h3>
                        <span class="badge erp-badge-info erp-mono">
                            ${Number(permisosDelta.total_anterior ?? 0)} → ${Number(permisosDelta.total_nuevo ?? 0)} permisos
                        </span>
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="small fw-semibold text-success mb-2">Permisos otorgados (${agregados.length})</div>
                            <div class="d-flex flex-wrap gap-1">${addPills}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="small fw-semibold text-danger mb-2">Permisos revocados (${retirados.length})</div>
                            <div class="d-flex flex-wrap gap-1">${remPills}</div>
                        </div>
                    </div>
                </div>
            `;
        }

        // Comparador campo por campo Antes vs. Después
        let diffHtml = '';
        if (diff.length > 0) {
            const rowsHtml = diff.map((row) => {
                const tipo = row.tipo;
                let rowClass = '';
                let estadoBadge = '<span class="badge bg-light text-secondary border">Sin cambio</span>';

                if (tipo === 'agregado') {
                    rowClass = 'erp-diff-row-added';
                    estadoBadge = '<span class="badge erp-badge-success">Nuevo</span>';
                } else if (tipo === 'eliminado') {
                    rowClass = 'erp-diff-row-removed';
                    estadoBadge = '<span class="badge erp-badge-danger">Eliminado</span>';
                } else if (tipo === 'modificado') {
                    rowClass = 'erp-diff-row-changed';
                    estadoBadge = '<span class="badge erp-badge-warning">Modificado</span>';
                }

                return `
                    <tr class="${rowClass}">
                        <td class="fw-semibold text-dark">${escapeHtml(row.campo)}</td>
                        <td class="erp-mono small text-secondary text-break">${escapeHtml(row.anterior)}</td>
                        <td class="erp-mono small text-dark text-break">${escapeHtml(row.nuevo)}</td>
                        <td class="text-end">${estadoBadge}</td>
                    </tr>
                `;
            }).join('');

            diffHtml = `
                <div class="mb-3">
                    <h3 class="h6 fw-bold mb-2">Comparador de datos (Antes vs. Después)</h3>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm align-middle mb-0 erp-table">
                            <thead>
                                <tr>
                                    <th>Campo</th>
                                    <th>Valor anterior</th>
                                    <th>Valor nuevo</th>
                                    <th class="text-end">Cambio</th>
                                </tr>
                            </thead>
                            <tbody>${rowsHtml}</tbody>
                        </table>
                    </div>
                </div>
            `;
        } else if (!permisosDelta) {
            diffHtml = `
                <div class="alert alert-light border small mb-3">
                    Este evento no contiene instantáneas de datos adicionales.
                </div>
            `;
        }

        // Bloque técnico JSON colapsable para auditoría avanzada
        const tieneJson = Boolean(data.json_anterior || data.json_nuevo);
        const jsonCollapseHtml = tieneJson ? `
            <details class="erp-audit-raw-details">
                <summary class="small fw-semibold text-secondary">Ver instantánea técnica (JSON original)</summary>
                <div class="row g-3 mt-2">
                    <div class="col-12 col-lg-6">
                        <div class="small fw-semibold text-secondary mb-1">datos_anteriores</div>
                        <pre class="erp-audit-json">${escapeHtml(data.json_anterior ?? 'null')}</pre>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="small fw-semibold text-secondary mb-1">datos_nuevos</div>
                        <pre class="erp-audit-json">${escapeHtml(data.json_nuevo ?? 'null')}</pre>
                    </div>
                </div>
            </details>
        ` : '';

        modalBody.innerHTML = `${metaGridHtml}${permisosDeltaHtml}${diffHtml}${jsonCollapseHtml}`;
    }

    // Carga inicial
    actualizarUrlExportacion();
    tablaAuditoria.load();
}
