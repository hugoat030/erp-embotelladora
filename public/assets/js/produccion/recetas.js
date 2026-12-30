/**
 * Módulo Producción — Catálogo de Recetas (BOM), Versionado y Simulador de Explosión.
 */
import { apiFetch } from '../core/api.js';
import { formatMoneyPen, formatQty, formatUnitCostPen } from '../core/formatters.js';
import { trackUnsavedChanges } from '../core/forms.js';
import { renderIcon } from '../core/icons.js';
import { createRemoteSelect } from '../core/select.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarToast } from '../core/ui.js';
import { createProduccionIAController } from './produccion_ia.js';

const appEl = document.getElementById('erpRecetasApp');
if (appEl) {
    initRecetasApp(appEl);
}

function initRecetasApp(root) {
    const permisos = JSON.parse(root.dataset.permissions || '{}');
    const baseUrl = document.body?.dataset?.baseUrl ?? '';

    const kpiTotal = document.getElementById('kpiRecetasTotal');
    const kpiActivas = document.getElementById('kpiRecetasActivas');
    const kpiVigentes = document.getElementById('kpiRecetasVigentes');
    const kpiSinInsumos = document.getElementById('kpiRecetasSinInsumos');

    const tbodyEl = document.getElementById('recetasTableBody');
    const stateEl = document.getElementById('recetasTableState');
    const footerEl = document.getElementById('recetasTableFooter');
    const summaryEl = document.getElementById('recetasPaginationInfo');
    const paginationEl = document.getElementById('recetasPaginationControls');
    const perPageSelect = document.getElementById('recetasPerPage');
    const searchInput = document.getElementById('recetasSearch');
    const filterEstado = document.getElementById('recetasFilterEstado');
    const filterVigente = document.getElementById('recetasFilterVigente');
    const clearFiltersBtn = document.getElementById('recetasClearFilters');

    const modalRecetaEl = document.getElementById('modalReceta');
    const modalReceta = modalRecetaEl ? new window.bootstrap.Modal(modalRecetaEl) : null;
    const formReceta = document.getElementById('formReceta');
    const modalRecetaTitulo = document.getElementById('modalRecetaTitulo');
    const recetaIdEl = document.getElementById('recetaId');
    const recetaCodigoEl = document.getElementById('recetaCodigo');
    const recetaNombreEl = document.getElementById('recetaNombre');
    const recetaEsVigenteEl = document.getElementById('recetaEsVigente');
    const recetaItemSelectEl = document.getElementById('recetaItemId');
    const recetaRendCantEl = document.getElementById('recetaRendimientoCantidad');
    const recetaRendUnidadEl = document.getElementById('recetaRendimientoUnidad');
    const recetaDescripcionEl = document.getElementById('recetaDescripcion');
    const recetaLineasBody = document.getElementById('recetaLineasBody');
    const recetaLineasResumen = document.getElementById('recetaLineasResumen');
    const recetaLineasError = document.getElementById('recetaLineasError');
    const btnGuardarReceta = document.getElementById('btnGuardarReceta');

    const modalSimEl = document.getElementById('modalSimuladorBom');
    const modalSim = modalSimEl ? new window.bootstrap.Modal(modalSimEl) : null;
    const formSim = document.getElementById('formSimuladorBom');
    const simRecetaSelectEl = document.getElementById('simRecetaId');
    const simCantidadLotesEl = document.getElementById('simCantidadLotes');
    const simAlmacenEl = document.getElementById('simAlmacenId');
    const btnCalcularSim = document.getElementById('btnCalcularSimulacion');
    const simEmpty = document.getElementById('simResultadoEmpty');
    const simPane = document.getElementById('simResultadoPane');

    let ptUnidadesCache = [];
    let lineSeq = 0;
    const lineSelects = new Map();
    let ptSelect = null;
    let simRecetaSelect = null;

    const unsaved = formReceta ? trackUnsavedChanges(formReceta) : null;

    const iaRecetaController = createProduccionIAController({
        baseUrl,
        endpoint: '/produccion/recetas/ia/extraer',
        prefix: 'recIa',
        onApplySuggestion: async (data) => {
            if (data.codigo && !recetaCodigoEl.readOnly) recetaCodigoEl.value = data.codigo;
            if (data.nombre) recetaNombreEl.value = data.nombre;
            if (data.rendimiento_cantidad) recetaRendCantEl.value = String(data.rendimiento_cantidad);
            if (data.descripcion) recetaDescripcionEl.value = data.descripcion;

            if (data.item_id && ptSelect) {
                ptSelect.addOption({
                    value: String(data.item_id),
                    label: data.item_nombre,
                    unidades: data.item_unidades || [],
                });
                ptSelect.setValue(String(data.item_id), true);
                poblarUnidadesRendimiento(data.item_unidades || []);
            }

            if (Array.isArray(data.lineas) && data.lineas.length > 0) {
                limpiarLineas();
                data.lineas.forEach((ln) => agregarLineaReceta(ln, false));
            }
        },
    });

    function destroyTomSelect(el) {
        if (el && el.tomselect) {
            el.tomselect.destroy();
        }
    }

    function setBtnBusy(btn, busy, loadingText = 'Procesando...') {
        if (!btn) return;
        if (busy) {
            if (!btn.dataset.originalHtml) {
                btn.dataset.originalHtml = btn.innerHTML;
            }
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>${escapeHtml(loadingText)}</span>`;
        } else {
            btn.disabled = false;
            if (btn.dataset.originalHtml) {
                btn.innerHTML = btn.dataset.originalHtml;
            }
        }
    }

    function limpiarErroresForm(form) {
        if (!form) return;
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
        });
    }

    function aplicarErroresForm(form, errors) {
        if (!form || !errors || typeof errors !== 'object') return;
        Object.entries(errors).forEach(([field, message]) => {
            const msg = String(message ?? '');
            const input = form.querySelector(`[name="${field}"]`);
            if (input) {
                input.classList.add('is-invalid');
            }
            const errEl = form.querySelector(`[data-error-for="${field}"]`);
            if (errEl) {
                errEl.textContent = msg;
            }
        });
    }

    function notificar(mensaje, tipo = 'info') {
        const map = { success: 'exito', warning: 'advertencia', error: 'error', info: 'info' };
        mostrarToast({ mensaje, tipo: map[tipo] ?? tipo });
    }

    const table = createServerTable({
        endpoint: `${baseUrl}/produccion/recetas/listar`,
        tbody: tbodyEl,
        tableWrapper: footerEl?.closest('.erp-table-card')?.querySelector('.table-responsive') ?? null,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn,
        extraFilters: [
            { element: filterEstado, name: 'estado' },
            { element: filterVigente, name: 'solo_vigente' },
        ],
        emptyTitle: 'Sin recetas registradas',
        emptyMessage: 'Crea tu primera receta (BOM) para definir insumos, rendimiento y mermas por lote.',
        emptyFilteredMessage: 'No se encontraron recetas con los filtros aplicados.',
        onLoaded: ({ data }) => {
            const res = data?.resumen ?? {};
            if (kpiTotal) kpiTotal.textContent = String(res.total ?? 0);
            if (kpiActivas) kpiActivas.textContent = String(res.activas ?? 0);
            if (kpiVigentes) kpiVigentes.textContent = String(res.vigentes ?? 0);
            if (kpiSinInsumos) kpiSinInsumos.textContent = String(res.sin_insumos ?? 0);
        },
        renderRow: (row) => {
            const esActiva = row.estado === 'ACTIVO';
            const estadoBadge = esActiva
                ? '<span class="badge erp-badge-success">Activa</span>'
                : '<span class="badge erp-badge-danger">Inactiva</span>';
            const vigenteBadge = row.es_vigente
                ? ' <span class="badge erp-badge-info">Vigente</span>'
                : '';
            const envaseBadge = Number(row.envases_count || 0) > 0
                ? `<div class="small text-info">${Number(row.envases_count)} env. retornable(s)</div>`
                : '';
            const sinInsumosBadge = Number(row.insumos_count || 0) === 0
                ? '<span class="badge erp-badge-warning">0</span>'
                : `<span class="fw-semibold erp-mono">${Number(row.insumos_count)}</span>`;

            const accionesMenu = [];
            if (permisos.crear) {
                accionesMenu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="clonar" data-id="${row.id}" data-codigo="${escapeHtml(row.codigo)}">${renderIcon('duplicar')} Clonar / nueva versión</button></li>`);
            }
            if (permisos.estado && esActiva && !row.es_vigente) {
                accionesMenu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-action="vigente" data-id="${row.id}" data-codigo="${escapeHtml(row.codigo)}">${renderIcon('confirmar')} Marcar vigente</button></li>`);
            }
            if (permisos.estado) {
                const labelEst = esActiva ? 'Desactivar' : 'Activar';
                const iconEst = esActiva ? 'inactivo' : 'activo';
                const clsEst = esActiva ? 'text-warning' : 'text-success';
                accionesMenu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 ${clsEst}" data-action="estado" data-id="${row.id}" data-estado="${esActiva ? 'INACTIVO' : 'ACTIVO'}" data-codigo="${escapeHtml(row.codigo)}">${renderIcon(iconEst)} ${labelEst}</button></li>`);
            }
            if (permisos.eliminar && Number(row.referencias_total || 0) === 0) {
                accionesMenu.push('<li><hr class="dropdown-divider"></li>');
                accionesMenu.push(`<li><button type="button" class="dropdown-item d-flex align-items-center gap-2 text-danger" data-action="eliminar" data-id="${row.id}" data-codigo="${escapeHtml(row.codigo)}">${renderIcon('eliminar')} Eliminar</button></li>`);
            }

            return `
                <tr data-row-id="${row.id}">
                    <td class="erp-mono fw-semibold">${escapeHtml(row.codigo)}</td>
                    <td>
                        <div class="fw-semibold">${escapeHtml(row.nombre)}</div>
                        <div class="small text-secondary">${escapeHtml(row.item_nombre)}</div>
                    </td>
                    <td class="text-center">
                        <span class="erp-mono fw-semibold">v${row.version}</span>${vigenteBadge}
                    </td>
                    <td class="text-end erp-mono">
                        ${formatQty(row.rendimiento_cantidad, 2)} ${escapeHtml(row.rendimiento_unidad_abrev)}
                    </td>
                    <td class="text-center">
                        ${sinInsumosBadge}
                        ${envaseBadge}
                    </td>
                    <td class="text-center">${estadoBadge}</td>
                    <td class="text-end">
                        <div class="d-inline-flex align-items-center gap-1">
                            ${permisos.simular ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-action="simular" data-id="${row.id}" data-label="${escapeHtml(`${row.codigo} — ${row.item_nombre} (v${row.version})`)}" title="Simular explosión">${renderIcon('simulador')}</button>` : ''}
                            ${permisos.editar ? `<button type="button" class="btn btn-sm btn-outline-primary" data-action="editar" data-id="${row.id}" title="Editar">${renderIcon('editar')}</button>` : ''}
                            ${accionesMenu.length > 0 ? `
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Más acciones">
                                        ${renderIcon('mas_acciones')}
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">${accionesMenu.join('')}</ul>
                                </div>
                            ` : ''}
                        </div>
                    </td>
                </tr>
            `;
        },
    });

    function initProductoTerminadoSelect() {
        destroyTomSelect(recetaItemSelectEl);
        ptSelect = createRemoteSelect(recetaItemSelectEl, {
            endpoint: `${baseUrl}/almacen/items/buscar`,
            wrapperClass: 'erp-ts-modal-single',
            dropdownParent: 'body',
            placeholder: 'Buscar producto...',
            onChange: () => {
                const val = ptSelect?.getValue();
                const opt = val ? ptSelect.options[val] : null;
                poblarUnidadesRendimiento(opt?.unidades || []);
            },
        });
    }

    function poblarUnidadesRendimiento(unidades, selectedUnidadId = null, selectedItemUnidadId = null) {
        ptUnidadesCache = Array.isArray(unidades) ? unidades : [];
        recetaRendUnidadEl.innerHTML = '<option value="">Selecciona...</option>';
        ptUnidadesCache.forEach((u) => {
            const opt = document.createElement('option');
            opt.value = u.item_unidad_id ? `iu:${u.item_unidad_id}` : `u:${u.unidad_id}`;
            const label = u.etiqueta ? `${u.nombre} (${u.etiqueta} × ${u.factor_conversion})` : u.nombre;
            opt.textContent = label;
            opt.dataset.unidadId = String(u.unidad_id);
            opt.dataset.itemUnidadId = u.item_unidad_id ? String(u.item_unidad_id) : '';
            if (selectedItemUnidadId && u.item_unidad_id === Number(selectedItemUnidadId)) {
                opt.selected = true;
            } else if (!selectedItemUnidadId && selectedUnidadId && u.es_base && u.unidad_id === Number(selectedUnidadId)) {
                opt.selected = true;
            } else if (!selectedUnidadId && u.es_base) {
                opt.selected = true;
            }
            recetaRendUnidadEl.appendChild(opt);
        });
    }

    function agregarLineaReceta(data = null, focusNew = false) {
        const key = `ln_${++lineSeq}`;
        const tr = document.createElement('tr');
        tr.dataset.lineKey = key;
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm js-ln-item" data-line-key="${key}">
                    <option value="">Buscar insumo...</option>
                </select>
                <div class="small text-info mt-1 d-none js-ln-envase-tag">Envase retornable (sin merma)</div>
            </td>
            <td>
                <select class="form-select form-select-sm js-ln-unidad">
                    <option value="">—</option>
                </select>
            </td>
            <td>
                <input type="number" class="form-control form-control-sm erp-mono text-end js-ln-cant" step="0.0001" min="0.0001" placeholder="0" value="${data?.cantidad_requerida ?? ''}">
            </td>
            <td>
                <input type="number" class="form-control form-control-sm erp-mono text-end js-ln-merma" step="0.01" min="0" max="100" value="${data?.porcentaje_merma ?? 0}" onfocus="this.select()">
            </td>
            <td>
                <input type="text" class="form-control form-control-sm js-ln-notas" maxlength="255" placeholder="Opcional" value="${escapeHtml(data?.notas ?? '')}">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger js-ln-remove" title="Quitar línea">${renderIcon('eliminar')}</button>
            </td>
        `;
        recetaLineasBody.appendChild(tr);

        const itemSelEl = tr.querySelector('.js-ln-item');
        const unidadSelEl = tr.querySelector('.js-ln-unidad');
        const mermaEl = tr.querySelector('.js-ln-merma');
        const envaseTag = tr.querySelector('.js-ln-envase-tag');

        const llenarUnidades = (unidades, selUnidadId = null, selItemUnidadId = null) => {
            unidadSelEl.innerHTML = '<option value="">—</option>';
            (unidades || []).forEach((u) => {
                const opt = document.createElement('option');
                opt.value = u.item_unidad_id ? `iu:${u.item_unidad_id}` : `u:${u.unidad_id}`;
                opt.textContent = u.etiqueta ? `${u.abreviatura} (${u.etiqueta})` : u.abreviatura;
                opt.dataset.unidadId = String(u.unidad_id);
                opt.dataset.itemUnidadId = u.item_unidad_id ? String(u.item_unidad_id) : '';
                if (selItemUnidadId && u.item_unidad_id === Number(selItemUnidadId)) {
                    opt.selected = true;
                } else if (!selItemUnidadId && selUnidadId && u.es_base && u.unidad_id === Number(selUnidadId)) {
                    opt.selected = true;
                } else if (!selUnidadId && u.es_base) {
                    opt.selected = true;
                }
                unidadSelEl.appendChild(opt);
            });
        };

        const aplicarFlagEnvase = (esEnvase) => {
            if (esEnvase) {
                envaseTag.classList.remove('d-none');
                mermaEl.value = '0';
                mermaEl.readOnly = true;
            } else {
                envaseTag.classList.add('d-none');
                mermaEl.readOnly = false;
            }
        };

        const ts = createRemoteSelect(itemSelEl, {
            endpoint: `${baseUrl}/almacen/items/buscar`,
            wrapperClass: 'erp-ts-modal-sm',
            dropdownParent: 'body',
            placeholder: 'Buscar insumo...',
            getExcludedValues: () => {
                const excl = [];
                const ptVal = ptSelect?.getValue();
                if (ptVal) excl.push(String(ptVal));
                lineSelects.forEach((ref, otherKey) => {
                    if (otherKey !== key) {
                        const v = ref?.ts?.getValue();
                        if (v) excl.push(String(v));
                    }
                });
                return excl;
            },
            onChange: () => {
                const val = ts?.getValue();
                const opt = val ? ts.options[val] : null;
                llenarUnidades(opt?.unidades || []);
                aplicarFlagEnvase(Boolean(opt?.es_envase_retornable));
            },
        });
        lineSelects.set(key, { ts, el: itemSelEl });

        if (data?.item_id && ts) {
            ts.addOption({
                value: String(data.item_id),
                label: data.item_nombre,
                es_envase_retornable: Boolean(data.es_envase_retornable),
                unidades: data.unidades || [],
            });
            ts.setValue(String(data.item_id), true);
            llenarUnidades(data.unidades || [], data.unidad_id, data.item_unidad_id);
            aplicarFlagEnvase(Boolean(data.es_envase_retornable));
        }

        tr.querySelector('.js-ln-remove').addEventListener('click', () => {
            const ref = lineSelects.get(key);
            if (ref) {
                destroyTomSelect(ref.el);
                lineSelects.delete(key);
            }
            tr.remove();
            actualizarResumenLineas();
        });

        actualizarResumenLineas();
        if (focusNew) {
            tr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            ts?.focus?.();
        }
    }

    function limpiarLineas() {
        lineSelects.forEach((ref) => destroyTomSelect(ref.el));
        lineSelects.clear();
        recetaLineasBody.innerHTML = '';
        actualizarResumenLineas();
    }

    function actualizarResumenLineas() {
        const count = recetaLineasBody.querySelectorAll('tr').length;
        recetaLineasResumen.textContent = `${count} ${count === 1 ? 'línea' : 'líneas'}`;
    }

    function abrirNuevaReceta() {
        if (!modalReceta) return;
        limpiarErroresForm(formReceta);
        recetaLineasError.textContent = '';
        formReceta.reset();
        recetaIdEl.value = '';
        iaRecetaController.setVisible(true);
        iaRecetaController.reset();
        recetaCodigoEl.readOnly = false;
        recetaEsVigenteEl.checked = true;
        modalRecetaTitulo.textContent = 'Nueva receta BOM';
        initProductoTerminadoSelect();
        poblarUnidadesRendimiento([]);
        limpiarLineas();
        agregarLineaReceta(null, false);
        unsaved?.reset?.();
        modalReceta.show();
    }

    async function abrirEditarReceta(id) {
        if (!modalReceta) return;
        limpiarErroresForm(formReceta);
        recetaLineasError.textContent = '';
        const res = await apiFetch(`${baseUrl}/produccion/recetas/detalle?id=${encodeURIComponent(id)}`);
        if (!res?.success) {
            notificar(res?.message || 'No se pudo cargar la receta.', 'error');
            return;
        }
        const r = res.data.receta;
        const lineas = res.data.lineas || [];

        recetaIdEl.value = String(r.id);
        iaRecetaController.setVisible(false);
        iaRecetaController.reset();
        recetaCodigoEl.value = r.codigo;
        recetaCodigoEl.readOnly = Number(r.referencias_total || 0) > 0;
        recetaNombreEl.value = r.nombre;
        recetaEsVigenteEl.checked = Boolean(r.es_vigente);
        recetaRendCantEl.value = String(r.rendimiento_cantidad);
        recetaDescripcionEl.value = r.descripcion || '';
        modalRecetaTitulo.textContent = `Editar receta ${r.codigo} (v${r.version})`;

        initProductoTerminadoSelect();
        if (ptSelect) {
            ptSelect.addOption({
                value: String(r.item_id),
                label: r.item_nombre,
                unidades: r.item_unidades || [],
            });
            ptSelect.setValue(String(r.item_id), true);
        }
        poblarUnidadesRendimiento(r.item_unidades || [], r.rendimiento_unidad_id, r.rendimiento_item_unidad_id);

        limpiarLineas();
        if (lineas.length > 0) {
            lineas.forEach((ln) => agregarLineaReceta(ln, false));
        } else {
            agregarLineaReceta(null, false);
        }

        unsaved?.reset?.();
        modalReceta.show();
    }

    function leerLineasFormulario() {
        const rows = [];
        recetaLineasBody.querySelectorAll('tr').forEach((tr) => {
            const key = tr.dataset.lineKey;
            const ref = lineSelects.get(key);
            const itemId = Number(ref?.ts?.getValue() || 0);
            const uOpt = tr.querySelector('.js-ln-unidad')?.selectedOptions?.[0];
            const unidadId = Number(uOpt?.dataset?.unidadId || 0);
            const itemUnidadId = uOpt?.dataset?.itemUnidadId ? Number(uOpt.dataset.itemUnidadId) : null;
            const cant = tr.querySelector('.js-ln-cant')?.value ?? '';
            const merma = tr.querySelector('.js-ln-merma')?.value ?? '0';
            const notas = tr.querySelector('.js-ln-notas')?.value ?? '';
            rows.push({
                item_id: itemId,
                unidad_id: unidadId,
                item_unidad_id: itemUnidadId,
                cantidad_requerida: cant,
                porcentaje_merma: merma,
                notas,
            });
        });
        return rows;
    }

    formReceta?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        limpiarErroresForm(formReceta);
        recetaLineasError.textContent = '';

        const uRendOpt = recetaRendUnidadEl.selectedOptions?.[0];
        const esEdicion = Number(recetaIdEl.value || 0) > 0;
        const payload = {
            id: esEdicion ? Number(recetaIdEl.value) : 0,
            codigo: recetaCodigoEl.value.trim(),
            nombre: recetaNombreEl.value.trim(),
            item_id: Number(ptSelect?.getValue() || 0),
            rendimiento_cantidad: recetaRendCantEl.value,
            rendimiento_unidad_id: Number(uRendOpt?.dataset?.unidadId || 0),
            rendimiento_item_unidad_id: uRendOpt?.dataset?.itemUnidadId ? Number(uRendOpt.dataset.itemUnidadId) : null,
            es_vigente: recetaEsVigenteEl.checked,
            descripcion: recetaDescripcionEl.value,
            lineas: leerLineasFormulario(),
        };

        setBtnBusy(btnGuardarReceta, true, 'Guardando...');
        const url = esEdicion ? `${baseUrl}/produccion/recetas/editar` : `${baseUrl}/produccion/recetas/crear`;
        const res = await apiFetch(url, { method: 'POST', bodyJson: payload });
        setBtnBusy(btnGuardarReceta, false);

        if (!res?.success) {
            aplicarErroresForm(formReceta, res?.errors || {});
            if (res?.errors?.lineas) {
                recetaLineasError.textContent = res.errors.lineas;
            }
            notificar(res?.message || 'Revisa los datos de la receta.', 'error');
            return;
        }

        unsaved?.markClean?.();
        modalReceta?.hide();
        notificar(res.message || 'Receta guardada.', 'success');
        table.resetToFirstPage?.({ highlightFirst: true });
    });

    function initSimuladorSelect() {
        destroyTomSelect(simRecetaSelectEl);
        simRecetaSelect = createRemoteSelect(simRecetaSelectEl, {
            endpoint: `${baseUrl}/produccion/recetas/buscar`,
            wrapperClass: 'erp-ts-modal-single',
            dropdownParent: 'body',
            placeholder: 'Buscar receta...',
        });
    }

    function abrirSimulador(recetaId = null, label = '') {
        if (!modalSim) return;
        initSimuladorSelect();
        simEmpty.classList.remove('d-none');
        simPane.classList.add('d-none');
        if (recetaId && simRecetaSelect) {
            simRecetaSelect.addOption({ value: String(recetaId), label: label || `Receta #${recetaId}` });
            simRecetaSelect.setValue(String(recetaId), true);
        }
        modalSim.show();
    }

    formSim?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const recetaId = Number(simRecetaSelect?.getValue() || 0);
        const lotes = Number(simCantidadLotesEl.value || 0);
        const almacenId = Number(simAlmacenEl.value || 0);

        if (!recetaId || lotes <= 0) {
            notificar('Selecciona una receta e ingresa una cantidad de lotes mayor a 0.', 'warning');
            return;
        }

        setBtnBusy(btnCalcularSim, true, 'Calculando...');
        const res = await apiFetch(`${baseUrl}/produccion/recetas/simular`, {
            method: 'POST',
            bodyJson: { receta_id: recetaId, cantidad_lotes: lotes, almacen_id: almacenId },
        });
        setBtnBusy(btnCalcularSim, false);

        if (!res?.success) {
            notificar(res?.message || 'No se pudo simular la receta.', 'error');
            return;
        }

        const { receta, parametros, resumen, insumos_consumibles, envases_retornables } = res.data;
        document.getElementById('simProdTotal').textContent = `${formatQty(parametros.produccion_total_base, 2)} ${receta.item_unidad_base_abrev}`;
        document.getElementById('simCostoNeto').textContent = formatMoneyPen(resumen.costo_neto_insumos);
        document.getElementById('simCostoMerma').textContent = formatMoneyPen(resumen.costo_merma_estimada);
        document.getElementById('simCostoUnitPt').textContent = formatUnitCostPen(resumen.costo_unitario_pt_estimado);

        const alerta = document.getElementById('simAlertaFaltantes');
        if (resumen.tiene_faltantes) {
            alerta.classList.remove('d-none');
            alerta.textContent = 'Se detectaron faltantes de stock o de envases vacíos disponibles para la cantidad de lotes simulada.';
        } else {
            alerta.classList.add('d-none');
        }

        const insBody = document.getElementById('simInsumosBody');
        insBody.innerHTML = (insumos_consumibles || []).map((i) => `
            <tr class="${!i.suficiente ? 'table-warning' : ''}">
                <td>
                    <div class="fw-semibold">${escapeHtml(i.nombre)}</div>
                    <div class="small text-secondary erp-mono">${escapeHtml(i.sku)}</div>
                </td>
                <td class="text-end erp-mono">${formatQty(i.cantidad_neta, 4)} ${escapeHtml(i.unidad_abrev)}</td>
                <td class="text-end erp-mono">${formatQty(i.cantidad_merma, 4)} (${formatQty(i.porcentaje_merma, 2)}%)</td>
                <td class="text-end erp-mono fw-semibold">${formatQty(i.cantidad_total, 4)}</td>
                <td class="text-end erp-mono">${formatQty(i.stock_disponible, 4)}</td>
                <td class="text-end erp-mono ${i.faltante > 0 ? 'text-danger fw-bold' : 'text-success'}">${i.faltante > 0 ? formatQty(i.faltante, 4) : 'OK'}</td>
                <td class="text-end erp-mono">${formatMoneyPen(i.costo_estimado_total)}</td>
            </tr>
        `).join('');

        const envWrap = document.getElementById('simEnvasesWrap');
        const envBody = document.getElementById('simEnvasesBody');
        if ((envases_retornables || []).length > 0) {
            envWrap.classList.remove('d-none');
            envBody.innerHTML = envases_retornables.map((e) => `
                <tr class="${!e.suficiente ? 'table-warning' : ''}">
                    <td>
                        <div class="fw-semibold">${escapeHtml(e.nombre)}</div>
                        <div class="small text-secondary erp-mono">${escapeHtml(e.sku)}</div>
                    </td>
                    <td class="text-end erp-mono fw-semibold">${formatQty(e.cantidad_requerida, 2)} ${escapeHtml(e.unidad_abrev)}</td>
                    <td class="text-end erp-mono">${formatQty(e.vacios_disponibles, 2)}</td>
                    <td class="text-end erp-mono">${formatQty(e.vacios_por_lavar, 2)}</td>
                    <td class="text-end erp-mono ${e.faltante > 0 ? 'text-danger fw-bold' : 'text-success'}">${e.faltante > 0 ? formatQty(e.faltante, 2) : 'OK'}</td>
                    <td class="text-center">${e.suficiente ? '<span class="badge erp-badge-success">Disponible</span>' : '<span class="badge erp-badge-warning">Faltante</span>'}</td>
                </tr>
            `).join('');
        } else {
            envWrap.classList.add('d-none');
            envBody.innerHTML = '';
        }

        simEmpty.classList.add('d-none');
        simPane.classList.remove('d-none');
    });

    document.getElementById('btnNuevaReceta')?.addEventListener('click', abrirNuevaReceta);
    document.getElementById('btnAbrirSimuladorBom')?.addEventListener('click', () => abrirSimulador());
    document.getElementById('btnAgregarLineaReceta')?.addEventListener('click', () => agregarLineaReceta(null, true));

    tbodyEl?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id || 0);
        const codigo = btn.dataset.codigo || '';

        if (action === 'editar') {
            await abrirEditarReceta(id);
        } else if (action === 'simular') {
            abrirSimulador(id, btn.dataset.label || '');
        } else if (action === 'clonar') {
            const ok = await confirmarAccion({
                titulo: 'Clonar receta',
                texto: `Se creará una nueva versión correlativa a partir de ${codigo}.`,
                textoConfirmar: 'Clonar',
                icono: 'question',
            });
            if (!ok) return;
            const res = await apiFetch(`${baseUrl}/produccion/recetas/clonar`, {
                method: 'POST',
                bodyJson: { receta_origen_id: id, marcar_vigente: false },
            });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.resetToFirstPage?.({ highlightFirst: true });
        } else if (action === 'vigente') {
            const res = await apiFetch(`${baseUrl}/produccion/recetas/cambiar-estado`, {
                method: 'POST',
                bodyJson: { id, estado: 'ACTIVO', es_vigente: true },
            });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.reload();
        } else if (action === 'estado') {
            const nuevoEstado = btn.dataset.estado;
            const ok = await confirmarAccion({
                titulo: nuevoEstado === 'ACTIVO' ? 'Activar receta' : 'Desactivar receta',
                texto: `¿Confirmas cambiar el estado de ${codigo}?`,
                textoConfirmar: nuevoEstado === 'ACTIVO' ? 'Activar' : 'Desactivar',
                icono: 'warning',
            });
            if (!ok) return;
            const res = await apiFetch(`${baseUrl}/produccion/recetas/cambiar-estado`, {
                method: 'POST',
                bodyJson: { id, estado: nuevoEstado },
            });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.reload();
        } else if (action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: 'Eliminar receta',
                texto: `Se eliminará lógicamente la receta ${codigo}. Esta acción quedará auditada.`,
                textoConfirmar: 'Eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;
            const res = await apiFetch(`${baseUrl}/produccion/recetas/eliminar`, {
                method: 'POST',
                bodyJson: { id },
            });
            notificar(res?.message || 'Operación completada.', res?.success ? 'success' : 'error');
            if (res?.success) table.reload();
        }
    });

    table.load();
}
