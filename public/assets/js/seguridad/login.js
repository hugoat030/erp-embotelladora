/**
 * Script modular para la pantalla de inicio de sesión (Seguridad).
 * Funcionalidades:
 *  - Mostrar / ocultar contraseña preservando la posición del cursor.
 *  - Aviso en tiempo real si Bloq Mayús (Caps Lock) está activo.
 *  - Recordar únicamente el nombre de usuario en este equipo (`localStorage`).
 *  - Limpieza rápida de usuario y normalización automática a minúsculas.
 *  - Prevención de doble envío con estado de carga y restauración en bfcache.
 */
import { getIconClass } from '../core/icons.js';
import { preventDoubleSubmit } from '../core/forms.js';

const STORAGE_KEY_USUARIO = 'erp_login_usuario_recordado';

function initLogin() {
    const form = document.getElementById('erpLoginForm');
    const usuarioInput = document.getElementById('usuario');
    const clearUsuarioBtn = document.getElementById('btnLimpiarUsuario');
    const passwordInput = document.getElementById('password');
    const togglePasswordBtn = document.getElementById('btnTogglePassword');
    const togglePasswordIcon = document.getElementById('iconTogglePassword');
    const capsLockAlert = document.getElementById('capsLockAlert');
    const recordarCheckbox = document.getElementById('recordarUsuario');

    if (!form || !usuarioInput || !passwordInput) {
        return;
    }

    // Limpiar parámetro `?estado=...` de la URL para que no se repita al recargar
    if (window.location.search.includes('estado=')) {
        try {
            const cleanUrl = new URL(window.location.href);
            cleanUrl.searchParams.delete('estado');
            window.history.replaceState({}, document.title, cleanUrl.pathname + cleanUrl.search);
        } catch {
            // Sin acción si history API no está disponible
        }
    }

    // 1. Recuperar usuario recordado si el servidor no devolvió un valor previo por error
    try {
        const savedUsuario = window.localStorage.getItem(STORAGE_KEY_USUARIO);
        if (savedUsuario && recordarCheckbox) {
            recordarCheckbox.checked = true;
            if (usuarioInput.value.trim() === '') {
                usuarioInput.value = savedUsuario;
            }
        }
    } catch {
        // Ignorar si localStorage está restringido en el navegador
    }

    // Si el usuario ya está completado (recordado o tras error), enfocar directamente la contraseña
    if (usuarioInput.value.trim() !== '') {
        passwordInput.focus();
    }

    // 2. Botón rápido para limpiar usuario
    const syncClearButton = () => {
        if (!clearUsuarioBtn) {
            return;
        }
        clearUsuarioBtn.classList.toggle('d-none', usuarioInput.value.trim() === '');
    };

    syncClearButton();

    usuarioInput.addEventListener('input', syncClearButton);
    usuarioInput.addEventListener('blur', () => {
        usuarioInput.value = usuarioInput.value.trim().toLowerCase();
        syncClearButton();
    });

    if (clearUsuarioBtn) {
        clearUsuarioBtn.addEventListener('click', () => {
            usuarioInput.value = '';
            if (recordarCheckbox) {
                recordarCheckbox.checked = false;
            }
            try {
                window.localStorage.removeItem(STORAGE_KEY_USUARIO);
            } catch {
                // Sin acción si localStorage no está disponible
            }
            syncClearButton();
            usuarioInput.focus();
        });
    }

    // 3. Mostrar / ocultar contraseña preservando la selección del cursor
    if (togglePasswordBtn && togglePasswordIcon) {
        togglePasswordBtn.addEventListener('click', () => {
            const selectionStart = passwordInput.selectionStart;
            const selectionEnd = passwordInput.selectionEnd;
            const isHidden = passwordInput.type === 'password';

            passwordInput.type = isHidden ? 'text' : 'password';

            togglePasswordIcon.className = getIconClass(isHidden ? 'ocultar' : 'ver');
            togglePasswordBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            togglePasswordBtn.setAttribute(
                'aria-label',
                isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña'
            );
            togglePasswordBtn.setAttribute(
                'title',
                isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña'
            );

            passwordInput.focus({ preventScroll: true });
            if (selectionStart !== null && selectionEnd !== null) {
                try {
                    passwordInput.setSelectionRange(selectionStart, selectionEnd);
                } catch {
                    // Ignorar si el navegador no soporta setSelectionRange en el estado actual
                }
            }
        });
    }

    // 4. Detección de Bloq Mayús (Caps Lock) en el campo contraseña
    if (capsLockAlert) {
        const updateCapsLockState = (event) => {
            if (typeof event.getModifierState !== 'function') {
                return;
            }
            const capsOn = event.getModifierState('CapsLock');
            capsLockAlert.classList.toggle('d-none', !capsOn);
        };

        passwordInput.addEventListener('keydown', updateCapsLockState);
        passwordInput.addEventListener('keyup', updateCapsLockState);
        passwordInput.addEventListener('blur', () => {
            capsLockAlert.classList.add('d-none');
        });
    }

    // 5. Normalizar usuario y persistir preferencia "Recordar usuario" antes de enviar
    form.addEventListener('submit', () => {
        const normalizado = usuarioInput.value.trim().toLowerCase();
        usuarioInput.value = normalizado;

        try {
            if (recordarCheckbox && recordarCheckbox.checked && normalizado !== '') {
                window.localStorage.setItem(STORAGE_KEY_USUARIO, normalizado);
            } else {
                window.localStorage.removeItem(STORAGE_KEY_USUARIO);
            }
        } catch {
            // Sin acción si localStorage no está disponible
        }
    });

    // 6. Prevención de doble envío
    preventDoubleSubmit(form, { loadingText: 'Ingresando...' });
}

document.addEventListener('DOMContentLoaded', initLogin);
