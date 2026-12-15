/**
 * Módulo base de comunicación HTTP (Fetch API):
 *  - Inyecta automáticamente la cabecera `X-CSRF-TOKEN`.
 *  - Parsea el contrato JSON estándar del ERP (`{ success, message, data, errors, meta }`).
 *  - Intercepta globalmente HTTP 401 (sesión expirada/revocada), alerta y redirige al Login.
 */
import { mostrarAlerta } from './ui.js';

let manejandoExpiracion = false;

function obtenerCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta.getAttribute('content') ?? '') : '';
}

function obtenerBaseUrl() {
    return document.body?.dataset?.baseUrl ?? '';
}

/**
 * Ejecuta una petición Fetch con contrato JSON estándar del ERP.
 *
 * @param {string} url
 * @param {RequestInit & { bodyJson?: Record<string, any> }} [options={}]
 * @returns {Promise<{ status: number, ok: boolean, success: boolean, message: string, data: any, errors: any, meta: any }>}
 */
export async function apiFetch(url, options = {}) {
    const { bodyJson, headers: customHeaders, ...restOptions } = options;

    const headers = new Headers(customHeaders ?? {});
    headers.set('Accept', 'application/json');
    headers.set('X-Requested-With', 'XMLHttpRequest');

    const csrfToken = obtenerCsrfToken();
    if (csrfToken !== '') {
        headers.set('X-CSRF-TOKEN', csrfToken);
    }

    let body = restOptions.body;
    if (bodyJson !== undefined) {
        headers.set('Content-Type', 'application/json; charset=utf-8');
        body = JSON.stringify(bodyJson);
    }

    const response = await fetch(url, {
        credentials: 'same-origin',
        ...restOptions,
        headers,
        body,
    });

    let payload = null;
    try {
        payload = await response.json();
    } catch {
        payload = {
            success: false,
            message: 'Respuesta inesperada del servidor.',
            data: {},
            errors: {},
            meta: null,
        };
    }

    if (response.status === 401) {
        if (!manejandoExpiracion) {
            manejandoExpiracion = true;
            const redirectUrl = payload?.data?.redirect ?? `${obtenerBaseUrl()}/login?estado=sesion_expirada`;

            try {
                window.dispatchEvent(new CustomEvent('erp:session-expired', { detail: { redirect: redirectUrl } }));
            } catch {
                // Sin acción
            }

            await mostrarAlerta({
                titulo: 'Sesión finalizada',
                texto: payload?.message || 'Tu sesión ha expirado. Inicia sesión nuevamente.',
                icono: 'warning',
                textoBoton: 'Ir al Login',
            });

            window.location.href = redirectUrl;
        }

        return {
            status: 401,
            ok: false,
            success: false,
            message: payload?.message ?? 'Sesión expirada.',
            data: payload?.data ?? {},
            errors: payload?.errors ?? {},
            meta: payload?.meta ?? null,
        };
    }

    return {
        status: response.status,
        ok: response.ok && Boolean(payload?.success),
        success: Boolean(payload?.success),
        message: payload?.message ?? '',
        data: payload?.data ?? {},
        errors: payload?.errors ?? {},
        meta: payload?.meta ?? null,
    };
}
