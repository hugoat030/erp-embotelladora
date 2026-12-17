/**
 * Módulo Seguridad — Administración de Usuarios, Roles Múltiples y Control de Sesiones.
 */
import { apiFetch } from '../core/api.js';
import { getIconClass, renderIcon } from '../core/icons.js';
import { createMultiSelect, createSearchSelect, getMultiSelectValues, setMultiSelectValues } from '../core/select.js';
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
    const usrHomonimoAlert = document.getElementById('usrHomonimoAlert');
    const usrHomonimoAlertText = document.getElementById('usrHomonimoAlertText');
    const inputUsrUsuario = document.getElementById('usr_usuario');
    const btnSugerirUsuario = document.getElementById('btnSugerirUsuario');
    const selectUsrDocTipo = document.getElementById('usr_documento_tipo');
    const inputUsrDocNumero = document.getElementById('usr_documento_numero');
    const selectUsrCargoId = document.getElementById('usr_cargo_id');
    const inputUsrCorreo = document.getElementById('usr_correo');
    const inputUsrCelular = document.getElementById('usr_celular');
    const usrActivacionSection = document.getElementById('usrActivacionSection');
    const selectUsrVigencia = document.getElementById('usr_vigencia_horas');
    const checkUsrTodosAlmacenes = document.getElementById('usr_acceso_todos_almacenes');
    const usrAlmacenesBox = document.getElementById('usrAlmacenesBox');
    const selectUsrAlmacenIds = document.getElementById('usr_almacen_ids');
    const usrAlmacenesCountBadge = document.getElementById('usrAlmacenesCountBadge');
    const btnGuardarUsuario = document.getElementById('btnGuardarUsuario');

    // Modal Generar enlace de recuperación
    const modalResetEl = document.getElementById('modalResetClave');
    const modalReset = modalResetEl ? new window.bootstrap.Modal(modalResetEl) : null;
    const formReset = document.getElementById('formResetClave');
    const inputResetId = document.getElementById('reset_usr_id');
    const resetUsrNombre = document.getElementById('resetUsrNombre');
    const selectResetVigencia = document.getElementById('reset_vigencia_horas');
    const btnConfirmarReset = document.getElementById('btnConfirmarResetClave');

    // Modal Vista Única de entrega de enlace de activación/recuperación
    const modalEnlaceEl = document.getElementById('modalEnlaceActivacion');
    const modalEnlace = modalEnlaceEl ? new window.bootstrap.Modal(modalEnlaceEl) : null;
    const enlaceModalTitulo = document.getElementById('enlaceModalTitulo');
    const enlaceInfoNombre = document.getElementById('enlaceInfoNombre');
    const enlaceInfoUsuario = document.getElementById('enlaceInfoUsuario');
    const enlaceInfoRoles = document.getElementById('enlaceInfoRoles');
    const enlaceInfoVigencia = document.getElementById('enlaceInfoVigencia');
    const enlaceUrlInput = document.getElementById('enlaceUrlInput');
    const enlaceMensajePreview = document.getElementById('enlaceMensajePreview');
    const btnCopiarSoloEnlace = document.getElementById('btnCopiarSoloEnlace');
    const btnCopiarMensajeEnlace = document.getElementById('btnCopiarMensajeEnlace');
    const btnEnviarWhatsappEnlace = document.getElementById('btnEnviarWhatsappEnlace');
    const btnEnviarCorreoEnlace = document.getElementById('btnEnviarCorreoEnlace');
    let enlaceActualMemoria = null;

    let usuarioFormDirty = false;
    let resetFormDirty = false;
    let homonimoTimer = null;
    let sugerirTimer = null;
    let usuarioEditadoManualmente = false;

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

    async function copiarAlPortapapeles(texto, mensajeExito) {
        if (!texto) return;
        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(texto);
            } else {
                const ta = document.createElement('textarea');
                ta.value = texto;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            mostrarToast({ mensaje: mensajeExito, tipo: 'exito' });
        } catch {
            mostrarToast({ mensaje: 'No se pudo copiar automáticamente. Selecciona el texto y copia manualmente.', tipo: 'advertencia' });
        }
    }

    function construirMensajeActivacion(entrega) {
        const esRecup = entrega.tipo === 'RECUPERACION';
        const titulo = esRecup
            ? `Hola ${entrega.nombre_completo}, se ha generado un enlace para restablecer tu acceso a *${entrega.empresa_nombre}*.`
            : `Hola ${entrega.nombre_completo}, ¡bienvenido(a) a *${entrega.empresa_nombre}*! Tu cuenta de usuario ya fue creada.`;

        const lineas = [
            titulo,
            '',
            `• Usuario: ${entrega.usuario}`,
        ];
        if (entrega.correo) {
            lineas.push(`• Correo: ${entrega.correo}`);
        }
        if (entrega.roles_detalle) {
            lineas.push(`• Cargo: ${entrega.roles_detalle}`);
        }
        lineas.push(
            '',
            'Configura tu contraseña personal ingresando a este enlace único:',
            entrega.url_activacion,
            '',
            `Importante: este enlace es de UN SOLO USO y vence en ${entrega.vigencia_horas} horas (hasta el ${entrega.expira_at_ui}).`,
            `Una vez configurada tu clave, podrás ingresar siempre desde: ${entrega.url_login}`
        );

        return lineas.join('\n');
    }

    function abrirModalEntregaEnlace(entrega) {
        if (!modalEnlace || !entrega) return;
        enlaceActualMemoria = entrega;

        const esRecup = entrega.tipo === 'RECUPERACION';
        if (enlaceModalTitulo) {
            enlaceModalTitulo.textContent = esRecup
                ? 'Enlace de recuperación generado (Vista única)'
                : 'Enlace de activación generado (Vista única)';
        }
        if (enlaceInfoNombre) enlaceInfoNombre.textContent = entrega.nombre_completo || '—';
        if (enlaceInfoUsuario) enlaceInfoUsuario.textContent = entrega.usuario || '';
        if (enlaceInfoRoles) enlaceInfoRoles.textContent = entrega.roles_detalle || '—';
        if (enlaceInfoVigencia) {
            enlaceInfoVigencia.textContent = `${entrega.vigencia_horas}h (hasta ${entrega.expira_at_ui})`;
        }

        const mensaje = construirMensajeActivacion(entrega);
        if (enlaceUrlInput) enlaceUrlInput.value = entrega.url_activacion || '';
        if (enlaceMensajePreview) enlaceMensajePreview.value = mensaje;

        if (btnEnviarWhatsappEnlace) {
            const digits = String(entrega.celular || '').replace(/[^0-9]/g, '');
            const waBase = digits.length >= 9 ? `https://wa.me/${digits}` : 'https://wa.me/';
            btnEnviarWhatsappEnlace.href = `${waBase}?text=${encodeURIComponent(mensaje)}`;
        }

        if (btnEnviarCorreoEnlace) {
            const correo = String(entrega.correo || '').trim();
            if (correo !== '') {
                const asunto = esRecup
                    ? `${entrega.empresa_nombre} — Enlace para restablecer tu acceso`
                    : `${entrega.empresa_nombre} — Activación de tu cuenta de usuario`;
                btnEnviarCorreoEnlace.href = `mailto:${encodeURIComponent(correo)}?subject=${encodeURIComponent(asunto)}&body=${encodeURIComponent(mensaje)}`;
                btnEnviarCorreoEnlace.classList.remove('d-none');
            } else {
                btnEnviarCorreoEnlace.href = '#';
                btnEnviarCorreoEnlace.classList.add('d-none');
            }
        }

        modalEnlace.show();
    }

    btnCopiarSoloEnlace?.addEventListener('click', () => {
        void copiarAlPortapapeles(enlaceUrlInput?.value || '', 'Enlace de activación copiado al portapapeles.');
    });

    btnCopiarMensajeEnlace?.addEventListener('click', () => {
        void copiarAlPortapapeles(enlaceMensajePreview?.value || '', 'Mensaje completo copiado al portapapeles.');
    });

    // Garantía de Vista Única: limpiar memoria y DOM al cerrar el modal
    modalEnlaceEl?.addEventListener('hidden.bs.modal', () => {
        enlaceActualMemoria = null;
        if (enlaceUrlInput) enlaceUrlInput.value = '';
        if (enlaceMensajePreview) enlaceMensajePreview.value = '';
        if (btnEnviarWhatsappEnlace) btnEnviarWhatsappEnlace.href = '#';
        if (btnEnviarCorreoEnlace) btnEnviarCorreoEnlace.href = '#';
    });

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
            const input = form.querySelector(`[name="${field}"], [name="${field}[]"]`);
            if (input) {
                input.classList.add('is-invalid');
                if (input.tomselect?.wrapper) {
                    input.tomselect.wrapper.classList.add('is-invalid');
                }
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

    // Si la sesión expira o se revocan permisos en vivo, liberar guards para cerrar modales sin bloqueo
    window.addEventListener('erp:force-close-modals', () => {
        usuarioFormDirty = false;
        resetFormDirty = false;
    });

    formUsuario?.addEventListener('input', () => { usuarioFormDirty = true; });
    formUsuario?.addEventListener('change', () => { usuarioFormDirty = true; });
    formReset?.addEventListener('input', () => { resetFormDirty = true; });

    // ---------- Cargo / Rol único en Modal Usuario (Tom Select buscable) ----------
    createSearchSelect(selectUsrCargoId, {
        placeholder: 'Buscar y seleccionar un cargo...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
        allowClear: false,
        onChange: () => {
            usuarioFormDirty = true;
        },
    });

    function setSelectedCargo(cargoId = null) {
        if (!selectUsrCargoId) return;
        const val = cargoId && Number(cargoId) > 0 ? String(cargoId) : '';
        if (selectUsrCargoId.tomselect) {
            if (val !== '') {
                selectUsrCargoId.tomselect.setValue(val, true);
            } else {
                selectUsrCargoId.tomselect.clear(true);
            }
            return;
        }
        selectUsrCargoId.value = val;
    }

    // ---------- Autogenerado de nombre de usuario (nombre+numero) ----------
    async function solicitarSugerenciaUsuario(forzar = false) {
        if (!inputUsrUsuario || !inputUsrNombres) return;
        const esEdicion = Number(inputUsrId?.value || 0) > 0;
        if (esEdicion && !forzar) return;
        if (!forzar && usuarioEditadoManualmente) return;

        const nombres = inputUsrNombres.value.trim();
        if (nombres.length < 2) {
            if (forzar) {
                mostrarToast({ mensaje: 'Ingresa primero el nombre para sugerir un usuario.', tipo: 'info' });
            }
            return;
        }

        try {
            const qs = new URLSearchParams({ nombres }).toString();
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/sugerir-usuario?${qs}`, { method: 'GET' });
            if (res.ok && res.data?.usuario) {
                inputUsrUsuario.value = String(res.data.usuario);
                if (forzar) {
                    usuarioEditadoManualmente = false;
                    usuarioFormDirty = true;
                }
            }
        } catch {
            // No bloquear formulario por error de red puntual
        }
    }

    function programarSugerenciaUsuario() {
        const esEdicion = Number(inputUsrId?.value || 0) > 0;
        if (esEdicion || usuarioEditadoManualmente) return;
        window.clearTimeout(sugerirTimer);
        sugerirTimer = window.setTimeout(() => {
            void solicitarSugerenciaUsuario(false);
        }, 350);
    }

    inputUsrNombres?.addEventListener('input', programarSugerenciaUsuario);
    inputUsrUsuario?.addEventListener('input', () => {
        usuarioEditadoManualmente = inputUsrUsuario.value.trim() !== '';
    });
    btnSugerirUsuario?.addEventListener('click', () => {
        void solicitarSugerenciaUsuario(true);
    });

    // ---------- Verificación preventiva no bloqueante de homónimos ----------
    function ocultarAvisoHomonimos() {
        usrHomonimoAlert?.classList.add('d-none');
        if (usrHomonimoAlertText) {
            usrHomonimoAlertText.innerHTML = '';
        }
    }

    async function consultarHomonimos() {
        const nombres = (inputUsrNombres?.value ?? '').trim();
        const apellidos = (inputUsrApellidos?.value ?? '').trim();
        if (nombres.length < 2 || apellidos.length < 2) {
            ocultarAvisoHomonimos();
            return;
        }

        const qs = new URLSearchParams({
            nombres,
            apellidos,
            excluir_id: String(Number(inputUsrId?.value || 0)),
        }).toString();

        try {
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/homonimos?${qs}`, { method: 'GET' });
            if (!res.ok) {
                return;
            }
            const coincidencias = Array.isArray(res.data?.coincidencias) ? res.data.coincidencias : [];
            if (coincidencias.length === 0) {
                ocultarAvisoHomonimos();
                return;
            }

            const listaHtml = coincidencias.map((c) => {
                const docTxt = c.documento_tipo && c.documento_numero
                    ? ` · ${escapeHtml(c.documento_tipo)} ${escapeHtml(c.documento_numero)}`
                    : '';
                const estTxt = c.estado === 'INACTIVO' ? ' (Inactivo)' : '';
                return `<span class="erp-mono fw-semibold">${escapeHtml(c.usuario)}</span>${docTxt}${estTxt}`;
            }).join(', ');

            if (usrHomonimoAlertText) {
                usrHomonimoAlertText.innerHTML = `
                    <strong>Homónimo detectado (aviso informativo):</strong>
                    Ya existe personal con el mismo nombre (${listaHtml}). Puedes continuar si se trata de otra persona; te recomendamos registrar su <strong>DNI/CE</strong> y un <strong>usuario</strong> distintivo.
                `;
            }
            usrHomonimoAlert?.classList.remove('d-none');
        } catch {
            // No interrumpir edición por falla puntual
        }
    }

    function programarConsultaHomonimos() {
        window.clearTimeout(homonimoTimer);
        homonimoTimer = window.setTimeout(() => {
            void consultarHomonimos();
        }, 350);
    }

    inputUsrNombres?.addEventListener('input', programarConsultaHomonimos);
    inputUsrApellidos?.addEventListener('input', programarConsultaHomonimos);

    // ---------- Almacenes físicos (Tom Select múltiple agrupado por Sucursal) ----------
    function actualizarContadorAlmacenes() {
        if (!usrAlmacenesCountBadge || !checkUsrTodosAlmacenes) return;
        if (checkUsrTodosAlmacenes.checked) {
            usrAlmacenesCountBadge.classList.add('d-none');
            return;
        }
        const total = getMultiSelectValues(selectUsrAlmacenIds).length;
        usrAlmacenesCountBadge.textContent = `${total} selec.`;
        usrAlmacenesCountBadge.classList.remove('d-none');
    }

    createMultiSelect(selectUsrAlmacenIds, {
        placeholder: 'Buscar y seleccionar almacenes por código, nombre o planta...',
        onChange: () => {
            usuarioFormDirty = true;
            actualizarContadorAlmacenes();
        },
    });

    function toggleAlmacenesBox() {
        if (!checkUsrTodosAlmacenes || !usrAlmacenesBox) return;
        usrAlmacenesBox.classList.toggle('d-none', checkUsrTodosAlmacenes.checked);
        actualizarContadorAlmacenes();
    }

    function setSelectedAlmacenes(ids = []) {
        setMultiSelectValues(selectUsrAlmacenIds, ids, true);
        actualizarContadorAlmacenes();
    }

    checkUsrTodosAlmacenes?.addEventListener('change', toggleAlmacenesBox);

    // Mostrar/ocultar contraseñas (si existen controles en pantalla)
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

    // ---------- Selector buscable de cargos (Tom Select) ----------
    createSearchSelect(filterCargo, {
        placeholder: 'Todos los cargos',
        wrapperClass: 'erp-ts-filter',
    });

    // ---------- Tabla paginada desde servidor ----------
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
            if (item.activacion_estado === 'PENDIENTE') {
                extraFlags.push(`<span class="badge erp-badge-warning ms-1" title="Enlace de activación vigente hasta ${escapeHtml(item.activacion_expira_ui || '')}">Pendiente activar</span>`);
            } else if (item.activacion_estado === 'VENCIDA') {
                extraFlags.push(`<span class="badge erp-badge-danger ms-1" title="Enlace venció el ${escapeHtml(item.activacion_expira_ui || '')} — genera uno nuevo">Enlace vencido</span>`);
            } else if (item.debe_cambiar_clave) {
                extraFlags.push('<span class="badge erp-badge-warning ms-1" title="Debe cambiar clave al ingresar">Cambio pendiente</span>');
            }
            if (item.bloqueado) {
                extraFlags.push('<span class="badge erp-badge-danger ms-1" title="Bloqueado por intentos fallidos">Bloqueado</span>');
            }

            const docBadge = item.documento_tipo && item.documento_numero
                ? ` <span class="text-muted">·</span> <span class="erp-mono">${escapeHtml(item.documento_tipo)} ${escapeHtml(item.documento_numero)}</span>`
                : '';

            const cargosList = Array.isArray(item.cargos) ? item.cargos : [];
            const rolesBadgesHtml = cargosList.length > 0
                ? cargosList.map((c) => {
                    const isPrincipal = Boolean(c.es_principal);
                    const isInactivo = c.estado !== 'ACTIVO';
                    const cls = isInactivo
                        ? 'badge erp-badge-danger'
                        : (isPrincipal ? 'badge erp-badge-info' : 'badge bg-light text-dark border');
                    const title = isInactivo
                        ? `${c.nombre} (${c.codigo}) — Cargo inactivo`
                        : `${c.nombre} (${c.codigo})${isPrincipal ? ' — Rol principal' : ''}`;
                    return `<span class="${cls}" title="${escapeHtml(title)}">${escapeHtml(c.nombre)}</span>`;
                }).join('')
                : `<span class="badge bg-light text-secondary border">${escapeHtml(item.cargo_nombre || 'Sin rol')}</span>`;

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
                    <button type="button" class="btn btn-outline-primary erp-seg-action-btn" data-action="editar" data-id="${id}" title="Editar usuario y roles">
                        ${renderIcon('editar')}
                    </button>
                `);
            }
            if (perms.reset_clave && !esPropio) {
                btns.push(`
                    <button type="button" class="btn btn-outline-secondary erp-seg-action-btn" data-action="reset-clave" data-id="${id}" title="Generar enlace de activación / recuperación">
                        ${renderIcon('enlace')}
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
                                <div class="small text-secondary">
                                    <span class="erp-mono">${escapeHtml(item.usuario)}</span>${docBadge}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="erp-roles-pills-wrap">${rolesBadgesHtml}</div>
                        <div class="d-flex flex-wrap gap-1">${alcanceHtml}</div>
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

    // ---------- Modal Nuevo / Editar Usuario ----------
    btnNuevoUsuario?.addEventListener('click', () => {
        if (!formUsuario || !modalUsuario) return;
        formUsuario.reset();
        clearFormErrors(formUsuario);
        ocultarAvisoHomonimos();
        inputUsrId.value = '';
        usuarioEditadoManualmente = false;
        btnSugerirUsuario?.classList.remove('d-none');
        if (selectUsrDocTipo) selectUsrDocTipo.value = '';
        if (inputUsrDocNumero) inputUsrDocNumero.value = '';
        if (selectUsrVigencia) selectUsrVigencia.value = '24';
        setSelectedCargo(null);
        if (checkUsrTodosAlmacenes) checkUsrTodosAlmacenes.checked = true;
        setSelectedAlmacenes([]);
        toggleAlmacenesBox();
        usrActivacionSection?.classList.remove('d-none');
        modalUsuarioTitleText.textContent = 'Nuevo usuario';
        usuarioFormDirty = false;
        modalUsuario.show();
    });

    formUsuario?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formUsuario);

        const id = Number(inputUsrId.value || 0);
        const esEdicion = id > 0;
        const endpoint = esEdicion ? `${baseUrl}/seguridad/usuarios/editar` : `${baseUrl}/seguridad/usuarios/crear`;

        const cargoId = Number(selectUsrCargoId?.value || 0);

        const accesoTodos = checkUsrTodosAlmacenes ? checkUsrTodosAlmacenes.checked : true;
        const almacenIds = accesoTodos
            ? []
            : getMultiSelectValues(selectUsrAlmacenIds).map((v) => Number(v)).filter((n) => n > 0);

        const payload = {
            id,
            nombres: inputUsrNombres.value.trim(),
            apellidos: inputUsrApellidos.value.trim(),
            usuario: inputUsrUsuario.value.trim().toLowerCase(),
            documento_tipo: selectUsrDocTipo ? selectUsrDocTipo.value : '',
            documento_numero: inputUsrDocNumero ? inputUsrDocNumero.value.trim().toUpperCase() : '',
            cargo_id: cargoId,
            correo: inputUsrCorreo.value.trim(),
            celular: inputUsrCelular.value.trim(),
            acceso_todos_almacenes: accesoTodos,
            almacen_ids: almacenIds,
        };

        if (!esEdicion) {
            payload.vigencia_horas = Number(selectUsrVigencia?.value || 24);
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

            if (!esEdicion && res.data?.entrega_enlace) {
                abrirModalEntregaEnlace(res.data.entrega_enlace);
            }
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el usuario.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarUsuario, false);
        }
    });

    // ---------- Generar enlace de recuperación ----------
    formReset?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formReset);

        const payload = {
            id: Number(inputResetId.value || 0),
            vigencia_horas: Number(selectResetVigencia?.value || 24),
        };

        setButtonBusy(btnConfirmarReset, true, 'Generando...');
        try {
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/reset-clave`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyFormErrors(formReset, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo generar el enlace de recuperación.', tipo: 'error' });
                }
                return;
            }

            resetFormDirty = false;
            modalReset?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tablaUsuarios.reload();

            if (res.data?.entrega_enlace) {
                abrirModalEntregaEnlace(res.data.entrega_enlace);
            }
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al generar el enlace.', tipo: 'error' });
        } finally {
            setButtonBusy(btnConfirmarReset, false);
        }
    });

    // ---------- Delegación de acciones por fila ----------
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
            ocultarAvisoHomonimos();
            inputUsrId.value = String(usr.id);
            usuarioEditadoManualmente = true;
            btnSugerirUsuario?.classList.add('d-none');
            inputUsrNombres.value = usr.nombres;
            inputUsrApellidos.value = usr.apellidos;
            inputUsrUsuario.value = usr.usuario;
            if (selectUsrDocTipo) selectUsrDocTipo.value = usr.documento_tipo ?? '';
            if (inputUsrDocNumero) inputUsrDocNumero.value = usr.documento_numero ?? '';
            const cargoPrincipal = Number(usr.cargo_id || (Array.isArray(usr.cargo_ids) ? usr.cargo_ids[0] : 0) || 0);
            setSelectedCargo(cargoPrincipal);
            inputUsrCorreo.value = usr.correo ?? '';
            inputUsrCelular.value = usr.celular ?? '';
            if (checkUsrTodosAlmacenes) {
                checkUsrTodosAlmacenes.checked = Boolean(usr.acceso_todos_almacenes);
            }
            setSelectedAlmacenes(Array.isArray(usr.almacen_ids) ? usr.almacen_ids : []);
            toggleAlmacenesBox();
            usrActivacionSection?.classList.add('d-none');
            modalUsuarioTitleText.textContent = `Editar usuario — ${usr.usuario}`;
            usuarioFormDirty = false;
            modalUsuario?.show();
            void consultarHomonimos();
            return;
        }

        if (action === 'reset-clave') {
            formReset.reset();
            clearFormErrors(formReset);
            inputResetId.value = String(usr.id);
            resetUsrNombre.textContent = `${usr.nombre_completo} (${usr.usuario})`;
            if (selectResetVigencia) selectResetVigencia.value = '24';
            resetFormDirty = false;
            modalReset?.show();
            return;
        }

        if (action === 'cerrar-sesiones') {
            const ok = await confirmarAccion({
                titulo: '¿Cerrar sesiones activas?',
                texto: `Se cerrará la sesión en todos los dispositivos donde "${usr.nombre_completo}" (${usr.usuario}) esté conectado.`,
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
                    ? `Se bloqueará el acceso de "${usr.nombre_completo}" (${usr.usuario}) y se cerrarán sus sesiones activas al instante.`
                    : `"${usr.nombre_completo}" (${usr.usuario}) podrá volver a iniciar sesión en el sistema.`,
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
