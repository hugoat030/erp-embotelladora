/**
 * Módulo central de interfaz: confirmaciones (SweetAlert2), alertas modales y toasts.
 * Respeta DESIGN_SYSTEM.md: sin colores hexadecimales ni clases `bi-*` directas.
 */
import { renderIcon } from './icons.js';

const TOAST_ICON_MAP = Object.freeze({
    info: { iconKey: 'info', textClass: 'text-info' },
    exito: { iconKey: 'exito', textClass: 'text-success' },
    advertencia: { iconKey: 'advertencia', textClass: 'text-warning' },
    error: { iconKey: 'error', textClass: 'text-danger' },
});

/**
 * Muestra un diálogo de confirmación estandarizado con SweetAlert2.
 * No utiliza `window.confirm` nativo.
 *
 * @param {{
 *   titulo: string,
 *   texto?: string,
 *   textoConfirmar?: string,
 *   textoCancelar?: string,
 *   icono?: 'warning'|'question'|'info'|'error'|'success',
 *   peligro?: boolean
 * }} opciones
 * @returns {Promise<boolean>}
 */
export async function confirmarAccion(opciones) {
    const {
        titulo = '¿Confirmar acción?',
        texto = '',
        textoConfirmar = 'Confirmar',
        textoCancelar = 'Cancelar',
        icono = 'warning',
        peligro = false,
    } = opciones ?? {};

    if (typeof window.Swal === 'undefined') {
        console.error('SweetAlert2 no está disponible para confirmar la acción:', titulo);
        return false;
    }

    const confirmBtnClass = peligro ? 'btn btn-danger px-4' : 'btn btn-primary px-4';

    const resultado = await window.Swal.fire({
        title: titulo,
        text: texto,
        icon: icono,
        showCancelButton: true,
        confirmButtonText: textoConfirmar,
        cancelButtonText: textoCancelar,
        reverseButtons: true,
        focusCancel: peligro,
        buttonsStyling: false,
        customClass: {
            popup: 'erp-swal-popup',
            title: 'erp-swal-title',
            htmlContainer: 'erp-swal-html',
            actions: 'erp-swal-actions',
            confirmButton: confirmBtnClass,
            cancelButton: 'btn btn-outline-secondary px-4',
        },
    });

    return Boolean(resultado.isConfirmed);
}

/**
 * Muestra una alerta modal informativa, de éxito o error usando SweetAlert2.
 *
 * @param {{
 *   titulo: string,
 *   texto?: string,
 *   icono?: 'info'|'success'|'warning'|'error',
 *   textoBoton?: string
 * }} opciones
 * @returns {Promise<void>}
 */
export async function mostrarAlerta(opciones) {
    const {
        titulo = 'Aviso',
        texto = '',
        icono = 'info',
        textoBoton = 'Entendido',
    } = opciones ?? {};

    if (typeof window.Swal === 'undefined') {
        mostrarToast({
            mensaje: texto ? `${titulo}: ${texto}` : titulo,
            tipo: icono === 'success' ? 'exito' : (icono === 'warning' ? 'advertencia' : (icono === 'error' ? 'error' : 'info')),
        });
        return;
    }

    await window.Swal.fire({
        title: titulo,
        text: texto,
        icon: icono,
        confirmButtonText: textoBoton,
        buttonsStyling: false,
        customClass: {
            popup: 'erp-swal-popup',
            title: 'erp-swal-title',
            htmlContainer: 'erp-swal-html',
            actions: 'erp-swal-actions',
            confirmButton: 'btn btn-primary px-4',
        },
    });
}

/**
 * Muestra un toast no bloqueante en el contenedor global `#erpToastContainer`.
 *
 * @param {{
 *   mensaje: string,
 *   detalleNegrita?: string,
 *   tipo?: 'info'|'exito'|'advertencia'|'error',
 *   duracion?: number
 * }} opciones
 */
export function mostrarToast(opciones) {
    const container = document.getElementById('erpToastContainer');
    if (!container || typeof window.bootstrap === 'undefined' || !window.bootstrap.Toast) {
        return;
    }

    const {
        mensaje = '',
        detalleNegrita = '',
        tipo = 'info',
        duracion = 2800,
    } = opciones ?? {};

    const cfg = TOAST_ICON_MAP[tipo] ?? TOAST_ICON_MAP.info;

    const toastEl = document.createElement('div');
    toastEl.className = 'toast erp-toast align-items-center border-0 shadow-sm';
    toastEl.setAttribute('role', 'status');
    toastEl.setAttribute('aria-live', 'polite');
    toastEl.setAttribute('aria-atomic', 'true');

    const wrapper = document.createElement('div');
    wrapper.className = 'd-flex align-items-center px-3 py-2';

    const iconSpan = document.createElement('span');
    iconSpan.className = `${cfg.textClass} me-2 flex-shrink-0`;
    iconSpan.innerHTML = renderIcon(cfg.iconKey);

    const bodyDiv = document.createElement('div');
    bodyDiv.className = 'toast-body p-0 small';

    if (detalleNegrita !== '' && mensaje.includes('{detalle}')) {
        const [antes, despues] = mensaje.split('{detalle}');
        bodyDiv.appendChild(document.createTextNode(antes));
        const strong = document.createElement('strong');
        strong.textContent = detalleNegrita;
        bodyDiv.appendChild(strong);
        bodyDiv.appendChild(document.createTextNode(despues ?? ''));
    } else {
        bodyDiv.textContent = mensaje;
    }

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close ms-3';
    closeBtn.setAttribute('data-bs-dismiss', 'toast');
    closeBtn.setAttribute('aria-label', 'Cerrar');

    wrapper.appendChild(iconSpan);
    wrapper.appendChild(bodyDiv);
    wrapper.appendChild(closeBtn);
    toastEl.appendChild(wrapper);

    container.appendChild(toastEl);

    const toast = new window.bootstrap.Toast(toastEl, { delay: duracion });
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    toast.show();
}

/**
 * Elimina los toasts activos visibles en el contenedor global.
 */
export function limpiarToasts() {
    const container = document.getElementById('erpToastContainer');
    if (container) {
        container.innerHTML = '';
    }
}
