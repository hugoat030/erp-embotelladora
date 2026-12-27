/**
 * Controlador modular del Sidebar dinámico:
 *  - Modo compacto (solo iconos 72px) en escritorio con persistencia en `localStorage`.
 *  - Tooltips automáticos al pasar el cursor cuando el sidebar está colapsado.
 *  - Drawer deslizante en móvil/tablet con cierre por backdrop o tecla Escape.
 *  - Confirmación interactiva con SweetAlert2 antes de cerrar sesión.
 *  - Aviso limpio (toast) vía `ui.js` para módulos aún en preparación.
 */
import { getIconClass } from './icons.js';
import { notificarLogoutMultiPestana } from './session.js';
import { confirmarAccion, limpiarToasts, mostrarToast } from './ui.js';

const STORAGE_KEY_COLLAPSED = 'erp_sidebar_collapsed';
const STORAGE_KEY_SCROLL_TOP = 'erp_sidebar_scroll_top';
const DESKTOP_BREAKPOINT = 992;

function initSidebar() {
    const body = document.body;
    const toggleBtn = document.getElementById('btnToggleSidebar');
    const toggleIcon = document.getElementById('iconToggleSidebar');
    const openMobileBtn = document.getElementById('btnOpenMobileSidebar');
    const closeMobileBtn = document.getElementById('btnCloseMobileSidebar');
    const backdrop = document.getElementById('erpSidebarBackdrop');
    const logoutForm = document.getElementById('erpLogoutForm');

    /** @type {Array<any>} */
    let activeTooltips = [];

    const isDesktop = () => window.innerWidth >= DESKTOP_BREAKPOINT;

    const destroyTooltips = () => {
        activeTooltips.forEach((instance) => {
            try {
                instance.dispose();
            } catch {
                // Ignorar si ya fue destruido
            }
        });
        activeTooltips = [];
    };

    const syncTooltips = () => {
        destroyTooltips();

        const collapsed = isDesktop() && body.classList.contains('erp-sidebar-collapsed');
        const tooltipNodes = document.querySelectorAll('#erpSidebar [data-erp-tooltip]');

        if (!collapsed || typeof window.bootstrap === 'undefined' || !window.bootstrap.Tooltip) {
            tooltipNodes.forEach((node) => {
                node.removeAttribute('data-bs-original-title');
                node.removeAttribute('title');
            });
            return;
        }

        tooltipNodes.forEach((node) => {
            const text = node.getAttribute('data-erp-tooltip') ?? '';
            if (text === '') {
                return;
            }
            const tooltip = new window.bootstrap.Tooltip(node, {
                title: text,
                placement: 'right',
                trigger: 'hover focus',
                boundary: 'window',
            });
            activeTooltips.push(tooltip);
        });
    };

    const syncDesktopToggleUI = () => {
        if (!toggleBtn || !toggleIcon) {
            return;
        }

        const collapsed = body.classList.contains('erp-sidebar-collapsed');
        toggleIcon.className = getIconClass(collapsed ? 'chevron_derecha' : 'chevron_izquierda');
        toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggleBtn.setAttribute('aria-label', collapsed ? 'Expandir menú lateral' : 'Colapsar menú lateral');
        toggleBtn.setAttribute('title', collapsed ? 'Expandir menú' : 'Colapsar menú');
    };

    const closeMobileDrawer = () => {
        body.classList.remove('erp-sidebar-mobile-open');
        if (openMobileBtn) {
            openMobileBtn.setAttribute('aria-expanded', 'false');
        }
    };

    const openMobileDrawer = () => {
        limpiarToasts();
        body.classList.add('erp-sidebar-mobile-open');
        if (openMobileBtn) {
            openMobileBtn.setAttribute('aria-expanded', 'true');
        }
    };

    // Estado inicial en escritorio
    if (isDesktop()) {
        try {
            if (window.localStorage.getItem(STORAGE_KEY_COLLAPSED) === '1') {
                body.classList.add('erp-sidebar-collapsed');
            }
        } catch {
            // Ignorar si localStorage está bloqueado
        }
    } else {
        body.classList.remove('erp-sidebar-collapsed');
    }

    syncDesktopToggleUI();
    syncTooltips();

    // Persistencia y restauración de scroll vertical del sidebar
    const sidebarNav = document.querySelector('#erpSidebar .erp-sidebar-nav');
    if (sidebarNav) {
        const saveSidebarScroll = () => {
            try {
                window.sessionStorage.setItem(STORAGE_KEY_SCROLL_TOP, String(Math.round(sidebarNav.scrollTop)));
            } catch {
                // Ignorar si sessionStorage está bloqueado
            }
        };

        let restored = sidebarNav.dataset.scrollRestored === '1';
        if (!restored) {
            try {
                const rawScroll = window.sessionStorage.getItem(STORAGE_KEY_SCROLL_TOP);
                if (rawScroll !== null) {
                    const parsedScroll = Number(rawScroll);
                    if (Number.isFinite(parsedScroll) && parsedScroll >= 0) {
                        sidebarNav.scrollTop = parsedScroll;
                        restored = true;
                    }
                }
            } catch {
                // Ignorar si sessionStorage está bloqueado
            }
        }

        const activeLink = sidebarNav.querySelector('.erp-sidebar-link.active');
        if (activeLink) {
            const navRect = sidebarNav.getBoundingClientRect();
            const activeRect = activeLink.getBoundingClientRect();
            const outOfView = activeRect.top < navRect.top || activeRect.bottom > navRect.bottom;
            if (!restored || outOfView) {
                activeLink.scrollIntoView({ block: 'nearest', behavior: 'auto' });
            }
        }

        sidebarNav.addEventListener('scroll', saveSidebarScroll, { passive: true });
        sidebarNav.querySelectorAll('a.erp-sidebar-link').forEach((link) => {
            link.addEventListener('click', saveSidebarScroll);
        });
    }

    // Botón colapsar / expandir en escritorio
    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            const collapsed = body.classList.toggle('erp-sidebar-collapsed');
            try {
                window.localStorage.setItem(STORAGE_KEY_COLLAPSED, collapsed ? '1' : '0');
            } catch {
                // Sin acción si localStorage no está disponible
            }
            syncDesktopToggleUI();
            syncTooltips();
        });
    }

    // Drawer móvil
    if (openMobileBtn) {
        openMobileBtn.addEventListener('click', openMobileDrawer);
    }

    if (closeMobileBtn) {
        closeMobileBtn.addEventListener('click', closeMobileDrawer);
    }

    if (backdrop) {
        backdrop.addEventListener('click', closeMobileDrawer);
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && body.classList.contains('erp-sidebar-mobile-open')) {
            closeMobileDrawer();
        }
    });

    window.addEventListener('resize', () => {
        if (isDesktop()) {
            closeMobileDrawer();
            try {
                if (window.localStorage.getItem(STORAGE_KEY_COLLAPSED) === '1') {
                    body.classList.add('erp-sidebar-collapsed');
                }
            } catch {
                // Sin acción
            }
        } else {
            body.classList.remove('erp-sidebar-collapsed');
        }
        syncDesktopToggleUI();
        syncTooltips();
    });

    // Confirmación con SweetAlert2 antes de cerrar sesión
    if (logoutForm) {
        logoutForm.addEventListener('submit', async (event) => {
            if (logoutForm.dataset.confirmed === 'true') {
                return;
            }
            event.preventDefault();

            const confirmado = await confirmarAccion({
                titulo: '¿Cerrar sesión?',
                texto: 'Se cerrará tu sesión actual en el ERP Embotelladora.',
                textoConfirmar: 'Sí, cerrar sesión',
                textoCancelar: 'Seguir trabajando',
                icono: 'question',
                peligro: true,
            });

            if (confirmado) {
                notificarLogoutMultiPestana('manual');
                logoutForm.dataset.confirmed = 'true';
                logoutForm.submit();
            }
        });
    }

    // Aviso amigable para módulos aún en preparación (evita 404 rotos)
    document.querySelectorAll('#erpSidebar [data-erp-pending="true"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const moduleName = link.getAttribute('data-erp-module-name') ?? 'seleccionado';
            closeMobileDrawer();
            mostrarToast({
                mensaje: 'El módulo {detalle} estará disponible próximamente.',
                detalleNegrita: moduleName,
                tipo: 'info',
            });
        });
    });
}

document.addEventListener('DOMContentLoaded', initSidebar);

// Bloqueo global de la rueda del mouse en inputs numéricos para evitar cambios accidentales
document.addEventListener(
    'wheel',
    (event) => {
        const active = document.activeElement;
        if (active && active.tagName === 'INPUT' && active.type === 'number') {
            event.preventDefault();
            active.blur();
        }
    },
    { passive: false }
);
