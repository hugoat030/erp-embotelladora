/**
 * Módulo Seguridad — Administración de Usuarios, Vinculación con Terceros (Decolecta) y Control de Sesiones.
 */
import { apiFetch } from '../core/api.js';
import { getIconClass, renderIcon } from '../core/icons.js';
import {
    createMultiSelect,
    createRemoteSelect,
    createSearchSelect,
    getMultiSelectValues,
    setMultiSelectValues,
} from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';
import { createFichaEmpleadoModal } from '../terceros/ficha_empleado.js';

const ORIGEN_BADGE_MAP = Object.freeze({
    API_DNI: 'RENIEC / Decolecta',
    API_RUC: 'SUNAT / Decolecta',
    API_EDITADO: 'Padrón editado',
});

const DOC_RAPIDO_CONFIG = Object.freeze({
    DNI: {
        maxlength: 8,
        inputmode: 'numeric',
        placeholder: 'Ej. 45678912',
        help: 'Ingresa 8 dígitos numéricos para DNI y pulsa «Buscar» para autocompletar desde el padrón.',
        soportaApi: true,
    },
    RUC: {
        maxlength: 11,
        inputmode: 'numeric',
        placeholder: 'Ej. 10456789123',
        help: 'Solo RUC de persona natural (10, 15, 16 o 17). RUC 20 (jurídica) no puede tener usuario.',
        soportaApi: true,
    },
    CE: {
        maxlength: 12,
        inputmode: 'text',
        placeholder: 'Ej. 001234567',
        help: 'Registro manual directo (8 a 12 caracteres alfanuméricos sin espacios ni guiones).',
        soportaApi: false,
    },
    PASAPORTE: {
        maxlength: 15,
        inputmode: 'text',
        placeholder: 'Ej. A12345678',
        help: 'Registro manual directo (6 a 15 caracteres alfanuméricos sin espacios ni guiones).',
        soportaApi: false,
    },
});

const rootEl = document.getElementById('erpUsuariosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const currentUserId = Number(rootEl.dataset.currentUserId || 0);
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const usuariosCache = new Map();
    const fichaEmpleadoModal = perms.ficha_ver
        ? createFichaEmpleadoModal({ baseUrl, puedeEditar: Boolean(perms.ficha_editar) })
        : null;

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

    // Bloque Tercero (Colaborador) en Modal Usuario
    const usrTerceroSelectorWrap = document.getElementById('usrTerceroSelectorWrap');
    const selectUsrTerceroId = document.getElementById('usr_tercero_id');
    const btnNuevoTerceroRapido = document.getElementById('btnNuevoTerceroRapido');
    const usrTerceroResumenCard = document.getElementById('usrTerceroResumenCard');
    const usrTerceroAvatar = document.getElementById('usrTerceroAvatar');
    const usrTerceroNombre = document.getElementById('usrTerceroNombre');
    const usrTerceroOrigenBadge = document.getElementById('usrTerceroOrigenBadge');
    const usrTerceroDocumento = document.getElementById('usrTerceroDocumento');
    const usrTerceroCorreo = document.getElementById('usrTerceroCorreo');
    const usrTerceroTelefono = document.getElementById('usrTerceroTelefono');
    const usrTerceroContactoAviso = document.getElementById('usrTerceroContactoAviso');
    const usrTerceroContactoAvisoText = document.getElementById('usrTerceroContactoAvisoText');
    const usrTerceroBloqueoNota = document.getElementById('usrTerceroBloqueoNota');

    // Bloque compatibilidad cuentas técnicas sin tercero_id (ej. admin)
    const usrLegacyBox = document.getElementById('usrLegacyBox');
    const inputUsrNombres = document.getElementById('usr_nombres');
    const inputUsrApellidos = document.getElementById('usr_apellidos');

    // Credenciales, rol y almacenes
    const inputUsrUsuario = document.getElementById('usr_usuario');
    const btnSugerirUsuario = document.getElementById('btnSugerirUsuario');
    const selectUsrCargoId = document.getElementById('usr_cargo_id');
    const usrActivacionSection = document.getElementById('usrActivacionSection');
    const selectUsrVigencia = document.getElementById('usr_vigencia_horas');
    const checkUsrTodosAlmacenes = document.getElementById('usr_acceso_todos_almacenes');
    const usrAlmacenesBox = document.getElementById('usrAlmacenesBox');
    const selectUsrAlmacenIds = document.getElementById('usr_almacen_ids');
    const usrAlmacenesCountBadge = document.getElementById('usrAlmacenesCountBadge');
    const btnGuardarUsuario = document.getElementById('btnGuardarUsuario');

    // Sub-modal Alta rápida de Colaborador en Terceros (con Decolecta)
    const modalTerceroRapidoEl = document.getElementById('modalTerceroRapido');
    const modalTerceroRapido = modalTerceroRapidoEl ? new window.bootstrap.Modal(modalTerceroRapidoEl) : null;
    const formTerceroRapido = document.getElementById('formTerceroRapido');
    const inputTrapOrigen = document.getElementById('trap_origen_datos');
    const inputTrapEstadoSunat = document.getElementById('trap_estado_sunat');
    const inputTrapCondicionSunat = document.getElementById('trap_condicion_sunat');
    const selectTrapTipoDoc = document.getElementById('trap_tipo_documento');
    const inputTrapNumDoc = document.getElementById('trap_numero_documento');
    const btnConsultarDocRapido = document.getElementById('btnConsultarDocRapido');
    const trapDocHelp = document.getElementById('trapDocHelp');
    const trapLookupFeedback = document.getElementById('trapLookupFeedback');
    const inputTrapNombres = document.getElementById('trap_nombres');
    const inputTrapApePat = document.getElementById('trap_apellido_paterno');
    const inputTrapApeMat = document.getElementById('trap_apellido_materno');
    const trapLabelApePat = document.getElementById('trapLabelApePat');
    const trapLabelApeMat = document.getElementById('trapLabelApeMat');
    const inputTrapTelefono = document.getElementById('trap_telefono');
    const inputTrapCorreo = document.getElementById('trap_correo');
    const btnGuardarTerceroRapido = document.getElementById('btnGuardarTerceroRapido');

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
    let usuarioEditadoManualmente = false;
    let editandoLegacySinTercero = false;
    let terceroSeleccionado = null;
    let abriendoSubmodalTercero = false;
    let retornarAModalUsuario = false;
    let consultandoDocRapido = false;
    let autocompletadoRapidoApi = false;
    let colaboradorExistenteElegible = null;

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
        if (!form) return;
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
        });
    }

    function clearFieldError(form, field) {
        if (!form) return;
        const input = form.querySelector(`[name="${field}"], [name="${field}[]"]`);
        if (input) {
            input.classList.remove('is-invalid');
            if (input.tomselect?.wrapper) {
                input.tomselect.wrapper.classList.remove('is-invalid');
            }
        }
        const feedback = form.querySelector(`[data-error-for="${field}"]`);
        if (feedback) {
            feedback.textContent = '';
        }
    }

    function applyFormErrors(form, errors) {
        if (!form || !errors || typeof errors !== 'object') {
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

    function bindModalUnsavedGuard(modalEl, isDirtyFn, resetDirtyFn, skipGuardFn = null) {
        if (!modalEl) {
            return;
        }
        modalEl.addEventListener('hide.bs.modal', (event) => {
            if (typeof skipGuardFn === 'function' && skipGuardFn()) {
                return;
            }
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

    bindModalUnsavedGuard(
        modalUsuarioEl,
        () => usuarioFormDirty,
        () => { usuarioFormDirty = false; },
        () => abriendoSubmodalTercero
    );
    bindModalUnsavedGuard(modalResetEl, () => resetFormDirty, () => { resetFormDirty = false; });

    // Si la sesión expira o se revocan permisos en vivo, liberar guards para cerrar modales sin bloqueo
    window.addEventListener('erp:force-close-modals', () => {
        usuarioFormDirty = false;
        resetFormDirty = false;
        retornarAModalUsuario = false;
        abriendoSubmodalTercero = false;
    });

    formUsuario?.addEventListener('input', () => { usuarioFormDirty = true; });
    formUsuario?.addEventListener('change', () => { usuarioFormDirty = true; });
    formReset?.addEventListener('input', () => { resetFormDirty = true; });

    // ---------- Tarjeta resumen de solo lectura del Tercero ----------
    function renderTerceroResumen(tercero, esEdicion = false) {
        if (!usrTerceroResumenCard) return;

        if (!tercero) {
            usrTerceroResumenCard.classList.add('d-none');
            return;
        }

        const nombre = String(tercero.nombre_completo || '').trim() || '—';
        const docTxt = tercero.tipo_documento && tercero.numero_documento
            ? `${tercero.tipo_documento} ${tercero.numero_documento}`
            : 'Sin documento';
        const correo = String(tercero.correo || '').trim();
        const telefono = String(tercero.telefono || tercero.celular || '').trim();
        const origenLabel = ORIGEN_BADGE_MAP[String(tercero.origen_datos || '')] || '';

        if (usrTerceroAvatar) usrTerceroAvatar.textContent = obtenerIniciales(nombre);
        if (usrTerceroNombre) usrTerceroNombre.textContent = nombre;
        if (usrTerceroDocumento) usrTerceroDocumento.textContent = docTxt;

        if (usrTerceroOrigenBadge) {
            if (origenLabel) {
                usrTerceroOrigenBadge.textContent = origenLabel;
                usrTerceroOrigenBadge.classList.remove('d-none');
            } else {
                usrTerceroOrigenBadge.textContent = '';
                usrTerceroOrigenBadge.classList.add('d-none');
            }
        }

        if (usrTerceroCorreo) {
            usrTerceroCorreo.textContent = correo || 'Sin correo registrado';
            usrTerceroCorreo.classList.toggle('text-muted', correo === '');
            usrTerceroCorreo.classList.toggle('text-dark', correo !== '');
        }
        if (usrTerceroTelefono) {
            usrTerceroTelefono.textContent = telefono || 'Sin teléfono registrado';
            usrTerceroTelefono.classList.toggle('text-muted', telefono === '');
            usrTerceroTelefono.classList.toggle('text-dark', telefono !== '');
        }

        if (usrTerceroContactoAviso && usrTerceroContactoAvisoText) {
            if (!esEdicion && telefono === '' && correo === '') {
                usrTerceroContactoAvisoText.textContent = 'Este colaborador aún no tiene teléfono ni correo en Terceros. Igual puedes crear el usuario y copiar el enlace de activación manualmente.';
                usrTerceroContactoAviso.classList.remove('d-none');
            } else if (!esEdicion && telefono === '') {
                usrTerceroContactoAvisoText.textContent = 'Sin celular registrado en Terceros (necesario si deseas enviar el enlace directo por WhatsApp).';
                usrTerceroContactoAviso.classList.remove('d-none');
            } else {
                usrTerceroContactoAviso.classList.add('d-none');
            }
        }

        usrTerceroBloqueoNota?.classList.toggle('d-none', !esEdicion);
        usrTerceroResumenCard.classList.remove('d-none');
    }

    // ---------- Tom Select remoto de Colaboradores (Terceros con rol Empleado sin usuario) ----------
    const tsTercero = createRemoteSelect(selectUsrTerceroId, {
        endpoint: `${baseUrl}/seguridad/usuarios/buscar-terceros`,
        placeholder: 'Buscar por DNI, RUC 10, CE, Pasaporte o nombre...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: 'body',
        limit: 20,
        loadThrottle: 300,
        preload: 'focus',
        onChange: (val) => {
            clearFieldError(formUsuario, 'tercero_id');
            if (!val) {
                terceroSeleccionado = null;
                renderTerceroResumen(null, false);
                return;
            }
            const opt = tsTercero?.options?.[val] ?? null;
            terceroSeleccionado = opt?.tercero ?? null;
            renderTerceroResumen(terceroSeleccionado, false);
            usuarioFormDirty = true;

            if (terceroSeleccionado && !usuarioEditadoManualmente) {
                void solicitarSugerenciaUsuario(false);
            }
        },
    });

    function seleccionarTerceroEnTomSelect(tercero) {
        if (!tercero || !tercero.id || !tsTercero) return;
        const val = String(tercero.id);
        const doc = `${tercero.tipo_documento || ''} ${tercero.numero_documento || ''}`.trim();
        const contacto = String(tercero.telefono || tercero.correo || '').trim();
        const sublabel = contacto !== '' ? `${doc} · ${contacto}` : `${doc} · Sin contacto`;

        tsTercero.addOption({
            value: val,
            label: String(tercero.nombre_completo || ''),
            sublabel,
            tercero,
        });
        tsTercero.setValue(val, true);
        terceroSeleccionado = tercero;
        renderTerceroResumen(tercero, false);
        clearFieldError(formUsuario, 'tercero_id');
        usuarioFormDirty = true;

        if (!usuarioEditadoManualmente) {
            void solicitarSugerenciaUsuario(false);
        }
    }

    function limpiarSelectorTercero() {
        terceroSeleccionado = null;
        if (tsTercero) {
            tsTercero.clear(true);
            tsTercero.clearOptions();
        } else if (selectUsrTerceroId) {
            selectUsrTerceroId.value = '';
        }
        renderTerceroResumen(null, false);
    }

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
        if (!inputUsrUsuario) return;
        const esEdicion = Number(inputUsrId?.value || 0) > 0;
        if (esEdicion && !forzar) return;
        if (!forzar && usuarioEditadoManualmente) return;

        const nombresBase = String(
            terceroSeleccionado?.nombres
            || terceroSeleccionado?.nombre_completo
            || inputUsrNombres?.value
            || ''
        ).trim();

        if (nombresBase.length < 2) {
            if (forzar) {
                mostrarToast({ mensaje: 'Selecciona primero un colaborador para sugerir su usuario.', tipo: 'info' });
            }
            return;
        }

        try {
            const qs = new URLSearchParams({ nombres: nombresBase }).toString();
            const res = await apiFetch(`${baseUrl}/seguridad/usuarios/sugerir-usuario?${qs}`, { method: 'GET' });
            if (res.ok && res.data?.usuario) {
                inputUsrUsuario.value = String(res.data.usuario);
                clearFieldError(formUsuario, 'usuario');
                if (forzar) {
                    usuarioEditadoManualmente = false;
                    usuarioFormDirty = true;
                }
            }
        } catch {
            // No bloquear formulario por error de red puntual
        }
    }

    inputUsrUsuario?.addEventListener('input', () => {
        usuarioEditadoManualmente = inputUsrUsuario.value.trim() !== '';
    });
    btnSugerirUsuario?.addEventListener('click', () => {
        void solicitarSugerenciaUsuario(true);
    });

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

    // ---------- Sub-modal rápido: Nuevo colaborador en Terceros con Decolecta (Opción 2-B) ----------
    function resetTrapLookupFeedback() {
        colaboradorExistenteElegible = null;
        if (!trapLookupFeedback) return;
        trapLookupFeedback.className = 'd-none mt-2';
        trapLookupFeedback.innerHTML = '';
    }

    function renderTrapLookupFeedback(tipo, htmlContenido) {
        if (!trapLookupFeedback) return;
        const claseTipo = tipo === 'success'
            ? 'is-success'
            : (tipo === 'warning' ? 'is-warning' : (tipo === 'muted' ? 'is-muted' : 'is-info'));
        const icono = tipo === 'success' ? 'exito' : (tipo === 'warning' ? 'advertencia' : 'info');

        trapLookupFeedback.className = `erp-usr-inline-notice ${claseTipo} mt-2`;
        trapLookupFeedback.innerHTML = `
            ${renderIcon(icono, 'flex-shrink-0 mt-1')}
            <div class="flex-grow-1">${htmlContenido}</div>
        `;
    }

    function setTrapLookupBusy(busy) {
        consultandoDocRapido = busy;
        if (!btnConsultarDocRapido) return;
        if (busy) {
            if (!btnConsultarDocRapido.dataset.originalHtml) {
                btnConsultarDocRapido.dataset.originalHtml = btnConsultarDocRapido.innerHTML;
            }
            btnConsultarDocRapido.disabled = true;
            btnConsultarDocRapido.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Buscando...</span>`;
        } else {
            btnConsultarDocRapido.disabled = false;
            if (btnConsultarDocRapido.dataset.originalHtml) {
                btnConsultarDocRapido.innerHTML = btnConsultarDocRapido.dataset.originalHtml;
            }
        }
    }

    function syncTrapDocumentoUi() {
        if (!selectTrapTipoDoc || !inputTrapNumDoc) return;
        const tipo = selectTrapTipoDoc.value;
        const cfg = DOC_RAPIDO_CONFIG[tipo] ?? DOC_RAPIDO_CONFIG.DNI;
        const esExtranjero = tipo === 'CE' || tipo === 'PASAPORTE';

        inputTrapNumDoc.maxLength = cfg.maxlength;
        inputTrapNumDoc.inputMode = cfg.inputmode;
        inputTrapNumDoc.placeholder = cfg.placeholder;
        if (trapDocHelp) trapDocHelp.textContent = cfg.help;
        btnConsultarDocRapido?.classList.toggle('d-none', !cfg.soportaApi);

        if (trapLabelApePat) trapLabelApePat.textContent = esExtranjero ? 'Primer apellido' : 'Apellido paterno';
        if (trapLabelApeMat) trapLabelApeMat.textContent = esExtranjero ? 'Segundo apellido (opcional)' : 'Apellido materno';
    }

    function abrirSubmodalTerceroRapido() {
        if (!modalTerceroRapido || !formTerceroRapido) return;
        formTerceroRapido.reset();
        clearFormErrors(formTerceroRapido);
        resetTrapLookupFeedback();
        if (selectTrapTipoDoc) selectTrapTipoDoc.value = 'DNI';
        if (inputTrapOrigen) inputTrapOrigen.value = 'MANUAL';
        if (inputTrapEstadoSunat) inputTrapEstadoSunat.value = '';
        if (inputTrapCondicionSunat) inputTrapCondicionSunat.value = '';
        autocompletadoRapidoApi = false;
        syncTrapDocumentoUi();

        abriendoSubmodalTercero = true;
        retornarAModalUsuario = true;
        modalUsuario?.hide();
    }

    modalUsuarioEl?.addEventListener('hidden.bs.modal', () => {
        if (abriendoSubmodalTercero) {
            abriendoSubmodalTercero = false;
            modalTerceroRapido?.show();
            window.setTimeout(() => inputTrapNumDoc?.focus(), 200);
        }
    });

    modalTerceroRapidoEl?.addEventListener('hidden.bs.modal', () => {
        if (retornarAModalUsuario) {
            retornarAModalUsuario = false;
            modalUsuario?.show();
        }
    });

    btnNuevoTerceroRapido?.addEventListener('click', abrirSubmodalTerceroRapido);

    selectTrapTipoDoc?.addEventListener('change', () => {
        if (inputTrapNumDoc) inputTrapNumDoc.value = '';
        if (inputTrapOrigen) inputTrapOrigen.value = 'MANUAL';
        autocompletadoRapidoApi = false;
        clearFieldError(formTerceroRapido, 'tipo_documento');
        clearFieldError(formTerceroRapido, 'numero_documento');
        resetTrapLookupFeedback();
        syncTrapDocumentoUi();
    });

    inputTrapNumDoc?.addEventListener('input', () => {
        if (['DNI', 'RUC'].includes(selectTrapTipoDoc?.value || '')) {
            const soloDigitos = inputTrapNumDoc.value.replace(/\D+/g, '');
            if (soloDigitos !== inputTrapNumDoc.value) {
                inputTrapNumDoc.value = soloDigitos;
            }
        } else {
            const alfanum = inputTrapNumDoc.value.replace(/[^A-Za-z0-9]+/g, '');
            if (alfanum !== inputTrapNumDoc.value) {
                inputTrapNumDoc.value = alfanum;
            }
        }
        clearFieldError(formTerceroRapido, 'numero_documento');
    });

    inputTrapNumDoc?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && ['DNI', 'RUC'].includes(selectTrapTipoDoc?.value || '')) {
            event.preventDefault();
            void consultarDocumentoRapido();
        }
    });

    [inputTrapNombres, inputTrapApePat, inputTrapApeMat].forEach((inp) => {
        inp?.addEventListener('input', () => {
            if (autocompletadoRapidoApi && inputTrapOrigen) {
                inputTrapOrigen.value = 'API_EDITADO';
            }
        });
    });

    async function consultarDocumentoRapido() {
        if (consultandoDocRapido || !selectTrapTipoDoc || !inputTrapNumDoc) return;
        const tipoDoc = selectTrapTipoDoc.value;
        if (!['DNI', 'RUC'].includes(tipoDoc)) return;

        clearFieldError(formTerceroRapido, 'tipo_documento');
        clearFieldError(formTerceroRapido, 'numero_documento');

        const numero = inputTrapNumDoc.value.replace(/\D+/g, '').trim();
        inputTrapNumDoc.value = numero;

        if (tipoDoc === 'DNI' && numero.length !== 8) {
            applyFormErrors(formTerceroRapido, { numero_documento: 'Ingresa los 8 dígitos del DNI antes de buscar.' });
            inputTrapNumDoc.focus();
            return;
        }
        if (tipoDoc === 'RUC') {
            if (numero.length !== 11) {
                applyFormErrors(formTerceroRapido, { numero_documento: 'Ingresa los 11 dígitos del RUC antes de buscar.' });
                inputTrapNumDoc.focus();
                return;
            }
            if (numero.startsWith('20')) {
                applyFormErrors(formTerceroRapido, {
                    numero_documento: 'Un RUC 20 corresponde a persona jurídica y no puede tener cuenta de usuario. Usa DNI o RUC 10.',
                });
                inputTrapNumDoc.focus();
                return;
            }
        }

        setTrapLookupBusy(true);
        renderTrapLookupFeedback('info', 'Consultando padrón RENIEC / SUNAT vía Decolecta…');

        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/consultar-documento`, {
                method: 'POST',
                bodyJson: { tipo_documento: tipoDoc, numero_documento: numero },
            });

            if (!res.ok) {
                applyFormErrors(formTerceroRapido, res.errors);
                resetTrapLookupFeedback();
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    renderTrapLookupFeedback('warning', `${escapeHtml(res.message || 'No se pudo consultar.')} Puedes ingresar los datos manualmente.`);
                }
                return;
            }

            const payload = res.data ?? {};
            const estado = String(payload.estado_consulta ?? 'SERVICIO_NO_DISPONIBLE');

            if (estado === 'YA_REGISTRADO' && payload.existente) {
                const ex = payload.existente;
                const roles = Array.isArray(ex.roles) ? ex.roles : [];
                let btnUsarHtml = '';

                // Si ya existe en Terceros como Empleado activo, verificar si está libre para usarlo con 1 clic
                if (ex.estado === 'ACTIVO' && roles.includes('EMPLEADO')) {
                    try {
                        const qs = new URLSearchParams({ q: numero, limit: '5' }).toString();
                        const resDisp = await apiFetch(`${baseUrl}/seguridad/usuarios/buscar-terceros?${qs}`, { method: 'GET' });
                        const disponibles = Array.isArray(resDisp.data?.items) ? resDisp.data.items : [];
                        const match = disponibles.find((it) => Number(it.value) === Number(ex.id));
                        if (match?.tercero) {
                            colaboradorExistenteElegible = match.tercero;
                            btnUsarHtml = `
                                <div class="mt-2">
                                    <button type="button" class="btn btn-sm btn-primary py-0 px-2" id="btnUsarColaboradorExistente">
                                        ${renderIcon('guardar', 'me-1')}Usar este colaborador
                                    </button>
                                </div>
                            `;
                        } else {
                            btnUsarHtml = '<div class="mt-1 text-secondary">Este colaborador ya tiene una cuenta de usuario asignada.</div>';
                        }
                    } catch {
                        // Mantener aviso informativo estándar
                    }
                } else {
                    btnUsarHtml = '<div class="mt-1 text-secondary">Edita su ficha en Directorio de Terceros para activarlo y asignarle el rol <strong>Empleado</strong>.</div>';
                }

                renderTrapLookupFeedback(
                    'warning',
                    `<div>
                        <strong>Ya existe en Terceros:</strong> ${escapeHtml(ex.nombre_completo)}
                        (<span class="erp-mono">${escapeHtml(ex.tipo_documento)} ${escapeHtml(ex.numero_documento)}</span> · ${escapeHtml(ex.estado)}).
                    </div>${btnUsarHtml}`
                );
                return;
            }

            if (estado === 'ENCONTRADO' && payload.datos) {
                const datos = payload.datos;
                if (datos.nombres && inputTrapNombres) inputTrapNombres.value = String(datos.nombres);
                if (datos.apellido_paterno && inputTrapApePat) inputTrapApePat.value = String(datos.apellido_paterno);
                if (datos.apellido_materno && inputTrapApeMat) inputTrapApeMat.value = String(datos.apellido_materno);
                if (inputTrapEstadoSunat) inputTrapEstadoSunat.value = datos.estado_sunat ? String(datos.estado_sunat) : '';
                if (inputTrapCondicionSunat) inputTrapCondicionSunat.value = datos.condicion_sunat ? String(datos.condicion_sunat) : '';
                if (inputTrapOrigen) inputTrapOrigen.value = tipoDoc === 'RUC' ? 'API_RUC' : 'API_DNI';
                autocompletadoRapidoApi = true;

                clearFieldError(formTerceroRapido, 'nombres');
                clearFieldError(formTerceroRapido, 'apellido_paterno');

                const origenTexto = payload.desde_cache ? 'caché local del padrón' : 'padrón Decolecta';
                renderTrapLookupFeedback(
                    'success',
                    `Datos autocompletados desde <strong>${escapeHtml(origenTexto)}</strong>. Completa su teléfono/correo si lo deseas y guarda.`
                );
                inputTrapTelefono?.focus();
                return;
            }

            renderTrapLookupFeedback(
                'muted',
                `${escapeHtml(payload.mensaje || 'No se encontraron datos automáticos.')} Puedes completar los campos manualmente.`
            );
            inputTrapNombres?.focus();
        } catch {
            renderTrapLookupFeedback('warning', 'Error de conexión al consultar el padrón. Puedes completar los campos manualmente.');
        } finally {
            setTrapLookupBusy(false);
        }
    }

    btnConsultarDocRapido?.addEventListener('click', () => {
        void consultarDocumentoRapido();
    });

    trapLookupFeedback?.addEventListener('click', (event) => {
        const btn = event.target.closest('#btnUsarColaboradorExistente');
        if (!btn || !colaboradorExistenteElegible) return;
        const elegido = colaboradorExistenteElegible;
        seleccionarTerceroEnTomSelect(elegido);
        modalTerceroRapido?.hide();
    });

    formTerceroRapido?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormErrors(formTerceroRapido);

        const tipoDoc = selectTrapTipoDoc?.value || 'DNI';
        const numDoc = String(inputTrapNumDoc?.value || '').trim();
        if (tipoDoc === 'RUC' && numDoc.startsWith('20')) {
            applyFormErrors(formTerceroRapido, {
                numero_documento: 'Un RUC 20 (persona jurídica) no puede registrarse como Empleado ni tener cuenta de usuario.',
            });
            return;
        }

        const payload = {
            tipo_documento: tipoDoc,
            numero_documento: numDoc,
            tipo_persona: 'NATURAL',
            nombres: String(inputTrapNombres?.value || '').trim(),
            apellido_paterno: String(inputTrapApePat?.value || '').trim(),
            apellido_materno: String(inputTrapApeMat?.value || '').trim(),
            telefono: String(inputTrapTelefono?.value || '').trim(),
            correo: String(inputTrapCorreo?.value || '').trim(),
            origen_datos: String(inputTrapOrigen?.value || 'MANUAL'),
            estado_sunat: String(inputTrapEstadoSunat?.value || ''),
            condicion_sunat: String(inputTrapCondicionSunat?.value || ''),
            roles: ['EMPLEADO'],
        };

        setButtonBusy(btnGuardarTerceroRapido, true, 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/crear`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyFormErrors(formTerceroRapido, res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo registrar el colaborador.', tipo: 'error' });
                }
                return;
            }

            const terceroCreado = res.data?.tercero ?? null;
            if (terceroCreado) {
                seleccionarTerceroEnTomSelect(terceroCreado);
            }
            mostrarToast({ mensaje: 'Colaborador registrado en Terceros y seleccionado.', tipo: 'exito' });
            modalTerceroRapido?.hide();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al registrar el colaborador.', tipo: 'error' });
        } finally {
            setButtonBusy(btnGuardarTerceroRapido, false);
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
            if (perms.ficha_ver && Number(item.tercero_id || 0) > 0) {
                btns.push(`
                    <button type="button" class="btn btn-outline-secondary erp-seg-action-btn" data-action="ficha-empleado" data-id="${id}" title="Ver ficha de identificación del empleado">
                        ${renderIcon('empleado')}
                    </button>
                `);
            }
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
        limpiarSelectorTercero();
        inputUsrId.value = '';
        usuarioEditadoManualmente = false;
        editandoLegacySinTercero = false;

        usrTerceroSelectorWrap?.classList.remove('d-none');
        usrLegacyBox?.classList.add('d-none');
        btnSugerirUsuario?.classList.remove('d-none');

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
            usuario: inputUsrUsuario.value.trim().toLowerCase(),
            cargo_id: cargoId,
            acceso_todos_almacenes: accesoTodos,
            almacen_ids: almacenIds,
        };

        if (!esEdicion) {
            payload.tercero_id = Number(selectUsrTerceroId?.value || 0);
            payload.vigencia_horas = Number(selectUsrVigencia?.value || 24);
        } else if (editandoLegacySinTercero) {
            payload.nombres = String(inputUsrNombres?.value || '').trim();
            payload.apellidos = String(inputUsrApellidos?.value || '').trim();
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

        if (action === 'ficha-empleado') {
            if (Number(usr.tercero_id || 0) > 0) {
                await fichaEmpleadoModal?.abrir(Number(usr.tercero_id));
            }
            return;
        }

        if (action === 'editar') {
            formUsuario.reset();
            clearFormErrors(formUsuario);
            limpiarSelectorTercero();
            inputUsrId.value = String(usr.id);
            usuarioEditadoManualmente = true;
            btnSugerirUsuario?.classList.add('d-none');
            usrTerceroSelectorWrap?.classList.add('d-none');

            const tieneTercero = Number(usr.tercero_id || 0) > 0;
            editandoLegacySinTercero = !tieneTercero;

            if (tieneTercero) {
                usrLegacyBox?.classList.add('d-none');
                renderTerceroResumen({
                    id: usr.tercero_id,
                    nombre_completo: usr.nombre_completo,
                    tipo_documento: usr.documento_tipo,
                    numero_documento: usr.documento_numero,
                    correo: usr.correo,
                    telefono: usr.celular,
                    origen_datos: usr.tercero_origen_datos,
                }, true);
            } else {
                renderTerceroResumen(null, true);
                usrLegacyBox?.classList.remove('d-none');
                if (inputUsrNombres) inputUsrNombres.value = usr.nombres ?? '';
                if (inputUsrApellidos) inputUsrApellidos.value = usr.apellidos ?? '';
            }

            inputUsrUsuario.value = usr.usuario;
            const cargoPrincipal = Number(usr.cargo_id || (Array.isArray(usr.cargo_ids) ? usr.cargo_ids[0] : 0) || 0);
            setSelectedCargo(cargoPrincipal);
            if (checkUsrTodosAlmacenes) {
                checkUsrTodosAlmacenes.checked = Boolean(usr.acceso_todos_almacenes);
            }
            setSelectedAlmacenes(Array.isArray(usr.almacen_ids) ? usr.almacen_ids : []);
            toggleAlmacenesBox();
            usrActivacionSection?.classList.add('d-none');
            modalUsuarioTitleText.textContent = `Editar usuario — ${usr.usuario}`;
            usuarioFormDirty = false;
            modalUsuario?.show();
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
