/**
 * Módulo Ventas — Listas de Precios (Maestro–Detalle agrupado por producto) y Excepciones por Cliente.
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, refreshRemoteSelectExcluded } from '../core/select.js';
import { escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpListasPreciosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = (() => {
        try { return JSON.parse(rootEl.dataset.permissions || '{}'); } catch { return {}; }
    })();

    // --- Tab 1: Listas de Precios (Maestro–Detalle) ---
    const lpSearch = document.getElementById('lpSearch');
    const lpFilterEstado = document.getElementById('lpFilterEstado');
    const lpListGroup = document.getElementById('lpListGroup');
    const lpDetalleEmpty = document.getElementById('lpDetalleEmpty');
    const lpDetallePane = document.getElementById('lpDetallePane');
    const lpActivoNombre = document.getElementById('lpActivoNombre');
    const lpActivoDefaultBadge = document.getElementById('lpActivoDefaultBadge');
    const lpActivoBadge = document.getElementById('lpActivoBadge');
    const lpActivoMeta = document.getElementById('lpActivoMeta');
    const btnAgregarProductoLista = document.getElementById('btnAgregarProductoLista');
    const lpProductosSearch = document.getElementById('lpProductosSearch');
    const lpProdTableBody = document.getElementById('lpProdTableBody');
    const lpProdSummary = document.getElementById('lpProdSummary');
    const lpProdPagination = document.getElementById('lpProdPagination');

    // Modal Crear/Editar Lista
    const modalEl = document.getElementById('modalListaPrecio');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formListaPrecio');
    const modalTitle = document.getElementById('modalListaPrecioTitle');
    const inputId = document.getElementById('lp_id');
    const inputCodigo = document.getElementById('lp_codigo');
    const codigoHelp = document.getElementById('lp_codigo_help');
    const inputNombre = document.getElementById('lp_nombre');
    const inputDesc = document.getElementById('lp_descripcion');
    const chkDefault = document.getElementById('lp_es_default');

    // Modal Escalas de Producto (reemplaza #modalListaItems)
    const modalEscEl = document.getElementById('modalEscalasProducto');
    const modalEsc = modalEscEl ? new window.bootstrap.Modal(modalEscEl) : null;
    const modalEscTitle = document.getElementById('modalEscalasProductoTitle');
    const escListaId = document.getElementById('esc_lista_id');
    const escItemIdFijo = document.getElementById('esc_item_id_fijo');
    const escProdSelectGroup = document.getElementById('escProdSelectGroup');
    const escProdFijoGroup = document.getElementById('escProdFijoGroup');
    const escItemSelectEl = document.getElementById('esc_item_select');
    const escProdFijoNombre = document.getElementById('escProdFijoNombre');
    const escProdFijoMeta = document.getElementById('escProdFijoMeta');
    const escCantMin = document.getElementById('esc_cantidad_minima');
    const escPrecio = document.getElementById('esc_precio');
    const btnAgregarTramoProducto = document.getElementById('btnAgregarTramoProducto');
    const escProdBody = document.getElementById('escProdBody');

    // Modal Historial de precios (modal único, sin apilar)
    const modalPhEl = document.getElementById('modalPrecioHistorial');
    const modalPh = modalPhEl ? new window.bootstrap.Modal(modalPhEl) : null;
    const modalPhTitle = document.getElementById('modalPrecioHistorialTitleText');
    const phThCantMin = document.getElementById('phThCantMin');
    const phBody = document.getElementById('phBody');

    const btnReportesLp = document.getElementById('btnReportesListaPrecio');
    const btnNuevaLista = document.getElementById('btnNuevaListaPrecio');
    const tabListasBtn = document.getElementById('tab-listas-btn');
    const tabExcBtn = document.getElementById('tab-excepciones-btn');

    const PROD_PER_PAGE = 15;
    let listasAll = [];
    let selectedListaId = 0;
    let listaItemsRaw = [];
    let prodPage = 1;
    let escActivoItemId = 0;

    const escItemSelect = escItemSelectEl ? createRemoteSelect(escItemSelectEl, {
        endpoint: `${baseUrl}/almacen/items/buscar?solo_vendibles=1`,
        placeholder: 'Buscar producto vendible...',
        wrapperClass: 'erp-ts-modal-sm',
        dropdownParent: 'body',
        onChange: (val, opt) => {
            escActivoItemId = Number(val || 0);
            if (opt && escPrecio && Number(opt.precio_referencial || 0) > 0) {
                escPrecio.value = Number(opt.precio_referencial).toFixed(2);
            }
            renderTramosModal();
        },
    }) : null;

    function fmtQtyClean(v) {
        return String(Number(Number(v || 0).toFixed(4)));
    }

    function fmtFechaHora(raw) {
        if (!raw) return '—';
        const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        if (!m) return String(raw);
        return `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}`;
    }

    function calcularRangoTramo(tramosOrdenados, idx, compact = false) {
        const cantMin = Number(tramosOrdenados[idx]?.cantidad_minima || 1);
        const next = idx + 1 < tramosOrdenados.length ? tramosOrdenados[idx + 1] : null;
        if (!next) {
            return compact ? `${fmtQtyClean(cantMin)}+` : `${fmtQtyClean(cantMin)} a más`;
        }
        const nextCant = Number(next.cantidad_minima || 1);
        if (Number.isInteger(cantMin) && Number.isInteger(nextCant) && nextCant - 1 >= cantMin) {
            const sep = compact ? '–' : ' – ';
            return `${fmtQtyClean(cantMin)}${sep}${fmtQtyClean(nextCant - 1)}`;
        }
        return compact ? `${fmtQtyClean(cantMin)}–<${fmtQtyClean(nextCant)}` : `${fmtQtyClean(cantMin)} – <${fmtQtyClean(nextCant)}`;
    }

    function agruparProductos(items) {
        const map = new Map();
        (Array.isArray(items) ? items : []).forEach((it) => {
            const itemId = Number(it.item_id || 0);
            if (!itemId) return;
            if (!map.has(itemId)) {
                map.set(itemId, {
                    item_id: itemId,
                    item_nombre: String(it.item_nombre || ''),
                    sku: String(it.sku || ''),
                    unidad_abrev: String(it.unidad_abrev || ''),
                    tramos: [],
                });
            }
            map.get(itemId).tramos.push(it);
        });
        return Array.from(map.values())
            .map((prod) => ({
                ...prod,
                tramos: prod.tramos.sort((a, b) => Number(a.cantidad_minima || 1) - Number(b.cantidad_minima || 1)),
            }))
            .sort((a, b) => a.item_nombre.localeCompare(b.item_nombre, 'es'));
    }

    // --- Historial de precios (único modal) ---
    async function abrirHistorialPrecio({ origen, itemId, itemNombre, listaId = 0, terceroId = 0 }) {
        if (!modalPh || !phBody || !itemId) return;
        const esLista = origen === 'LISTA';
        if (modalPhTitle) modalPhTitle.textContent = `Historial: ${itemNombre || `Ítem #${itemId}`}`;
        phThCantMin?.classList.toggle('d-none', !esLista);
        phBody.innerHTML = `<tr><td colspan="${esLista ? 5 : 4}" class="text-center small text-muted py-4">Cargando historial...</td></tr>`;
        modalPh.show();

        try {
            const qs = new URLSearchParams({ origen, item_id: String(itemId) });
            if (esLista && listaId > 0) qs.set('lista_precio_id', String(listaId));
            if (!esLista && terceroId > 0) qs.set('tercero_id', String(terceroId));
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/historial?${qs.toString()}`, { method: 'GET' });
            const rows = Array.isArray(res?.data?.items) ? res.data.items : [];
            if (rows.length === 0) {
                phBody.innerHTML = `<tr><td colspan="${esLista ? 5 : 4}" class="text-center small text-muted py-4">Sin cambios registrados para este ítem.</td></tr>`;
                return;
            }
            phBody.innerHTML = rows.map((r) => {
                const ant = r.precio_anterior !== null && r.precio_anterior !== undefined ? Number(r.precio_anterior) : null;
                const nvo = Number(r.precio_nuevo || 0);
                const antTxt = ant !== null ? `S/ ${ant.toFixed(2)}` : 'Inicial';
                let varHtml = '<span class="badge bg-light text-secondary border">Nuevo</span>';
                if (ant !== null && ant > 0) {
                    const pct = ((nvo - ant) / ant) * 100;
                    const cls = pct > 0 ? 'text-danger' : (pct < 0 ? 'text-success' : 'text-secondary');
                    const signo = pct > 0 ? '+' : '';
                    varHtml = `<span class="erp-mono small fw-semibold ${cls}">${signo}${pct.toFixed(1)}%</span>`;
                }
                const cantCell = esLista ? `<td class="text-end erp-mono small">≥ ${fmtQtyClean(r.cantidad_minima)}</td>` : '';
                return `
                    <tr>
                        <td class="erp-mono small text-nowrap">${escapeHtml(fmtFechaHora(r.created_at))}</td>
                        ${cantCell}
                        <td class="text-end erp-mono small">${escapeHtml(antTxt)} → <strong class="text-dark">S/ ${nvo.toFixed(2)}</strong></td>
                        <td class="text-end">${varHtml}</td>
                        <td class="small text-secondary">${escapeHtml(r.usuario_nombre || 'Sistema')}</td>
                    </tr>
                `;
            }).join('');
        } catch {
            phBody.innerHTML = `<tr><td colspan="${esLista ? 5 : 4}" class="text-center small text-danger py-4">No se pudo cargar el historial.</td></tr>`;
        }
    }

    // --- Cargar y renderizar panel izquierdo de Listas ---
    async function cargarListas({ mantenerSeleccion = true, seleccionarId = 0 } = {}) {
        try {
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/listar?per_page=100`, { method: 'GET' });
            listasAll = Array.isArray(res?.data?.items) ? res.data.items : [];
        } catch {
            listasAll = [];
            if (lpListGroup) {
                lpListGroup.innerHTML = '<div class="text-center small text-danger py-4">No se pudieron cargar las listas.</div>';
            }
            return;
        }

        if (seleccionarId > 0 && listasAll.some((l) => Number(l.id) === seleccionarId)) {
            selectedListaId = seleccionarId;
        } else if (!mantenerSeleccion || !listasAll.some((l) => Number(l.id) === selectedListaId)) {
            const defaultLp = listasAll.find((l) => Number(l.es_default || 0) === 1);
            const firstActive = listasAll.find((l) => l.estado === 'ACTIVO');
            selectedListaId = Number((defaultLp || firstActive || listasAll[0])?.id || 0);
        }

        renderSidebarListas();
        if (selectedListaId > 0) {
            await cargarDetalleLista(selectedListaId);
        } else {
            listaItemsRaw = [];
            renderDetalleLista();
        }
    }

    function getListasFiltradas() {
        const q = (lpSearch?.value || '').trim().toLowerCase();
        const est = (lpFilterEstado?.value || '').toUpperCase();
        return listasAll.filter((lp) => {
            if (est && String(lp.estado || '').toUpperCase() !== est) return false;
            if (!q) return true;
            return String(lp.nombre || '').toLowerCase().includes(q)
                || String(lp.codigo || '').toLowerCase().includes(q)
                || String(lp.descripcion || '').toLowerCase().includes(q);
        });
    }

    function renderSidebarListas() {
        if (!lpListGroup) return;
        const filtradas = getListasFiltradas();
        if (filtradas.length === 0) {
            lpListGroup.innerHTML = '<div class="text-center small text-muted py-4">Sin listas encontradas.</div>';
            return;
        }

        lpListGroup.innerHTML = filtradas.map((lp) => {
            const id = Number(lp.id);
            const active = id === selectedListaId;
            const activoCls = active ? 'active' : '';
            const countCls = active ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border';
            const estBadge = lp.estado === 'ACTIVO'
                ? '<span class="badge erp-badge-success">Activa</span>'
                : '<span class="badge erp-badge-danger">Inactiva</span>';
            const defBadge = Number(lp.es_default || 0) === 1
                ? ' <span class="badge erp-badge-info ms-1">Por defecto</span>'
                : '';

            const acciones = [];
            if (perms.editar) {
                acciones.push(`<button type="button" class="btn btn-sm py-0 px-1 btn-outline-primary" data-lp-action="editar" data-id="${id}" title="Editar lista">${renderIcon('editar')}</button>`);
                const nextEst = lp.estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO';
                acciones.push(`<button type="button" class="btn btn-sm py-0 px-1 btn-outline-warning" data-lp-action="estado" data-id="${id}" data-estado="${nextEst}" title="${lp.estado === 'ACTIVO' ? 'Desactivar' : 'Activar'}">${renderIcon(lp.estado === 'ACTIVO' ? 'inactivo' : 'activo')}</button>`);
            }
            if (perms.eliminar && Number(lp.terceros_count || 0) === 0) {
                acciones.push(`<button type="button" class="btn btn-sm py-0 px-1 btn-outline-danger" data-lp-action="eliminar" data-id="${id}" title="Eliminar">${renderIcon('eliminar')}</button>`);
            }

            return `
                <div class="list-group-item list-group-item-action py-2 px-2 ${activoCls}" role="button" tabindex="0" data-select-lp="${id}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold small text-truncate">${escapeHtml(lp.nombre)}${defBadge}</div>
                            <div class="small erp-mono text-muted d-flex flex-wrap align-items-center gap-1 mt-1">
                                <span>${escapeHtml(lp.codigo)}</span>
                                <span>·</span>
                                ${estBadge}
                            </div>
                        </div>
                        <span class="badge ${countCls} erp-mono flex-shrink-0" title="Productos configurados">${Number(lp.items_count || 0)}</span>
                    </div>
                    ${acciones.length > 0 ? `<div class="d-flex justify-content-end gap-1 mt-2">${acciones.join('')}</div>` : ''}
                </div>
            `;
        }).join('');
    }

    async function cargarDetalleLista(listaId) {
        if (!listaId) {
            listaItemsRaw = [];
            renderDetalleLista();
            return;
        }
        try {
            const res = await apiFetch(`${baseUrl}/ventas/listas-precios/detalle?id=${listaId}`, { method: 'GET' });
            listaItemsRaw = Array.isArray(res?.data?.items) ? res.data.items : [];
        } catch {
            listaItemsRaw = [];
            mostrarToast({ mensaje: 'No se pudo cargar el tarifario de la lista.', tipo: 'error' });
        }
        prodPage = 1;
        renderDetalleLista();
    }

    function renderDetalleLista() {
        const lp = listasAll.find((l) => Number(l.id) === selectedListaId) || null;
        if (!lp) {
            lpDetalleEmpty?.classList.remove('d-none');
            lpDetallePane?.classList.add('d-none');
            return;
        }

        lpDetalleEmpty?.classList.add('d-none');
        lpDetallePane?.classList.remove('d-none');
        if (lpActivoNombre) lpActivoNombre.textContent = lp.nombre;
        lpActivoDefaultBadge?.classList.toggle('d-none', Number(lp.es_default || 0) !== 1);
        const metaParts = [lp.codigo];
        if (lp.descripcion) metaParts.push(lp.descripcion);
        if (lpActivoMeta) lpActivoMeta.textContent = metaParts.join(' · ');

        const allProds = agruparProductos(listaItemsRaw);
        if (lpActivoBadge) {
            lpActivoBadge.textContent = `${allProds.length} ${allProds.length === 1 ? 'producto' : 'productos'}`;
        }

        const q = (lpProductosSearch?.value || '').trim().toLowerCase();
        const filtrados = allProds.filter((p) => {
            if (!q) return true;
            return p.item_nombre.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q);
        });

        const total = filtrados.length;
        const lastPage = Math.max(1, Math.ceil(total / PROD_PER_PAGE));
        if (prodPage > lastPage) prodPage = lastPage;
        const startIdx = (prodPage - 1) * PROD_PER_PAGE;
        const pageItems = filtrados.slice(startIdx, startIdx + PROD_PER_PAGE);

        if (lpProdTableBody) {
            if (pageItems.length === 0) {
                const msg = q
                    ? 'No hay productos que coincidan con la búsqueda.'
                    : 'Esta lista aún no tiene productos configurados. Usa + Agregar producto.';
                lpProdTableBody.innerHTML = `<tr><td colspan="3" class="text-center small text-muted py-4">${msg}</td></tr>`;
            } else {
                lpProdTableBody.innerHTML = pageItems.map((prod) => {
                    const pills = prod.tramos.map((t, idx) => {
                        const rango = calcularRangoTramo(prod.tramos, idx, true);
                        const precio = Number(t.precio_unitario || 0).toFixed(2);
                        return `<span class="badge bg-light text-dark border erp-mono fw-normal"><span class="text-secondary">${escapeHtml(rango)}:</span> <strong>S/ ${precio}</strong></span>`;
                    }).join('');

                    const histBtn = `<button type="button" class="btn btn-outline-secondary" data-prod-hist="${prod.item_id}" data-item-nombre="${escapeHtml(prod.item_nombre)}" title="Historial de precios">${renderIcon('reloj')}</button>`;
                    const editBtn = `<button type="button" class="btn btn-outline-primary" data-prod-escalas="${prod.item_id}" title="${perms.editar ? 'Editar escalas' : 'Ver escalas'}">${renderIcon('editar')}</button>`;

                    return `
                        <tr>
                            <td>
                                <div class="fw-semibold small">${escapeHtml(prod.item_nombre)}</div>
                                <div class="small text-muted erp-mono">${escapeHtml(prod.sku)} · ${escapeHtml(prod.unidad_abrev)}</div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">${pills}</div>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm" role="group">
                                    ${editBtn}
                                    ${histBtn}
                                </div>
                            </td>
                        </tr>
                    `;
                }).join('');
            }
        }

        if (lpProdSummary) {
            if (total === 0) {
                lpProdSummary.textContent = 'Mostrando 0 de 0 productos';
            } else {
                const desde = startIdx + 1;
                const hasta = Math.min(startIdx + PROD_PER_PAGE, total);
                lpProdSummary.textContent = `Mostrando ${desde}–${hasta} de ${total} productos`;
            }
        }

        if (lpProdPagination) {
            if (lastPage <= 1) {
                lpProdPagination.innerHTML = '';
            } else {
                const items = [];
                items.push(`<li class="page-item ${prodPage <= 1 ? 'disabled' : ''}"><button type="button" class="page-link" data-prod-page="${prodPage - 1}" aria-label="Anterior">‹</button></li>`);
                for (let p = 1; p <= lastPage; p += 1) {
                    if (lastPage > 7 && Math.abs(p - prodPage) > 2 && p !== 1 && p !== lastPage) {
                        if (p === prodPage - 3 || p === prodPage + 3) {
                            items.push('<li class="page-item disabled"><span class="page-link">…</span></li>');
                        }
                        continue;
                    }
                    items.push(`<li class="page-item ${p === prodPage ? 'active' : ''}"><button type="button" class="page-link" data-prod-page="${p}">${p}</button></li>`);
                }
                items.push(`<li class="page-item ${prodPage >= lastPage ? 'disabled' : ''}"><button type="button" class="page-link" data-prod-page="${prodPage + 1}" aria-label="Siguiente">›</button></li>`);
                lpProdPagination.innerHTML = items.join('');
            }
        }
    }

    function actualizarConteoListaLocal(listaId, count) {
        const lp = listasAll.find((l) => Number(l.id) === listaId);
        if (lp) {
            lp.items_count = count;
            renderSidebarListas();
        }
    }

    // --- Modal Escalas de Producto ---
    function abrirModalEscalas(itemId = 0) {
        if (!selectedListaId || !modalEsc) return;
        if (escListaId) escListaId.value = String(selectedListaId);
        if (escCantMin) escCantMin.value = '1';
        if (escPrecio) escPrecio.value = '';

        if (itemId > 0) {
            const prod = agruparProductos(listaItemsRaw).find((p) => p.item_id === itemId);
            if (!prod) return;
            escActivoItemId = itemId;
            if (escItemIdFijo) escItemIdFijo.value = String(itemId);
            if (modalEscTitle) modalEscTitle.textContent = 'Escalas de precio';
            escProdSelectGroup?.classList.add('d-none');
            escProdFijoGroup?.classList.remove('d-none');
            if (escProdFijoNombre) escProdFijoNombre.textContent = prod.item_nombre;
            if (escProdFijoMeta) escProdFijoMeta.textContent = `${prod.sku} · ${prod.unidad_abrev}`;
        } else {
            escActivoItemId = 0;
            if (escItemIdFijo) escItemIdFijo.value = '';
            if (modalEscTitle) modalEscTitle.textContent = 'Agregar producto a la lista';
            escProdSelectGroup?.classList.remove('d-none');
            escProdFijoGroup?.classList.add('d-none');
            escItemSelect?.clear(true);
        }

        renderTramosModal();
        modalEsc.show();
    }

    function renderTramosModal() {
        if (!escProdBody) return;
        if (!escActivoItemId) {
            escProdBody.innerHTML = '<tr><td colspan="3" class="text-center small text-muted py-3">Selecciona un producto para ver o agregar sus tramos.</td></tr>';
            return;
        }
        const prod = agruparProductos(listaItemsRaw).find((p) => p.item_id === escActivoItemId);
        const tramos = prod ? prod.tramos : [];
        if (tramos.length === 0) {
            escProdBody.innerHTML = '<tr><td colspan="3" class="text-center small text-muted py-3">Sin tramos configurados aún para este producto.</td></tr>';
            return;
        }

        escProdBody.innerHTML = tramos.map((t, idx) => {
            const tramoId = Number(t.id || 0);
            const cantMin = Number(t.cantidad_minima || 1);
            const rangoTxt = calcularRangoTramo(tramos, idx, false);
            const precioHtml = perms.editar
                ? `<input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" data-esc-input="${tramoId}" data-cant-min="${cantMin}" value="${Number(t.precio_unitario || 0).toFixed(2)}">`
                : `<span class="erp-mono fw-semibold text-primary">S/ ${Number(t.precio_unitario || 0).toFixed(2)}</span>`;
            const actHtml = perms.editar
                ? `<div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-success" data-save-esc="${tramoId}" data-cant-min="${cantMin}" title="Guardar precio">${renderIcon('guardar')}</button>
                    <button type="button" class="btn btn-outline-danger" data-del-esc="${tramoId}" data-cant-min="${cantMin}" title="Quitar tramo">${renderIcon('eliminar')}</button>
                   </div>`
                : '—';
            return `
                <tr>
                    <td class="erp-mono small fw-semibold text-secondary text-nowrap">${escapeHtml(rangoTxt)}</td>
                    <td class="text-end">${precioHtml}</td>
                    <td class="text-end">${actHtml}</td>
                </tr>
            `;
        }).join('');
    }

    async function guardarTramoProducto(listaId, itemId, precio, cantMin, limpiarForm = false) {
        if (!listaId || !itemId || precio <= 0 || cantMin < 0.0001) {
            mostrarToast({ mensaje: 'Selecciona un producto, cantidad mínima > 0 y precio mayor a 0.', tipo: 'advertencia' });
            return;
        }
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/item-guardar`, {
            method: 'POST',
            bodyJson: { lista_precio_id: listaId, item_id: itemId, cantidad_minima: cantMin, precio_unitario: precio },
        });
        if (!res.success) {
            await mostrarAlerta({ titulo: 'Precio no válido', texto: res.message || 'No se pudo guardar.', icono: 'warning' });
            return;
        }
        listaItemsRaw = Array.isArray(res.data?.items) ? res.data.items : [];
        actualizarConteoListaLocal(listaId, agruparProductos(listaItemsRaw).length);
        renderDetalleLista();
        renderTramosModal();
        if (limpiarForm) {
            if (escCantMin) escCantMin.value = '1';
            if (escPrecio) escPrecio.value = '';
        }
        mostrarToast({ mensaje: res.message || 'Tramo guardado.', tipo: 'exito' });
    }

    // --- Eventos Tab 1 ---
    lpSearch?.addEventListener('input', renderSidebarListas);
    lpFilterEstado?.addEventListener('change', renderSidebarListas);
    lpProductosSearch?.addEventListener('input', () => {
        prodPage = 1;
        renderDetalleLista();
    });

    lpProdPagination?.addEventListener('click', (ev) => {
        const btn = ev.target.closest('button[data-prod-page]');
        if (!btn) return;
        const p = Number(btn.dataset.prodPage || 1);
        if (p < 1) return;
        prodPage = p;
        renderDetalleLista();
    });

    lpListGroup?.addEventListener('click', async (ev) => {
        const actionBtn = ev.target.closest('button[data-lp-action]');
        if (actionBtn) {
            ev.stopPropagation();
            const action = actionBtn.dataset.lpAction;
            const id = Number(actionBtn.dataset.id || 0);
            const lp = listasAll.find((l) => Number(l.id) === id);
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
                if (chkDefault) chkDefault.checked = Number(lp.es_default || 0) === 1;
                if (modalTitle) modalTitle.textContent = `Editar Lista — ${lp.codigo}`;
                modal?.show();
                return;
            }

            if (action === 'estado') {
                const est = actionBtn.dataset.estado || 'INACTIVO';
                const res = await apiFetch(`${baseUrl}/ventas/listas-precios/estado`, { method: 'POST', bodyJson: { id, estado: est } });
                if (res.success) {
                    mostrarToast({ mensaje: res.message, tipo: 'exito' });
                    await cargarListas({ mantenerSeleccion: true });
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
                    await cargarListas({ mantenerSeleccion: false });
                } else {
                    await mostrarAlerta({ titulo: 'No se pudo eliminar', texto: res.message || '', icono: 'warning' });
                }
                return;
            }
        }

        const itemEl = ev.target.closest('[data-select-lp]');
        if (!itemEl) return;
        const id = Number(itemEl.dataset.selectLp || 0);
        if (!id || id === selectedListaId) return;
        selectedListaId = id;
        renderSidebarListas();
        await cargarDetalleLista(id);
    });

    lpListGroup?.addEventListener('keydown', (ev) => {
        if (ev.key !== 'Enter' && ev.key !== ' ') return;
        const itemEl = ev.target.closest('[data-select-lp]');
        if (!itemEl || ev.target.closest('button')) return;
        ev.preventDefault();
        itemEl.click();
    });

    btnNuevaLista?.addEventListener('click', () => {
        form?.reset();
        if (inputId) inputId.value = '';
        if (inputCodigo) inputCodigo.readOnly = false;
        if (codigoHelp) codigoHelp.textContent = 'Editable mientras no tenga clientes asignados.';
        if (inputNombre) inputNombre.value = '';
        if (inputDesc) inputDesc.value = '';
        if (chkDefault) chkDefault.checked = false;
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
                es_default: Boolean(chkDefault?.checked),
            },
        });
        if (!res.success) {
            await mostrarAlerta({ titulo: 'Revisa los datos', texto: res.message || 'No se pudo guardar.', icono: 'warning' });
            return;
        }
        modal?.hide();
        mostrarToast({ mensaje: res.message || 'Lista guardada.', tipo: 'exito' });
        const targetId = esEdicion ? id : Number(res.data?.id || 0);
        await cargarListas({ mantenerSeleccion: true, seleccionarId: targetId });
    });

    btnAgregarProductoLista?.addEventListener('click', () => abrirModalEscalas(0));

    lpProdTableBody?.addEventListener('click', async (ev) => {
        const btnHist = ev.target.closest('button[data-prod-hist]');
        if (btnHist) {
            await abrirHistorialPrecio({
                origen: 'LISTA',
                itemId: Number(btnHist.dataset.prodHist || 0),
                itemNombre: btnHist.dataset.itemNombre || '',
                listaId: selectedListaId,
            });
            return;
        }
        const btnEsc = ev.target.closest('button[data-prod-escalas]');
        if (btnEsc) {
            abrirModalEscalas(Number(btnEsc.dataset.prodEscalas || 0));
        }
    });

    btnAgregarTramoProducto?.addEventListener('click', async () => {
        const listaId = Number(escListaId?.value || selectedListaId || 0);
        const itemId = Number(escItemIdFijo?.value || escItemSelectEl?.value || escActivoItemId || 0);
        const cantMin = Number(escCantMin?.value || 1);
        const precio = Number(escPrecio?.value || 0);
        await guardarTramoProducto(listaId, itemId, precio, cantMin, true);
    });

    escProdBody?.addEventListener('click', async (ev) => {
        const btnSave = ev.target.closest('button[data-save-esc]');
        if (btnSave) {
            const listaId = Number(escListaId?.value || selectedListaId || 0);
            const tramoId = Number(btnSave.dataset.saveEsc || 0);
            const cantMin = Number(btnSave.dataset.cantMin || 1);
            const inp = escProdBody.querySelector(`input[data-esc-input="${tramoId}"]`);
            await guardarTramoProducto(listaId, escActivoItemId, Number(inp?.value || 0), cantMin, false);
            return;
        }
        const btnDel = ev.target.closest('button[data-del-esc]');
        if (!btnDel) return;
        const listaId = Number(escListaId?.value || selectedListaId || 0);
        const tramoId = Number(btnDel.dataset.delEsc || 0);
        const cantMin = Number(btnDel.dataset.cantMin || 1);
        const res = await apiFetch(`${baseUrl}/ventas/listas-precios/item-eliminar`, {
            method: 'POST',
            bodyJson: { id: tramoId, lista_precio_id: listaId, item_id: escActivoItemId, cantidad_minima: cantMin },
        });
        if (res.success) {
            listaItemsRaw = Array.isArray(res.data?.items) ? res.data.items : [];
            actualizarConteoListaLocal(listaId, agruparProductos(listaItemsRaw).length);
            renderDetalleLista();
            renderTramosModal();
            mostrarToast({ mensaje: res.message || 'Tramo eliminado.', tipo: 'exito' });
        }
    });

    escProdBody?.addEventListener('keydown', async (ev) => {
        if (ev.key !== 'Enter') return;
        const inp = ev.target.closest('input[data-esc-input]');
        if (!inp) return;
        ev.preventDefault();
        const listaId = Number(escListaId?.value || selectedListaId || 0);
        const cantMin = Number(inp.dataset.cantMin || 1);
        await guardarTramoProducto(listaId, escActivoItemId, Number(inp.value || 0), cantMin, false);
    });

    // --- Tab 2: Excepciones por Cliente (Maestro–Detalle) ---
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
    const excExtraClients = new Map();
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

    btnReportesLp?.addEventListener('click', (ev) => {
        ev.preventDefault();
        const qs = new URLSearchParams({ abrir: 'listas_precios' });
        const enTabExcepciones = Boolean(tabExcBtn?.classList.contains('active'));
        if (enTabExcepciones && excSelectedCliId > 0) {
            const cli = agruparClientes().find((c) => c.id === excSelectedCliId);
            qs.set('modo', 'CLIENTE');
            qs.set('tercero_id', String(excSelectedCliId));
            if (cli?.nombre) {
                qs.set('tercero_label', abreviarRazonSocial(cli.nombre) || cli.nombre);
            }
        } else if (selectedListaId > 0) {
            qs.set('lista_id', String(selectedListaId));
            const lpActiva = listasAll.find((l) => Number(l.id) === selectedListaId);
            if (lpActiva?.nombre && lpActiva.estado !== 'ACTIVO') {
                qs.set('lista_nombre', `${lpActiva.nombre} (Inactiva)`);
            }
        }
        window.location.href = `${baseUrl}/almacen/reportes?${qs.toString()}`;
    });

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
            const badgeCls = active ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border';
            const nombreCorto = abreviarRazonSocial(c.nombre) || c.nombre;
            return `
                <button type="button" class="list-group-item list-group-item-action py-2 px-2 ${active}" data-select-exc-cli="${c.id}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="text-truncate">
                            <div class="fw-semibold small text-truncate" title="${escapeHtml(c.nombre)}">${escapeHtml(nombreCorto)}</div>
                            <div class="small erp-mono text-muted">${escapeHtml(c.documento)}</div>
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
        if (excCliActivoNombre) {
            excCliActivoNombre.textContent = abreviarRazonSocial(cli.nombre) || cli.nombre;
            excCliActivoNombre.title = cli.nombre || '';
        }
        if (excCliActivoDoc) excCliActivoDoc.textContent = cli.documento;
        if (excCliActivoBadge) excCliActivoBadge.textContent = `${cli.items.length} ${cli.items.length === 1 ? 'ítem' : 'ítems'}`;

        excCurrentItemIds = cli.items.map((it) => String(it.item_id));
        if (excItemSelect) {
            refreshRemoteSelectExcluded(excItemSelect, excCurrentItemIds);
        }

        if (!excBody) return;
        if (cli.items.length === 0) {
            excBody.innerHTML = '<tr><td colspan="3" class="text-center small text-muted py-3">Este cliente aún no tiene precios especiales. Agrega uno arriba.</td></tr>';
            return;
        }
        excBody.innerHTML = cli.items.map((it) => {
            const precioHtml = perms.editar
                ? `<input type="number" step="0.01" min="0.01" class="form-control form-control-sm erp-mono text-end" data-exc-input="${Number(it.item_id)}" value="${Number(it.precio_pactado || 0).toFixed(2)}">`
                : `<span class="erp-mono fw-semibold text-primary">S/ ${Number(it.precio_pactado || 0).toFixed(2)}</span>`;
            const histBtn = `<button type="button" class="btn btn-outline-secondary" data-hist-exc="${Number(it.item_id)}" data-item-nombre="${escapeHtml(it.item_nombre)}" title="Ver historial de precios">${renderIcon('reloj')}</button>`;
            const actHtml = perms.editar
                ? `<div class="btn-group btn-group-sm">
                    ${histBtn}
                    <button type="button" class="btn btn-outline-success" data-save-exc-item="${Number(it.item_id)}" title="Guardar precio">${renderIcon('guardar')}</button>
                    <button type="button" class="btn btn-outline-danger" data-del-exc-item="${Number(it.item_id)}" title="Quitar excepción">${renderIcon('eliminar')}</button>
                   </div>`
                : `<div class="btn-group btn-group-sm">${histBtn}</div>`;
            return `
                <tr>
                    <td>
                        <div class="fw-semibold small">${escapeHtml(it.item_nombre)}</div>
                        <div class="small text-muted erp-mono">${escapeHtml(it.sku)} · ${escapeHtml(it.unidad_abrev)}</div>
                    </td>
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

    tabListasBtn?.addEventListener('shown.bs.tab', () => {
        btnNuevaLista?.classList.remove('d-none');
    });

    tabExcBtn?.addEventListener('shown.bs.tab', () => {
        btnNuevaLista?.classList.add('d-none');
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
        const btnHist = ev.target.closest('button[data-hist-exc]');
        if (btnHist) {
            await abrirHistorialPrecio({
                origen: 'CLIENTE',
                itemId: Number(btnHist.dataset.histExc || 0),
                itemNombre: btnHist.dataset.itemNombre || '',
                terceroId: excSelectedCliId,
            });
            return;
        }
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

    cargarListas({ mantenerSeleccion: false });
}
