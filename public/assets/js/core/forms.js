/**
 * Módulo base de formularios: prevención de doble envío y utilidades compartidas.
 */
import { renderIcon } from './icons.js';

/**
 * Evita envíos duplicados deshabilitando el botón de envío y mostrando indicador de carga.
 *
 * @param {HTMLFormElement} form
 * @param {{ loadingText?: string }} [options={}]
 */
export function preventDoubleSubmit(form, options = {}) {
    if (!form) {
        return;
    }

    const loadingText = options.loadingText ?? 'Procesando...';

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }

        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        form.dataset.submitting = 'true';

        const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn && submitBtn.tagName === 'BUTTON') {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            submitBtn.innerHTML = `${renderIcon('cargando', 'erp-spin me-2')}${loadingText}`;
        }
    });
}
