/**
 * Script modular para la pantalla "Mi Cuenta" (Seguridad):
 *  - Mostrar / ocultar contraseñas en los campos de cambio de clave.
 *  - Prevención de doble envío en el cambio de contraseña.
 *  - Confirmación con SweetAlert2 para "Cerrar sesión en todos los dispositivos".
 */
import { preventDoubleSubmit } from '../core/forms.js';
import { getIconClass } from '../core/icons.js';
import { notificarLogoutMultiPestana } from '../core/session.js';
import { confirmarAccion } from '../core/ui.js';

function initMiCuenta() {
    // 1. Toggles de visibilidad de contraseña
    document.querySelectorAll('[data-erp-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-erp-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            const icon = btn.querySelector('i');
            if (!input || !icon) {
                return;
            }

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.className = getIconClass(isHidden ? 'ocultar' : 'ver');
            btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            input.focus({ preventScroll: true });
        });
    });

    // 2. Prevención de doble envío en cambio de contraseña
    const cambiarClaveForm = document.getElementById('erpCambiarClaveForm');
    if (cambiarClaveForm) {
        preventDoubleSubmit(cambiarClaveForm, { loadingText: 'Actualizando...' });
    }

    // 3. Confirmación SweetAlert2 para cierre global en todos los dispositivos
    const cerrarDispositivosForm = document.getElementById('erpCerrarDispositivosForm');
    if (cerrarDispositivosForm) {
        cerrarDispositivosForm.addEventListener('submit', async (event) => {
            if (cerrarDispositivosForm.dataset.confirmed === 'true') {
                return;
            }
            event.preventDefault();

            const confirmado = await confirmarAccion({
                titulo: '¿Cerrar sesión en todos los dispositivos?',
                texto: 'Se revocarán todas tus sesiones activas (PC, celular y otros navegadores), incluida la actual.',
                textoConfirmar: 'Sí, cerrar todas',
                textoCancelar: 'Cancelar',
                icono: 'warning',
                peligro: true,
            });

            if (confirmado) {
                notificarLogoutMultiPestana('global');
                cerrarDispositivosForm.dataset.confirmed = 'true';
                cerrarDispositivosForm.submit();
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', initMiCuenta);
