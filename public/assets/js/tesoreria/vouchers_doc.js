/**
 * Carga y renderiza el desglose de vouchers (1-a-N sin duplicar) aplicados a una Venta o Compra.
 */
import { apiFetch } from '../core/api.js';
import { formatDateUi } from '../core/formatters.js';
import { escapeHtml } from '../core/table.js';

function fmtMon(val, moneda = 'PEN') {
    const num = Number(val || 0);
    const prefix = moneda === 'USD' ? 'US$ ' : 'S/ ';
    return prefix + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export async function cargarVouchersEnContenedor(containerEl, tipo, documentoId, baseUrl) {
    if (!containerEl) return;
    containerEl.innerHTML = '<span class="text-secondary small">Cargando vouchers aplicados...</span>';

    try {
        const res = await apiFetch(`${baseUrl}/tesoreria/documentos/vouchers?tipo=${encodeURIComponent(tipo)}&documento_id=${encodeURIComponent(String(documentoId))}`);
        if (!res.success) {
            containerEl.innerHTML = `<span class="text-danger small">${escapeHtml(res.message || 'No se pudieron cargar los vouchers.')}</span>`;
            return;
        }
        const items = Array.isArray(res.data?.items) ? res.data.items : [];
        if (!items.length) {
            containerEl.innerHTML = '<span class="text-secondary small">Sin cobros/pagos aplicados aún.</span>';
            return;
        }

        containerEl.innerHTML = items.map((v) => {
            const esAnulado = v.estado === 'ANULADO' || v.estado_aplicacion === 'ANULADO';
            const badge = esAnulado
                ? '<span class="erp-badge-danger">ANULADO</span>'
                : '<span class="erp-badge-success">CONFIRMADO</span>';
            const desglose = Array.isArray(v.desglose) ? v.desglose : [];
            const desgloseHtml = desglose.length
                ? desglose.map((d) => {
                    const esActual = Number(d.documento_id) === Number(documentoId) && String(d.documento_tipo) === String(tipo);
                    return `<span class="badge ${esActual ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-dark border'} erp-mono me-1 mb-1">${escapeHtml(d.documento_codigo)}: ${escapeHtml(fmtMon(d.monto_aplicado, v.moneda))}</span>`;
                }).join('')
                : '';
            const linkArchivo = v.voucher_path
                ? `<a href="${baseUrl}/tesoreria/movimientos/voucher?id=${Number(v.id)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary py-0 px-2">Ver voucher</a>`
                : '';

            return `
                <div class="border rounded p-2 mb-2 bg-white">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                        <div>
                            <span class="erp-mono fw-semibold">${escapeHtml(v.codigo_movimiento)}</span>
                            <span class="text-secondary ms-1">${escapeHtml(formatDateUi(v.fecha_movimiento))}</span>
                            <span class="text-secondary ms-1">· ${escapeHtml(v.cuenta_nombre || '')} (${escapeHtml(v.metodo_pago)}${v.numero_operacion ? ` ${escapeHtml(v.numero_operacion)}` : ''})</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="erp-mono fw-semibold">${escapeHtml(fmtMon(v.monto, v.moneda))}</span>
                            ${badge}
                            ${linkArchivo}
                        </div>
                    </div>
                    <div class="small mt-1">
                        <span class="text-secondary">Aplicado a este doc.:</span>
                        <strong class="erp-mono">${escapeHtml(fmtMon(v.monto_aplicado_doc, v.moneda))}</strong>
                        <span class="text-secondary ms-2">(${escapeHtml(formatDateUi(v.fecha_aplicacion))})</span>
                    </div>
                    ${desglose.length > 1 ? `<div class="mt-1"><span class="small text-secondary me-1">Desglose total del voucher:</span>${desgloseHtml}</div>` : ''}
                    ${Number(v.anticipo_original || 0) > 0 ? `<div class="small text-success mt-1">Saldo a favor generado: <strong class="erp-mono">${escapeHtml(fmtMon(v.anticipo_original, v.moneda))}</strong> (disp.: ${escapeHtml(fmtMon(v.anticipo_disponible, v.moneda))})</div>` : ''}
                </div>
            `;
        }).join('');
    } catch {
        containerEl.innerHTML = '<span class="text-danger small">Error de conexión al cargar los vouchers.</span>';
    }
}
