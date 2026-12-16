/**
 * Módulo Seguridad — Administración de Usuarios, Asignación de Cargos y Control de Sesiones.
 */
import { apiFetch } from '../core/api.js';
import { getIconClass, renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpUsuariosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const currentUserId = Number(rootEl.dataset.currentUserId || 0);
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const usuariosCache = new Map();

    // KPIs y tabla
    const kpiTotal = document.getElementById('kpiUsuariosTotal');
    const kpiActivos = document.getElementById('kpiUsuariosActivos');
    const kpiInactivos = document.getElementById('kpiUsuariosInactivos');
    const kpiSesiones = document.getElementById('kpiUsuariosSesiones');
    const tbody = document.getElementById('usuariosTableBody');
    const tableWrapper = document.getElementById('usuariosTableWrapper');
    const stateEl = document.getElementById('usuariosTableState');
    const summaryEl = document.getElementById('usuariosSummary');
    const paginationEl = document.getElementById('usuariosPagination');
    const perPageSelect = document.getElementById('usuariosPerPage');
    const searchInput = document.getElementById('usuariosSearch');
    const filterCargo = document.getElementById('usuariosFilterCargo');
    const filterEstado = document.getElementById('usuariosFilterEstado');
    const btnLimpiarFiltros = document.getElementById('btnLimpiarFiltrosUsuarios');
    const btnNuevoUsuario = document.getElementById('btnNuevoUsuario');

    // Modal Crear / Editar usuario
    const modalUsuarioEl = document.getElementById('modalUsuario');
    const modalUsuario = modalUsuarioEl ? new window.bootstrap.Modal(modalUsuarioEl) : null;
    const formUsuario = document.getElementById('formUsuario');
    const modalUsuarioTitleText = document.getElementById('modalUsuarioTitleText');
    const inputUsrId = document.getElementById('usr_id');
    const inputUsrNombres = document.getElementById('usr_nombres');
    const inputUsrApellidos = document.getElementById('usr_apellidos');
    const inputUsrUsuario = document.getElementById('usr_usuario');
    const selectUsrCargo = document.getElementById('usr_cargo_id');
    const inputUsrCorreo = document.getElementById('usr_correo');
    const inputUsrCelular = document.getElementById('usr_celular');
    const usrPasswordSection = document.getElementById('usrPasswordSection');
    const inputUsrPass = document.getElementById('usr_password_temporal');
    const checkUsrDebeCambiar = document.getElementById('usr_debe_cambiar_clave');
    const checkUsrTodosAlmacenes = document.getElementById('usr_acceso_todos_almacenes');
    const usrAlmacenesBox = document.getElementById('usrAlmacenesBox');
    const btnGenerarClaveCrear = document.getElementById('btnGenerarClaveCrear');
    const btnGuardarUsuario = document.getElementById('btnGuardarUsuario');

    // Modal Restablecer contraseña
    const modalResetEl = document.getElementById('modalResetClave');
    const modalReset = modalResetEl ? new window.bootstrap.Modal(modalResetEl) : null;
    const formReset = document.getElementById('formResetClave');
    const inputResetId = document.getElementById('reset_usr_id');
    const resetUsrNombre = document.getElementById('resetUsrNombre');
    const inputResetPass = document.getElementById('reset_password_temporal');
    const inputResetConfirm = document.getElementById('reset_confirmar_password');
    const checkResetDebeCambiar = document.getElementById('reset_debe_cambiar_clave');
    const btnGenerarClaveReset = document.getElementById('btnGenerarClaveReset');
    const btnConfirmarReset = document.getElementById('btnConfirmarResetClave');

    let usuarioFormDirty = false;
    let resetFormDirty = false;

    function parseJsonSafe(raw, fallback) {
        try {
            return raw ? JSON.parse(raw) : fallback;
        } catch {
            return fallback;
        }
    }

    function obtenerIniciales(nombreCompleto) {
        const partes = String(nombreCompleto ?? '').trim().split(/\s+/).filter(Boolean);
        return partes.slice(0, 2).map((p) => p.charAt(0).toUpperCase()).join('') || 'U';
    }

    function generarClaveSegura() {
        const mayus = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const minus = 'abcdefghijkmnopqrstuvwxyz';
        const nums = '23456789';
        const syms = '*#@!';
        const pick = (pool) => pool.charAt(Math.floor(Math.random() * pool.length));
        const chars = [
            pick(mayus), pick(mayus),
            pick(minus), pick(minus), pick(minus),
            pick(nums), pick(nums), pick(nums),
            pick(syms),
        ];
        for (let i = chars.length - 1; i > 0; i -= 1) {
            const j = Math.floor(Math.random() * (i + 1));
            [chars[i], chars[j]] = [chars[j], chars[i]];
        }
        return chars.join('');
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

    bindModalUnsavedGuard(modalUsuarioEl, () => usuarioFormDirty, () => { usuarioFormDirty = false; });
    bindModalUnsavedGuard(modalResetEl, () => resetFormDirty, () => { resetFormDirty = false; });

    formUsuario?.addEventListener('input', () => { usuarioFormDirty = true; });
    formUsuario?.addEventListener('change', () => { usuarioFormDirty = true; });
    formReset?.addEventListener('input', () => { resetFormDirty = true; });

    function toggleAlmacenesBox() {
        if (!checkUsrTodosAlmacenes || !usrAlmacenesBox) return;
        usrAlmacenesBox.classList.toggle('d-none', checkUsrTodosAlmacenes.checked);
    }

    function setSelectedAlmacenes(ids = []) {
        const set = new Set(ids.map((n) => Number(n)));
        formUsuario?.querySelectorAll('.js-usr-almacen-check').forEach((cb) => {
            cb.checked = set.has(Number(cb.value));
            const pill = cb.closest('.erp-perm-pill');
            if (pill) pill.classList.toggle('is-checked', cb.checked);
        });
    }

    checkUsrTodosAlmacenes?.addEventListener('change', toggleAlmacenesBox);
    usrAlmacenesBox?.addEventListener('change', (event) => {
        if (event.target.classList.contains('js-usr-almacen-check')) {
            const pill = event.target.closest('.erp-perm-pill');
            if (pill) pill.classList.toggle('is-checked', event.target.checked);
        }
    });

    // Mostrar/ocultar contraseñas
    document.querySelectorAll('[data-erp-toggle-pass]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-erp-toggle-pass');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = getIconClass(show ? 'ocultar' : 'ver');
            }
        });
    });

    btnGenerarClaveCrear?.addEventListener('click', () => {
        if (!inputUsrPass) return;
        inputUsrPass.value = generarClaveSegura();
        inputUsrPass.type = 'text';
        usuarioFormDirty = true;
    });

    btnGenerarClaveReset?.addEventListener('click', () => {
        if (!inputResetPass || !inputResetConfirm) return;
        const clave = generarClaveSegura();
        inputResetPass.value = clave;
        inputResetConfirm.value = clave;
        inputResetPass.type = 'text';
        inputResetConfirm.type = 'text';
        resetFormDirty = true;
    });

    // Tabla paginada desde servidor
    const tablaUsuarios = createServerTable({
        endpoint: `${baseUrl}/seguridad/usuarios/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiarFiltros,
        extraFilters: [
            { name: 'cargo_id', element: filterCargo },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin usuarios encontrados',
        emptyMessage: 'Aún no existen usuarios registrados.',
        emptyFilteredMessage: 'No se encontraron usuarios con los filtros aplicados.',
        onLoaded: ({ items, data }) => {
            usuariosCache.clear();
            items.forEach((item) => usuariosCache.set(Number(item.id), item));

            const resumen = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(resumen.total ?? 0);
            if (kpiActivos) kpiActivos.textContent = String(resumen.activos ?? 0);
            if (kpiInactivos) kpiInactivos.textContent = String(resumen.inactivos ?? 0);
            if (kpiSesiones) kpiSesiones.textContent = String(resumen.sesiones_activas ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const esPropio = id === currentUserId;
            const activo = item.estado === 'ACTIVO';
            const sesiones = Number(item.sesiones_activas ?? 0);

            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;

            const extraFlags = [];
            if (esPropio) {
                extraFlags.push('<span class="badge erp-badge-info ms-1">Tú</span>');
            }
            if (item.debe_cambiar_clave) {
                extraFlags.push('<span class="badge erp-badge-warning ms-1" title="Debe cambiar clave al ingresar">Clave temp.</span>');
            }
            if (item.bloqueado) {
                extraFlags.push('<span class="badge erp-badge-danger ms-1" title="Bloqueado por intentos fallidos">Bloqueado</span>');
            }

            const contactoParts = [];
            if (item.correo) {
                contactoParts.push(`<div>${renderIcon('correo', 'text-secondary me-1')}${escapeHtml(item.correo)}</div>`);
            }
            if (item.celular) {
                contactoParts.push(`<div class="erp-mono text-secondary">${renderIcon('telefono', 'me-1')}${escapeHtml(item.celular)}</div>`);
            }
            const contactoHtml = contactoParts.length > 0
                ? `<div class="small">${contactoParts.join('')}</div>`
                : '<span class="small text-muted">Sin datos</span>';

            const sesionesBadge = sesiones > 0
                ? `<span class="badge erp-badge-info erp-mono">${renderIcon('dispositivos', 'me-1')}${sesiones}</span>`
                : '<span class="badge bg-light text-secondary border erp-mono">0</span>';

            const btns = [];
            if (perms.editar) {
                btns.push(`
                    <button type="button" class="btn btn-outline-primary erp-seg-action-btn" data-action="editar" data-id="${id}" title="Editar usuario y cargo">
                        ${renderIcon('editar')}
                    </button>
                `);
            }
            if (perms.reset_clave && !esPropio) {
                btns.push(`
                    <button type="button" class="btn btn-outline-secondary erp-seg-action-btn" data-action="reset-clave" data-id="${id}" title="Asignar contraseña temporal">
                        ${renderIcon('password')}
                    </button>
                `);
            }
            if (perms.cerrar_sesiones && sesiones > 0) {
                btns.push(`
                    <button type="button" class="btn btn-outline-warning erp-seg-action-btn" data-action="cerrar-sesiones" data-id="${id}" title="Cerrar sesiones activas">
                        ${renderIcon('logout')}
                    </button>
                `);
            }
            if (perms.estado && !esPropio) {
                if (activo) {
                    btns.push(`
                        <button type="button" class="btn btn-outline-danger erp-seg-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar usuario">
                            ${renderIcon('inactivo')}
                        </button>
                    `);
                } else {
                    btns.push(`
                        <button type="button" class="btn btn-outline-success erp-seg-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar usuario">
                            ${renderIcon('activo')}
                        </button>
                    `);
                }
            }

            const alcanceHtml = item.acceso_todos_almacenes
                ? '<span class="badge bg-light text-secondary border mt-1">Todos los almacenes</span>'
                : `<span class="badge erp-badge-info mt-1">${Array.isArray(item.almacen_ids) ? item.almacen_ids.length : 0} almacén(es)</span>`;

            return `
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="erp-seg-avatar" aria-hidden="true">${escapeHtml(obtenerIniciales(item.nombre_completo))}</span>
                            <div>
                                <div class="fw-semibold text-dark">
                                    ${escapeHtml(item.nombre_completo)}${extraFlags.join('')}
                                </div>
                                <div class="small erp-mono text-secondary">@${escapeHtml(item.usuario)}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="fw-medium text-dark">${escapeHtml(item.cargo_nombre)}</div>
                        <div class="small erp-mono text-secondary">${escapeHtml(item.cargo_codigo)}</div>
                        <div>${alcanceHtml}</div>
                    </td>
                    <td>${contactoHtml}</td>
                    <td class="erp-mono small text-secondary">${escapeHtml(item.ultimo_acceso_ui)}</td>
                    <td class="text-center">${sesionesBadge}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end">
                        <div class="erp-seg-actions">${btns.join('')}</div>
                    </td>
                </tr>
            `;
        },
    });

    // Abrir modal Nuevo Usuario
    btnNuevoUsuario?.addEventListener('click', () => {
        if (!formUsuario || !modalUsuario) return;
        formUsuario.reset();
        clearFormErrors(formUsuario);
        inputUsrId.value = '';
        inputUsrPass.type = 'password';
        checkUsrDebeCambiar.checked = true;
        if (checkUsrTodosAlmacenes) checkUsrTodosAlmacenes.checked = true;
        setSelectedAlmacenes([]);
        toggleAlmacenesBox();
        usrPasswordSection?.classList.remove('d-none');
        modalUsuarioTitleText.textContent = 'Nuevo usuario';
        usuarioFormDirty = false;
        modalUsuario.show();
    });

    // Guardar Crear / Editar Usuario
    formUsuario?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formUsuario);

        const id = Number(inputUsrId.value || 0);
        const esEdicion = id > 0;
        const endpoint = esEdicion ? `${baseUrl}/seguridad/usuarios/editar` : `${baseUrl}/seguridad/usuarios/crear`;

        const accesoTodos = checkUsrTodosAlmacenes ? checkUsrTodosAlmacenes.checked : true;
        const almacenIds = accesoTodos
            ? []
            : Array.from(formUsuario.querySelectorAll('.js-usr-almacen-check:checked')).map((cb) => Number(cb.value));

        const payload = {
            id,
            nombres: inputUsrNombres.value.trim(),
            apellidos: inputUsrApellidos.value.trim(),
            usuario: inputUsrUsuario.value.trim().toLowerCase(),
            cargo_id: Number(selectUsrCargo.value || 0),
            correo: inputUsrCorreo.value.trim(),
            celular: inputUsrCelular.value.trim(),
            acceso_todos_almacenes: accesoTodos,
            almacen_ids: almacenIds,
        };

        if (!esEdicion) {
            payload.password_temporal = inputUsrPass.value;
            payload.debe_cambiar_clave = checkUsrDebeCambiar.checked;
        }

        setButtonBusy(btnGuardarUsuario, true, esEdicion ? 'Actualizando...' : 'Creando...');
        try {
            const res = await apiFetch(endpoint, { method: 'POST', bodyJson: payload });
            if (!res.ok) {
                applyFormErrors(formUsuario, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar el usuario.', tipo: 'error' });
                }
                return;
            }

            usuarioFormDirty = false;
            modalUsuario?.hide();
            mostrarToast({ mensaje: res.message || 'Usuario guardado correctamente.', tipo: 'exito' });
            await tablaUsuarios.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el usuario.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarUsuario, false);
        }
    });

    // Guardar Restablecimiento de Contraseña Temporal
    formReset?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formReset);

        const payload = {
            id: Number(inputResetId.value || 0),
            password_temporal: inputResetPass.value,
            confirmar_password: inputResetConfirm.value,
            debe_cambiar_clave: checkResetDebeCambiar.checked,
        };

        setButtonBusy(btnConfirmarReset, true, 'Aplicando...');
        try {
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/reset-clave`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyFormErrors(formReset, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo restablecer la contraseña.', tipo: 'error' });
                }
                return;
            }

            resetFormDirty = false;
            modalReset?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tablaUsuarios.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al restablecer la contraseña.', tipo: 'error' });
        } finally {
            setButtonBusy(btnConfirmarReset, false);
        }
    });

    // Delegación de acciones por fila
    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;

        const action = btn.dataset.action;
        const id = Number(btn.dataset.id);
        const usr = usuariosCache.get(id);
        if (!usr) return;

        if (action === 'editar') {
            formUsuario.reset();
            clearFormErrors(formUsuario);
            inputUsrId.value = String(usr.id);
            inputUsrNombres.value = usr.nombres;
            inputUsrApellidos.value = usr.apellidos;
            inputUsrUsuario.value = usr.usuario;
            selectUsrCargo.value = String(usr.cargo_id);
            inputUsrCorreo.value = usr.correo ?? '';
            inputUsrCelular.value = usr.celular ?? '';
            if (checkUsrTodosAlmacenes) {
                checkUsrTodosAlmacenes.checked = Boolean(usr.acceso_todos_almacenes);
            }
            setSelectedAlmacenes(Array.isArray(usr.almacen_ids) ? usr.almacen_ids : []);
            toggleAlmacenesBox();
            usrPasswordSection?.classList.add('d-none');
            modalUsuarioTitleText.textContent = `Editar usuario — @${usr.usuario}`;
            usuarioFormDirty = false;
            modalUsuario?.show();
            return;
        }

        if (action === 'reset-clave') {
            formReset.reset();
            clearFormErrors(formReset);
            inputResetId.value = String(usr.id);
            resetUsrNombre.textContent = `${usr.nombre_completo} (@${usr.usuario})`;
            inputResetPass.type = 'password';
            inputResetConfirm.type = 'password';
            checkResetDebeCambiar.checked = true;
            resetFormDirty = false;
            modalReset?.show();
            return;
        }

        if (action === 'cerrar-sesiones') {
            const ok = await confirmarAccion({
                titulo: '¿Cerrar sesiones activas?',
                texto: `Se cerrará la sesión en todos los dispositivos donde "@${usr.usuario}" esté conectado.`,
                textoConfirmar: 'Sí, cerrar sesiones',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/seguridad/usuarios/cerrar-sesiones`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Aviso', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tablaUsuarios.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al cerrar sesiones.', tipo: 'error' });
            }
            return;
        }

        if (action === 'estado') {
            const nextEstado = btn.dataset.next;
            const desactivar = nextEstado === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar usuario?' : '¿Activar usuario?',
                texto: desactivar
                    ? `Se bloqueará el acceso de "${usr.nombre_completo}" (@${usr.usuario}) y se cerrarán sus sesiones activas al instante.`
                    : `"${usr.nombre_completo}" (@${usr.usuario}) podrá volver a iniciar sesión en el sistema.`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/seguridad/usuarios/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: nextEstado },
                });
                if (!res.ok) {
                    await mostrarAlerta({
                        titulo: 'Acción no permitida',
                        texto: res.message || 'No se pudo actualizar el estado del usuario.',
                        icono: 'warning',
                    });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tablaUsuarios.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al cambiar el estado.', tipo: 'error' });
            }
        }
    });

    // Carga inicial
    tablaUsuarios.load();
}
