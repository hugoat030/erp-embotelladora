/**
 * Control global de inactividad, sincronización multi-pestaña y vigilancia en vivo de permisos:
 *  - Solo reinicia el temporizador con interacción REAL (`click`, `keydown`, `touchstart`), sin `mousemove`.
 *  - Muestra el modal "¿Sigues ahí?" con cuenta regresiva faltando `warning_minutes` (2 min por defecto).
 *  - Sincroniza actividad, cierre de sesión y cambios de permisos entre pestañas (`BroadcastChannel` + `localStorage`).
 *  - Ejecuta un heartbeat ligero `GET /sesion/estado` cada 30 s (sin renovar inactividad) para detectar
 *    desactivación de cuenta o revocación de permisos incluso con formularios abiertos.
 */
import { apiFetch } from './api.js';
import { mostrarAlerta } from './ui.js';

const CHANNEL_NAME = 'erp_embotelladora_session';
const STORAGE_ACTIVITY_KEY = 'erp_session_last_activity';
const STORAGE_LOGOUT_KEY = 'erp_session_logout_signal';
const STORAGE_PERMS_KEY = 'erp_session_perms_signal';
const ACTIVITY_THROTTLE_MS = 5000;
const SERVER_KEEPALIVE_MS = 5 * 60 * 1000;
const SECURITY_HEARTBEAT_MS = 30 * 1000;
const FOCUS_CHECK_MIN_GAP_MS = 5000;

function getTabId() {
    if (!window.__erpSessionTabId) {
        window.__erpSessionTabId = `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    }
    return window.__erpSessionTabId;
}

function getChannel() {
    if (!window.__erpSessionChannel && typeof window.BroadcastChannel === 'function') {
        window.__erpSessionChannel = new window.BroadcastChannel(CHANNEL_NAME);
    }
    return window.__erpSessionChannel ?? null;
}

/**
 * Notifica a las demás pestañas abiertas del navegador que la sesión se cerró.
 *
 * @param {'manual'|'inactividad'|'global'|'revocada'} [reason='manual']
 */
export function notificarLogoutMultiPestana(reason = 'manual') {
    const payload = {
        type: 'logout',
        reason,
        senderTabId: getTabId(),
        timestamp: Date.now(),
    };
    const ch = getChannel();
    if (ch) {
        try {
            ch.postMessage(payload);
        } catch {
            // Ignorar si el canal fue cerrado
        }
    }
    try {
        window.localStorage.setItem(STORAGE_LOGOUT_KEY, JSON.stringify(payload));
    } catch {
        // Ignorar si localStorage no está disponible
    }
}

function notificarCambioPermisosMultiPestana(permisosVersion, permisosHash) {
    const payload = {
        type: 'permissions-changed',
        permisosVersion,
        permisosHash,
        senderTabId: getTabId(),
        timestamp: Date.now(),
    };
    const ch = getChannel();
    if (ch) {
        try {
            ch.postMessage(payload);
        } catch {
            // Ignorar
        }
    }
    try {
        window.localStorage.setItem(STORAGE_PERMS_KEY, JSON.stringify(payload));
    } catch {
        // Ignorar
    }
}

function formatearCuentaRegresiva(segundosRestantes) {
    const safe = Math.max(0, Math.floor(segundosRestantes));
    const min = Math.floor(safe / 60);
    const seg = safe % 60;
    return `${String(min).padStart(2, '0')}:${String(seg).padStart(2, '0')}`;
}

function ocultarContenidoSensibleYCerrarModales() {
    try {
        window.dispatchEvent(new CustomEvent('erp:force-close-modals'));
    } catch {
        // Sin acción
    }
    document.querySelectorAll('.modal.show').forEach((modalEl) => {
        try {
            const inst = window.bootstrap?.Modal?.getInstance(modalEl);
            inst?.hide();
        } catch {
            // Ignorar
        }
    });
}

function initSessionControl() {
    if (window.__erpSessionControlInitialized) {
        return;
    }

    const body = document.body;
    if (!body || !body.dataset.sessionLifetime) {
        return;
    }

    window.__erpSessionControlInitialized = true;

    const currentTabId = getTabId();
    const baseUrl = body.dataset.baseUrl ?? '';
    const currentRoute = body.dataset.currentRoute ?? '/dashboard';
    const initialPermisosVersion = Number(body.dataset.permisosVersion || 1);
    const initialPermisosHash = String(body.dataset.permisosHash || '');
    const lifetimeMinutes = Math.max(2, Number(body.dataset.sessionLifetime) || 30);
    const warningMinutes = Math.max(1, Math.min(lifetimeMinutes - 1, Number(body.dataset.sessionWarning) || 2));

    const lifetimeMs = lifetimeMinutes * 60 * 1000;
    const warningMs = warningMinutes * 60 * 1000;

    const modalEl = document.getElementById('modalSesionInactividad');
    const countdownEl = document.getElementById('erpSessionCountdown');
    const extendBtn = document.getElementById('btnSessionExtend');
    const logoutNowBtn = document.getElementById('btnSessionLogoutNow');
    const hiddenLogoutForm = document.getElementById('erpSessionTimeoutLogoutForm');

    let modalInstance = null;
    if (modalEl && typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
        modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalEl, {
            backdrop: 'static',
            keyboard: false,
        });
    }

    let lastActivityMs = Date.now();
    let lastServerPingMs = Date.now();
    let lastBroadcastMs = 0;
    let lastSecurityCheckMs = Date.now();
    let securityCheckInFlight = false;
    let handlingPermissionSync = false;
    let warningVisible = false;
    let closingSession = false;

    const broadcastActivity = (timestamp) => {
        const payload = {
            type: 'activity',
            senderTabId: currentTabId,
            timestamp,
        };
        const ch = getChannel();
        if (ch) {
            try {
                ch.postMessage(payload);
            } catch {
                // Ignorar
            }
        }
        try {
            window.localStorage.setItem(STORAGE_ACTIVITY_KEY, String(timestamp));
        } catch {
            // Ignorar
        }
    };

    const ocultarModalAviso = () => {
        if (warningVisible && modalInstance) {
            modalInstance.hide();
        }
        warningVisible = false;
    };

    const mostrarModalAviso = (remainingSec) => {
        if (countdownEl) {
            countdownEl.textContent = formatearCuentaRegresiva(remainingSec);
        }
        if (!warningVisible && modalInstance) {
            warningVisible = true;
            modalInstance.show();
        }
    };

    const ejecutarCierrePorExpiracion = () => {
        if (closingSession) {
            return;
        }
        closingSession = true;
        notificarLogoutMultiPestana('inactividad');

        if (hiddenLogoutForm) {
            hiddenLogoutForm.submit();
            return;
        }
        window.location.href = `${baseUrl}/login?estado=sesion_expirada`;
    };

    const aplicarActividad = (timestamp, propagar = true) => {
        if (timestamp > lastActivityMs) {
            lastActivityMs = timestamp;
        }
        ocultarModalAviso();
        if (propagar && timestamp - lastBroadcastMs >= ACTIVITY_THROTTLE_MS) {
            lastBroadcastMs = timestamp;
            broadcastActivity(timestamp);
        }
    };

    const manejarCambioPermisosEnVivo = async (tieneAccesoRuta, redirectFallback, difundir = true) => {
        if (handlingPermissionSync || closingSession) {
            return;
        }
        handlingPermissionSync = true;
        ocultarContenidoSensibleYCerrarModales();

        if (!tieneAccesoRuta) {
            const mainContent = document.querySelector('main.erp-content');
            if (mainContent) {
                mainContent.classList.add('opacity-25', 'pe-none');
            }
        }

        if (difundir) {
            notificarCambioPermisosMultiPestana(initialPermisosVersion + 1, '');
        }

        await mostrarAlerta({
            titulo: tieneAccesoRuta ? 'Permisos actualizados' : 'Acceso revocado a este módulo',
            texto: tieneAccesoRuta
                ? 'Tus permisos fueron actualizados por el Administrador. Se recargará la vista para aplicar los cambios.'
                : 'Tus permisos fueron modificados y ya no tienes acceso a este módulo. Serás redirigido al Panel Principal.',
            icono: 'warning',
            textoBoton: 'Aceptar',
        });

        if (tieneAccesoRuta) {
            window.location.reload();
        } else {
            window.location.href = redirectFallback || `${baseUrl}/dashboard`;
        }
    };

    const verificarEstadoSeguridadEnVivo = async (forzar = false) => {
        if (closingSession || handlingPermissionSync || securityCheckInFlight) {
            return;
        }
        if (!forzar && document.visibilityState !== 'visible') {
            return;
        }
        const ahora = Date.now();
        if (!forzar && ahora - lastSecurityCheckMs < FOCUS_CHECK_MIN_GAP_MS) {
            return;
        }

        securityCheckInFlight = true;
        lastSecurityCheckMs = ahora;

        try {
            const qs = new URLSearchParams({ route: currentRoute }).toString();
            const res = await apiFetch(`${baseUrl}/sesion/estado?${qs}`, { method: 'GET' });

            if (!res.ok) {
                // Si devolvió 401, apiFetch ya gestionó el cierre de sesión y redirección
                return;
            }

            const versionServer = Number(res.data?.permisos_version || 1);
            const hashServer = String(res.data?.permisos_hash || '');
            const tieneAccesoRuta = res.data?.tiene_acceso_ruta !== false;
            const redirectFallback = res.data?.redirect_fallback || `${baseUrl}/dashboard`;

            const cambioVersion = versionServer !== initialPermisosVersion;
            const cambioHash = initialPermisosHash !== '' && hashServer !== '' && hashServer !== initialPermisosHash;

            if (!tieneAccesoRuta || cambioVersion || cambioHash) {
                notificarCambioPermisosMultiPestana(versionServer, hashServer);
                await manejarCambioPermisosEnVivo(tieneAccesoRuta, redirectFallback, false);
            }
        } catch {
            // Fallo momentáneo de red: no interrumpir al usuario hasta el siguiente intento
        } finally {
            securityCheckInFlight = false;
        }
    };

    const renovarConServidor = async (silencioso = false) => {
        if (extendBtn && !silencioso) {
            extendBtn.disabled = true;
        }
        try {
            const res = await apiFetch(`${baseUrl}/sesion/ping`, { method: 'POST' });
            if (res.ok) {
                const ahora = Date.now();
                lastServerPingMs = ahora;
                lastBroadcastMs = ahora;
                aplicarActividad(ahora, false);
                broadcastActivity(ahora);

                const versionPing = Number(res.data?.permisos_version || initialPermisosVersion);
                if (versionPing !== initialPermisosVersion) {
                    void verificarEstadoSeguridadEnVivo(true);
                }
            }
        } catch {
            // Si falla temporalmente la red, no bloquear el botón
        } finally {
            if (extendBtn && !silencioso) {
                extendBtn.disabled = false;
            }
        }
    };

    // Solo eventos de interacción REAL (nunca mousemove)
    const onRealInteraction = () => {
        if (warningVisible || closingSession) {
            return;
        }
        const ahora = Date.now();
        aplicarActividad(ahora, true);

        if (ahora - lastServerPingMs >= SERVER_KEEPALIVE_MS) {
            lastServerPingMs = ahora;
            void renovarConServidor(true);
        }
    };

    ['click', 'keydown', 'touchstart'].forEach((evt) => {
        window.addEventListener(evt, onRealInteraction, { passive: true });
    });

    if (extendBtn) {
        extendBtn.addEventListener('click', () => {
            void renovarConServidor(false);
        });
    }

    if (logoutNowBtn) {
        logoutNowBtn.addEventListener('click', () => {
            if (closingSession) {
                return;
            }
            closingSession = true;
            notificarLogoutMultiPestana('manual');
            const sidebarLogoutForm = document.getElementById('erpLogoutForm');
            if (sidebarLogoutForm) {
                sidebarLogoutForm.dataset.confirmed = 'true';
                sidebarLogoutForm.submit();
                return;
            }
            window.location.href = `${baseUrl}/login?estado=sesion_cerrada`;
        });
    }

    // Sincronización multi-pestaña (ignorar mensajes enviados por esta misma pestaña)
    const manejarMensajeExterno = (msg) => {
        if (!msg || typeof msg !== 'object') {
            return;
        }
        if (msg.senderTabId && msg.senderTabId === currentTabId) {
            return;
        }
        if (msg.type === 'activity' && typeof msg.timestamp === 'number') {
            aplicarActividad(msg.timestamp, false);
        } else if (msg.type === 'logout' && !closingSession) {
            closingSession = true;
            ocultarContenidoSensibleYCerrarModales();
            const estado = msg.reason === 'inactividad'
                ? 'sesion_expirada'
                : (msg.reason === 'revocada' ? 'sesion_revocada' : 'sesion_cerrada');
            window.location.href = `${baseUrl}/login?estado=${estado}`;
        } else if (msg.type === 'permissions-changed' && !closingSession && !handlingPermissionSync) {
            void verificarEstadoSeguridadEnVivo(true);
        }
    };

    const ch = getChannel();
    if (ch) {
        ch.addEventListener('message', (event) => {
            manejarMensajeExterno(event.data);
        });
    }

    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_ACTIVITY_KEY && event.newValue) {
            const ts = Number(event.newValue);
            if (!Number.isNaN(ts)) {
                aplicarActividad(ts, false);
            }
        } else if ((event.key === STORAGE_LOGOUT_KEY || event.key === STORAGE_PERMS_KEY) && event.newValue) {
            try {
                manejarMensajeExterno(JSON.parse(event.newValue));
            } catch {
                // Ignorar payload inválido
            }
        }
    });

    window.addEventListener('erp:session-expired', (event) => {
        closingSession = true;
        const reason = event?.detail?.reason === 'revocada' ? 'revocada' : 'inactividad';
        notificarLogoutMultiPestana(reason);
    });

    window.addEventListener('erp:permissions-revoked', () => {
        notificarCambioPermisosMultiPestana(initialPermisosVersion + 1, '');
    });

    // Verificar en vivo al volver a la pestaña o recuperar foco
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            void verificarEstadoSeguridadEnVivo(false);
        }
    });
    window.addEventListener('focus', () => {
        void verificarEstadoSeguridadEnVivo(false);
    });

    // Heartbeat de seguridad cada 30 segundos (solo si la pestaña está visible)
    window.setInterval(() => {
        void verificarEstadoSeguridadEnVivo(false);
    }, SECURITY_HEARTBEAT_MS);

    // Tick cada segundo para mostrar cuenta regresiva exacta de inactividad
    window.setInterval(() => {
        if (closingSession) {
            return;
        }
        const elapsedMs = Date.now() - lastActivityMs;
        const remainingMs = lifetimeMs - elapsedMs;

        if (remainingMs <= 0) {
            ejecutarCierrePorExpiracion();
            return;
        }

        if (remainingMs <= warningMs) {
            mostrarModalAviso(Math.ceil(remainingMs / 1000));
        } else if (warningVisible) {
            ocultarModalAviso();
        }
    }, 1000);
}

document.addEventListener('DOMContentLoaded', initSessionControl);
