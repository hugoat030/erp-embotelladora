/**
 * Módulo Almacén — Catálogo de Ítems, Conversiones y Categorías.
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial, formatDateUi, formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect, createSearchSelect, replaceSelectOptions } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';

const rootEl = document.getElementById('erpItemsApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const undPerms = parseJsonSafe(rootEl.dataset.unidadesPermissions, {});
    let unidadesActivas = parseJsonSafe(rootEl.dataset.unidades, []);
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
    const filterComportamiento = document.getElementById('itemsFilterComportamiento');
    const filterEstado = document.getElementById('itemsFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosItems');
    const btnNuevo = document.getElementById('btnNuevoItem');
    const btnCategorias = document.getElementById('btnGestionarCategorias');
    const btnUnidades = document.getElementById('btnGestionarUnidades');

    const modalEl = document.getElementById('modalItem');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formItem');
    const modalTitle = document.getElementById('modalItemTitleText');
    const btnGuardar = document.getElementById('btnGuardarItem');
    const inputSku = document.getElementById('item_sku');
    const selectTipo = document.getElementById('item_tipo_item');
    const tipoHelpEl = document.getElementById('item_tipo_item_help');
    const selectUnidadBase = document.getElementById('item_unidad_base_id');
    const selectCategoriaModal = document.getElementById('item_categoria_id');
    const lblUnidadBaseConv = document.getElementById('lblUnidadBaseConv');
    const convBody = document.getElementById('itemConversionesBody');
    const btnAgregarConv = document.getElementById('btnAgregarConversion');
    const itemModalTabs = document.getElementById('itemModalTabs');
    const btnTabItemDatos = document.getElementById('btnTabItemDatos');
    const btnTabItemHistorial = document.getElementById('btnTabItemHistorial');
    const itemHistTotalCount = document.getElementById('itemHistTotalCount');
    const itemHistUltimoCosto = document.getElementById('itemHistUltimoCosto');
    const itemHistMejorCosto = document.getElementById('itemHistMejorCosto');
    const itemHistMejorProv = document.getElementById('itemHistMejorProv');
    const itemHistState = document.getElementById('itemHistState');
    const itemHistTableWrap = document.getElementById('itemHistTableWrap');
    const itemHistThMillar = document.getElementById('itemHistThMillar');
    const itemHistTableBody = document.getElementById('itemHistTableBody');
    let convSeq = 0;
    let histCargadoParaItemId = 0;
    let histCargandoParaItemId = 0;
    let modoSoloLectura = false;

    // Modal Categorías
    const modalCatEl = document.getElementById('modalCategorias');
    const modalCat = modalCatEl ? new window.bootstrap.Modal(modalCatEl) : null;
    const formCat = document.getElementById('formCategoria');
    const catBody = document.getElementById('categoriasTableBody');
    const catFormTitle = document.getElementById('catFormTitle');
    const btnCancelarEditCat = document.getElementById('btnCancelarEditCat');
    const catCache = new Map();

    // Modal Unidades de Medida
    const modalUndEl = document.getElementById('modalUnidades');
    const modalUnd = modalUndEl ? new window.bootstrap.Modal(modalUndEl) : null;
    const formUnd = document.getElementById('formUnidadModal');
    const undBody = document.getElementById('unidadesModalTableBody');
    const undFormTitle = document.getElementById('undFormTitle');
    const undCodigoHelp = document.getElementById('undCodigoHelp');
    const btnCancelarEditUnd = document.getElementById('btnCancelarEditUnd');
    const undSearchInput = document.getElementById('undModalSearch');
    const undFilterEstado = document.getElementById('undModalFilterEstado');
    const undCache = new Map();

    const BADGE_MAP = Object.freeze({
        success: 'erp-badge-success',
        warning: 'erp-badge-warning',
        danger: 'erp-badge-danger',
        info: 'erp-badge-info',
        secondary: 'bg-light text-secondary border',
    });

    const TIPO_ITEM_HELP = Object.freeze({
        MATERIA_PRIMA: 'Ingredientes que van dentro de la bebida (azúcar, esencias, CO₂, preservantes).',
        MATERIAL_EMPAQUE: 'Botellas PET, tapas, etiquetas, bolsas termocontraíbles y precintos.',
        SEMIELABORADO: 'Botellas sopladas o producto intermedio antes del empaquetado final.',
        PRODUCTO_TERMINADO: 'Paquetes o recargas listos para la venta.',
        ENVASE_RETORNABLE: 'Bidones de 20L u otros envases que retornan de clientes.',
        INSUMO_GENERAL: 'Artículos de limpieza, mantenimiento o apoyo de planta (detergente, lubricantes, cinta).',
        MERCADERIA: 'Productos comprados para reventa directa sin transformación.',
        SERVICIO: 'Servicios externos o maquila sin control de stock físico.',
    });

    let isDirty = false;
    let undSearchTimer = null;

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

    function refrescarSelectoresUnidades(listaActivas) {
        unidadesActivas = Array.isArray(listaActivas) ? listaActivas : [];
        if (selectUnidadBase) {
            const prevVal = selectUnidadBase.value;
            selectUnidadBase.innerHTML = '<option value="">Selecciona unidad...</option>' + unidadesActivas.map((u) => {
                const txt = `${u.nombre} (${u.codigo} / ${u.codigo_sunat})`;
                return `<option value="${Number(u.id)}" data-abrev="${escapeHtml(u.abreviatura)}">${escapeHtml(txt)}</option>`;
            }).join('');
            if (prevVal && unidadesActivas.some((u) => String(u.id) === String(prevVal))) {
                selectUnidadBase.value = prevVal;
            }
            actualizarLabelUnidadBase();
        }
    }

    function resetSwitchesItem() {
        [
            'item_controla_stock',
            'item_controla_lote',
            'item_es_envase_retornable',
            'item_es_producido',
            'item_es_comprable',
            'item_es_vendible',
        ].forEach((id) => {
            const chk = document.getElementById(id);
            if (chk) {
                chk.checked = false;
                chk.disabled = false;
            }
        });
    }

    function actualizarAyudaTipoItem() {
        if (!tipoHelpEl) return;
        const tipo = selectTipo?.value ?? '';
        tipoHelpEl.textContent = TIPO_ITEM_HELP[tipo] ?? '';
    }

    function sincronizarSwitchesPorTipo({ aplicarSugeridos = false } = {}) {
        const tipo = selectTipo?.value ?? '';
        const chkStock = document.getElementById('item_controla_stock');
        const chkLote = document.getElementById('item_controla_lote');
        const chkRet = document.getElementById('item_es_envase_retornable');
        const chkProd = document.getElementById('item_es_producido');
        const chkComp = document.getElementById('item_es_comprable');
        const chkVend = document.getElementById('item_es_vendible');

        actualizarAyudaTipoItem();

        if (tipo === 'SERVICIO') {
            if (chkStock) { chkStock.checked = false; chkStock.disabled = true; }
            if (chkLote) { chkLote.checked = false; chkLote.disabled = true; }
            if (chkRet) { chkRet.checked = false; chkRet.disabled = true; }
            if (aplicarSugeridos) {
                if (chkProd) chkProd.checked = false;
                if (chkComp) chkComp.checked = false;
                if (chkVend) chkVend.checked = true;
            }
            return;
        }

        if (chkStock) chkStock.disabled = tipo === 'ENVASE_RETORNABLE';
        if (chkLote) chkLote.disabled = false;
        if (chkRet) chkRet.disabled = tipo === 'ENVASE_RETORNABLE';

        if (tipo === 'ENVASE_RETORNABLE') {
            if (chkStock) chkStock.checked = true;
            if (chkRet) chkRet.checked = true;
            if (aplicarSugeridos) {
                if (chkProd) chkProd.checked = false;
                if (chkComp) chkComp.checked = true;
                if (chkVend) chkVend.checked = false;
            }
            return;
        }

        if (aplicarSugeridos) {
            if (chkRet) chkRet.checked = false;
            if (tipo === 'MATERIAL_EMPAQUE' || tipo === 'MATERIA_PRIMA' || tipo === 'INSUMO_GENERAL') {
                if (chkStock) chkStock.checked = true;
                if (chkComp) chkComp.checked = true;
                if (chkProd) chkProd.checked = false;
                if (chkVend) chkVend.checked = false;
            } else if (tipo === 'SEMIELABORADO') {
                if (chkStock) chkStock.checked = true;
                if (chkProd) chkProd.checked = true;
                if (chkComp) chkComp.checked = false;
                if (chkVend) chkVend.checked = false;
            } else if (tipo === 'PRODUCTO_TERMINADO') {
                if (chkStock) chkStock.checked = true;
                if (chkProd) chkProd.checked = true;
                if (chkVend) chkVend.checked = true;
                if (chkComp) chkComp.checked = false;
            } else if (tipo === 'MERCADERIA') {
                if (chkStock) chkStock.checked = true;
                if (chkComp) chkComp.checked = true;
                if (chkVend) chkVend.checked = true;
                if (chkProd) chkProd.checked = false;
            }
        }
    }

    function limpiarInstanciasConversiones() {
        convBody?.querySelectorAll('[data-conv-field="tercero_id"]').forEach((sel) => {
            sel.tomselect?.destroy();
        });
    }

    function renderEmptyConvRow() {
        limpiarInstanciasConversiones();
        convBody.innerHTML = `
            <tr id="itemConversionesEmpty">
                <td colspan="5" class="text-center small text-muted py-2">
                    Sin presentaciones adicionales. Este ítem operará con su unidad base.
                </td>
            </tr>
        `;
    }

    function obtenerLabelUnidadBaseActual() {
        const opt = selectUnidadBase?.selectedOptions?.[0];
        return opt?.dataset?.abrev || 'und base';
    }

    function agregarFilaConversion(data = {}) {
        const emptyRow = document.getElementById('itemConversionesEmpty');
        if (emptyRow) emptyRow.remove();

        const seq = ++convSeq;
        const convId = Number(data.id || 0);
        const enUso = Boolean(data.en_uso) || Number(data.referencias_count || 0) > 0;
        const refsCount = Number(data.referencias_count || 0);
        const abrevBase = obtenerLabelUnidadBaseActual();

        const optionsHtml = [
            '<option value="">Seleccionar...</option>',
            ...unidadesActivas.map((u) => {
                const selected = Number(data.unidad_id) === Number(u.id) ? 'selected' : '';
                return `<option value="${u.id}" ${selected}>${escapeHtml(u.nombre)} (${escapeHtml(u.codigo)})</option>`;
            }),
        ].join('');

        const tr = document.createElement('tr');
        tr.dataset.convRow = 'true';
        if (convId > 0) tr.dataset.convId = String(convId);
        if (enUso) {
            tr.dataset.enUso = '1';
            tr.dataset.refsCount = String(refsCount);
        }

        tr.innerHTML = `
            <td data-conv-col="unidad" data-label="Unidad alterna">
                <select class="form-select form-select-sm" data-conv-field="unidad_id" required>${optionsHtml}</select>
            </td>
            <td data-conv-col="factor" data-label="Equivale a (${escapeHtml(abrevBase)})">
                <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end"
                       data-conv-field="factor_conversion" value="${escapeHtml(data.factor_conversion ?? '')}" placeholder="Ej. 5200" required>
            </td>
            <td data-conv-col="proveedor" data-label="Proveedor (opcional)">
                <select class="form-select form-select-sm" data-conv-field="tercero_id" id="item_conv_prov_${seq}"></select>
            </td>
            <td data-conv-col="etiqueta" data-label="Alias / Presentación comercial">
                <input type="text" maxlength="120" class="form-control form-control-sm text-uppercase"
                       data-conv-field="etiqueta" value="${escapeHtml(data.etiqueta ?? '')}" placeholder="Ej. TAPA FENIX - CAJA X 5200">
            </td>
            <td class="text-end" data-conv-col="remove">
                <button type="button" class="btn btn-sm ${enUso ? 'btn-outline-warning' : 'btn-outline-danger'}" data-remove-conv="true"
                        title="${enUso ? 'Desactivar presentación (tiene historial)' : 'Quitar presentación'}"
                        aria-label="Quitar presentación">
                    ${renderIcon('eliminar')}
                </button>
            </td>
        `;
        convBody.appendChild(tr);

        const selProv = tr.querySelector('[data-conv-field="tercero_id"]');
        const tsProv = createRemoteSelect(selProv, {
            endpoint: `${baseUrl}/directorio/terceros/buscar?rol=PROVEEDOR`,
            placeholder: 'General (todos)...',
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            onChange: () => { isDirty = true; },
        });

        if (tsProv && Number(data.tercero_id || 0) > 0 && data.tercero_nombre) {
            const optProv = {
                value: String(data.tercero_id),
                label: String(data.tercero_nombre),
                sublabel: String(data.tercero_documento || ''),
            };
            tsProv.addOption(optProv);
            tsProv.setValue(String(data.tercero_id), true);
        }

        if (modoSoloLectura) {
            tr.querySelectorAll('input, select, button').forEach((el) => { el.disabled = true; });
            tsProv?.disable();
        }

        return tr;
    }

    function leerConversiones() {
        const rows = convBody.querySelectorAll('tr[data-conv-row="true"]');
        return Array.from(rows).map((tr) => ({
            id: Number(tr.dataset.convId || 0) || null,
            tercero_id: Number(tr.querySelector('[data-conv-field="tercero_id"]')?.value || 0) || null,
            unidad_id: Number(tr.querySelector('[data-conv-field="unidad_id"]')?.value || 0),
            etiqueta: (tr.querySelector('[data-conv-field="etiqueta"]')?.value ?? '').trim().toUpperCase(),
            factor_conversion: tr.querySelector('[data-conv-field="factor_conversion"]')?.value ?? '',
        }));
    }

    function formatUnitCostMoneda(val, moneda = 'PEN') {
        const n = Number(val ?? 0);
        if (!Number.isFinite(n)) return moneda === 'USD' ? 'US$ 0.0000' : 'S/ 0.0000';
        if (String(moneda).toUpperCase() === 'USD') {
            return `US$ ${n.toLocaleString('en-US', { minimumFractionDigits: 4, maximumFractionDigits: 4 })}`;
        }
        return formatUnitCostPen(n);
    }

    function formatMoneyMoneda2(val, moneda = 'PEN') {
        const n = Number(val ?? 0);
        if (!Number.isFinite(n)) return moneda === 'USD' ? 'US$ 0.00' : 'S/ 0.00';
        if (String(moneda).toUpperCase() === 'USD') {
            return `US$ ${n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }
        return formatMoneyPen(n);
    }

    function resetearPanelHistorial() {
        histCargadoParaItemId = 0;
        histCargandoParaItemId = 0;
        if (itemHistTotalCount) itemHistTotalCount.textContent = '—';
        if (itemHistUltimoCosto) itemHistUltimoCosto.textContent = '—';
        if (itemHistMejorCosto) itemHistMejorCosto.textContent = '—';
        if (itemHistMejorProv) itemHistMejorProv.textContent = '';
        if (itemHistTableBody) itemHistTableBody.innerHTML = '';
        itemHistTableWrap?.classList.add('d-none');
        itemHistThMillar?.classList.add('d-none');
        if (itemHistState) {
            itemHistState.className = 'text-center small text-secondary py-4';
            itemHistState.textContent = 'Selecciona la pestaña para consultar el historial comparativo de proveedores.';
            itemHistState.classList.remove('d-none');
        }
    }

    function activarTabItem(tabBtn) {
        if (!tabBtn || !window.bootstrap?.Tab) return;
        window.bootstrap.Tab.getOrCreateInstance(tabBtn).show();
    }

    function aplicarModoSoloLecturaModal(soloLectura) {
        modoSoloLectura = soloLectura;
        form?.querySelectorAll('#paneItemDatos input, #paneItemDatos select, #paneItemDatos textarea, #btnAgregarConversion').forEach((ctrl) => {
            if (ctrl.id === 'item_id') return;
            ctrl.disabled = soloLectura;
            if (ctrl.tomselect) {
                if (soloLectura) ctrl.tomselect.disable();
                else ctrl.tomselect.enable();
            }
        });
        btnGuardar?.classList.toggle('d-none', soloLectura);
    }

    async function cargarHistorialComparativoItem(itemId) {
        if (!itemId || histCargadoParaItemId === itemId || histCargandoParaItemId === itemId) return;
        histCargandoParaItemId = itemId;
        if (itemHistState) {
            itemHistState.className = 'text-center small text-secondary py-4';
            itemHistState.innerHTML = `${renderIcon('cargando', 'erp-spin me-1')}Cargando historial de compras confirmadas...`;
            itemHistState.classList.remove('d-none');
        }
        itemHistTableWrap?.classList.add('d-none');

        try {
            const res = await apiFetch(`${baseUrl}/almacen/items/historial-compras?id=${itemId}`, { method: 'GET' });
            if (Number(document.getElementById('item_id')?.value || 0) !== itemId) return;
            if (!res.ok || !res.data) {
                if (itemHistState) {
                    itemHistState.className = 'text-center small text-danger py-4';
                    itemHistState.textContent = res.message || 'No se pudo cargar el historial comparativo.';
                }
                return;
            }

            histCargadoParaItemId = itemId;
            const d = res.data;
            const rows = Array.isArray(d.items) ? d.items : [];
            const resumen = d.resumen || {};
            const abrevBase = d.item?.unidad_abrev || 'UND';
            const mostrarMillar = Boolean(d.mostrar_millar);

            if (itemHistTotalCount) itemHistTotalCount.textContent = String(resumen.total_compras ?? 0);
            if (itemHistUltimoCosto) {
                itemHistUltimoCosto.textContent = resumen.ultimo_costo_pen !== null && resumen.ultimo_costo_pen !== undefined
                    ? `${formatUnitCostPen(resumen.ultimo_costo_pen)} / ${abrevBase}`
                    : '—';
            }
            if (itemHistMejorCosto) {
                itemHistMejorCosto.textContent = resumen.mejor_costo_pen !== null && resumen.mejor_costo_pen !== undefined
                    ? `${formatUnitCostPen(resumen.mejor_costo_pen)} / ${abrevBase}`
                    : '—';
            }
            if (itemHistMejorProv) {
                const provMejor = abreviarRazonSocial(resumen.mejor_proveedor || '');
                itemHistMejorProv.textContent = provMejor || '';
                itemHistMejorProv.title = resumen.mejor_proveedor || '';
            }

            if (rows.length === 0) {
                if (itemHistState) {
                    itemHistState.className = 'text-center small text-muted py-4';
                    itemHistState.textContent = 'Aún no existen compras confirmadas registradas para este ítem.';
                }
                return;
            }

            itemHistThMillar?.classList.toggle('d-none', !mostrarMillar);
            const mejorPen = resumen.mejor_costo_pen !== null && resumen.mejor_costo_pen !== undefined
                ? Number(resumen.mejor_costo_pen)
                : null;

            if (itemHistTableBody) {
                itemHistTableBody.innerHTML = rows.map((r) => {
                    const provRaw = String(r.proveedor_nombre || '');
                    const provVis = abreviarRazonSocial(provRaw) || '—';
                    const esMejor = !r.es_bonificacion && mejorPen !== null && r.costo_base_pen > 0 && Math.abs(Number(r.costo_base_pen) - mejorPen) < 0.00005;
                    const mejorTag = esMejor ? ' <span class="badge erp-badge-success ms-1">Mejor</span>' : '';
                    const precioTxt = r.es_bonificacion
                        ? '<span class="badge erp-badge-info">Bonificación</span>'
                        : `<span class="fw-semibold">${escapeHtml(formatUnitCostMoneda(r.precio_pagado, r.moneda))}</span> <span class="text-secondary">(${escapeHtml(r.modo_igv_corto)})</span>`;
                    const costoBaseTxt = r.es_bonificacion
                        ? '<span class="text-muted">—</span>'
                        : `<span class="fw-bold ${esMejor ? 'text-success' : 'text-dark'}">${escapeHtml(formatUnitCostMoneda(r.costo_unitario_base, r.moneda))}</span> <span class="text-muted">/ ${escapeHtml(abrevBase)}</span>${mejorTag}${r.moneda === 'USD' ? `<div class="text-muted">≈ ${escapeHtml(formatUnitCostPen(r.costo_base_pen))}</div>` : ''}`;
                    const millarCol = mostrarMillar
                        ? `<td class="text-end erp-mono text-nowrap">${(!r.es_bonificacion && r.costo_millar !== null) ? `<span class="fw-semibold text-primary">${escapeHtml(formatMoneyMoneda2(r.costo_millar, r.moneda))}</span> <span class="text-muted">/ millar</span>` : '<span class="text-muted">—</span>'}</td>`
                        : '';

                    return `
                        <tr>
                            <td class="text-nowrap">
                                <div class="erp-mono fw-semibold">${escapeHtml(formatDateUi(r.fecha_emision))}</div>
                                <div class="erp-mono text-secondary">${escapeHtml(r.comprobante)}</div>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark" title="${escapeHtml(provRaw)}">${escapeHtml(provVis)}</div>
                                <div class="erp-mono text-muted">${escapeHtml(r.proveedor_documento)}</div>
                            </td>
                            <td>
                                <div class="fw-medium">${escapeHtml(r.presentacion)}</div>
                                <div class="text-secondary erp-mono">Cant: ${escapeHtml(formatQty(r.cantidad))} (${escapeHtml(formatQty(r.cantidad_base))} ${escapeHtml(abrevBase)})</div>
                            </td>
                            <td class="text-end erp-mono text-nowrap">×${escapeHtml(formatQty(r.factor_conversion))}</td>
                            <td class="text-end erp-mono text-nowrap">${precioTxt}</td>
                            <td class="text-end erp-mono text-nowrap">${costoBaseTxt}</td>
                            ${millarCol}
                        </tr>
                    `;
                }).join('');
            }

            itemHistState?.classList.add('d-none');
            itemHistTableWrap?.classList.remove('d-none');
        } catch {
            if (itemHistState) {
                itemHistState.className = 'text-center small text-danger py-4';
                itemHistState.textContent = 'Error de conexión al consultar el historial de proveedores.';
            }
        } finally {
            if (histCargandoParaItemId === itemId) {
                histCargandoParaItemId = 0;
            }
        }
    }

    btnTabItemHistorial?.addEventListener('shown.bs.tab', () => {
        const currentId = Number(document.getElementById('item_id')?.value || 0);
        if (currentId > 0) {
            cargarHistorialComparativoItem(currentId);
        }
    });

    selectUnidadBase?.addEventListener('change', () => {
        actualizarLabelUnidadBase();
        const abrev = obtenerLabelUnidadBaseActual();
        convBody?.querySelectorAll('td[data-conv-col="factor"]').forEach((td) => {
            td.dataset.label = `Equivale a (${abrev})`;
        });
    });
    selectTipo?.addEventListener('change', () => sincronizarSwitchesPorTipo({ aplicarSugeridos: true }));
    btnAgregarConv?.addEventListener('click', () => {
        const nuevaTr = agregarFilaConversion();
        isDirty = true;
        if (nuevaTr) {
            nuevaTr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            nuevaTr.querySelector('[data-conv-field="unidad_id"]')?.focus();
        }
    });
    convBody?.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-remove-conv="true"]');
        if (!btn || modoSoloLectura) return;
        const tr = btn.closest('tr');
        if (!tr) return;

        if (tr.dataset.enUso === '1') {
            const ok = await confirmarAccion({
                titulo: 'Presentación con historial',
                texto: 'Esta presentación ya está referenciada en compras o recetas. Al guardar el ítem se desactivará automáticamente en lugar de eliminarse para conservar la trazabilidad histórica. ¿Deseas retirarla de las presentaciones activas?',
                textoConfirmar: 'Sí, desactivar al guardar',
                textoCancelar: 'Mantener',
                icono: 'warning',
                peligro: false,
            });
            if (!ok) return;
        }

        tr.querySelector('[data-conv-field="tercero_id"]')?.tomselect?.destroy();
        tr.remove();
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
            { name: 'comportamiento', element: filterComportamiento },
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
            if (item.tipo_item === 'SEMIELABORADO' && item.es_vendible) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('moneda')}Vendible</span>`);
            if (item.es_envase_retornable) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('envases')}Retornable</span>`);
            if (item.controla_lote) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('lote')}Lote</span>`);
            if (item.conversiones_count > 0) flags.push(`<span class="erp-alm-pill-flag">${renderIcon('conversion')}+${item.conversiones_count} und</span>`);
            if (item.peso_unitario_kg !== null && Number(item.peso_unitario_kg) > 0) {
                const pesoLimpio = Number(Number(item.peso_unitario_kg).toFixed(4));
                flags.push(`<span class="erp-alm-pill-flag erp-mono">${pesoLimpio} kg/${escapeHtml(item.unidad_abrev)}</span>`);
            }

            const stockTxt = item.controla_stock
                ? `${formatQty(item.stock_total)} <span class="text-muted small">${escapeHtml(item.unidad_abrev)}</span>`
                : '<span class="text-muted small">N/A</span>';
            const stockBajo = item.controla_stock && item.stock_minimo > 0 && item.stock_total <= item.stock_minimo;

            const btns = [];
            if (item.es_comprable) {
                btns.push(`<button type="button" class="btn btn-outline-secondary erp-alm-action-btn" data-action="comparativo" data-id="${id}" title="Historial y comparativo de proveedores">${renderIcon('proveedor')}</button>`);
            }
            if (perms.editar) {
                btns.push(`<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-action="editar" data-id="${id}" title="Editar ítem y presentaciones">${renderIcon('editar')}</button>`);
            } else if (!item.es_comprable) {
                btns.push(`<button type="button" class="btn btn-outline-secondary erp-alm-action-btn" data-action="ver" data-id="${id}" title="Ver ficha del ítem">${renderIcon('ver')}</button>`);
            }
            if (perms.estado) {
                if (activo) {
                    btns.push(`<button type="button" class="btn btn-outline-warning erp-alm-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar ítem">${renderIcon('inactivo')}</button>`);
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
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNuevo?.addEventListener('click', () => {
        aplicarModoSoloLecturaModal(false);
        form.reset();
        clearErrors();
        resetearPanelHistorial();
        itemModalTabs?.classList.add('d-none');
        activarTabItem(btnTabItemDatos);
        document.getElementById('item_id').value = '';
        if (inputSku) inputSku.readOnly = false;
        if (selectUnidadBase) selectUnidadBase.disabled = false;
        resetSwitchesItem();
        sincronizarSwitchesPorTipo({ aplicarSugeridos: true });
        renderEmptyConvRow();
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
            nombre: document.getElementById('item_nombre').value.trim().toUpperCase(),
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
            peso_unitario_kg: document.getElementById('item_peso_unitario_kg')?.value?.trim() ?? '',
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

        if (btn.dataset.action === 'editar' || btn.dataset.action === 'comparativo' || btn.dataset.action === 'ver') {
            const abrirEnComparativo = btn.dataset.action === 'comparativo';
            const soloLectura = !perms.editar || btn.dataset.action === 'ver';
            try {
                const res = await apiFetch(`${baseUrl}/almacen/items/detalle?id=${id}`, { method: 'GET' });
                if (!res.ok || !res.data?.item) {
                    mostrarToast({ mensaje: res.message || 'No se pudo cargar el detalle del ítem.', tipo: 'error' });
                    return;
                }
                const it = res.data.item;
                const convs = Array.isArray(res.data.conversiones) ? res.data.conversiones : [];

                aplicarModoSoloLecturaModal(false);
                form.reset();
                clearErrors();
                resetearPanelHistorial();

                document.getElementById('item_id').value = String(it.id);
                document.getElementById('item_sku').value = it.sku;
                document.getElementById('item_nombre').value = it.nombre;
                document.getElementById('item_descripcion').value = it.descripcion ?? '';
                document.getElementById('item_tipo_item').value = it.tipo_item;
                document.getElementById('item_categoria_id').value = it.categoria_id ? String(it.categoria_id) : '';
                document.getElementById('item_unidad_base_id').value = String(it.unidad_base_id);
                document.getElementById('item_stock_minimo').value = it.stock_minimo;
                document.getElementById('item_stock_maximo').value = it.stock_maximo ?? '';
                const pesoInp = document.getElementById('item_peso_unitario_kg');
                if (pesoInp) pesoInp.value = it.peso_unitario_kg ?? '';
                resetSwitchesItem();
                document.getElementById('item_controla_stock').checked = Boolean(it.controla_stock);
                document.getElementById('item_controla_lote').checked = Boolean(it.controla_lote);
                document.getElementById('item_es_envase_retornable').checked = Boolean(it.es_envase_retornable);
                document.getElementById('item_es_producido').checked = Boolean(it.es_producido);
                document.getElementById('item_es_comprable').checked = Boolean(it.es_comprable);
                document.getElementById('item_es_vendible').checked = Boolean(it.es_vendible);
                sincronizarSwitchesPorTipo({ aplicarSugeridos: false });
                actualizarLabelUnidadBase();

                renderEmptyConvRow();
                convs.forEach((c) => agregarFilaConversion(c));

                if (soloLectura) {
                    aplicarModoSoloLecturaModal(true);
                } else {
                    const tieneUso = Number(it.referencias_total ?? 0) > 0;
                    if (inputSku) inputSku.readOnly = tieneUso;
                    if (selectUnidadBase) selectUnidadBase.disabled = tieneUso;
                }

                const mostrarPestanas = Boolean(it.es_comprable);
                itemModalTabs?.classList.toggle('d-none', !mostrarPestanas);
                if (mostrarPestanas && abrirEnComparativo) {
                    activarTabItem(btnTabItemHistorial);
                    cargarHistorialComparativoItem(Number(it.id));
                } else {
                    activarTabItem(btnTabItemDatos);
                }

                modalTitle.textContent = soloLectura
                    ? `Ficha de ítem — ${it.sku}`
                    : `Editar ítem — ${it.sku}`;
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

    // --- Gestión integrada de Unidades de Medida (modal simplificado) ---
    function resetFormUnd() {
        if (!formUnd) return;
        formUnd.reset();
        clearErrors(formUnd);
        document.getElementById('und_id').value = '';
        const codInp = document.getElementById('und_codigo');
        if (codInp) codInp.readOnly = false;
        const sunatInp = document.getElementById('und_codigo_sunat');
        if (sunatInp) sunatInp.value = 'NIU';
        if (undFormTitle) undFormTitle.textContent = 'Nueva unidad de medida';
        if (undCodigoHelp) undCodigoHelp.textContent = 'Editable solo sin referencias ni marca de sistema.';
        btnCancelarEditUnd?.classList.add('d-none');
        formUnd.classList.toggle('d-none', !undPerms.crear);
    }

    async function sincronizarUnidadesActivasCatalogo() {
        try {
            const res = await apiFetch(`${baseUrl}/almacen/unidades/listar?estado=ACTIVO&per_page=100`, { method: 'GET' });
            if (res.ok && Array.isArray(res.data?.items)) {
                refrescarSelectoresUnidades(res.data.items);
            }
        } catch {
            // Silencioso
        }
    }

    async function cargarUnidadesModal({ syncCatalog = false } = {}) {
        if (!undBody) return;
        undBody.innerHTML = '<tr><td colspan="6" class="text-center small text-secondary py-3">Cargando unidades...</td></tr>';
        const qs = new URLSearchParams({ per_page: '100', page: '1' });
        const q = undSearchInput?.value?.trim() ?? '';
        const est = undFilterEstado?.value ?? '';
        if (q) qs.set('q', q);
        if (est) qs.set('estado', est);

        try {
            const res = await apiFetch(`${baseUrl}/almacen/unidades/listar?${qs.toString()}`, { method: 'GET' });
            const lista = Array.isArray(res.data?.items) ? res.data.items : [];
            undCache.clear();
            lista.forEach((u) => undCache.set(Number(u.id), u));

            if (syncCatalog) {
                if (!q && !est) {
                    refrescarSelectoresUnidades(lista.filter((u) => u.estado === 'ACTIVO'));
                } else {
                    await sincronizarUnidadesActivasCatalogo();
                }
            }

            if (lista.length === 0) {
                undBody.innerHTML = '<tr><td colspan="6" class="text-center small text-muted py-3">Sin unidades de medida para los filtros actuales.</td></tr>';
                return;
            }

            undBody.innerHTML = lista.map((u) => {
                const id = Number(u.id);
                const activo = u.estado === 'ACTIVO';
                const refs = Number(u.referencias_total ?? 0);
                const badgeSistema = u.es_sistema
                    ? ' <span class="badge erp-badge-info ms-1">Sistema</span>'
                    : '';
                const badgeDec = u.permite_decimales
                    ? '<span class="badge erp-badge-info">Sí</span>'
                    : '<span class="badge bg-light text-secondary border">No</span>';
                const badgeEstado = activo
                    ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                    : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;

                const btns = [];
                if (undPerms.editar) {
                    btns.push(`<button type="button" class="btn btn-outline-primary erp-alm-action-btn" data-und-action="editar" data-id="${id}" title="Editar unidad">${renderIcon('editar')}</button>`);
                }
                if (undPerms.estado && !u.es_sistema) {
                    if (activo) {
                        btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-und-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar unidad">${renderIcon('inactivo')}</button>`);
                    } else {
                        btns.push(`<button type="button" class="btn btn-outline-success erp-alm-action-btn" data-und-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar unidad">${renderIcon('activo')}</button>`);
                    }
                }
                if (undPerms.eliminar && !u.es_sistema && refs === 0) {
                    btns.push(`<button type="button" class="btn btn-outline-danger erp-alm-action-btn" data-und-action="eliminar" data-id="${id}" title="Eliminar unidad sin referencias">${renderIcon('eliminar')}</button>`);
                }

                return `
                    <tr>
                        <td class="text-nowrap">
                            <span class="erp-mono fw-semibold text-primary">${escapeHtml(u.codigo)}</span>
                            <span class="badge bg-light text-dark border erp-mono ms-1">${escapeHtml(u.codigo_sunat)}</span>
                            ${badgeSistema}
                        </td>
                        <td>
                            <span class="fw-semibold text-dark small">${escapeHtml(u.nombre)}</span>
                            <span class="small erp-mono text-muted">(${escapeHtml(u.abreviatura)})</span>
                        </td>
                        <td class="text-center">${badgeDec}</td>
                        <td class="text-center erp-mono small">${refs}</td>
                        <td class="text-center">${badgeEstado}</td>
                        <td class="text-end"><div class="erp-alm-actions">${btns.join('')}</div></td>
                    </tr>
                `;
            }).join('');
        } catch {
            undBody.innerHTML = '<tr><td colspan="6" class="text-center small text-danger py-3">Error al cargar unidades de medida.</td></tr>';
        }
    }

    btnUnidades?.addEventListener('click', () => {
        resetFormUnd();
        if (undSearchInput) undSearchInput.value = '';
        if (undFilterEstado) undFilterEstado.value = '';
        modalUnd?.show();
        cargarUnidadesModal();
    });

    btnCancelarEditUnd?.addEventListener('click', resetFormUnd);

    undSearchInput?.addEventListener('input', () => {
        clearTimeout(undSearchTimer);
        undSearchTimer = setTimeout(() => cargarUnidadesModal(), 250);
    });
    undFilterEstado?.addEventListener('change', () => cargarUnidadesModal());

    formUnd?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(formUnd);
        const id = Number(document.getElementById('und_id').value || 0);
        const esEdicion = id > 0;
        const payload = {
            id,
            codigo: document.getElementById('und_codigo').value.trim().toUpperCase(),
            codigo_sunat: document.getElementById('und_codigo_sunat').value.trim().toUpperCase(),
            nombre: document.getElementById('und_nombre').value.trim(),
            abreviatura: document.getElementById('und_abreviatura').value.trim(),
            permite_decimales: document.getElementById('und_permite_decimales').checked,
        };

        try {
            const res = await apiFetch(`${baseUrl}/almacen/unidades/${esEdicion ? 'editar' : 'crear'}`, {
                method: 'POST',
                bodyJson: payload,
            });
            if (!res.ok) {
                applyErrors(res.errors, formUnd);
                mostrarToast({ mensaje: res.message || 'No se pudo guardar la unidad.', tipo: 'error' });
                return;
            }
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            resetFormUnd();
            await cargarUnidadesModal({ syncCatalog: true });
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la unidad.', tipo: 'error' });
        }
    });

    undBody?.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-und-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const u = undCache.get(id);
        if (!u) return;

        if (btn.dataset.undAction === 'editar') {
            if (!formUnd) return;
            formUnd.classList.remove('d-none');
            clearErrors(formUnd);
            document.getElementById('und_id').value = String(u.id);
            const codInp = document.getElementById('und_codigo');
            codInp.value = u.codigo;
            document.getElementById('und_codigo_sunat').value = u.codigo_sunat;
            document.getElementById('und_nombre').value = u.nombre;
            document.getElementById('und_abreviatura').value = u.abreviatura;
            document.getElementById('und_permite_decimales').checked = Boolean(u.permite_decimales);

            const bloqueado = Boolean(u.es_sistema) || Number(u.referencias_total ?? 0) > 0;
            codInp.readOnly = bloqueado;
            if (undCodigoHelp) {
                undCodigoHelp.textContent = u.es_sistema
                    ? 'Código bloqueado: unidad base del sistema.'
                    : (Number(u.referencias_total ?? 0) > 0
                        ? `Código bloqueado: tiene ${u.referencias_total} referencia(s).`
                        : 'Editable solo sin referencias ni marca de sistema.');
            }
            if (undFormTitle) undFormTitle.textContent = `Editando unidad — ${u.codigo}`;
            btnCancelarEditUnd?.classList.remove('d-none');
            document.getElementById('und_nombre')?.focus();
            return;
        }

        if (btn.dataset.undAction === 'estado') {
            const next = btn.dataset.next;
            const desactivar = next === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar unidad?' : '¿Activar unidad?',
                texto: `${desactivar ? 'Se desactivará' : 'Se activará'} "${u.nombre}" (${u.codigo}).`,
                textoConfirmar: desactivar ? 'Sí, desactivar' : 'Sí, activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/unidades/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: next },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await cargarUnidadesModal({ syncCatalog: true });
            } catch {
                mostrarToast({ mensaje: 'Error de conexión.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.undAction === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: '¿Eliminar unidad de medida?',
                texto: `Se retirará "${u.nombre}" (${u.codigo}) mediante borrado lógico auditable.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;

            try {
                const res = await apiFetch(`${baseUrl}/almacen/unidades/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    await mostrarAlerta({ titulo: 'Acción no permitida', texto: res.message, icono: 'warning' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await cargarUnidadesModal({ syncCatalog: true });
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}