/**
 * Módulo base de formateadores regionales del ERP (America/Lima, PEN, cantidades decimales y fechas).
 */

const numFormatter2 = new Intl.NumberFormat('es-PE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const numFormatter4 = new Intl.NumberFormat('es-PE', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 4,
});

/**
 * Formatea un monto monetario en soles peruanos (`S/ 1,250.50`).
 * @param {number|string|null|undefined} valor
 * @returns {string}
 */
export function formatMoneyPen(valor) {
    const n = Number(valor ?? 0);
    if (!Number.isFinite(n)) {
        return 'S/ 0.00';
    }
    return `S/ ${numFormatter2.format(n)}`;
}

/**
 * Formatea un costo unitario con 4 decimales (`S/ 0.1250`).
 * @param {number|string|null|undefined} valor
 * @returns {string}
 */
export function formatUnitCostPen(valor) {
    const n = Number(valor ?? 0);
    if (!Number.isFinite(n)) {
        return 'S/ 0.0000';
    }
    const fmt = new Intl.NumberFormat('es-PE', {
        minimumFractionDigits: 4,
        maximumFractionDigits: 4,
    });
    return `S/ ${fmt.format(n)}`;
}

/**
 * Formatea una cantidad de inventario limpiando ceros sobrantes (hasta 4 decimales).
 * @param {number|string|null|undefined} valor
 * @param {number} [minDecimals=0]
 * @returns {string}
 */
export function formatQty(valor, minDecimals = 0) {
    const n = Number(valor ?? 0);
    if (!Number.isFinite(n)) {
        return '0';
    }
    if (minDecimals > 0) {
        return new Intl.NumberFormat('es-PE', {
            minimumFractionDigits: minDecimals,
            maximumFractionDigits: 4,
        }).format(n);
    }
    return numFormatter4.format(n);
}

/**
 * Formatea una fecha SQL `YYYY-MM-DD HH:MM:SS` a `dd/mm/yyyy HH:mm`.
 * @param {string|null|undefined} raw
 * @returns {string}
 */
export function formatDateTimeUi(raw) {
    if (!raw) {
        return '—';
    }
    const str = String(raw).trim();
    const m = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!m) {
        return str;
    }
    const [, y, mo, d, h, mi] = m;
    if (h !== undefined && mi !== undefined) {
        return `${d}/${mo}/${y} ${h}:${mi}`;
    }
    return `${d}/${mo}/${y}`;
}

/**
 * Formatea una fecha SQL `YYYY-MM-DD` a `dd/mm/yyyy`.
 * @param {string|null|undefined} raw
 * @returns {string}
 */
export function formatDateUi(raw) {
    if (!raw) {
        return '—';
    }
    const str = String(raw).trim();
    const m = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) {
        return str;
    }
    return `${m[3]}/${m[2]}/${m[1]}`;
}

const FORMAS_SOCIETARIAS_PATRONES = [
    {
        regex: /[\s,]+EMPRESA\s+INDIVIDUAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+E\.?\s*I\.?\s*R\.?\s*L\.?)?$/iu,
        sigla: ' E.I.R.L.',
    },
    {
        regex: /[\s,]+SOCIEDAD\s+COMERCIAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+S\.?\s*C?\.?\s*R\.?\s*L\.?)?$/iu,
        sigla: ' S.R.L.',
    },
    {
        regex: /[\s,]+SOCIEDAD\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+S\.?\s*R\.?\s*L\.?)?$/iu,
        sigla: ' S.R.L.',
    },
    {
        regex: /[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\s+CERRADA\.?(?:[\s,-]+S\.?\s*A\.?\s*C\.?)?$/iu,
        sigla: ' S.A.C.',
    },
    {
        regex: /[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\s+ABIERTA\.?(?:[\s,-]+S\.?\s*A\.?\s*A\.?)?$/iu,
        sigla: ' S.A.A.',
    },
    {
        regex: /[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\.?(?:[\s,-]+S\.?\s*A\.?)?$/iu,
        sigla: ' S.A.',
    },
];

/**
 * Abrevia visualmente las formas societarias peruanas largas al final del nombre
 * (E.I.R.L., S.A.C., S.A.A., S.R.L., S.A.) únicamente al renderizar en pantalla,
 * manteniendo intacta la razón social original en base de datos.
 * @param {string|null|undefined} texto
 * @returns {string}
 */
export function abreviarRazonSocial(texto) {
    const limpio = String(texto ?? '').trim();
    if (limpio === '') {
        return '';
    }
    for (const { regex, sigla } of FORMAS_SOCIETARIAS_PATRONES) {
        if (regex.test(limpio)) {
            return limpio.replace(regex, sigla);
        }
    }
    return limpio;
}
