/**
 * Script modular para Configuración -> Branding:
 *  - Vista previa en vivo del Login, cabecera del Sidebar y pestaña del navegador.
 *  - Previsualización inmediata de archivos locales antes de guardar.
 *  - Botones individuales para quitar / restaurar Logo, Fondo del Login y Favicon.
 *  - Prevención de doble envío y aviso de cambios sin guardar.
 */
import { preventDoubleSubmit, trackUnsavedChanges } from '../core/forms.js';
import { getIconClass } from '../core/icons.js';

function initBranding() {
    const form = document.getElementById('erpBrandingForm');
    if (!form) {
        return;
    }

    const dirtyTracker = trackUnsavedChanges(form);
    preventDoubleSubmit(form, { loadingText: 'Guardando...' });

    // Inputs de texto
    const nombreInput = document.getElementById('nombre_comercial');
    const rucInput = document.getElementById('ruc');
    const subtituloInput = document.getElementById('subtitulo_login');
    const pieInput = document.getElementById('pie_login');

    // Elementos de vista previa de texto
    const previewTabTitle = document.getElementById('previewTabTitle');
    const previewLoginBrandName = document.getElementById('previewLoginBrandName');
    const previewSidebarName = document.getElementById('previewSidebarName');
    const previewLoginSubtitle = document.getElementById('previewLoginSubtitle');
    const previewLoginRuc = document.getElementById('previewLoginRuc');
    const previewLoginFooter = document.getElementById('previewLoginFooter');

    // Elementos de vista previa de imágenes
    const previewLoginLogoBox = document.getElementById('previewLoginLogoBox');
    const previewLoginLogoImg = document.getElementById('previewLoginLogoImg');
    const previewLoginFallbackIcon = document.getElementById('previewLoginFallbackIcon');
    const previewSidebarBadge = document.getElementById('previewSidebarBadge');
    const previewSidebarLogoImg = document.getElementById('previewSidebarLogoImg');
    const previewSidebarFallbackIcon = document.getElementById('previewSidebarFallbackIcon');
    const previewLoginBg = document.getElementById('previewLoginBg');
    const previewTabFaviconImg = document.getElementById('previewTabFaviconImg');
    const previewTabFaviconIcon = document.getElementById('previewTabFaviconIcon');

    // Estado vivo de URLs de imagen
    const objectUrls = { logo: null, fondo: null, favicon: null };
    const state = {
        logo: document.querySelector('[data-upload-group="logo"]')?.getAttribute('data-initial-url') || '',
        fondo: document.querySelector('[data-upload-group="fondo"]')?.getAttribute('data-initial-url') || '',
        favicon: document.querySelector('[data-upload-group="favicon"]')?.getAttribute('data-initial-url') || '',
    };

    const syncTextPreviews = () => {
        const nombre = (nombreInput?.value ?? '').trim() || 'ERP Embotelladora';
        const ruc = (rucInput?.value ?? '').replace(/\D+/g, '').slice(0, 11);
        const subtitulo = (subtituloInput?.value ?? '').trim();
        const pie = (pieInput?.value ?? '').trim();

        if (previewTabTitle) previewTabTitle.textContent = `Iniciar Sesión | ${nombre}`;
        if (previewLoginBrandName) previewLoginBrandName.textContent = nombre;
        if (previewSidebarName) previewSidebarName.textContent = nombre;
        if (previewLoginSubtitle) previewLoginSubtitle.textContent = subtitulo;
        if (previewLoginFooter) previewLoginFooter.textContent = pie;

        if (previewLoginRuc) {
            previewLoginRuc.textContent = ruc !== '' ? `RUC ${ruc}` : '';
            previewLoginRuc.classList.toggle('d-none', ruc === '');
        }
    };

    const syncImagePreviews = () => {
        // 1. Logo (Login + Sidebar)
        const hasLogo = state.logo !== '';
        if (previewLoginLogoBox) previewLoginLogoBox.classList.toggle('d-none', !hasLogo);
        if (previewLoginLogoImg) previewLoginLogoImg.src = state.logo;
        if (previewLoginFallbackIcon) previewLoginFallbackIcon.classList.toggle('d-none', hasLogo);

        if (previewSidebarBadge) previewSidebarBadge.classList.toggle('has-logo', hasLogo);
        if (previewSidebarLogoImg) {
            previewSidebarLogoImg.src = state.logo;
            previewSidebarLogoImg.classList.toggle('d-none', !hasLogo);
        }
        if (previewSidebarFallbackIcon) previewSidebarFallbackIcon.classList.toggle('d-none', hasLogo);

        // 2. Fondo del Login
        const hasFondo = state.fondo !== '';
        if (previewLoginBg) {
            previewLoginBg.classList.toggle('d-none', !hasFondo);
            previewLoginBg.style.backgroundImage = hasFondo ? `url("${state.fondo}")` : '';
        }

        // 3. Favicon (propio o respaldo del logo)
        const effectiveFavicon = state.favicon !== '' ? state.favicon : state.logo;
        const hasFavicon = effectiveFavicon !== '';
        if (previewTabFaviconImg) {
            previewTabFaviconImg.src = effectiveFavicon;
            previewTabFaviconImg.classList.toggle('d-none', !hasFavicon);
        }
        if (previewTabFaviconIcon) {
            previewTabFaviconIcon.classList.toggle('d-none', hasFavicon);
        }
    };

    // Normalizar RUC a solo dígitos mientras escribe
    if (rucInput) {
        rucInput.addEventListener('input', () => {
            rucInput.value = rucInput.value.replace(/\D+/g, '').slice(0, 11);
            syncTextPreviews();
        });
    }

    [nombreInput, subtituloInput, pieInput].forEach((el) => {
        if (el) {
            el.addEventListener('input', syncTextPreviews);
        }
    });

    // Helper para gestionar cada grupo de subida (logo / fondo / favicon)
    const setupUploadControl = ({ key, inputId, thumbImgId, thumbEmptyId, removeBtnId, hiddenFlagId, labelRemove }) => {
        const input = document.getElementById(inputId);
        const thumbImg = document.getElementById(thumbImgId);
        const thumbEmpty = document.getElementById(thumbEmptyId);
        const removeBtn = document.getElementById(removeBtnId);
        const hiddenFlag = document.getElementById(hiddenFlagId);
        const initialUrl = document.querySelector(`[data-upload-group="${key}"]`)?.getAttribute('data-initial-url') || '';

        const updateThumb = (url) => {
            const hasUrl = url !== '';
            if (thumbImg) {
                thumbImg.src = url;
                thumbImg.classList.toggle('d-none', !hasUrl);
            }
            if (thumbEmpty) {
                thumbEmpty.classList.toggle('d-none', hasUrl);
            }
        };

        const setRemoveButtonState = (markedForRemoval) => {
            if (!removeBtn) return;
            const icon = removeBtn.querySelector('i');
            const span = removeBtn.querySelector('span');
            if (markedForRemoval) {
                removeBtn.classList.remove('btn-outline-danger');
                removeBtn.classList.add('btn-outline-secondary');
                if (icon) icon.className = `${getIconClass('recargar')} me-1`;
                if (span) span.textContent = 'Restaurar';
            } else {
                removeBtn.classList.remove('btn-outline-secondary');
                removeBtn.classList.add('btn-outline-danger');
                if (icon) icon.className = `${getIconClass('eliminar')} me-1`;
                if (span) span.textContent = labelRemove;
            }
        };

        if (input) {
            input.addEventListener('change', () => {
                if (objectUrls[key]) {
                    URL.revokeObjectURL(objectUrls[key]);
                    objectUrls[key] = null;
                }

                const file = input.files?.[0] ?? null;
                if (file) {
                    const url = URL.createObjectURL(file);
                    objectUrls[key] = url;
                    state[key] = url;
                    if (hiddenFlag) hiddenFlag.value = '0';
                    updateThumb(url);
                    if (removeBtn) {
                        removeBtn.classList.remove('d-none');
                        setRemoveButtonState(false);
                    }
                } else {
                    state[key] = initialUrl;
                    if (hiddenFlag) hiddenFlag.value = '0';
                    updateThumb(initialUrl);
                    if (removeBtn) {
                        removeBtn.classList.toggle('d-none', initialUrl === '');
                        setRemoveButtonState(false);
                    }
                }

                syncImagePreviews();
            });
        }

        if (removeBtn) {
            removeBtn.addEventListener('click', () => {
                dirtyTracker.markDirty();

                // Si había un archivo recién elegido que no está guardado aún, solo limpiamos el input
                if (input && input.files && input.files.length > 0) {
                    input.value = '';
                    if (objectUrls[key]) {
                        URL.revokeObjectURL(objectUrls[key]);
                        objectUrls[key] = null;
                    }
                    state[key] = initialUrl;
                    if (hiddenFlag) hiddenFlag.value = '0';
                    updateThumb(initialUrl);
                    removeBtn.classList.toggle('d-none', initialUrl === '');
                    setRemoveButtonState(false);
                    syncImagePreviews();
                    return;
                }

                // Alternar quitar / restaurar archivo guardado en servidor
                const isRemoving = hiddenFlag?.value === '1';
                if (isRemoving) {
                    if (hiddenFlag) hiddenFlag.value = '0';
                    state[key] = initialUrl;
                    updateThumb(initialUrl);
                    setRemoveButtonState(false);
                } else {
                    if (hiddenFlag) hiddenFlag.value = '1';
                    state[key] = '';
                    updateThumb('');
                    setRemoveButtonState(true);
                }

                syncImagePreviews();
            });
        }
    };

    setupUploadControl({
        key: 'logo',
        inputId: 'inputLogo',
        thumbImgId: 'thumbLogoImg',
        thumbEmptyId: 'thumbLogoEmpty',
        removeBtnId: 'btnQuitarLogo',
        hiddenFlagId: 'quitar_logo',
        labelRemove: 'Quitar logo',
    });

    setupUploadControl({
        key: 'fondo',
        inputId: 'inputFondo',
        thumbImgId: 'thumbFondoImg',
        thumbEmptyId: 'thumbFondoEmpty',
        removeBtnId: 'btnQuitarFondo',
        hiddenFlagId: 'quitar_fondo',
        labelRemove: 'Quitar fondo',
    });

    setupUploadControl({
        key: 'favicon',
        inputId: 'inputFavicon',
        thumbImgId: 'thumbFaviconImg',
        thumbEmptyId: 'thumbFaviconEmpty',
        removeBtnId: 'btnQuitarFavicon',
        hiddenFlagId: 'quitar_favicon',
        labelRemove: 'Quitar favicon',
    });

    window.addEventListener('beforeunload', () => {
        Object.values(objectUrls).forEach((url) => {
            if (url) URL.revokeObjectURL(url);
        });
    });

    syncTextPreviews();
    syncImagePreviews();
}

document.addEventListener('DOMContentLoaded', initBranding);
