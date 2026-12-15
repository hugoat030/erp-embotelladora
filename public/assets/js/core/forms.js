/**
 * Módulo base de formularios: prevención de doble envío y utilidades compartidas.
 */
import { renderIcon } from './icons.js';

/**
 * Evita envíos duplicados deshabilitando el botón de envío y mostrando indicador de carga.
 * Restaura automáticamente el botón si la página regresa desde bfcache (botón Atrás).
 *
 * @param {HTMLFormElement} form
 * @param {{ loadingText?: string }} [options={}]
 */
export function preventDoubleSubmit(form, options = {}) {
    if (!form) {
        return;
    }

    const loadingText = options.loadingText ?? 'Procesando...';
    const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
    const originalHtml = submitBtn && submitBtn.tagName === 'BUTTON' ? submitBtn.innerHTML : null;

    const resetState = () => {
        delete form.dataset.submitting;
        if (submitBtn && submitBtn.tagName === 'BUTTON') {
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-busy');
            if (originalHtml !== null) {
                submitBtn.innerHTML = originalHtml;
            }
        }
    };

    window.addEventListener('pageshow', (event) => {
        if (event.persisted || form.dataset.submitting === 'true') {
            resetState();
        }
    });

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }

        if (!form.noValidate && typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        form.dataset.submitting = 'true';

        if (submitBtn && submitBtn.tagName === 'BUTTON') {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            submitBtn.innerHTML = `${renderIcon('cargando', 'erp-spin me-2')}${loadingText}`;
        }
    });
}
