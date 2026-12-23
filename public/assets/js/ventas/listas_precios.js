/**
 * Módulo Ventas — Listas de Precios (Tarifas grupales) y Excepciones por Cliente (Maestro–Detalle).
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, refreshRemoteSelectExcluded } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpListasPreciosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = (() => {
        try { return JSON.parse(rootEl.dataset.permissions || '{}'); } catch { return {}; }
    })();
    const cache = new Map();

    // --- Tab 1: Listas de Precios ---
    const tbody = document.getElementById('lpTableBody');
    const modalEl = document.getElementById('modalListaPrecio');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formListaPrecio');
    const modalTitle = document.getElementById('modalListaPrecioTitle');
    const inputId = document.getElementById('lp_id');
    const inputCodigo = document.getElementById('lp_codigo');
    const codigoHelp = document.getElementById('lp_codigo_help');
    const inputNombre = document.getElementById('lp_nombre');
    const inputDesc = document.getElementById('lp_descripcion');

    const modalItemsEl = document.getElementById('modalListaItems');
    const modalItems = modalItemsEl ? new window.bootstrap.Modal(modalItemsEl) : null;
    const modalItemsTitle = document.getElementById('modalListaItemsTitle');
    const lpiListaId = document.getElementById('lpi_lista_id');
    const lpiItemSelectEl = document.getElementById('lpi_item_id');
    const lpiPrecio = document.getElementById('lpi_precio');
    const btnAgregarItem = document.getElementById('btnAgregarItemLista');
    const lpiBody = document.getElementById('lpiBody');
    let lpiCurrentItemIds = [];

    const itemSelect = lpiItemSelectEl ? createRemoteSelect(lpiItemSelectEl, {
        endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
        placeholder: 'Buscar ítem vendible...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
        getExcludedValues: () => lpiCurrentItemIds,
        onChange: (_v, opt) => {
            if (opt && lpiPrecio && Number(opt.precio_referencial || 0) > 0) {
                lpiPrecio.value = Number(opt.precio_referencial).toFixed(2);
            }
        },
    }) : null;

    function renderAcciones(lp) {
        const btns = [
            `<button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-1" data-action="tarifario" data-id="${lp.id}" title="Configurar precios de ítems">${renderIcon('moneda')}<span>Precios</span></button>`,
        ];
        if (perms.editar) {
            btns.push(`<button type="button" class="btn btn-outline-secondary" data-action="editar" data-id="${lp.id}" title="Editar">${renderIcon('editar')}</button>`);
            const nextEst = lp.estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO';
            btns.push(`<button type="button" class="btn btn-outline-warning" data-action="estado" data-id="${lp.id}" data-estado="${nextEst}" title="${lp.estado === 'ACTIVO' ? 'Desactivar' : 'Activar'}">${renderIcon(lp.estado === 'ACTIVO' ? 'inactivo' : 'activo')}</button>`);
        }
        if (perms.eliminar && Number(lp.terceros_count || 0) === 0) {
            btns.push(`<button type="button" class="btn btn-outline-danger" data-action="eliminar" data-id="${lp.id}" title="Eliminar">${renderIcon('eliminar')}</button>`);
        }
        return `<div class="btn-group btn-group-sm" role="group">${btns.join('')}</div>`;
    }

    const tableCtrl = createServerTable({
        endpoint: `${baseUrl}/ventas/listas-precios/listar`,
        tbody,
        tableWrapper: document.getElementById('lpTableWrapper'),
        stateEl: document.getElementById('lpTableState'),
        summaryEl: document.getElementById('lpSummary'),
        paginationEl: document.getElementById('lpPagination'),
        perPageSelect: document.getElementById('lpPerPage'),
        searchInput: document.getElementById('lpSearch'),
        clearFiltersBtn: document.getElementById('btnLimpiarLp'),
        extraFilters: [{ name: 'estado', element: document.getElementById('lpFilterEstado') }],
        emptyTitle: 'Sin listas de precios',
        emptyMessage: 'Crea una lista de precios para agrupar tarifas de distribuidores o canales.',
        onLoaded: ({ items }) => {
            cache.clear();
            (items ?? []).forEach((it) => cache.set(Number(it.id), it));
        },
        renderRow: (lp) => {
            const badge = lp.estado === 'ACTIVO'
                ? `<span class="badge erp-badge-success">ACTIVO</span>`
                : `<span class="badge erp-badge-danger">INACTIVO</span>`;
            return `
                <tr>
                    <td class="erp-mono fw-semibold">${escapeHtml(lp.codigo)}</td>
                    <td class="fw-semibold">${escapeHtml(lp.nombre)}</td>
                    <td class="small text-secondary">${escapeHtml(lp.descripcion || '—')}</td>
                    <td class="text-center"><span class="badge bg-light text-dark border erp-mono">${Number(lp.items_count || 0)}</span></td>
                    <td class="text-center"><span class="badge bg-light text-dark border erp-mono">${Number(lp.terceros_count || 0)}</span></td>
                    <td class="text-center">${badge}</td>
                    <td class="text-end">${renderAcciones(lp)}</td>
                </tr>
            `;
        },
    });

    document.getElementById('btnNuevaListaPrecio')?.addEventListener('click', () => {
        form?.reset();
        if (inputId) inputId.value = '';
        if (inputCodigo) inputCodigo.readOnly = false;
        if (codigoHelp) codigoHelp.textContent = 'Editable mientras no tenga clientes asignados.';
        if (modalTitle) modalTitle.textContent = 'Nueva Lista de Precios';
        modal?.show();
    });

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const id = Number(inputId?.value || 0);
        const esEdicion = id > 0;
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/${esEdicion ? 'editar' : 'crear'}`, {
            method: 'POST',
            bodyJson: {
                id,
                codigo: (inputCodigo?.value || '').trim().toUpperCase(),
                nombre: (inputNombre?.value || '').trim(),
                descripcion: (inputDesc?.value || '').trim(),
            },
        });
        if (!res.success) {
            await mostrarAlerta({ titulo: 'Revisa los datos', texto: res.message || 'No se pudo guardar.', icono: 'warning' });
            return;
        }
        modal?.hide();
        mostrarToast({ mensaje: res.message || 'Lista guardada.', tipo: 'exito' });
        await tableCtrl.reload();
        if (!esEdicion && res.data?.id && perms.editar) {
            const nuevaId = Number(res.data.id);
            const codigo = (inputCodigo?.value || '').trim().toUpperCase();
            const nombre = (inputNombre?.value || '').trim();
            if (lpiListaId) lpiListaId.value = String(nuevaId);
            if (modalItemsTitle) modalItemsTitle.textContent = `Tarifario: ${codigo} — ${nombre}`;
            itemSelect?.clear(true);
            if (lpiPrecio) lpiPrecio.value = '';
            renderItemsLista([]);
            modalItems?.show();
        }
    });

    function renderItemsLista(items) {
        const list = Array.isArray(items) ? items : [];
        lpiCurrentItemIds = list.map((it) => String(it.item_id));
        if (itemSelect) {
            refreshRemoteSelectExcluded(itemSelect, lpiCurrentItemIds);
        }
        if (!lpiBody) return;
        if (list.length === 0) {
            lpiBody.innerHTML = '<tr><td colspan="4" class="text-center small text-muted py-3">No hay ítems configurados en esta lista. Agrega ítems arriba.</td></tr>';
            return;
        }
        lpiBody.innerHTML = list.map((it) => {
            const precioHtml = perms.editar
                ? `<input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" data-lpi-input="${Number(it.item_id)}" value="${Number(it.precio_unitario || 0).toFixed(2)}">`
                : `<span class="erp-mono fw-semibold text-primary">S/ ${Number(it.precio_unitario || 0).toFixed(2)}</span>`;
            const actHtml = perms.editar
                ? `<div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-success" data-save-lpi="${Number(it.item_id)}" title="Guardar precio">${renderIcon('guardar')}</button>
                    <button type="button" class="btn btn-outline-danger" data-del-lpi="${Number(it.item_id)}" title="Quitar">${renderIcon('eliminar')}</button>
                   </div>`
                : '';
            return `
                <tr>
                    <td>
                        <div class="fw-semibold small">${escapeHtml(it.item_nombre)}</div>
                        <div class="small text-muted erp-mono">${escapeHtml(it.sku)} · ${escapeHtml(it.unidad_abrev)}</div>
                    </td>
                    <td class="text-end erp-mono small text-secondary">S/ ${Number(it.precio_referencial || 0).toFixed(2)}</td>
                    <td class="text-end">${precioHtml}</td>
                    <td class="text-end">${actHtml}</td>
                </tr>
            `;
        }).join('');
    }

    tbody?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('button[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id || 0);
        const lp = cache.get(id);
        if (!id || !lp) return;

        if (action === 'editar') {
            if (inputId) inputId.value = String(lp.id);
            if (inputCodigo) {
                inputCodigo.value = lp.codigo || '';
                const bloq = Number(lp.terceros_count || 0) > 0;
                inputCodigo.readOnly = bloq;
                if (codigoHelp) codigoHelp.textContent = bloq ? 'Bloqueado por tener clientes asignados.' : 'Editable mientras no tenga clientes asignados.';
            }
            if (inputNombre) inputNombre.value = lp.nombre || '';
            if (inputDesc) inputDesc.value = lp.descripcion || '';
            if (modalTitle) modalTitle.textContent = `Editar Lista — ${lp.codigo}`;
            modal?.show();
            return;
        }

        if (action === 'tarifario') {
            if (lpiListaId) lpiListaId.value = String(lp.id);
            if (modalItemsTitle) modalItemsTitle.textContent = `Tarifario: ${lp.codigo} — ${lp.nombre}`;
            itemSelect?.clear(true);
            if (lpiPrecio) lpiPrecio.value = '';
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/detalle?id=${lp.id}`, { method: 'GET' });
            renderItemsLista(res?.data?.items || []);
            modalItems?.show();
            return;
        }

        if (action === 'estado') {
            const est = btn.dataset.estado || 'INACTIVO';
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/estado`, { method: 'POST', bodyJson: { id, estado: est } });
            if (res.success) {
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                tableCtrl.reload();
            }
            return;
        }

        if (action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: `Eliminar lista ${lp.codigo}`,
                texto: 'Esta acción eliminará lógicamente la lista de precios.',
                textoConfirmar: 'Eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/eliminar`, { method: 'POST', bodyJson: { id } });
            if (res.success) {
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                tableCtrl.reload();
            } else {
                await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || '', icono: 'warning' });
            }
        }
    });

    btnAgregarItem?.addEventListener('click', async () => {
        const listaId = Number(lpiListaId?.value || 0);
        const itemId = Number(lpiItemSelectEl?.value || 0);
        const precio = Number(lpiPrecio?.value || 0);
        if (!listaId || !itemId || precio <= 0) {
            mostrarToast({ mensaje: 'Selecciona un ítem vendible e ingresa un precio mayor a 0.', tipo: 'advertencia' });
            return;
        }
        await guardarItemListaInline(listaId, itemId, precio, true);
    });

    async function guardarItemListaInline(listaId, itemId, precio, limpiarForm = false) {
        if (!listaId || !itemId || precio <= 0) {
            mostrarToast({ mensaje: 'Ingresa un precio mayor a 0.', tipo: 'advertencia' });
            return;
        }
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/item-guardar`, {
            method: 'POST',
            bodyJson: { lista_precio_id: listaId, item_id: itemId, precio_unitario: precio },
        });
        if (!res.success) {
            mostrarToast({ mensaje: res.message || 'No se pudo guardar.', tipo: 'error' });
            return;
        }
        renderItemsLista(res.data?.items || []);
        if (limpiarForm) {
            itemSelect?.clear(true);
            if (lpiPrecio) lpiPrecio.value = '';
        }
        tableCtrl.reload();
        mostrarToast({ mensaje: res.message || 'Precio actualizado.', tipo: 'exito' });
    }

    lpiBody?.addEventListener('click', async (ev) => {
        const btnSave = ev.target.closest('button[data-save-lpi]');
        if (btnSave) {
            const listaId = Number(lpiListaId?.value || 0);
            const itemId = Number(btnSave.dataset.saveLpi || 0);
            const inp = lpiBody.querySelector(`input[data-lpi-input="${itemId}"]`);
            await guardarItemListaInline(listaId, itemId, Number(inp?.value || 0));
            return;
        }
        const btn = ev.target.closest('button[data-del-lpi]');
        if (!btn) return;
        const listaId = Number(lpiListaId?.value || 0);
        const itemId = Number(btn.dataset.delLpi || 0);
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/item-eliminar`, {
            method: 'POST',
            bodyJson: { lista_precio_id: listaId, item_id: itemId },
        });
        if (res.success) {
            renderItemsLista(res.data?.items || []);
            tableCtrl.reload();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
        }
    });

    lpiBody?.addEventListener('keydown', async (ev) => {
        if (ev.key !== 'Enter') return;
        const inp = ev.target.closest('input[data-lpi-input]');
        if (!inp) return;
        ev.preventDefault();
        const listaId = Number(lpiListaId?.value || 0);
        const itemId = Number(inp.dataset.lpiInput || 0);
        await guardarItemListaInline(listaId, itemId, Number(inp.value || 0));
    });

    // --- Tab 2: Excepciones por Cliente (Maestro–Detalle) ---
    const tabExcBtn = document.getElementById('tab-excepciones-btn');
    const excClientesSearch = document.getElementById('excClientesSearch');
    const excAddCliEl = document.getElementById('excAddClienteSelect');
    const excClientesList = document.getElementById('excClientesList');
    const excDetalleEmpty = document.getElementById('excDetalleEmpty');
    const excDetallePane = document.getElementById('excDetallePane');
    const excCliActivoNombre = document.getElementById('excCliActivoNombre');
    const excCliActivoDoc = document.getElementById('excCliActivoDoc');
    const excCliActivoBadge = document.getElementById('excCliActivoBadge');
    const excItemEl = document.getElementById('exc_item_id');
    const excPrecio = document.getElementById('exc_precio');
    const btnGuardarExc = document.getElementById('btnGuardarExcepcion');
    const excBody = document.getElementById('excTableBody');

    let excCargado = false;
    let excAllRows = [];
    const excExtraClients = new Map(); // tercero_id -> { id, nombre, documento }
    let excSelectedCliId = 0;
    let excCurrentItemIds = [];

    const excAddCliSelect = excAddCliEl ? createRemoteSelect(excAddCliEl, {
        endpoint: `${baseUrl}/directorio/terceros/buscar?rol=CLIENTE`,
        placeholder: 'Buscar y agregar cliente...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
        onChange: (val, opt) => {
            const id = Number(val || 0);
            if (!id || !opt) return;
            excExtraClients.set(id, {
                id,
                nombre: opt.label || `Cliente #${id}`,
                documento: opt.sublabel || '—',
            });
            excSelectedCliId = id;
            excAddCliSelect.clear(true);
            renderSidebarClientes();
            renderDetalleCliente();
        },
    }) : null;

    const excItemSelect = excItemEl ? createRemoteSelect(excItemEl, {
        endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
        placeholder: 'Buscar ítem vendible...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
        getExcludedValues: () => excCurrentItemIds,
        onChange: (_v, opt) => {
            if (opt && excPrecio && Number(opt.precio_referencial || 0) > 0) {
                excPrecio.value = Number(opt.precio_referencial).toFixed(2);
            }
        },
    }) : null;

    function agruparClientes() {
        const map = new Map();
        excAllRows.forEach((r) => {
            const cid = Number(r.tercero_id);
            if (!map.has(cid)) {
                map.set(cid, {
                    id: cid,
                    nombre: r.cliente_nombre,
                    documento: r.cliente_documento || '—',
                    items: [],
                });
            }
            map.get(cid).items.push(r);
        });
        excExtraClients.forEach((info, cid) => {
            if (!map.has(cid)) {
                map.set(cid, {
                    id: cid,
                    nombre: info.nombre,
                    documento: info.documento,
                    items: [],
                });
            }
        });
        return Array.from(map.values()).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
    }

    function renderSidebarClientes() {
        if (!excClientesList) return;
        const q = (excClientesSearch?.value || '').trim().toLowerCase();
        const clientes = agruparClientes().filter((c) => {
            if (q === '') return true;
            return c.nombre.toLowerCase().includes(q) || String(c.documento).toLowerCase().includes(q);
        });

        if (clientes.length === 0) {
            excClientesList.innerHTML = '<div class="text-center small text-muted py-4">Sin clientes con precios especiales.</div>';
            return;
        }

        excClientesList.innerHTML = clientes.map((c) => {
            const active = c.id === excSelectedCliId ? 'active' : '';
            const badgeCls = active ? 'bg-white text-primary' : 'bg-light text-secondary border';
            const subCls = active ? 'text-white-50' : 'text-muted';
            return `
                <button type="button" class="list-group-item list-group-item-action py-2 px-2 ${active}" data-select-exc-cli="${c.id}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="text-truncate">
                            <div class="fw-semibold small text-truncate">${escapeHtml(c.nombre)}</div>
                            <div class="small erp-mono ${subCls}">${escapeHtml(c.documento)}</div>
                        </div>
                        <span class="badge ${badgeCls} erp-mono flex-shrink-0">${c.items.length} ${c.items.length === 1 ? 'ítem' : 'ítems'}</span>
                    </div>
                </button>
            `;
        }).join('');
    }

    function renderDetalleCliente() {
        const clientes = agruparClientes();
        const cli = clientes.find((c) => c.id === excSelectedCliId) || null;
        if (!cli) {
            excDetalleEmpty?.classList.remove('d-none');
            excDetallePane?.classList.add('d-none');
            excCurrentItemIds = [];
            return;
        }

        excDetalleEmpty?.classList.add('d-none');
        excDetallePane?.classList.remove('d-none');
        if (excCliActivoNombre) excCliActivoNombre.textContent = cli.nombre;
        if (excCliActivoDoc) excCliActivoDoc.textContent = cli.documento;
        if (excCliActivoBadge) excCliActivoBadge.textContent = `${cli.items.length} ${cli.items.length === 1 ? 'ítem' : 'ítems'}`;

        excCurrentItemIds = cli.items.map((it) => String(it.item_id));
        if (excItemSelect) {
            refreshRemoteSelectExcluded(excItemSelect, excCurrentItemIds);
        }

        if (!excBody) return;
        if (cli.items.length === 0) {
            excBody.innerHTML = '<tr><td colspan="4" class="text-center small text-muted py-3">Este cliente aún no tiene precios especiales. Agrega uno arriba.</td></tr>';
            return;
        }
        excBody.innerHTML = cli.items.map((it) => {
            const precioHtml = perms.editar
                ? `<input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" data-exc-input="${Number(it.item_id)}" value="${Number(it.precio_pactado || 0).toFixed(2)}">`
                : `<span class="erp-mono fw-semibold text-primary">S/ ${Number(it.precio_pactado || 0).toFixed(2)}</span>`;
            const actHtml = perms.editar
                ? `<div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-success" data-save-exc-item="${Number(it.item_id)}" title="Guardar precio">${renderIcon('guardar')}</button>
                    <button type="button" class="btn btn-outline-danger" data-del-exc-item="${Number(it.item_id)}" title="Quitar excepción">${renderIcon('eliminar')}</button>
                   </div>`
                : '';
            return `
                <tr>
                    <td>
                        <div class="fw-semibold small">${escapeHtml(it.item_nombre)}</div>
                        <div class="small text-muted erp-mono">${escapeHtml(it.sku)} · ${escapeHtml(it.unidad_abrev)}</div>
                    </td>
                    <td class="text-end erp-mono small text-secondary">S/ ${Number(it.precio_referencial || 0).toFixed(2)}</td>
                    <td class="text-end">${precioHtml}</td>
                    <td class="text-end">${actHtml}</td>
                </tr>
            `;
        }).join('');
    }

    async function cargarExcepciones() {
        try {
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/excepciones`, { method: 'GET' });
            excAllRows = Array.isArray(res?.data?.items) ? res.data.items : [];
            const clientes = agruparClientes();
            if (!excSelectedCliId && clientes.length > 0) {
                excSelectedCliId = clientes[0].id;
            }
            renderSidebarClientes();
            renderDetalleCliente();
        } catch {
            excAllRows = [];
            renderSidebarClientes();
            renderDetalleCliente();
        }
    }

    tabExcBtn?.addEventListener('shown.bs.tab', () => {
        if (!excCargado) {
            excCargado = true;
            cargarExcepciones();
        }
    });

    excClientesSearch?.addEventListener('input', renderSidebarClientes);

    excClientesList?.addEventListener('click', (ev) => {
        const btn = ev.target.closest('button[data-select-exc-cli]');
        if (!btn) return;
        excSelectedCliId = Number(btn.dataset.selectExcCli || 0);
        excItemSelect?.clear(true);
        if (excPrecio) excPrecio.value = '';
        renderSidebarClientes();
        renderDetalleCliente();
    });

    async function guardarExcepcion(itemId, precio, limpiarForm = false) {
        if (!excSelectedCliId || !itemId || precio <= 0) {
            mostrarToast({ mensaje: 'Selecciona un cliente, un ítem vendible y un precio mayor a 0.', tipo: 'advertencia' });
            return;
        }
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/excepciones/guardar`, {
            method: 'POST',
            bodyJson: {
                tercero_id: excSelectedCliId,
                item_id: itemId,
                precio_pactado: precio,
            },
        });
        if (!res.success) {
            mostrarToast({ mensaje: res.message || 'No se pudo guardar la excepción.', tipo: 'error' });
            return;
        }
        excAllRows = Array.isArray(res?.data?.items) ? res.data.items : [];
        if (limpiarForm) {
            excItemSelect?.clear(true);
            if (excPrecio) excPrecio.value = '';
        }
        renderSidebarClientes();
        renderDetalleCliente();
        mostrarToast({ mensaje: res.message || 'Precio especial guardado.', tipo: 'exito' });
    }

    btnGuardarExc?.addEventListener('click', async () => {
        await guardarExcepcion(Number(excItemEl?.value || 0), Number(excPrecio?.value || 0), true);
    });

    excBody?.addEventListener('click', async (ev) => {
        const btnSave = ev.target.closest('button[data-save-exc-item]');
        if (btnSave) {
            const itemId = Number(btnSave.dataset.saveExcItem || 0);
            const inp = excBody.querySelector(`input[data-exc-input="${itemId}"]`);
            await guardarExcepcion(itemId, Number(inp?.value || 0), false);
            return;
        }
        const btn = ev.target.closest('button[data-del-exc-item]');
        if (!btn) return;
        const itemId = Number(btn.dataset.delExcItem || 0);
        if (!excSelectedCliId || !itemId) return;
        const ok = await confirmarAccion({
            titulo: 'Quitar precio especial',
            texto: 'El cliente volverá a usar su lista de precios asignada o el catálogo base.',
            textoConfirmar: 'Quitar',
            icono: 'warning',
            peligro: true,
        });
        if (!ok) return;
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/excepciones/eliminar`, {
            method: 'POST',
            bodyJson: {
                tercero_id: excSelectedCliId,
                item_id: itemId,
            },
        });
        if (res.success) {
            excAllRows = Array.isArray(res?.data?.items) ? res.data.items : [];
            renderSidebarClientes();
            renderDetalleCliente();
            mostrarToast({ mensaje: res.message || 'Excepción eliminada.', tipo: 'exito' });
        }
    });

    excBody?.addEventListener('keydown', async (ev) => {
        if (ev.key !== 'Enter') return;
        const inp = ev.target.closest('input[data-exc-input]');
        if (!inp) return;
        ev.preventDefault();
        await guardarExcepcion(Number(inp.dataset.excInput || 0), Number(inp.value || 0), false);
    });

    tableCtrl.load();
}
