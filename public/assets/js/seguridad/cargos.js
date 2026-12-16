/**
 * Módulo Seguridad — Gestión de Cargos y Matriz de Permisos RBAC.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpCargosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});

    // Cache en memoria de filas actuales para abrir modales sin consultas extra innecesarias
    const cargosCache = new Map();

    // Elementos de KPI y tabla
    const kpiTotal = document.getElementById('kpiCargosTotal');
    const kpiActivos = document.getElementById('kpiCargosActivos');
    const kpiInactivos = document.getElementById('kpiCargosInactivos');
    const tbody = document.getElementById('cargosTableBody');
    const tableWrapper = document.getElementById('cargosTableWrapper');
    const stateEl = document.getElementById('cargosTableState');
    const summaryEl = document.getElementById('cargosSummary');
    const paginationEl = document.getElementById('cargosPagination');
    const perPageSelect = document.getElementById('cargosPerPage');
    const searchInput = document.getElementById('cargosSearch');
    const filterEstado = document.getElementById('cargosFilterEstado');
    const btnLimpiarFiltros = document.getElementById('btnLimpiarFiltrosCargos');
    const btnNuevoCargo = document.getElementById('btnNuevoCargo');

    // Modal Crear/Editar cargo
    const modalCargoEl = document.getElementById('modalCargo');
    const modalCargo = modalCargoEl ? new window.bootstrap.Modal(modalCargoEl) : null;
    const formCargo = document.getElementById('formCargo');
    const modalCargoTitleText = document.getElementById('modalCargoTitleText');
    const inputCargoId = document.getElementById('cargo_id');
    const inputCargoCodigo = document.getElementById('cargo_codigo');
    const inputCargoNombre = document.getElementById('cargo_nombre');
    const inputCargoDesc = document.getElementById('cargo_descripcion');
    const btnGuardarCargo = document.getElementById('btnGuardarCargo');

    // Modal Duplicar cargo
    const modalDuplicarEl = document.getElementById('modalDuplicarCargo');
    const modalDuplicar = modalDuplicarEl ? new window.bootstrap.Modal(modalDuplicarEl) : null;
    const formDuplicar = document.getElementById('formDuplicarCargo');
    const inputDupOrigenId = document.getElementById('dup_origen_id');
    const dupOrigenNombre = document.getElementById('dupOrigenNombre');
    const inputDupCodigo = document.getElementById('dup_codigo');
    const inputDupNombre = document.getElementById('dup_nombre');
    const inputDupDesc = document.getElementById('dup_descripcion');
    const btnConfirmarDup = document.getElementById('btnConfirmarDuplicarCargo');

    // Modal Matriz de permisos
    const modalPermisosEl = document.getElementById('modalPermisosCargo');
    const modalPermisos = modalPermisosEl ? new window.bootstrap.Modal(modalPermisosEl) : null;
    const inputPermisosCargoId = document.getElementById('permisos_cargo_id');
    const permisosCargoNombre = document.getElementById('permisosCargoNombre');
    const permisosSistemaAviso = document.getElementById('permisosSistemaAviso');
    const permisosContadorBadge = document.getElementById('permisosContadorBadge');
    const permisosQuickActions = document.getElementById('permisosQuickActions');
    const permisosContainer = document.getElementById('permisosMatrizContainer');
    const btnGuardarPermisos = document.getElementById('btnGuardarPermisosCargo');
    const btnMarcarTodos = document.getElementById('btnPermisosMarcarTodos');
    const btnSoloLectura = document.getElementById('btnPermisosSoloLectura');
    const btnLimpiarPermisos = document.getElementById('btnPermisosLimpiar');

    let cargoFormDirty = false;
    let dupFormDirty = false;
    let matrizDirty = false;
    let matrizSoloLectura = false;
    let totalPermisosCatalogo = 0;

    function parseJsonSafe(raw, fallback) {
        try {
            return raw ? JSON.parse(raw) : fallback;
        } catch {
            return fallback;
        }
    }

    function clearFormErrors(form) {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
        });
    }

    function applyFormErrors(form, errors) {
        if (!errors || typeof errors !== 'object') {
            return;
        }
        for (const [field, msg] of Object.entries(errors)) {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) {
                input.classList.add('is-invalid');
            }
            const feedback = form.querySelector(`[data-error-for="${field}"]`);
            if (feedback) {
                feedback.textContent = String(msg);
            }
        }
    }

    function setButtonBusy(btn, busy, loadingText = 'Guardando...') {
        if (!btn) {
            return;
        }
        if (busy) {
            if (!btn.dataset.originalHtml) {
                btn.dataset.originalHtml = btn.innerHTML;
            }
            btn.disabled = true;
            btn.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>${escapeHtml(loadingText)}</span>`;
        } else {
            btn.disabled = false;
            if (btn.dataset.originalHtml) {
                btn.innerHTML = btn.dataset.originalHtml;
            }
        }
    }

    function bindModalUnsavedGuard(modalEl, isDirtyFn, resetDirtyFn) {
        if (!modalEl) {
            return;
        }
        modalEl.addEventListener('hide.bs.modal', (event) => {
            if (!isDirtyFn()) {
                return;
            }
            event.preventDefault();
            confirmarAccion({
                titulo: 'Cambios sin guardar',
                texto: 'Tienes cambios pendientes. Si cierras ahora se perderán.',
                textoConfirmar: 'Descartar cambios',
                textoCancelar: 'Seguir editando',
                icono: 'warning',
                peligro: true,
            }).then((confirmed) => {
                if (confirmed) {
                    resetDirtyFn();
                    const instance = window.bootstrap.Modal.getInstance(modalEl);
                    instance?.hide();
                }
            });
        });
    }

    bindModalUnsavedGuard(modalCargoEl, () => cargoFormDirty, () => { cargoFormDirty = false; });
    bindModalUnsavedGuard(modalDuplicarEl, () => dupFormDirty, () => { dupFormDirty = false; });
    bindModalUnsavedGuard(modalPermisosEl, () => matrizDirty, () => { matrizDirty = false; });

    window.addEventListener('erp:force-close-modals', () => {
        cargoFormDirty = false;
        dupFormDirty = false;
        matrizDirty = false;
    });

    formCargo?.addEventListener('input', () => { cargoFormDirty = true; });
    formDuplicar?.addEventListener('input', () => { dupFormDirty = true; });

    // Tabla paginada desde servidor
    const tablaCargos = createServerTable({
        endpoint: `${baseUrl}/seguridad/cargos/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiarFiltros,
        extraFilters: [{ name: 'estado', element: filterEstado }],
        emptyTitle: 'Sin cargos registrados',
        emptyMessage: 'Crea tu primer cargo para configurar permisos del ERP.',
        emptyFilteredMessage: 'No se encontraron cargos con los criterios ingresados.',
        onLoaded: ({ items, data }) => {
            cargosCache.clear();
            items.forEach((item) => cargosCache.set(Number(item.id), item));

            const resumen = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(resumen.total ?? 0);
            if (kpiActivos) kpiActivos.textContent = String(resumen.activos ?? 0);
            if (kpiInactivos) kpiInactivos.textContent = String(resumen.inactivos ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const esSistema = Boolean(item.es_sistema);
            const activo = item.estado === 'ACTIVO';
            const totalPerms = Number(item.permisos_total ?? 0);
            const catTotal = Math.max(1, Number(item.catalogo_total ?? 1));
            const pct = Math.min(100, Math.round((totalPerms / catTotal) * 100));

            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;

            const badgeSistema = esSistema
                ? '<span class="badge erp-badge-info ms-1">Sistema</span>'
                : '';

            const btns = [];
            btns.push(`
                <button type="button" class="btn btn-outline-primary erp-seg-action-btn" data-action="permisos" data-id="${id}" title="Configurar permisos RBAC">
                    ${renderIcon('permisos')}<span>Permisos</span>
                </button>
            `);

            if (perms.editar) {
                btns.push(`
                    <button type="button" class="btn btn-outline-secondary erp-seg-action-btn" data-action="editar" data-id="${id}" title="Editar cargo">
                        ${renderIcon('editar')}
                    </button>
                `);
            }

            if (perms.duplicar) {
                btns.push(`
                    <button type="button" class="btn btn-outline-secondary erp-seg-action-btn" data-action="duplicar" data-id="${id}" title="Duplicar cargo con sus permisos">
                        ${renderIcon('duplicar')}
                    </button>
                `);
            }

            if (perms.estado && !esSistema) {
                if (activo) {
                    btns.push(`
                        <button type="button" class="btn btn-outline-danger erp-seg-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar cargo">
                            ${renderIcon('inactivo')}
                        </button>
                    `);
                } else {
                    btns.push(`
                        <button type="button" class="btn btn-outline-success erp-seg-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar cargo">
                            ${renderIcon('activo')}
                        </button>
                    `);
                }
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary">
                        ${escapeHtml(item.codigo)}${badgeSistema}
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.nombre)}</div>
                        ${item.descripcion ? `<div class="small text-secondary">${escapeHtml(item.descripcion)}</div>` : '<div class="small text-muted">Sin descripción</div>'}
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border erp-mono" title="Activos / Total">
                            ${Number(item.usuarios_activos ?? 0)} / ${Number(item.usuarios_total ?? 0)}
                        </span>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="erp-perm-progress flex-grow-1">
                                <div class="erp-perm-progress-bar" style="width: ${pct}%"></div>
                            </div>
                            <span class="small erp-mono text-secondary">${totalPerms}/${catTotal}</span>
                        </div>
                    </td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end">
                        <div class="erp-seg-actions">${btns.join('')}</div>
                    </td>
                </tr>
            `;
        },
    });

    // Abrir modal Nuevo Cargo
    btnNuevoCargo?.addEventListener('click', () => {
        if (!formCargo || !modalCargo) {
            return;
        }
        formCargo.reset();
        clearFormErrors(formCargo);
        inputCargoId.value = '';
        inputCargoCodigo.readOnly = false;
        modalCargoTitleText.textContent = 'Nuevo cargo';
        cargoFormDirty = false;
        modalCargo.show();
    });

    // Guardar Crear / Editar Cargo
    formCargo?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formCargo);

        const id = Number(inputCargoId.value || 0);
        const esEdicion = id > 0;
        const endpoint = esEdicion ? `${baseUrl}/seguridad/cargos/editar` : `${baseUrl}/seguridad/cargos/crear`;

        const payload = {
            id,
            codigo: inputCargoCodigo.value.trim().toUpperCase(),
            nombre: inputCargoNombre.value.trim(),
            descripcion: inputCargoDesc.value.trim(),
        };

        setButtonBusy(btnGuardarCargo, true, esEdicion ? 'Actualizando...' : 'Creando...');
        try {
            const res = await apiFetch(endpoint, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyFormErrors(formCargo, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar el cargo.', tipo: 'error' });
                }
                return;
            }

            cargoFormDirty = false;
            modalCargo?.hide();
            mostrarToast({ mensaje: res.message || 'Cargo guardado correctamente.', tipo: 'exito' });
            await tablaCargos.reload();

            // Al crear un cargo nuevo, abrir directamente su matriz de permisos si tiene permiso
            if (!esEdicion && perms.permisos && Number(res.data?.id) > 0) {
                abrirMatrizPermisos(Number(res.data.id));
            }
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el cargo.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarCargo, false);
        }
    });

    // Guardar Duplicar Cargo
    formDuplicar?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formDuplicar);

        const payload = {
            origen_id: Number(inputDupOrigenId.value || 0),
            codigo: inputDupCodigo.value.trim().toUpperCase(),
            nombre: inputDupNombre.value.trim(),
            descripcion: inputDupDesc.value.trim(),
        };

        setButtonBusy(btnConfirmarDup, true, 'Duplicando...');
        try {
            const res = await apiFetch(`${baseUrl}/seguridad/cargos/duplicar`, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyFormErrors(formDuplicar, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo duplicar el cargo.', tipo: 'error' });
                }
                return;
            }

            dupFormDirty = false;
            modalDuplicar?.hide();
            mostrarToast({ mensaje: res.message || 'Cargo duplicado correctamente.', tipo: 'exito' });
            await tablaCargos.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al duplicar el cargo.', tipo: 'error' });
        } finally {
            setButtonBusy(btnConfirmarDup, false);
        }
    });

    // Delegación de acciones por fila
    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) {
            return;
        }
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id);
        const cargo = cargosCache.get(id);
        if (!cargo) {
            return;
        }

        if (action === 'editar') {
            formCargo.reset();
            clearFormErrors(formCargo);
            inputCargoId.value = String(cargo.id);
            inputCargoCodigo.value = cargo.codigo;
            inputCargoCodigo.readOnly = Boolean(cargo.es_sistema);
            inputCargoNombre.value = cargo.nombre;
            inputCargoDesc.value = cargo.descripcion ?? '';
            modalCargoTitleText.textContent = `Editar cargo — ${cargo.codigo}`;
            cargoFormDirty = false;
            modalCargo?.show();
            return;
        }

        if (action === 'duplicar') {
            formDuplicar.reset();
            clearFormErrors(formDuplicar);
            inputDupOrigenId.value = String(cargo.id);
            dupOrigenNombre.textContent = `${cargo.nombre} (${cargo.codigo})`;
            inputDupCodigo.value = `${cargo.codigo}_COPIA`.slice(0, 50);
            inputDupNombre.value = `${cargo.nombre} (Copia)`.slice(0, 80);
            inputDupDesc.value = cargo.descripcion ?? '';
            dupFormDirty = false;
            modalDuplicar?.show();
            return;
        }

        if (action === 'permisos') {
            abrirMatrizPermisos(id);
            return;
        }

        if (action === 'estado') {
            const nextEstado = btn.dataset.next;
            const desactivar = nextEstado === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar cargo?' : '¿Activar cargo?',
                texto: desactivar
                    ? `El cargo "${cargo.nombre}" dejará de estar disponible para asignar a nuevos usuarios.`
                    : `El cargo "${cargo.nombre}" volverá a estar activo en el sistema.`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) {
                return;
            }

            try {
                const res = await apiFetch(`${baseUrl}/seguridad/cargos/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: nextEstado },
                });
                if (!res.ok) {
                    await mostrarAlerta({
                        titulo: 'Acción no permitida',
                        texto: res.message || 'No se pudo cambiar el estado del cargo.',
                        icono: 'warning',
                    });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tablaCargos.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al actualizar el estado.', tipo: 'error' });
            }
        }
    });

    // --- Matriz de Permisos RBAC ---
    async function abrirMatrizPermisos(cargoId) {
        if (!modalPermisos || !permisosContainer) {
            return;
        }

        matrizDirty = false;
        matrizSoloLectura = !perms.permisos;
        inputPermisosCargoId.value = String(cargoId);
        permisosCargoNombre.textContent = 'Cargando...';
        permisosSistemaAviso.classList.add('d-none');
        permisosQuickActions.classList.toggle('d-none', matrizSoloLectura);
        btnGuardarPermisos.classList.toggle('d-none', matrizSoloLectura);
        permisosContainer.innerHTML = `
            <div class="erp-table-state">
                <span class="fs-4 text-primary">${renderIcon('cargando', 'erp-spin')}</span>
                <div class="small text-secondary mt-2">Cargando matriz de permisos...</div>
            </div>
        `;
        modalPermisos.show();

        try {
            const res = await apiFetch(`${baseUrl}/seguridad/cargos/matriz?id=${cargoId}`, { method: 'GET' });
            if (!res.ok) {
                permisosContainer.innerHTML = `
                    <div class="alert alert-danger mb-0">${escapeHtml(res.message || 'No se pudo cargar la matriz.')}</div>
                `;
                return;
            }

            const { cargo, modulos, total_permisos: total } = res.data;
            totalPermisosCatalogo = Number(total ?? 0);
            permisosCargoNombre.textContent = `${cargo.nombre} (${cargo.codigo})`;
            permisosSistemaAviso.classList.toggle('d-none', !cargo.es_sistema);

            renderMatrizModulos(Array.isArray(modulos) ? modulos : []);
            actualizarContadoresMatriz();
        } catch {
            permisosContainer.innerHTML = '<div class="alert alert-danger mb-0">Error de conexión al cargar la matriz de permisos.</div>';
        }
    }

    function renderMatrizModulos(modulos) {
        if (modulos.length === 0) {
            permisosContainer.innerHTML = '<div class="erp-table-state">No hay permisos configurados en el catálogo.</div>';
            return;
        }

        const html = modulos.map((mod) => {
            const modCode = escapeHtml(mod.codigo);
            const recursosHtml = (mod.recursos ?? []).map((rec) => {
                const recKey = escapeHtml(`${mod.codigo}.${rec.codigo}`);
                const checksHtml = (rec.permisos ?? []).map((p) => {
                    const isVer = p.accion === 'ver';
                    const checked = Boolean(p.asignado);
                    const locked = Boolean(p.bloqueado) || matrizSoloLectura;
                    const pillClasses = [
                        'erp-perm-pill',
                        isVer ? 'is-ver' : '',
                        checked ? 'is-checked' : '',
                        locked ? 'is-locked' : '',
                    ].filter(Boolean).join(' ');

                    return `
                        <label class="${pillClasses}" title="${escapeHtml(p.descripcion || p.codigo)}">
                            <input
                                type="checkbox"
                                class="form-check-input js-perm-check"
                                value="${Number(p.id)}"
                                data-module="${modCode}"
                                data-resource="${recKey}"
                                data-action-type="${escapeHtml(p.accion)}"
                                data-locked="${p.bloqueado ? '1' : '0'}"
                                ${checked ? 'checked' : ''}
                                ${locked ? 'disabled' : ''}
                            >
                            <span>${escapeHtml(p.accion_nombre)}</span>
                            ${p.bloqueado ? renderIcon('password', 'text-secondary') : ''}
                        </label>
                    `;
                }).join('');

                return `
                    <div class="erp-perm-resource-row">
                        <div>
                            <div class="erp-perm-resource-name">${escapeHtml(rec.nombre)}</div>
                        </div>
                        <div class="erp-perm-checks-wrap">${checksHtml}</div>
                    </div>
                `;
            }).join('');

            const moduleToggleHtml = matrizSoloLectura
                ? ''
                : `
                    <div class="form-check form-switch m-0">
                        <input
                            class="form-check-input js-module-toggle"
                            type="checkbox"
                            id="modToggle_${modCode}"
                            data-module="${modCode}"
                        >
                        <label class="form-check-label small fw-medium text-secondary" for="modToggle_${modCode}">
                            Todo el módulo
                        </label>
                    </div>
                `;

            return `
                <section class="erp-perm-module-card" data-module-card="${modCode}">
                    <header class="erp-perm-module-header">
                        <div class="erp-perm-module-title">
                            ${renderIcon('seguridad', 'text-primary')}
                            <span>${escapeHtml(mod.nombre)}</span>
                            <span class="badge bg-white text-secondary border erp-mono js-module-count" data-module="${modCode}">0/0</span>
                        </div>
                        ${moduleToggleHtml}
                    </header>
                    <div>${recursosHtml}</div>
                </section>
            `;
        }).join('');

        permisosContainer.innerHTML = html;
    }

    function syncPillStyle(checkbox) {
        const label = checkbox.closest('.erp-perm-pill');
        if (label) {
            label.classList.toggle('is-checked', checkbox.checked);
        }
    }

    function actualizarContadoresMatriz() {
        const allChecks = Array.from(permisosContainer.querySelectorAll('.js-perm-check'));
        const checkedCount = allChecks.filter((cb) => cb.checked).length;
        permisosContadorBadge.textContent = `${checkedCount} / ${totalPermisosCatalogo} seleccionados`;

        const modCounts = new Map();
        for (const cb of allChecks) {
            const mod = cb.dataset.module ?? '';
            if (!modCounts.has(mod)) {
                modCounts.set(mod, { total: 0, checked: 0 });
            }
            const entry = modCounts.get(mod);
            entry.total += 1;
            if (cb.checked) {
                entry.checked += 1;
            }
        }

        for (const [mod, stats] of modCounts.entries()) {
            const badge = permisosContainer.querySelector(`.js-module-count[data-module="${mod}"]`);
            if (badge) {
                badge.textContent = `${stats.checked}/${stats.total}`;
            }
            const toggle = permisosContainer.querySelector(`.js-module-toggle[data-module="${mod}"]`);
            if (toggle) {
                toggle.checked = stats.total > 0 && stats.checked === stats.total;
                toggle.indeterminate = stats.checked > 0 && stats.checked < stats.total;
            }
        }
    }

    // Dependencias automáticas dentro de la matriz (acción -> ver / quitar ver -> quitar acciones)
    permisosContainer?.addEventListener('change', (event) => {
        const target = event.target;
        if (target.classList.contains('js-module-toggle')) {
            const mod = target.dataset.module;
            const mark = target.checked;
            permisosContainer.querySelectorAll(`.js-perm-check[data-module="${mod}"]`).forEach((cb) => {
                if (cb.disabled) {
                    return;
                }
                cb.checked = mark;
                syncPillStyle(cb);
            });
            matrizDirty = true;
            actualizarContadoresMatriz();
            return;
        }

        if (!target.classList.contains('js-perm-check')) {
            return;
        }

        const resource = target.dataset.resource;
        const actionType = target.dataset.actionType;

        if (actionType !== 'ver' && target.checked) {
            const verCb = permisosContainer.querySelector(
                `.js-perm-check[data-resource="${resource}"][data-action-type="ver"]`
            );
            if (verCb && !verCb.checked) {
                verCb.checked = true;
                syncPillStyle(verCb);
            }
        } else if (actionType === 'ver' && !target.checked) {
            permisosContainer.querySelectorAll(`.js-perm-check[data-resource="${resource}"]`).forEach((cb) => {
                if (cb === target || cb.disabled) {
                    return;
                }
                cb.checked = false;
                syncPillStyle(cb);
            });
        }

        syncPillStyle(target);
        matrizDirty = true;
        actualizarContadoresMatriz();
    });

    btnMarcarTodos?.addEventListener('click', () => {
        permisosContainer.querySelectorAll('.js-perm-check').forEach((cb) => {
            if (!cb.disabled) {
                cb.checked = true;
                syncPillStyle(cb);
            }
        });
        matrizDirty = true;
        actualizarContadoresMatriz();
    });

    btnSoloLectura?.addEventListener('click', () => {
        permisosContainer.querySelectorAll('.js-perm-check').forEach((cb) => {
            if (!cb.disabled) {
                cb.checked = cb.dataset.actionType === 'ver';
                syncPillStyle(cb);
            }
        });
        matrizDirty = true;
        actualizarContadoresMatriz();
    });

    btnLimpiarPermisos?.addEventListener('click', () => {
        permisosContainer.querySelectorAll('.js-perm-check').forEach((cb) => {
            if (!cb.disabled) {
                cb.checked = false;
                syncPillStyle(cb);
            }
        });
        matrizDirty = true;
        actualizarContadoresMatriz();
    });

    btnGuardarPermisos?.addEventListener('click', async () => {
        const cargoId = Number(inputPermisosCargoId.value || 0);
        if (cargoId <= 0) {
            return;
        }

        const permisoIds = Array.from(permisosContainer.querySelectorAll('.js-perm-check:checked'))
            .map((cb) => Number(cb.value))
            .filter((n) => n > 0);

        setButtonBusy(btnGuardarPermisos, true, 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/seguridad/cargos/permisos`, {
                method: 'POST',
                bodyJson: { cargo_id: cargoId, permiso_ids: permisoIds },
            });

            if (!res.ok) {
                mostrarToast({ mensaje: res.message || 'No se pudieron guardar los permisos.', tipo: 'error' });
                return;
            }

            matrizDirty = false;
            modalPermisos?.hide();
            mostrarToast({ mensaje: res.message || 'Permisos guardados correctamente.', tipo: 'exito' });
            await tablaCargos.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar permisos.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarPermisos, false);
        }
    });

    // Carga inicial
    tablaCargos.load();
}
