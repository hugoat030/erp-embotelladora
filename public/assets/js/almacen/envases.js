/**
 * Módulo Almacén — Control de Envases Retornables (Estados internos + Cuenta corriente terceros).
 */
import { apiFetch } from '../core/api.js';
import { formatDateTimeUi, formatQty } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, createSearchSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpEnvasesApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';

    const kpiLlenos = document.getElementById('kpiEnvLlenos');
    const kpiVaciosDisp = document.getElementById('kpiEnvVaciosDisp');
    const kpiPorLavar = document.getElementById('kpiEnvPorLavar');
    const kpiTerceros = document.getElementById('kpiEnvTerceros');
    const kpiDanados = document.getElementById('kpiEnvDanados');

    const modalEl = document.getElementById('modalEnvaseEvento');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formEnvaseEvento');
    const btnNuevo = document.getElementById('btnNuevoEventoEnvase');
    const selectTipo = document.getElementById('env_tipo_evento');
    const colTercero = document.getElementById('envColTercero');
    const colOrigen = document.getElementById('envColEstadoOrigen');
    const selectItem = document.getElementById('env_item_id');
    const selectTercero = document.getElementById('env_tercero_id');
    const btnGuardar = document.getElementById('btnGuardarEnvaseEvento');

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
    });

    let isDirty = false;
    let tercerosLoaded = false;
    let historialLoaded = false;

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
    }

    function applyErrors(errors) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            const inp = form.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = form.querySelector(`[data-error-for="${k}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setBusy(busy) {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Registrando...</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function actualizarCamposEvento() {
        const ev = selectTipo?.value ?? '';
        const usaTercero = ev === 'ENTREGA_TERCERO' || ev === 'DEVOLUCION_TERCERO';
        const usaOrigen = ev === 'MARCAR_DANADO';
        colTercero?.classList.toggle('d-none', !usaTercero);
        colOrigen?.classList.toggle('d-none', !usaOrigen);
    }

    createSearchSelect(document.getElementById('envAlmFilterAlmacen'), {
        placeholder: 'Todos los almacenes',
        wrapperClass: 'erp-ts-filter',
    });
    createRemoteSelect(selectItem, {
        endpoint: `${baseUrl}/almacen/items/buscar?solo_retornables=1`,
        placeholder: 'Buscar envase retornable (ej. Bidón 20L)...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: modalEl,
    });
    createRemoteSelect(selectTercero, {
        endpoint: `${baseUrl}/directorio/terceros/buscar`,
        placeholder: 'Buscar cliente o distribuidor...',
        wrapperClass: 'erp-ts-modal-single',
        dropdownParent: modalEl,
    });

    selectTipo?.addEventListener('change', actualizarCamposEvento);
    form?.addEventListener('input', () => { isDirty = true; });
    form?.addEventListener('change', () => { isDirty = true; });
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes. ¿Deseas descartarlos?',
            textoConfirmar: 'Descartar',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        }).then((ok) => {
            if (ok) {
                isDirty = false;
                modal?.hide();
            }
        });
    });
    window.addEventListener('erp:force-close-modals', () => { isDirty = false; });

    // Tabla 1: Saldos en Almacén
    const tablaAlm = createServerTable({
        endpoint: `${baseUrl}/almacen/envases/listar-almacen`,
        tbody: document.getElementById('envAlmBody'),
        tableWrapper: document.getElementById('envAlmWrapper'),
        stateEl: document.getElementById('envAlmState'),
        summaryEl: document.getElementById('envAlmSummary'),
        paginationEl: document.getElementById('envAlmPagination'),
        searchInput: document.getElementById('envAlmSearch'),
        clearFiltersBtn: document.getElementById('btnLimpiarEnvAlm'),
        extraFilters: [{ name: 'almacen_id', element: document.getElementById('envAlmFilterAlmacen') }],
        emptyTitle: 'Sin envases retornables en almacén',
        emptyMessage: 'Registra un ingreso de envases nuevos para comenzar el control por estado.',
        onLoaded: ({ data }) => {
            const r = data?.resumen ?? {};
            if (kpiLlenos) kpiLlenos.textContent = formatQty(r.llenos ?? 0);
            if (kpiVaciosDisp) kpiVaciosDisp.textContent = formatQty(r.vacios_disponibles ?? 0);
            if (kpiPorLavar) kpiPorLavar.textContent = `${formatQty(r.vacios_por_lavar ?? 0)} por lavar`;
            if (kpiTerceros) kpiTerceros.textContent = formatQty(r.en_terceros ?? 0);
            if (kpiDanados) kpiDanados.textContent = formatQty(r.danados ?? 0);
        },
        renderRow: (item) => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark small">${escapeHtml(item.almacen_nombre)}</div>
                    <div class="small erp-mono text-muted">${escapeHtml(item.almacen_codigo)}</div>
                </td>
                <td>
                    <span class="erp-mono fw-semibold text-primary">${escapeHtml(item.sku)}</span>
                    <div class="small text-dark">${escapeHtml(item.item_nombre)}</div>
                </td>
                <td class="text-end"><span class="badge erp-badge-success erp-mono">${formatQty(item.cantidad_llenos)}</span></td>
                <td class="text-end"><span class="badge erp-badge-info erp-mono">${formatQty(item.cantidad_vacios_disponibles)}</span></td>
                <td class="text-end"><span class="badge erp-badge-warning erp-mono">${formatQty(item.cantidad_vacios_por_lavar)}</span></td>
                <td class="text-end"><span class="badge erp-badge-danger erp-mono">${formatQty(item.cantidad_danados)}</span></td>
                <td class="text-end erp-mono fw-bold text-dark">${formatQty(item.total_almacen)}</td>
            </tr>
        `,
    });

    // Tabla 2: En poder de Terceros
    const tablaTer = createServerTable({
        endpoint: `${baseUrl}/almacen/envases/listar-terceros`,
        tbody: document.getElementById('envTerBody'),
        tableWrapper: document.getElementById('envTerWrapper'),
        stateEl: document.getElementById('envTerState'),
        summaryEl: document.getElementById('envTerSummary'),
        paginationEl: document.getElementById('envTerPagination'),
        searchInput: document.getElementById('envTerSearch'),
        clearFiltersBtn: document.getElementById('btnLimpiarEnvTer'),
        emptyTitle: 'Sin envases pendientes en terceros',
        emptyMessage: 'No hay clientes ni distribuidores con envases retornables pendientes de devolución.',
        renderRow: (item) => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark">${escapeHtml(item.tercero_nombre)}</div>
                    <div class="small erp-mono text-muted">${escapeHtml(item.tipo_documento)}: ${escapeHtml(item.numero_documento)}</div>
                </td>
                <td class="small erp-mono text-secondary">${escapeHtml(item.tercero_telefono || '—')}</td>
                <td>
                    <span class="erp-mono fw-semibold text-primary">${escapeHtml(item.sku)}</span> — ${escapeHtml(item.item_nombre)}
                </td>
                <td class="text-end"><span class="badge erp-badge-warning erp-mono fs-6">${formatQty(item.cantidad_en_poder)} ${escapeHtml(item.unidad_abrev)}</span></td>
                <td class="small erp-mono text-secondary">${escapeHtml(formatDateTimeUi(item.ultimo_movimiento_at))}</td>
            </tr>
        `,
    });

    // Tabla 3: Historial
    const tablaMov = createServerTable({
        endpoint: `${baseUrl}/almacen/envases/listar-movimientos`,
        tbody: document.getElementById('envMovBody'),
        tableWrapper: document.getElementById('envMovWrapper'),
        stateEl: document.getElementById('envMovState'),
        summaryEl: document.getElementById('envMovSummary'),
        paginationEl: document.getElementById('envMovPagination'),
        searchInput: document.getElementById('envMovSearch'),
        clearFiltersBtn: document.getElementById('btnLimpiarEnvMov'),
        extraFilters: [{ name: 'tipo_evento', element: document.getElementById('envMovFilterTipo') }],
        emptyTitle: 'Sin historial de envases',
        emptyMessage: 'Aún no se registran operaciones sobre envases retornables.',
        renderRow: (item) => {
            const badgeCls = BADGE_MAP[item.evento_badge] ?? 'erp-badge-info';
            return `
                <tr>
                    <td class="small erp-mono text-nowrap text-secondary">${escapeHtml(formatDateTimeUi(item.fecha_movimiento))}</td>
                    <td><span class="badge ${badgeCls}">${escapeHtml(item.evento_etiqueta)}</span></td>
                    <td class="small erp-mono">${escapeHtml(item.almacen_codigo)}</td>
                    <td class="small"><span class="erp-mono fw-semibold text-primary">${escapeHtml(item.sku)}</span> — ${escapeHtml(item.item_nombre)}</td>
                    <td class="small text-secondary">${escapeHtml(item.estado_origen_label)} → <strong>${escapeHtml(item.estado_destino_label)}</strong></td>
                    <td class="text-end erp-mono fw-bold">${formatQty(item.cantidad)}</td>
                    <td class="small">
                        ${item.tercero_nombre ? `<div class="fw-semibold text-dark">${escapeHtml(item.tercero_nombre)}</div>` : ''}
                        <div class="text-secondary">${escapeHtml(item.motivo)}</div>
                    </td>
                </tr>
            `;
        },
    });

    document.getElementById('tab-env-terceros')?.addEventListener('shown.bs.tab', () => {
        if (!tercerosLoaded) { tercerosLoaded = true; tablaTer.load(); }
    });
    document.getElementById('tab-env-historial')?.addEventListener('shown.bs.tab', () => {
        if (!historialLoaded) { historialLoaded = true; tablaMov.load(); }
    });

    btnNuevo?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        if (selectItem?.tomselect) selectItem.tomselect.clear(true);
        if (selectTercero?.tomselect) selectTercero.tomselect.clear(true);
        actualizarCamposEvento();
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();

        const payload = {
            tipo_evento: selectTipo.value,
            almacen_id: Number(document.getElementById('env_almacen_id').value || 0),
            item_id: Number(selectItem.value || 0),
            tercero_id: Number(selectTercero.value || 0),
            estado_origen: document.getElementById('env_estado_origen').value,
            cantidad: document.getElementById('env_cantidad').value,
            documento_referencia: document.getElementById('env_doc_ref').value.trim(),
            motivo: document.getElementById('env_motivo').value.trim(),
        };

        setBusy(true);
        try {
            const res = await apiFetch(`${baseUrl}/almacen/envases/registrar`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                mostrarToast({ mensaje: res.message || 'No se pudo registrar la operación.', tipo: 'error' });
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tablaAlm.reload();
            if (tercerosLoaded) tablaTer.reload();
            if (historialLoaded) tablaMov.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tablaAlm.load();
}
