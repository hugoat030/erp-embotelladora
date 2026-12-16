/**
 * Módulo Seguridad — Administración de Usuarios, Roles Múltiples, Excepciones RBAC y Control de Sesiones.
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
    const usrHomonimoAlert = document.getElementById('usrHomonimoAlert');
    const usrHomonimoAlertText = document.getElementById('usrHomonimoAlertText');
    const inputUsrUsuario = document.getElementById('usr_usuario');
    const selectUsrDocTipo = document.getElementById('usr_documento_tipo');
    const inputUsrDocNumero = document.getElementById('usr_documento_numero');
    const usrCargosBox = document.getElementById('usrCargosBox');
    const usrCargoPrincipalRow = document.getElementById('usrCargoPrincipalRow');
    const selectUsrCargoPrincipal = document.getElementById('usr_cargo_principal_id');
    const inputUsrCorreo = document.getElementById('usr_correo');
    const inputUsrCelular = document.getElementById('usr_celular');
    const usrActivacionSection = document.getElementById('usrActivacionSection');
    const selectUsrVigencia = document.getElementById('usr_vigencia_horas');
    const checkUsrTodosAlmacenes = document.getElementById('usr_acceso_todos_almacenes');
    const usrAlmacenesBox = document.getElementById('usrAlmacenesBox');
    const btnGuardarUsuario = document.getElementById('btnGuardarUsuario');

    // Modal Excepciones individuales RBAC
    const modalExcEl = document.getElementById('modalPermisosUsuario');
    const modalExc = modalExcEl ? new window.bootstrap.Modal(modalExcEl) : null;
    const inputExcUsuarioId = document.getElementById('exc_usuario_id');
    const excUsrNombre = document.getElementById('excUsrNombre');
    const excUsrSubtitulo = document.getElementById('excUsrSubtitulo');
    const excAdminProtegidoAviso = document.getElementById('excAdminProtegidoAviso');
    const excBadgeEfectivos = document.getElementById('excBadgeEfectivos');
    const excBadgeHeredados = document.getElementById('excBadgeHeredados');
    const excBadgePermitir = document.getElementById('excBadgePermitir');
    const excBadgeDenegar = document.getElementById('excBadgeDenegar');
    const excBadgeTemporales = document.getElementById('excBadgeTemporales');
    const excSoloExcepcionesToggle = document.getElementById('excSoloExcepcionesToggle');
    const btnExcRestablecerTodo = document.getElementById('btnExcRestablecerTodo');
    const inputExcMotivo = document.getElementById('exc_motivo');
    const inputExcExpiraAt = document.getElementById('exc_expira_at');
    const btnExcAplicarVigenciaTodas = document.getElementById('btnExcAplicarVigenciaTodas');
    const excMatrizContainer = document.getElementById('excMatrizContainer');
    const btnGuardarExcepciones = document.getElementById('btnGuardarExcepcionesUsuario');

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
    let excFormDirty = false;
    let homonimoTimer = null;

    // Estado en memoria de la matriz tri-estado del usuario abierto
    let excModulosData = [];
    const excStateByPermId = new Map();  // permId -> 'HEREDADO' | 'PERMITIR' | 'DENEGAR'
    const excExpiryByPermId = new Map(); // permId -> 'YYYY-MM-DDTHH:MM' | ''
    const excMetaByPermId = new Map();   // permId -> permiso object + resourceKey

    function toDatetimeLocalValue(dateObj) {
        const pad = (n) => String(n).padStart(2, '0');
        return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
    }

    function formatearExpiracionUi(isoLocal) {
        if (!isoLocal || !isoLocal.includes('T')) return '';
        const [fecha, hora] = isoLocal.split('T');
        const [y, m, d] = fecha.split('-');
        if (!y || !m || !d) return isoLocal;
        return `${d}/${m}/${y} ${(hora || '').slice(0, 5)}`;
    }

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
            `• Usuario: @${entrega.usuario}`,
        ];
        if (entrega.correo) {
            lineas.push(`• Correo: ${entrega.correo}`);
        }
        if (entrega.roles_detalle) {
            lineas.push(`• Rol(es): ${entrega.roles_detalle}`);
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
        if (enlaceInfoUsuario) enlaceInfoUsuario.textContent = `@${entrega.usuario || ''}`;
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
    bindModalUnsavedGuard(modalExcEl, () => excFormDirty, () => { excFormDirty = false; });

    // Si la sesión expira o se revocan permisos en vivo, liberar guards para cerrar modales sin bloqueo
    window.addEventListener('erp:force-close-modals', () => {
        usuarioFormDirty = false;
        resetFormDirty = false;
        excFormDirty = false;
    });

    formUsuario?.addEventListener('input', () => { usuarioFormDirty = true; });
    formUsuario?.addEventListener('change', () => { usuarioFormDirty = true; });
    formReset?.addEventListener('input', () => { resetFormDirty = true; });
    inputExcMotivo?.addEventListener('input', () => { excFormDirty = true; });

    // ---------- Multi-rol en Modal Usuario ----------
    function syncCargoPrincipalOptions(preferredPrincipalId = null) {
        if (!formUsuario || !selectUsrCargoPrincipal || !usrCargoPrincipalRow) {
            return;
        }
        const checked = Array.from(formUsuario.querySelectorAll('.js-usr-cargo-check:checked'));
        const prevSelected = preferredPrincipalId !== null
            ? Number(preferredPrincipalId)
            : Number(selectUsrCargoPrincipal.value || 0);

        selectUsrCargoPrincipal.innerHTML = '';
        checked.forEach((cb) => {
            const opt = document.createElement('option');
            opt.value = cb.value;
            opt.textContent = `${cb.dataset.cargoNombre || ''} (${cb.dataset.cargoCodigo || ''})`;
            selectUsrCargoPrincipal.appendChild(opt);
        });

        if (checked.length > 0) {
            const existePrev = checked.some((cb) => Number(cb.value) === prevSelected);
            selectUsrCargoPrincipal.value = existePrev ? String(prevSelected) : checked[0].value;
        }

        // Mostrar selector de rol principal solo cuando hay 2 o más roles seleccionados
        usrCargoPrincipalRow.classList.toggle('d-none', checked.length < 2);
    }

    function setSelectedCargos(cargoIds = [], principalId = null) {
        const set = new Set(cargoIds.map((n) => Number(n)));
        formUsuario?.querySelectorAll('.js-usr-cargo-check').forEach((cb) => {
            cb.checked = set.has(Number(cb.value));
            const pill = cb.closest('.erp-perm-pill');
            if (pill) pill.classList.toggle('is-checked', cb.checked);
        });
        syncCargoPrincipalOptions(principalId);
    }

    usrCargosBox?.addEventListener('change', (event) => {
        if (event.target.classList.contains('js-usr-cargo-check')) {
            const pill = event.target.closest('.erp-perm-pill');
            if (pill) pill.classList.toggle('is-checked', event.target.checked);
            syncCargoPrincipalOptions();
        }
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
                return `<span class="erp-mono fw-semibold">@${escapeHtml(c.usuario)}</span>${docTxt}${estTxt}`;
            }).join(', ');

            if (usrHomonimoAlertText) {
                usrHomonimoAlertText.innerHTML = `
                    <strong>Homónimo detectado (aviso informativo):</strong>
                    Ya existe personal con el mismo nombre (${listaHtml}). Puedes continuar si se trata de otra persona; te recomendamos registrar su <strong>DNI/CE</strong> y un <strong>@usuario</strong> distintivo.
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

    // ---------- Almacenes físicos ----------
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

            const excPermitir = Number(item.excepciones_permitir ?? 0);
            const excDenegar = Number(item.excepciones_denegar ?? 0);
            const excTemporales = Number(item.excepciones_temporales ?? 0);
            const excTotal = Number(item.excepciones_total ?? 0);
            const excTempSuffix = excTemporales > 0 ? ` · ${renderIcon('reloj')}${excTemporales}` : '';
            const excBadgeHtml = excTotal > 0
                ? `<span class="badge erp-badge-warning erp-mono mt-1" title="Excepciones individuales (+${excPermitir} permitir / -${excDenegar} denegar${excTemporales > 0 ? `, ${excTemporales} temporal(es)` : ''})">${renderIcon('permisos', 'me-1')}+${excPermitir} / -${excDenegar} exc.${excTempSuffix}</span>`
                : '';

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
            if (perms.permisos) {
                btns.push(`
                    <button type="button" class="btn btn-outline-info erp-seg-action-btn" data-action="permisos" data-id="${id}" title="Excepciones individuales de permisos">
                        ${renderIcon('permisos')}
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
                                    <span class="erp-mono">@${escapeHtml(item.usuario)}</span>${docBadge}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="erp-roles-pills-wrap">${rolesBadgesHtml}</div>
                        <div class="d-flex flex-wrap gap-1">${alcanceHtml}${excBadgeHtml}</div>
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
        if (selectUsrDocTipo) selectUsrDocTipo.value = '';
        if (inputUsrDocNumero) inputUsrDocNumero.value = '';
        if (selectUsrVigencia) selectUsrVigencia.value = '24';
        setSelectedCargos([], null);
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

        const cargoIds = Array.from(formUsuario.querySelectorAll('.js-usr-cargo-check:checked'))
            .map((cb) => Number(cb.value))
            .filter((n) => n > 0);
        const cargoPrincipalId = Number(selectUsrCargoPrincipal?.value || cargoIds[0] || 0);

        const accesoTodos = checkUsrTodosAlmacenes ? checkUsrTodosAlmacenes.checked : true;
        const almacenIds = accesoTodos
            ? []
            : Array.from(formUsuario.querySelectorAll('.js-usr-almacen-check:checked')).map((cb) => Number(cb.value));

        const payload = {
            id,
            nombres: inputUsrNombres.value.trim(),
            apellidos: inputUsrApellidos.value.trim(),
            usuario: inputUsrUsuario.value.trim().toLowerCase(),
            documento_tipo: selectUsrDocTipo ? selectUsrDocTipo.value : '',
            documento_numero: inputUsrDocNumero ? inputUsrDocNumero.value.trim().toUpperCase() : '',
            cargo_ids: cargoIds,
            cargo_principal_id: cargoPrincipalId,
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

    // ---------- Modal Excepciones Individuales (Tri-Estado) ----------
    function calcularEfectivoLocal(permMeta) {
        const pid = Number(permMeta.id);
        const state = excStateByPermId.get(pid) || 'HEREDADO';
        const verMeta = excMetaByPermId.get(permMeta.verId);
        const verState = verMeta ? (excStateByPermId.get(Number(verMeta.id)) || 'HEREDADO') : 'HEREDADO';

        // Cascada: si el `.ver` del recurso está explícitamente DENEGAR, todo el recurso queda bloqueado
        if (verMeta && verState === 'DENEGAR') {
            return { efectivo: false, cascadedDeny: permMeta.accion !== 'ver' };
        }
        if (state === 'DENEGAR') {
            return { efectivo: false, cascadedDeny: false };
        }
        if (state === 'PERMITIR') {
            return { efectivo: true, cascadedDeny: false };
        }
        return { efectivo: Boolean(permMeta.heredado), cascadedDeny: false };
    }

    function renderMatrizExcepciones() {
        if (!excMatrizContainer) return;
        const soloExc = Boolean(excSoloExcepcionesToggle?.checked);

        let totalEfectivos = 0;
        let totalHeredados = 0;
        let totalPermitir = 0;
        let totalDenegar = 0;
        let totalTemporales = 0;

        for (const meta of excMetaByPermId.values()) {
            const pid = Number(meta.id);
            if (meta.heredado) totalHeredados += 1;
            const st = excStateByPermId.get(pid) || 'HEREDADO';
            if (st === 'PERMITIR') totalPermitir += 1;
            if (st === 'DENEGAR') totalDenegar += 1;
            if (st !== 'HEREDADO' && (excExpiryByPermId.get(pid) || '') !== '') {
                totalTemporales += 1;
            }
            if (calcularEfectivoLocal(meta).efectivo) totalEfectivos += 1;
        }

        if (excBadgeEfectivos) excBadgeEfectivos.textContent = `${totalEfectivos} efectivos`;
        if (excBadgeHeredados) excBadgeHeredados.textContent = `${totalHeredados} por rol`;
        if (excBadgePermitir) excBadgePermitir.textContent = `+${totalPermitir} permitir`;
        if (excBadgeDenegar) excBadgeDenegar.textContent = `-${totalDenegar} denegar`;
        if (excBadgeTemporales) {
            excBadgeTemporales.textContent = `${totalTemporales} temp.`;
            excBadgeTemporales.classList.toggle('d-none', totalTemporales === 0);
        }

        const modulosHtml = excModulosData.map((mod) => {
            const recursosHtml = (mod.recursos ?? []).map((rec) => {
                const permisosFiltrados = (rec.permisos ?? []).filter((p) => {
                    if (!soloExc) return true;
                    const st = excStateByPermId.get(Number(p.id)) || 'HEREDADO';
                    return st !== 'HEREDADO';
                });

                if (permisosFiltrados.length === 0) {
                    return '';
                }

                const cardsHtml = permisosFiltrados.map((p) => {
                    const pid = Number(p.id);
                    const meta = excMetaByPermId.get(pid);
                    const st = excStateByPermId.get(pid) || 'HEREDADO';
                    const { efectivo, cascadedDeny } = calcularEfectivoLocal(meta);
                    const rolesOrigen = Array.isArray(p.roles_origen) ? p.roles_origen : [];
                    const origenTxt = rolesOrigen.length > 0
                        ? `Heredado de: ${rolesOrigen.join(', ')}`
                        : 'No otorgado por sus roles';

                    const cardClasses = [
                        'erp-exc-card',
                        st === 'PERMITIR' ? 'is-state-permitir' : '',
                        st === 'DENEGAR' ? 'is-state-denegar' : '',
                        cascadedDeny ? 'is-cascaded-deny' : '',
                    ].filter(Boolean).join(' ');

                    const badgeFinal = efectivo
                        ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}Sí</span>`
                        : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}No</span>`;

                    const denyDisabled = p.bloqueado_denegar ? 'disabled title="Permiso crítico protegido (Anti-Lockout)"' : '';
                    const expiraVal = st !== 'HEREDADO' ? (excExpiryByPermId.get(pid) || '') : '';
                    const expiraHtml = expiraVal !== ''
                        ? `<div class="d-flex align-items-center justify-content-between gap-1 small mt-1">
                               <span class="badge erp-badge-warning erp-mono">${renderIcon('reloj', 'me-1')}Hasta ${escapeHtml(formatearExpiracionUi(expiraVal))}</span>
                               <button type="button" class="btn btn-link btn-sm p-0 text-secondary text-decoration-none" data-exc-clear-exp="${pid}" title="Convertir en permanente">${renderIcon('cerrar')}</button>
                           </div>`
                        : '';

                    return `
                        <div class="${cardClasses}" title="${escapeHtml(p.descripcion || p.codigo)}">
                            <div class="erp-exc-card-head">
                                <span class="erp-exc-title">${escapeHtml(p.accion_nombre)}</span>
                                ${badgeFinal}
                            </div>
                            <div class="erp-exc-origin">${escapeHtml(origenTxt)}</div>
                            <div class="erp-exc-tri-group" role="group" aria-label="Excepción para ${escapeHtml(p.codigo)}">
                                <button type="button" class="erp-exc-tri-btn ${st === 'HEREDADO' ? 'is-active-heredado' : ''}" data-exc-perm="${pid}" data-exc-val="HEREDADO">
                                    Heredado
                                </button>
                                <button type="button" class="erp-exc-tri-btn ${st === 'PERMITIR' ? 'is-active-permitir' : ''}" data-exc-perm="${pid}" data-exc-val="PERMITIR">
                                    + Permitir
                                </button>
                                <button type="button" class="erp-exc-tri-btn ${st === 'DENEGAR' ? 'is-active-denegar' : ''}" data-exc-perm="${pid}" data-exc-val="DENEGAR" ${denyDisabled}>
                                    − Denegar
                                </button>
                            </div>
                            ${expiraHtml}
                        </div>
                    `;
                }).join('');

                return `
                    <div class="erp-perm-resource-row">
                        <div>
                            <div class="erp-perm-resource-name">${escapeHtml(rec.nombre)}</div>
                        </div>
                        <div class="erp-exc-grid">${cardsHtml}</div>
                    </div>
                `;
            }).filter(Boolean).join('');

            if (recursosHtml === '') {
                return '';
            }

            return `
                <section class="erp-perm-module-card">
                    <header class="erp-perm-module-header">
                        <div class="erp-perm-module-title">
                            ${renderIcon('seguridad', 'text-primary')}
                            <span>${escapeHtml(mod.nombre)}</span>
                        </div>
                    </header>
                    <div>${recursosHtml}</div>
                </section>
            `;
        }).filter(Boolean).join('');

        excMatrizContainer.innerHTML = modulosHtml !== ''
            ? modulosHtml
            : '<div class="erp-table-state py-4 text-secondary small">No hay excepciones activas para mostrar con el filtro actual.</div>';
    }

    async function abrirModalExcepciones(usuarioId) {
        if (!modalExc || !excMatrizContainer) return;
        excFormDirty = false;
        inputExcUsuarioId.value = String(usuarioId);
        if (inputExcMotivo) inputExcMotivo.value = '';
        if (inputExcExpiraAt) inputExcExpiraAt.value = '';
        if (excSoloExcepcionesToggle) excSoloExcepcionesToggle.checked = false;
        excAdminProtegidoAviso?.classList.add('d-none');
        excUsrNombre.textContent = 'Cargando...';
        excUsrSubtitulo.innerHTML = '';
        excMatrizContainer.innerHTML = `
            <div class="erp-table-state">
                <span class="fs-4 text-primary">${renderIcon('cargando', 'erp-spin')}</span>
                <div class="small text-secondary mt-2">Cargando matriz de excepciones individuales...</div>
            </div>
        `;
        modalExc.show();

        try {
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/permisos?id=${usuarioId}`, { method: 'GET' });
            if (!res.ok) {
                excMatrizContainer.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(res.message || 'No se pudo cargar la matriz.')}</div>`;
                return;
            }

            const usr = res.data.usuario ?? {};
            const modulos = Array.isArray(res.data.modulos) ? res.data.modulos : [];
            excModulosData = modulos;
            excStateByPermId.clear();
            excExpiryByPermId.clear();
            excMetaByPermId.clear();

            modulos.forEach((mod) => {
                (mod.recursos ?? []).forEach((rec) => {
                    const verItem = (rec.permisos ?? []).find((p) => p.accion === 'ver');
                    const verId = verItem ? Number(verItem.id) : 0;
                    const recKey = `${mod.codigo}.${rec.codigo}`;
                    (rec.permisos ?? []).forEach((p) => {
                        const pid = Number(p.id);
                        excStateByPermId.set(pid, p.excepcion || 'HEREDADO');
                        excExpiryByPermId.set(pid, p.expira_at || '');
                        excMetaByPermId.set(pid, { ...p, verId, recKey });
                    });
                });
            });

            excUsrNombre.textContent = `${usr.nombre_completo || ''} (@${usr.usuario || ''})`;
            const rolesBadges = (usr.cargos ?? []).map((c) =>
                `<span class="badge ${c.es_principal ? 'erp-badge-info' : 'bg-light text-dark border'}">${escapeHtml(c.nombre)}</span>`
            ).join('');
            excUsrSubtitulo.innerHTML = `<span>Roles actuales:</span>${rolesBadges || '<span class="text-muted">Sin roles</span>'}`;
            excAdminProtegidoAviso?.classList.toggle('d-none', !res.data.proteger_admin_core);

            renderMatrizExcepciones();
        } catch {
            excMatrizContainer.innerHTML = '<div class="alert alert-danger mb-0">Error de conexión al cargar las excepciones.</div>';
        }
    }

    excMatrizContainer?.addEventListener('click', (event) => {
        const clearExpBtn = event.target.closest('button[data-exc-clear-exp]');
        if (clearExpBtn) {
            const pid = Number(clearExpBtn.dataset.excClearExp);
            excExpiryByPermId.set(pid, '');
            excFormDirty = true;
            renderMatrizExcepciones();
            return;
        }

        const btn = event.target.closest('button[data-exc-perm]');
        if (!btn || btn.disabled) return;

        const pid = Number(btn.dataset.excPerm);
        const nextVal = String(btn.dataset.excVal || 'HEREDADO');
        const meta = excMetaByPermId.get(pid);
        if (!meta) return;

        const prevVal = excStateByPermId.get(pid) || 'HEREDADO';
        if (prevVal === nextVal) return;

        const vigenciaActual = inputExcExpiraAt ? inputExcExpiraAt.value.trim() : '';
        excStateByPermId.set(pid, nextVal);
        if (nextVal === 'HEREDADO') {
            excExpiryByPermId.set(pid, '');
        } else {
            excExpiryByPermId.set(pid, vigenciaActual);
        }

        // Coherencia: permitir acción hija habilita `.ver` si no era heredado o si estaba denegado
        if (nextVal === 'PERMITIR' && meta.accion !== 'ver' && meta.verId > 0) {
            const verMeta = excMetaByPermId.get(meta.verId);
            const verState = excStateByPermId.get(meta.verId) || 'HEREDADO';
            if (verMeta && (verState === 'DENEGAR' || (!verMeta.heredado && verState === 'HEREDADO'))) {
                excStateByPermId.set(meta.verId, 'PERMITIR');
                excExpiryByPermId.set(meta.verId, vigenciaActual);
            }
        }

        // Coherencia: denegar `.ver` quita cualquier `PERMITIR` explícito de sus acciones hijas
        if (nextVal === 'DENEGAR' && meta.accion === 'ver') {
            for (const other of excMetaByPermId.values()) {
                if (other.recKey === meta.recKey && Number(other.id) !== pid) {
                    if (excStateByPermId.get(Number(other.id)) === 'PERMITIR') {
                        excStateByPermId.set(Number(other.id), 'HEREDADO');
                        excExpiryByPermId.set(Number(other.id), '');
                    }
                }
            }
        }

        excFormDirty = true;
        renderMatrizExcepciones();
    });

    // Presets rápidos de vigencia temporal
    modalExcEl?.querySelectorAll('button[data-exc-preset]').forEach((presetBtn) => {
        presetBtn.addEventListener('click', () => {
            if (!inputExcExpiraAt) return;
            const preset = presetBtn.dataset.excPreset;
            if (preset === 'permanente') {
                inputExcExpiraAt.value = '';
                return;
            }
            const target = new Date();
            if (preset === '24h') {
                target.setHours(target.getHours() + 24);
            } else if (preset === '7d') {
                target.setDate(target.getDate() + 7);
            }
            inputExcExpiraAt.value = toDatetimeLocalValue(target);
        });
    });

    btnExcAplicarVigenciaTodas?.addEventListener('click', () => {
        const vigencia = inputExcExpiraAt ? inputExcExpiraAt.value.trim() : '';
        let aplicadas = 0;
        for (const [pid, st] of excStateByPermId.entries()) {
            if (st === 'PERMITIR' || st === 'DENEGAR') {
                excExpiryByPermId.set(pid, vigencia);
                aplicadas += 1;
            }
        }
        if (aplicadas > 0) {
            excFormDirty = true;
            renderMatrizExcepciones();
            mostrarToast({
                mensaje: vigencia !== ''
                    ? `Vigencia aplicada a ${aplicadas} excepción(es) activa(s).`
                    : `${aplicadas} excepción(es) marcada(s) como permanentes.`,
                tipo: 'info',
            });
        }
    });

    excSoloExcepcionesToggle?.addEventListener('change', renderMatrizExcepciones);

    btnExcRestablecerTodo?.addEventListener('click', () => {
        let cambio = false;
        for (const [pid, st] of excStateByPermId.entries()) {
            if (st !== 'HEREDADO') {
                excStateByPermId.set(pid, 'HEREDADO');
                excExpiryByPermId.set(pid, '');
                cambio = true;
            }
        }
        if (cambio) {
            excFormDirty = true;
            renderMatrizExcepciones();
        }
    });

    btnGuardarExcepciones?.addEventListener('click', async () => {
        const usuarioId = Number(inputExcUsuarioId?.value || 0);
        if (usuarioId <= 0) return;

        const excepciones = [];
        for (const [pid, tipo] of excStateByPermId.entries()) {
            if (tipo === 'PERMITIR' || tipo === 'DENEGAR') {
                const expiraAt = (excExpiryByPermId.get(pid) || '').trim();
                excepciones.push({
                    permiso_id: pid,
                    tipo,
                    expira_at: expiraAt !== '' ? expiraAt : null,
                });
            }
        }

        setButtonBusy(btnGuardarExcepciones, true, 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/permisos`, {
                method: 'POST',
                bodyJson: {
                    usuario_id: usuarioId,
                    excepciones,
                    motivo: inputExcMotivo ? inputExcMotivo.value.trim() : '',
                },
            });

            if (!res.ok) {
                mostrarToast({ mensaje: res.message || 'No se pudieron guardar las excepciones.', tipo: 'error' });
                return;
            }

            excFormDirty = false;
            modalExc?.hide();
            mostrarToast({ mensaje: res.message || 'Excepciones guardadas correctamente.', tipo: 'exito' });
            await tablaUsuarios.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar las excepciones.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarExcepciones, false);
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
            inputUsrNombres.value = usr.nombres;
            inputUsrApellidos.value = usr.apellidos;
            inputUsrUsuario.value = usr.usuario;
            if (selectUsrDocTipo) selectUsrDocTipo.value = usr.documento_tipo ?? '';
            if (inputUsrDocNumero) inputUsrDocNumero.value = usr.documento_numero ?? '';
            const cIds = Array.isArray(usr.cargo_ids) && usr.cargo_ids.length > 0 ? usr.cargo_ids : [usr.cargo_id];
            setSelectedCargos(cIds, usr.cargo_id);
            inputUsrCorreo.value = usr.correo ?? '';
            inputUsrCelular.value = usr.celular ?? '';
            if (checkUsrTodosAlmacenes) {
                checkUsrTodosAlmacenes.checked = Boolean(usr.acceso_todos_almacenes);
            }
            setSelectedAlmacenes(Array.isArray(usr.almacen_ids) ? usr.almacen_ids : []);
            toggleAlmacenesBox();
            usrActivacionSection?.classList.add('d-none');
            modalUsuarioTitleText.textContent = `Editar usuario — @${usr.usuario}`;
            usuarioFormDirty = false;
            modalUsuario?.show();
            void consultarHomonimos();
            return;
        }

        if (action === 'permisos') {
            await abrirModalExcepciones(id);
            return;
        }

        if (action === 'reset-clave') {
            formReset.reset();
            clearFormErrors(formReset);
            inputResetId.value = String(usr.id);
            resetUsrNombre.textContent = `${usr.nombre_completo} (@${usr.usuario})`;
            if (selectResetVigencia) selectResetVigencia.value = '24';
            resetFormDirty = false;
            modalReset?.show();
            return;
        }

        if (action === 'cerrar-sesiones') {
            const ok = await confirmarAccion({
                titulo: '¿Cerrar sesiones activas?',
                texto: `Se cerrará la sesión en todos los dispositivos donde "${usr.nombre_completo}" (@${usr.usuario}) esté conectado.`,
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
