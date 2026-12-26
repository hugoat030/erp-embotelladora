/**
 * Módulo base de formularios: prevención de doble envío y utilidades compartidas.
 */
import { renderIcon } from './icons.js';
import { confirmarAccion } from './ui.js';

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

/**
 * Rastrea cambios sin guardar en un formulario e intercepta la navegación interna
 * (clics en enlaces del ERP) mostrando un SweetAlert2 antes de abandonar la página.
 * No utiliza el evento nativo `beforeunload`.
 *
 * @param {HTMLFormElement} form
 * @returns {{ markDirty: () => void, markClean: () => void }}
 */
export function trackUnsavedChanges(form) {
    let isDirty = false;
    let allowingNavigation = false;

    const onDocumentClick = async (event) => {
        if (!isDirty || allowingNavigation) {
            return;
        }
        const link = event.target?.closest?.('a[href]');
        if (!link) {
            return;
        }
        const href = link.getAttribute('href') ?? '';
        if (
            href === ''
            || href.startsWith('#')
            || href.startsWith('javascript:')
            || link.target === '_blank'
            || link.hasAttribute('download')
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || event.button !== 0
        ) {
            return;
        }

        event.preventDefault();
        const confirmado = await confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes en este formulario. ¿Deseas salir sin guardar?',
            textoConfirmar: 'Sí, salir',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        });

        if (confirmado) {
            isDirty = false;
            allowingNavigation = true;
            window.location.href = link.href;
        }
    };

    if (form) {
        form.addEventListener('input', () => {
            isDirty = true;
        });
        form.addEventListener('change', () => {
            isDirty = true;
        });
        form.addEventListener('submit', () => {
            isDirty = false;
        });
        document.addEventListener('click', onDocumentClick);
        window.addEventListener('erp:force-close-modals', () => {
            isDirty = false;
        });
    }

    return {
        markDirty: () => {
            isDirty = true;
        },
        markClean: () => {
            isDirty = false;
        },
    };
}
