/**
 * Módulo base para selectores escalables con Tom Select (local y búsqueda remota en servidor).
 * Cumple DESIGN_SYSTEM.md: usar únicamente en catálogos medianos/largos o dinámicos,
 * nunca en listas cortas fijas (2-5 opciones como estados o paginación).
 */
import { apiFetch } from './api.js';
import { abreviarRazonSocial } from './formatters.js';
import { escapeHtml } from './table.js';

/**
 * Mantiene el desplegable de Tom Select pegado a su control cuando se usa `dropdownParent: 'body'`
 * y el usuario hace scroll dentro de un modal, tabla horizontal o ventana.
 * Si el control sale del área visible de `.modal-body`, cierra el desplegable limpiamente.
 *
 * @param {any} instance
 * @param {HTMLElement} selectEl
 * @param {string|HTMLElement|null|undefined} dropdownParent
 */
function attachDropdownReposition(instance, selectEl, dropdownParent) {
    if (!instance || dropdownParent !== 'body') {
        return;
    }

    let rafId = null;
    let listenersAttached = false;
    const modalBodyEl = selectEl.closest('.modal-body');

    const repositionNow = () => {
        rafId = null;
        if (!instance || !instance.isOpen || !instance.wrapper) {
            return;
        }
        if (modalBodyEl) {
            const ctrlRect = instance.wrapper.getBoundingClientRect();
            const bodyRect = modalBodyEl.getBoundingClientRect();
            if (ctrlRect.bottom < bodyRect.top || ctrlRect.top > bodyRect.bottom) {
                instance.close();
                return;
            }
        }
        instance.positionDropdown();
    };

    const scheduleReposition = () => {
        if (rafId !== null) return;
        rafId = window.requestAnimationFrame(repositionNow);
    };

    const attach = () => {
        if (listenersAttached) return;
        listenersAttached = true;
        window.addEventListener('scroll', scheduleReposition, { capture: true, passive: true });
        window.addEventListener('resize', scheduleReposition, { passive: true });
    };

    const detach = () => {
        if (!listenersAttached) return;
        listenersAttached = false;
        window.removeEventListener('scroll', scheduleReposition, { capture: true });
        window.removeEventListener('resize', scheduleReposition);
        if (rafId !== null) {
            window.cancelAnimationFrame(rafId);
            rafId = null;
        }
    };

    instance.on('dropdown_open', attach);
    instance.on('dropdown_close', detach);
    instance.on('destroy', detach);
}

/**
 * Inicializa un selector Tom Select con búsqueda local sobre las opciones ya presentes en el `<select>`.
 *
 * @param {HTMLSelectElement|null} selectEl
 * @param {{
 *   placeholder?: string,
 *   wrapperClass?: string,
 *   maxOptions?: number,
 *   dropdownParent?: string|HTMLElement|null,
 *   allowClear?: boolean,
 *   onChange?: (value: string) => void
 * }} [options]
 * @returns {any|null} Instancia de TomSelect o null si no aplica.
 */
export function createSearchSelect(selectEl, options = {}) {
    if (!selectEl || typeof window.TomSelect !== 'function') {
        return null;
    }
    if (selectEl.tomselect) {
        return selectEl.tomselect;
    }

    const defaultWrapperClass = selectEl.closest('.modal')
        ? (selectEl.classList.contains('form-select-sm') ? 'erp-ts-modal-sm' : 'erp-ts-modal-single')
        : 'erp-ts-filter';

    const {
        placeholder = '',
        wrapperClass = defaultWrapperClass,
        maxOptions = 200,
        dropdownParent = selectEl.closest('.modal') ? undefined : 'body',
        allowClear = true,
        onChange = null,
    } = options;
    const resolvedWrapperClass = wrapperClass && String(wrapperClass).trim() !== ''
        ? String(wrapperClass)
        : defaultWrapperClass;

    const emptyOption = selectEl.querySelector('option[value=""]');
    const resolvedPlaceholder = placeholder || emptyOption?.textContent?.trim() || 'Seleccionar...';

    const plugins = {};
    if (allowClear) {
        plugins.clear_button = { title: 'Limpiar selección' };
    }

    const tsConfig = {
        allowEmptyOption: false,
        maxOptions,
        placeholder: resolvedPlaceholder,
        plugins,
        dropdownClass: 'ts-dropdown erp-ts-dropdown',
        controlInput: '<input type="text" autocomplete="off" size="1">',
        render: {
            no_results(data) {
                return `<div class="no-results">Sin resultados para "${escapeHtml(data.input)}"</div>`;
            },
        },
        onChange(val) {
            if (typeof onChange === 'function') {
                const v = String(val ?? '');
                onChange(v, instance.options?.[v] ?? null);
            }
        },
    };

    if (dropdownParent) {
        tsConfig.dropdownParent = dropdownParent;
    }

    const instance = new window.TomSelect(selectEl, tsConfig);
    if (resolvedWrapperClass && instance.wrapper) {
        resolvedWrapperClass.split(/\s+/).filter(Boolean).forEach((cls) => instance.wrapper.classList.add(cls));
    }

    attachDropdownReposition(instance, selectEl, dropdownParent);

    return instance;
}

/**
 * Inicializa un selector Tom Select con búsqueda remota paginada en servidor (ideal para catálogos
 * no acotados como usuarios, ítems, clientes o proveedores: nunca precarga miles de `<option>`).
 *
 * Contrato esperado del endpoint: `{ success: true, data: { items: [{ value, label, sublabel? }] } }`.
 *
 * @param {HTMLSelectElement|null} selectEl
 * @param {{
 *   endpoint: string,
 *   placeholder?: string,
 *   wrapperClass?: string,
 *   limit?: number,
 *   loadThrottle?: number,
 *   preload?: boolean|'focus',
 *   dropdownParent?: string|HTMLElement|null,
 *   getExcludedValues?: () => Array<string|number>,
 *   onChange?: (value: string) => void
 * }} options
 * @returns {any|null}
 */
export function createRemoteSelect(selectEl, options) {
    if (!selectEl || typeof window.TomSelect !== 'function' || !options?.endpoint) {
        return null;
    }
    if (selectEl.tomselect) {
        return selectEl.tomselect;
    }

    const defaultWrapperClass = selectEl.closest('.modal')
        ? (selectEl.classList.contains('form-select-sm') ? 'erp-ts-modal-sm' : 'erp-ts-modal-single')
        : (selectEl.classList.contains('form-select-sm') ? 'erp-ts-modal-sm' : 'erp-ts-filter-wide');

    const {
        endpoint,
        placeholder = 'Buscar...',
        wrapperClass = defaultWrapperClass,
        limit = 20,
        loadThrottle = 300,
        preload = 'focus',
        dropdownParent = 'body',
        getExcludedValues = null,
        getExtraParams = null,
        optgroups = null,
        optgroupField = 'optgroup',
        formatLabel = null,
        onChange = null,
    } = options;

    const resolveLabel = (item) => {
        if (typeof formatLabel === 'function') {
            return String(formatLabel(item) ?? '');
        }
        return String(item?.label ?? '');
    };
    const resolvedWrapperClass = wrapperClass && String(wrapperClass).trim() !== ''
        ? String(wrapperClass)
        : defaultWrapperClass;

    const getExcludedSet = () => {
        if (typeof getExcludedValues !== 'function') {
            return new Set();
        }
        const raw = getExcludedValues();
        return new Set(Array.isArray(raw) ? raw.map((v) => String(v)) : []);
    };

    const tsConfig = {
        valueField: 'value',
        labelField: 'label',
        searchField: ['label', 'sublabel'],
        maxOptions: limit,
        loadThrottle,
        preload,
        openOnFocus: true,
        placeholder,
        shouldLoad: () => true,
        plugins: {
            clear_button: { title: 'Limpiar selección' },
        },
        dropdownClass: 'ts-dropdown erp-ts-dropdown',
        controlInput: '<input type="text" autocomplete="off" size="1">',
        load(query, callback) {
            const sep = endpoint.includes('?') ? '&' : '?';
            const paramsObj = {
                q: String(query ?? '').trim(),
                limit: String(limit),
            };
            if (typeof getExtraParams === 'function') {
                const extra = getExtraParams();
                if (extra && typeof extra === 'object') {
                    Object.entries(extra).forEach(([k, v]) => {
                        if (v !== null && v !== undefined && String(v).trim() !== '') {
                            paramsObj[k] = String(v).trim();
                        }
                    });
                }
            }
            const qs = new URLSearchParams(paramsObj).toString();

            apiFetch(`${endpoint}${sep}${qs}`, { method: 'GET' })
                .then((res) => {
                    if (!res.ok) {
                        callback();
                        return;
                    }
                    const items = Array.isArray(res.data?.items) ? res.data.items : [];
                    const excluded = getExcludedSet();
                    const filtered = excluded.size > 0
                        ? items.filter((it) => !excluded.has(String(it.value ?? it.id)))
                        : items;
                    callback(filtered);
                })
                .catch(() => callback());
        },
        render: {
            optgroup_header(data) {
                return `<div class="optgroup-header erp-ts-optgroup-header">${escapeHtml(String(data.label ?? ''))}</div>`;
            },
            option(item) {
                let sub = '';
                if (item.sublabel) {
                    const subStr = String(item.sublabel);
                    if (subStr.startsWith('Sin RUC/DNI')) {
                        const resto = subStr.slice('Sin RUC/DNI'.length).replace(/^\s*·\s*/, '').trim();
                        sub = `<div class="erp-ts-option-sub"><span class="badge erp-badge-warning me-1">Sin RUC/DNI</span>${escapeHtml(resto)}</div>`;
                    } else {
                        sub = `<div class="erp-ts-option-sub">${escapeHtml(subStr)}</div>`;
                    }
                }
                const labelVis = abreviarRazonSocial(resolveLabel(item));
                return `
                    <div>
                        <div class="erp-ts-option-title">${escapeHtml(labelVis)}</div>
                        ${sub}
                    </div>
                `;
            },
            item(item) {
                return `<div>${escapeHtml(abreviarRazonSocial(resolveLabel(item)))}</div>`;
            },
            no_results(data) {
                const q = String(data.input ?? '').trim();
                return q !== ''
                    ? `<div class="no-results">Sin coincidencias para "${escapeHtml(q)}"</div>`
                    : '<div class="no-results">No se encontraron registros</div>';
            },
            loading() {
                return '<div class="erp-ts-hint">Buscando...</div>';
            },
        },
        onDropdownOpen() {
            if (typeof getExcludedValues !== 'function') {
                return;
            }
            const currentVal = String(instance.getValue() ?? '');
            const excluded = getExcludedSet();
            let removedAny = false;
            Object.keys(instance.options ?? {}).forEach((optVal) => {
                if (optVal !== currentVal && excluded.has(String(optVal))) {
                    delete instance.options[optVal];
                    removedAny = true;
                }
            });
            instance.loadedSearches = {};
            if (removedAny) {
                instance.refreshOptions(false);
            }
            instance.load('');
        },
        onChange(val) {
            if (typeof onChange === 'function') {
                const v = String(val ?? '');
                onChange(v, instance.options?.[v] ?? null);
            }
        },
    };

    if (Array.isArray(optgroups) && optgroups.length > 0) {
        tsConfig.optgroups = optgroups;
        tsConfig.optgroupField = optgroupField;
        tsConfig.optgroupValueField = 'value';
        tsConfig.optgroupLabelField = 'label';
        tsConfig.lockOptgroupOrder = true;
    }

    if (dropdownParent) {
        tsConfig.dropdownParent = dropdownParent;
    }

    const instance = new window.TomSelect(selectEl, tsConfig);
    if (resolvedWrapperClass && instance.wrapper) {
        resolvedWrapperClass.split(/\s+/).filter(Boolean).forEach((cls) => instance.wrapper.classList.add(cls));
    }

    attachDropdownReposition(instance, selectEl, dropdownParent);

    return instance;
}

/**
 * Invalida el caché de búsquedas de un selector remoto Tom Select y elimina opciones
 * excluidas para que los elementos recién agregados o liberados se actualicen al instante.
 *
 * @param {any} instance
 * @param {Array<string|number>} [excludedValues=[]]
 */
export function refreshRemoteSelectExcluded(instance, excludedValues = []) {
    if (!instance || !instance.options) {
        return;
    }
    const currentVal = String(instance.getValue() ?? '');
    const excluded = new Set(excludedValues.map((v) => String(v)));
    Object.keys(instance.options).forEach((optVal) => {
        if (optVal !== currentVal && excluded.has(String(optVal))) {
            delete instance.options[optVal];
        }
    });
    instance.loadedSearches = {};
    if (instance.isOpen) {
        instance.refreshOptions(false);
        instance.load('');
    }
}

/**
 * Limpia las opciones en caché (excepto la seleccionada actualmente) de un Tom Select remoto
 * cuando cambia un parámetro contextual externo (ej. cambio de proveedor en Nueva Compra).
 *
 * @param {any} instance
 */
export function invalidateRemoteSelectCache(instance) {
    if (!instance || !instance.options) {
        return;
    }
    const currentVal = String(instance.getValue() ?? '');
    Object.keys(instance.options).forEach((optVal) => {
        if (optVal !== currentVal) {
            delete instance.options[optVal];
        }
    });
    instance.loadedSearches = {};
    if (instance.isOpen) {
        instance.refreshOptions(false);
        instance.load('');
    }
}

/**
 * Reemplaza dinámicamente las opciones de un `<select>` (compatible con Tom Select y `<select>` nativo).
 * Útil para filtros dependientes en cascada (ej. Entidad -> Acciones, Sucursal -> Almacenes).
 *
 * @param {HTMLSelectElement|null} selectEl
 * @param {Array<{ value: string, label: string }>} items
 * @param {{ emptyLabel?: string, preserveValue?: boolean, silent?: boolean }} [opts]
 */
export function replaceSelectOptions(selectEl, items, opts = {}) {
    if (!selectEl) {
        return;
    }

    const { emptyLabel = '', preserveValue = false, silent = true } = opts;
    const prevValue = String(selectEl.value ?? '');
    const validValues = new Set(items.map((it) => String(it.value)));
    const nextValue = preserveValue && prevValue !== '' && validValues.has(prevValue) ? prevValue : '';

    if (selectEl.tomselect) {
        const ts = selectEl.tomselect;
        ts.clear(true);
        ts.clearOptions();

        if (emptyLabel !== '') {
            ts.settings.placeholder = emptyLabel;
        }
        items.forEach((it) => {
            ts.addOption({ value: String(it.value), text: String(it.label) });
        });
        ts.refreshOptions(false);

        if (nextValue !== '') {
            ts.setValue(nextValue, silent);
        } else {
            selectEl.value = '';
            ts.inputState();
        }
        return;
    }

    selectEl.innerHTML = '';
    if (emptyLabel !== '') {
        const optEmpty = document.createElement('option');
        optEmpty.value = '';
        optEmpty.textContent = emptyLabel;
        selectEl.appendChild(optEmpty);
    }
    items.forEach((it) => {
        const opt = document.createElement('option');
        opt.value = String(it.value);
        opt.textContent = String(it.label);
        selectEl.appendChild(opt);
    });
    selectEl.value = nextValue;
}

/**
 * Inicializa un selector múltiple filtrable con Tom Select (etiquetas/chips removibles,
 * soporte automático para `<optgroup>` y dropdown flotante seguro dentro de modales).
 *
 * @param {HTMLSelectElement|null} selectEl
 * @param {{
 *   placeholder?: string,
 *   wrapperClass?: string,
 *   maxOptions?: number,
 *   dropdownParent?: string|HTMLElement|null,
 *   onChange?: (values: string[]) => void
 * }} [options]
 * @returns {any|null}
 */
export function createMultiSelect(selectEl, options = {}) {
    if (!selectEl || typeof window.TomSelect !== 'function') {
        return null;
    }
    if (selectEl.tomselect) {
        return selectEl.tomselect;
    }

    const {
        placeholder = 'Buscar y seleccionar...',
        wrapperClass = 'erp-ts-multi',
        maxOptions = 300,
        dropdownParent = 'body',
        onChange = null,
    } = options;

    const tsConfig = {
        plugins: {
            remove_button: { title: 'Quitar' },
        },
        maxOptions,
        placeholder,
        hideSelected: true,
        closeAfterSelect: false,
        dropdownClass: 'ts-dropdown erp-ts-dropdown',
        controlInput: '<input type="text" autocomplete="off">',
        render: {
            no_results(data) {
                return `<div class="no-results">Sin resultados para "${escapeHtml(data.input)}"</div>`;
            },
        },
        onChange(val) {
            if (typeof onChange === 'function') {
                const list = Array.isArray(val) ? val.map(String) : (val ? [String(val)] : []);
                onChange(list);
            }
        },
    };

    if (dropdownParent) {
        tsConfig.dropdownParent = dropdownParent;
    }

    const instance = new window.TomSelect(selectEl, tsConfig);
    if (wrapperClass && instance.wrapper) {
        wrapperClass.split(/\s+/).filter(Boolean).forEach((cls) => instance.wrapper.classList.add(cls));
    }

    attachDropdownReposition(instance, selectEl, dropdownParent);

    return instance;
}

/**
 * Establece los valores seleccionados de un selector múltiple (compatible con Tom Select y nativo).
 *
 * @param {HTMLSelectElement|null} selectEl
 * @param {Array<string|number>} values
 * @param {boolean} [silent=true]
 */
export function setMultiSelectValues(selectEl, values = [], silent = true) {
    if (!selectEl) {
        return;
    }
    const clean = values.map((v) => String(v)).filter((v) => v !== '');

    if (selectEl.tomselect) {
        selectEl.tomselect.setValue(clean, silent);
        return;
    }

    const set = new Set(clean);
    Array.from(selectEl.options).forEach((opt) => {
        opt.selected = set.has(opt.value);
    });
}

/**
 * Devuelve los valores seleccionados de un selector múltiple (compatible con Tom Select y nativo).
 *
 * @param {HTMLSelectElement|null} selectEl
 * @returns {string[]}
 */
export function getMultiSelectValues(selectEl) {
    if (!selectEl) {
        return [];
    }
    if (selectEl.tomselect) {
        const val = selectEl.tomselect.getValue();
        return Array.isArray(val) ? val.map(String).filter(Boolean) : (val ? [String(val)] : []);
    }
    return Array.from(selectEl.selectedOptions).map((opt) => opt.value).filter(Boolean);
}

/**
 * Limpia el valor de un selector o input (compatible con Tom Select y controles nativos)
 * sin disparar eventos `change` redundantes.
 *
 * @param {HTMLElement|null} el
 */
export function resetSelectControl(el) {
    if (!el) {
        return;
    }
    if (el.tomselect) {
        el.tomselect.clear(true);
        el.value = '';
        return;
    }
    el.value = '';
}
