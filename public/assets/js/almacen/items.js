/**
 * Módulo Almacén — Catálogo de Ítems, Conversiones y Categorías.
 */
import { apiFetch } from '../core/api.js';
import { formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createSearchSelect, replaceSelectOptions } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpItemsApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const unidadesActivas = parseJsonSafe(rootEl.dataset.unidades, []);
    const cache = new Map();

    const kpiTotal = document.getElementById('kpiItemsTotal');
    const kpiActivos = document.getElementById('kpiItemsActivos');
    const kpiPT = document.getElementById('kpiItemsPT');
    const kpiRetornables = document.getElementById('kpiItemsRetornables');

    const tbody = document.getElementById('itemsTableBody');
    const tableWrapper = document.getElementById('itemsTableWrapper');
    const stateEl = document.getElementById('itemsTableState');
    const summaryEl = document.getElementById('itemsSummary');
    const paginationEl = document.getElementById('itemsPagination');
    const perPageSelect = document.getElementById('itemsPerPage');
    const searchInput = document.getElementById('itemsSearch');
    const filterTipo = document.getElementById('itemsFilterTipo');
    const filterCategoria = document.getElementById('itemsFilterCategoria');
    const filterEstado = document.getElementById('itemsFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosItems');
    const btnNuevo = document.getElementById('btnNuevoItem');
    const btnCategorias = document.getElementById('btnGestionarCategorias');

    const modalEl = document.getElementById('modalItem');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formItem');
    const modalTitle = document.getElementById('modalItemTitleText');
    const btnGuardar = document.getElementById('btnGuardarItem');
    const inputSku = document.getElementById('item_sku');
    const skuHelp = document.getElementById('itemSkuHelp');
    const selectTipo = document.getElementById('item_tipo_item');
    const selectUnidadBase = document.getElementById('item_unidad_base_id');
    const selectCategoriaModal = document.getElementById('item_categoria_id');
    const lblUnidadBaseConv = document.getElementById('lblUnidadBaseConv');
    const convBody = document.getElementById('itemConversionesBody');
    const btnAgregarConv = document.getElementById('btnAgregarConversion');

    // Modal Categorías
    const modalCatEl = document.getElementById('modalCategorias');
    const modalCat = modalCatEl ? new window.bootstrap.Modal(modalCatEl) : null;
    const formCat = document.getElementById('formCategoria');
    const catBody = document.getElementById('categoriasTableBody');
    const catFormTitle = document.getElementById('catFormTitle');
    const btnCancelarEditCat = document.getElementById('btnCancelarEditCat');
    const catCache = new Map();

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
        secondary: 'bg-light text-secondary border',
    });

    let isDirty = false;

    function parseJsonSafe(raw, fallback) {
        try { return raw ? JSON.parse(raw) : fallback; } catch { return fallback; }
    }

    function clearErrors(targetForm = form) {
        targetForm.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        targetForm.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
    }

    function applyErrors(errors, targetForm = form) {
        if (!errors || typeof errors !== 'object') return;
        for (const [k, msg] of Object.entries(errors)) {
            const inp = targetForm.querySelector(`[name="${k}"]`);
            if (inp) inp.classList.add('is-invalid');
            const fb = targetForm.querySelector(`[data-error-for="${k}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setBusy(busy, label = 'Guardando...') {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>${escapeHtml(label)}</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function actualizarLabelUnidadBase() {
        const opt = selectUnidadBase?.selectedOptions?.[0];
        const abrev = opt?.dataset?.abrev || 'und base';
        if (lblUnidadBaseConv) lblUnidadBaseConv.textContent = abrev;
    }

    function sincronizarSwitchesPorTipo() {
        const tipo = selectTipo?.value ?? '';
        const chkStock = document.getElementById('item_controla_stock');
        const chkLote = document.getElementById('item_controla_lote');
        const chkRet = document.getElementById('item_es_envase_retornable');
        const chkProd = document.getElementById('item_es_producido');
        const chkVend = document.getElementById('item_es_vendible');

        if (tipo === 'SERVICIO') {
            if (chkStock) { chkStock.checked = false; chkStock.disabled = true; }
            if (chkLote) { chkLote.checked = false; chkLote.disabled = true; }
            if (chkRet) { chkRet.checked = false; chkRet.disabled = true; }
            if (chkVend) chkVend.checked = true;
        } else {
            if (chkStock) { chkStock.disabled = false; chkStock.checked = true; }
            if (chkLote) chkLote.disabled = false;
            if (chkRet) {
                chkRet.disabled = tipo === 'ENVASE_RETORNABLE';
                if (tipo === 'ENVASE_RETORNABLE') chkRet.checked = true;
            }
            if (tipo === 'PRODUCTO_TERMINADO' || tipo === 'SEMIELABORADO') {
                if (chkProd) chkProd.checked = true;
                if (tipo === 'PRODUCTO_TERMINADO' && chkVend) chkVend.checked = true;
            }
        }
    }

    function renderEmptyConvRow() {
        convBody.innerHTML = `
            <tr id="itemConversionesEmpty">
                <td colspan="6" class="text-center small text-muted py-2">
                    Sin conversiones adicionales. Este ítem operará con su unidad base.
                </td>
            </tr>
        `;
    }

    function agregarFilaConversion(data = {}) {
        const emptyRow = document.getElementById('itemConversionesEmpty');
        if (emptyRow) emptyRow.remove();

        const optionsHtml = [
            '<option value="">Seleccionar...</option>',
            ...unidadesActivas.map((u) => {
                const selected = Number(data.unidad_id) === Number(u.id) ? 'selected' : '';
                return `<option value="${u.id}" ${selected}>${escapeHtml(u.nombre)} (${escapeHtml(u.codigo)})</option>`;
            }),
        ].join('');

        const tr = document.createElement('tr');
        tr.dataset.convRow = 'true';
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm" data-conv-field="unidad_id" required>${optionsHtml}</select>
            </td>
            <td>
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-conv-field="factor_conversion" value="${escapeHtml(data.factor_conversion ?? '')}" placeholder="Ej. 12" required>
            </td>
            <td>
                <input type="text" maxlength="60" class="form-control form-control-sm erp-mono"
                       data-conv-field="codigo_barras" value="${escapeHtml(data.codigo_barras ?? '')}" placeholder="Opcional">
            </td>
            <td class="text-center">
                <input class="form-check-input" type="checkbox" data-conv-field="es_compra" ${data.es_compra !== false ? 'checked' : ''}>
            </td>
            <td class="text-center">
                <input class="form-check-input" type="checkbox" data-conv-field="es_venta" ${data.es_venta !== false ? 'checked' : ''}>
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" data-remove-conv="true" title="Quitar conversión">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        convBody.appendChild(tr);
    }

    function leerConversiones() {
        const rows = convBody.querySelectorAll('tr[data-conv-row="true"]');
        return Array.from(rows).map((tr) => ({
            unidad_id: Number(tr.querySelector('[data-conv-field="unidad_id"]')?.value || 0),
            factor_conversion: tr.querySelector('[data-conv-field="factor_conversion"]')?.value ?? '',
            codigo_barras: tr.querySelector('[data-conv-field="codigo_barras"]')?.value?.trim() ?? '',
            es_compra: Boolean(tr.querySelector('[data-conv-field="es_compra"]')?.checked),
            es_venta: Boolean(tr.querySelector('[data-conv-field="es_venta"]')?.checked),
        }));
    }

    selectUnidadBase?.addEventListener('change', actualizarLabelUnidadBase);
    selectTipo?.addEventListener('change', sincronizarSwitchesPorTipo);
    btnAgregarConv?.addEventListener('click', () => {
        agregarFilaConversion();
        isDirty = true;
    });
    convBody?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-remove-conv="true"]');
        if (!btn) return;
        btn.closest('tr')?.remove();
        if (!convBody.querySelector('tr[data-conv-row="true"]')) {
            renderEmptyConvRow();
        }
        isDirty = true;
    });

    form?.addEventListener('input', () => { isDirty = true; });
    form?.addEventListener('change', () => { isDirty = true; });
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes en este ítem. ¿Deseas descartarlos?',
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

    createSearchSelect(filterCategoria, {
        placeholder: 'Todas las categorías',
        wrapperClass: 'erp-ts-filter',
    });

    const tabla = createServerTable({
        endpoint: `${baseUrl}/almacen/items/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'tipo_item', element: filterTipo },
            { name: 'categoria_id', element: filterCategoria },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin ítems en el catálogo',
        emptyMessage: 'Registra materias primas, productos terminados o envases retornables para operar el almacén.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));
            const r = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(r.total ?? 0);
            if (kpiActivos) kpiActivos.textContent = String(r.activos ?? 0);
            if (kpiPT) kpiPT.textContent = String(r.producto_terminado ?? 0);
            if (kpiRetornables) kpiRetornables.textContent = String(r.retornables ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const activo = item.estado === 'ACTIVO';
            const refs = Number(item.referencias_total ?? 0);
            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;
            const badgeTipoCls = BADGE_MAP[item.tipo_badge] ?? 'erp-badge-info';

            const flags = [];
            if (item.es_envase_retornable) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('envases')}Retornable</span>`);
            if (item.controla_lote) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('lote')}Lote</span>`);
            if (item.conversiones_count > 0) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('conversion')}+${item.conversiones_count} und</span>`);

            const stockTxt = item.controla_stock
                ? `${formatQty(item.stock_total)} <span class="text-muted small">${escapeHtml(item.unidad_abrev)}</span>`
                : '<span class="text-muted small">N/A</span>';
            const stockBajo = item.controla_stock && item.stock_minimo > 0 && item.stock_total <= item.stock_minimo;

            const btns = [];
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-action="editar" data-id="${id}" title="Editar ítem y conversiones">${renderIcon('editar')}</button>`);
            }
            if (perms.estado) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar ítem">${renderIcon('inactivo')}</button>`);
                } else {
                    btns.push(`<button type="button" class="btn btn-outline-success erp-alm-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar ítem">${renderIcon('activo')}</button>`);
                }
            }
            if (perms.eliminar && refs === 0) {
                btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar ítem sin movimientos">${renderIcon('eliminar')}</button>`);
            }

            return `
                <tr>
                    <td class="erp-mono fw-semibold text-primary text-nowrap">${escapeHtml(item.sku)}</td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(item.nombre)}</div>
                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                            ${item.categoria_nombre ? `<span class="small text-secondary">${escapeHtml(item.categoria_nombre)}</span>` : ''}
                            ${flags.join('')}
                        </div>
                    </td>
                    <td><span class="badge ${badgeTipoCls}">${escapeHtml(item.tipo_etiqueta)}</span></td>
                    <td class="small">
                        <span class="fw-medium text-dark">${escapeHtml(item.unidad_nombre)}</span>
                        <span class="erp-mono text-muted">(${escapeHtml(item.unidad_codigo)})</span>
                    </td>
                    <td class="text-end erp-mono fw-semibold ${stockBajo ? 'text-danger' : 'text-dark'}">${stockTxt}</td>
                    <td class="text-end erp-mono small text-secondary">${formatQty(item.stock_minimo)}</td>
                    <td class="text-end erp-mono small text-secondary">${formatUnitCostPen(item.costo_referencial)}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNuevo?.addEventListener('click', () => {
        form.reset();
        clearErrors();
        document.getElementById('item_id').value = '';
        if (inputSku) inputSku.readOnly = false;
        if (selectUnidadBase) selectUnidadBase.disabled = false;
        if (skuHelp) skuHelp.textContent = 'Editable mientras el ítem no tenga movimientos de inventario.';
        document.getElementById('item_controla_stock').checked = true;
        document.getElementById('item_es_comprable').checked = true;
        renderEmptyConvRow();
        sincronizarSwitchesPorTipo();
        actualizarLabelUnidadBase();
        modalTitle.textContent = 'Nuevo ítem industrial';
        isDirty = false;
        modal?.show();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const id = Number(document.getElementById('item_id').value || 0);
        const esEdicion = id > 0;

        const payload = {
            id,
            sku: document.getElementById('item_sku').value.trim().toUpperCase(),
            codigo_barras: document.getElementById('item_codigo_barras').value.trim(),
            nombre: document.getElementById('item_nombre').value.trim(),
            descripcion: document.getElementById('item_descripcion').value.trim(),
            tipo_item: document.getElementById('item_tipo_item').value,
            categoria_id: Number(document.getElementById('item_categoria_id').value || 0),
            unidad_base_id: Number(document.getElementById('item_unidad_base_id').value || 0),
            controla_stock: document.getElementById('item_controla_stock').checked,
            controla_lote: document.getElementById('item_controla_lote').checked,
            es_envase_retornable: document.getElementById('item_es_envase_retornable').checked,
            es_producido: document.getElementById('item_es_producido').checked,
            es_comprable: document.getElementById('item_es_comprable').checked,
            es_vendible: document.getElementById('item_es_vendible').checked,
            stock_minimo: document.getElementById('item_stock_minimo').value || '0',
            stock_maximo: document.getElementById('item_stock_maximo').value,
            costo_referencial: document.getElementById('item_costo_referencial').value || '0',
            precio_referencial: document.getElementById('item_precio_referencial').value || '0',
            conversiones: leerConversiones(),
        };

        setBusy(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const res = await apiFetch(`${baseUrl}/almacen/items/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar el ítem.', tipo: 'error' });
                }
                return;
            }
            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el ítem.', tipo: 'error' });
        } finally {
            setBusy(false);
        }
    });

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const itemRow = cache.get(id);
        if (!itemRow) return;

        if (btn.dataset.action === 'editar') {
            try {
                const res = await apiFetch(`${baseUrl}/almacen/items/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.item) {
                    mostrarToast({ mensaje: res.message || 'No se pudo cargar el detalle del ítem.', tipo: 'error' });
                    return;
                }
                const it = res.data.item;
                const convs = Array.isArray(res.data.conversiones) ? res.data.conversiones : [];

                form.reset();
                clearErrors();
                document.getElementById('item_id').value = String(it.id);
                document.getElementById('item_sku').value = it.sku;
                document.getElementById('item_codigo_barras').value = it.codigo_barras ?? '';
                document.getElementById('item_nombre').value = it.nombre;
                document.getElementById('item_descripcion').value = it.descripcion ?? '';
                document.getElementById('item_tipo_item').value = it.tipo_item;
                document.getElementById('item_categoria_id').value = it.categoria_id ? String(it.categoria_id) : '';
                document.getElementById('item_unidad_base_id').value = String(it.unidad_base_id);
                document.getElementById('item_stock_minimo').value = it.stock_minimo;
                document.getElementById('item_stock_maximo').value = it.stock_maximo ?? '';
                document.getElementById('item_costo_referencial').value = it.costo_referencial;
                document.getElementById('item_precio_referencial').value = it.precio_referencial;
                document.getElementById('item_controla_stock').checked = Boolean(it.controla_stock);
                document.getElementById('item_controla_lote').checked = Boolean(it.controla_lote);
                document.getElementById('item_es_envase_retornable').checked = Boolean(it.es_envase_retornable);
                document.getElementById('item_es_producido').checked = Boolean(it.es_producido);
                document.getElementById('item_es_comprable').checked = Boolean(it.es_comprable);
                document.getElementById('item_es_vendible').checked = Boolean(it.es_vendible);

                const tieneUso = Number(it.referencias_total ?? 0) > 0;
                if (inputSku) inputSku.readOnly = tieneUso;
                if (selectUnidadBase) selectUnidadBase.disabled = tieneUso;
                if (skuHelp) {
                    skuHelp.textContent = tieneUso
                        ? `SKU y unidad base bloqueados: existen ${it.referencias_total} movimiento(s) o saldo(s) en inventario.`
                        : 'Editable mientras el ítem no tenga movimientos de inventario.';
                }

                renderEmptyConvRow();
                convs.forEach((c) => agregarFilaConversion(c));
                actualizarLabelUnidadBase();
                modalTitle.textContent = `Editar ítem — ${it.sku}`;
                isDirty = false;
                modal?.show();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al consultar el ítem.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar ítem?' : '¿Activar ítem?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${itemRow.nombre}" (${itemRow.sku}).`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/items/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: next },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: '¿Eliminar ítem?',
                texto: `Se retirará "${itemRow.nombre}" (${itemRow.sku}) mediante borrado lógico auditable. Solo disponible porque no registra movimientos ni saldos.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/items/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar.', tipo: 'error' });
            }
        }
    });

    // --- Gestión rápida de Categorías ---
    function resetFormCat() {
        formCat?.reset();
        clearErrors(formCat);
        document.getElementById('cat_id').value = '';
        document.getElementById('cat_codigo').readOnly = false;
        if (catFormTitle) catFormTitle.textContent = 'Nueva categoría';
        btnCancelarEditCat?.classList.add('d-none');
    }

    async function cargarCategorias() {
        if (!catBody) return;
        catBody.innerHTML = '<tr><td colspan="4" class="text-center small text-secondary py-3">Cargando...</td></tr>';
        try {
            const res = await apiFetch(`${baseUrl}/almacen/categorias/listar`, { method: 'GET' });
            const lista = Array.isArray(res.data?.items) ? res.data.items : [];
            catCache.clear();
            lista.forEach((c) => catCache.set(Number(c.id), c));

            // Refrescar selectores de categorías en filtro y modal de ítems
            const opts = lista.filter((c) => c.estado === 'ACTIVO').map((c) => ({ value: String(c.id), label: c.nombre }));
            replaceSelectOptions(filterCategoria, opts, { emptyLabel: 'Todas las categorías', preserveValue: true });
            replaceSelectOptions(selectCategoriaModal, opts, { emptyLabel: 'Sin categoría', preserveValue: true });

            if (lista.length === 0) {
                catBody.innerHTML = '<tr><td colspan="4" class="text-center small text-muted py-3">Sin categorías registradas.</td></tr>';
                return;
            }
            catBody.innerHTML = lista.map((c) => {
                const puedeDel = perms.eliminar && Number(c.items_count) === 0;
                return `
                    <tr>
                        <td class="erp-mono fw-semibold text-primary">${escapeHtml(c.codigo)}</td>
                        <td>
                            <div class="fw-semibold text-dark small">${escapeHtml(c.nombre)}</div>
                            ${c.descripcion ? `<div class="small text-secondary">${escapeHtml(c.descripcion)}</div>` : ''}
                        </td>
                        <td class="text-center erp-mono small">${Number(c.items_count)}</td>
                        <td class="text-end">
                            <div class="erp-alm-actions">
                                ${perms.editar ? `<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-cat-action="editar" data-id="${c.id}" title="Editar">${renderIcon('editar')}</button>` : ''}
                                ${puedeDel ? `<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-cat-action="eliminar" data-id="${c.id}" title="Eliminar">${renderIcon('eliminar')}</button>` : ''}
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        } catch {
            catBody.innerHTML = '<tr><td colspan="4" class="text-center small text-danger py-3">Error al cargar categorías.</td></tr>';
        }
    }

    btnCategorias?.addEventListener('click', () => {
        resetFormCat();
        modalCat?.show();
        cargarCategorias();
    });

    btnCancelarEditCat?.addEventListener('click', resetFormCat);

    formCat?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(formCat);
        const id = Number(document.getElementById('cat_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            codigo: document.getElementById('cat_codigo').value.trim().toUpperCase(),
            nombre: document.getElementById('cat_nombre').value.trim(),
            descripcion: document.getElementById('cat_descripcion').value.trim(),
        };

        try {
            const res = await apiFetch(`${baseUrl}/almacen/categorias/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors, formCat);
                mostrarToast({ mensaje: res.message || 'No se pudo guardar la categoría.', tipo: 'error' });
                return;
            }
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            resetFormCat();
            await cargarCategorias();
        } catch {
            mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
        }
    });

    catBody?.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-cat-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const cat = catCache.get(id);
        if (!cat) return;

        if (btn.dataset.catAction === 'editar') {
            clearErrors(formCat);
            document.getElementById('cat_id').value = String(cat.id);
            document.getElementById('cat_codigo').value = cat.codigo;
            document.getElementById('cat_codigo').readOnly = Number(cat.items_count) > 0;
            document.getElementById('cat_nombre').value = cat.nombre;
            document.getElementById('cat_descripcion').value = cat.descripcion ?? '';
            if (catFormTitle) catFormTitle.textContent = `Editando categoría — ${cat.codigo}`;
            btnCancelarEditCat?.classList.remove('d-none');
            return;
        }

        if (btn.dataset.catAction === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: '¿Eliminar categoría?',
                texto: `Se eliminará "${cat.nombre}" (${cat.codigo}).`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/categorias/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await cargarCategorias();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}
