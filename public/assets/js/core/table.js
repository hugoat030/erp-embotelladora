/**
 * Módulo base para tablas con paginación en servidor, debounce de búsqueda (300ms)
 * y manejo de estados visuales: cargando, vacío y error.
 */
import { apiFetch } from './api.js';
import { renderIcon } from './icons.js';

/**
 * Crea y gestiona una tabla paginada desde servidor cumpliendo DESIGN_SYSTEM.md.
 *
 * @param {{
 *   endpoint: string,
 *   tbody: HTMLElement,
 *   tableWrapper?: HTMLElement|null,
 *   stateEl: HTMLElement,
 *   summaryEl: HTMLElement,
 *   paginationEl: HTMLElement,
 *   perPageSelect?: HTMLSelectElement|null,
 *   searchInput?: HTMLInputElement|null,
 *   clearFiltersBtn?: HTMLButtonElement|null,
 *   extraFilters?: Array<{ name: string, element: HTMLSelectElement|HTMLInputElement }>,
 *   renderRow: (item: Record<string, any>) => string,
 *   onLoaded?: (payload: { items: any[], meta: any, data: any }) => void,
 *   emptyTitle?: string,
 *   emptyMessage?: string,
 *   emptyFilteredMessage?: string,
 * }} config
 */
export function createServerTable(config) {
    const {
        endpoint,
        tbody,
        tableWrapper = null,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect = null,
        searchInput = null,
        clearFiltersBtn = null,
        extraFilters = [],
        renderRow,
        onLoaded = null,
        emptyTitle = 'Sin registros',
        emptyMessage = 'Aún no existen registros en este módulo.',
        emptyFilteredMessage = 'No se encontraron resultados con los filtros aplicados.',
    } = config;

    let state = {
        page: 1,
        perPage: perPageSelect ? Number(perPageSelect.value) || 25 : 25,
        search: searchInput ? searchInput.value.trim() : '',
        requestSeq: 0,
    };

    let debounceTimer = null;

    function getExtraParams() {
        const params = {};
        for (const filter of extraFilters) {
            if (!filter?.element) {
                continue;
            }
            const val = String(filter.element.value ?? '').trim();
            if (val !== '') {
                params[filter.name] = val;
            }
        }
        return params;
    }

    function hasActiveFilters() {
        if (state.search !== '') {
            return true;
        }
        return Object.keys(getExtraParams()).length > 0;
    }

    function showState(kind, message = '') {
        if (tableWrapper) {
            tableWrapper.classList.add('d-none');
        }
        tbody.innerHTML = '';
        stateEl.classList.remove('d-none');

        if (kind === 'loading') {
            stateEl.innerHTML = `
                <div class="d-flex flex-column align-items-center justify-content-center gap-2 py-2">
                    <span class="fs-4 text-primary">${renderIcon('cargando', 'erp-spin')}</span>
                    <div class="small fw-medium text-secondary">Cargando registros...</div>
                </div>
            `;
            return;
        }

        if (kind === 'error') {
            stateEl.innerHTML = `
                <div class="d-flex flex-column align-items-center justify-content-center gap-2 py-2">
                    <span class="fs-3 text-danger">${renderIcon('error')}</span>
                    <div class="fw-semibold text-dark">No se pudieron cargar los datos</div>
                    <div class="small text-secondary">${escapeHtml(message || 'Ocurrió un error al consultar el servidor.')}</div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-erp-table-retry="true">
                        ${renderIcon('recargar', 'me-1')}Reintentar
                    </button>
                </div>
            `;
            const retryBtn = stateEl.querySelector('[data-erp-table-retry="true"]');
            if (retryBtn) {
                retryBtn.addEventListener('click', () => load());
            }
            return;
        }

        const filtered = hasActiveFilters();
        stateEl.innerHTML = `
            <div class="d-flex flex-column align-items-center justify-content-center gap-2 py-2">
                <span class="fs-3 text-secondary">${renderIcon('vacio')}</span>
                <div class="fw-semibold text-dark">${escapeHtml(emptyTitle)}</div>
                <div class="small text-secondary">${escapeHtml(filtered ? emptyFilteredMessage : emptyMessage)}</div>
            </div>
        `;
    }

    function showTable() {
        stateEl.classList.add('d-none');
        stateEl.innerHTML = '';
        if (tableWrapper) {
            tableWrapper.classList.remove('d-none');
        }
    }

    function renderSummary(meta) {
        const total = Number(meta?.total ?? 0);
        const page = Number(meta?.page ?? 1);
        const perPage = Number(meta?.per_page ?? state.perPage);

        if (total <= 0) {
            summaryEl.textContent = 'Mostrando 0 de 0 registros';
            return;
        }

        const desde = (page - 1) * perPage + 1;
        const hasta = Math.min(total, page * perPage);
        summaryEl.textContent = `Mostrando ${desde}–${hasta} de ${total} registros`;
    }

    function renderPagination(meta) {
        const page = Number(meta?.page ?? 1);
        const lastPage = Math.max(1, Number(meta?.last_page ?? 1));

        if (lastPage <= 1) {
            paginationEl.innerHTML = '';
            return;
        }

        const pages = [];
        const start = Math.max(1, page - 2);
        const end = Math.min(lastPage, page + 2);

        if (start > 1) {
            pages.push(1);
            if (start > 2) {
                pages.push('...');
            }
        }
        for (let i = start; i <= end; i += 1) {
            pages.push(i);
        }
        if (end < lastPage) {
            if (end < lastPage - 1) {
                pages.push('...');
            }
            pages.push(lastPage);
        }

        const itemsHtml = [
            `<li class="page-item${page <= 1 ? ' disabled' : ''}">
                <button type="button" class="page-link" data-page="${page - 1}" aria-label="Anterior" ${page <= 1 ? 'disabled' : ''}>
                    ${renderIcon('chevron_izquierda')}
                </button>
            </li>`,
            ...pages.map((p) => {
                if (p === '...') {
                    return '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                const active = p === page ? ' active' : '';
                return `<li class="page-item${active}">
                    <button type="button" class="page-link" data-page="${p}" ${p === page ? 'aria-current="page"' : ''}>${p}</button>
                </li>`;
            }),
            `<li class="page-item${page >= lastPage ? ' disabled' : ''}">
                <button type="button" class="page-link" data-page="${page + 1}" aria-label="Siguiente" ${page >= lastPage ? 'disabled' : ''}>
                    ${renderIcon('chevron_derecha')}
                </button>
            </li>`,
        ];

        paginationEl.innerHTML = itemsHtml.join('');
    }

    async function load() {
        const currentSeq = ++state.requestSeq;
        showState('loading');

        const params = new URLSearchParams();
        params.set('page', String(state.page));
        params.set('per_page', String(state.perPage));
        if (state.search !== '') {
            params.set('q', state.search);
        }
        for (const [k, v] of Object.entries(getExtraParams())) {
            params.set(k, v);
        }

        const separator = endpoint.includes('?') ? '&' : '?';
        const url = `${endpoint}${separator}${params.toString()}`;

        try {
            const res = await apiFetch(url, { method: 'GET' });
            if (currentSeq !== state.requestSeq) {
                return;
            }

            if (!res.ok) {
                renderSummary({ page: 1, per_page: state.perPage, total: 0, last_page: 1 });
                renderPagination({ page: 1, last_page: 1 });
                showState('error', res.message || 'No se pudo completar la consulta.');
                return;
            }

            const items = Array.isArray(res.data?.items) ? res.data.items : [];
            const meta = res.meta ?? { page: state.page, per_page: state.perPage, total: items.length, last_page: 1 };
            state.page = Number(meta.page ?? state.page);

            renderSummary(meta);
            renderPagination(meta);

            if (items.length === 0) {
                showState('empty');
            } else {
                tbody.innerHTML = items.map((item) => renderRow(item)).join('');
                showTable();
            }

            if (typeof onLoaded === 'function') {
                onLoaded({ items, meta, data: res.data });
            }
        } catch {
            if (currentSeq !== state.requestSeq) {
                return;
            }
            renderSummary({ page: 1, per_page: state.perPage, total: 0, last_page: 1 });
            renderPagination({ page: 1, last_page: 1 });
            showState('error', 'Sin conexión con el servidor. Verifica tu red e intenta nuevamente.');
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(() => {
                state.search = searchInput.value.trim();
                state.page = 1;
                load();
            }, 300);
        });
    }

    if (perPageSelect) {
        perPageSelect.addEventListener('change', () => {
            state.perPage = Number(perPageSelect.value) || 25;
            state.page = 1;
            load();
        });
    }

    for (const filter of extraFilters) {
        if (!filter?.element) {
            continue;
        }
        filter.element.addEventListener('change', () => {
            state.page = 1;
            load();
        });
    }

    if (clearFiltersBtn) {
        clearFiltersBtn.addEventListener('click', () => {
            if (searchInput) {
                searchInput.value = '';
            }
            state.search = '';
            for (const filter of extraFilters) {
                if (filter?.element) {
                    if (filter.element.tomselect) {
                        filter.element.tomselect.clear(true);
                    }
                    filter.element.value = '';
                }
            }
            if (typeof config.onClearFilters === 'function') {
                config.onClearFilters();
            }
            state.page = 1;
            load();
        });
    }

    paginationEl.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-page]');
        if (!btn || btn.disabled) {
            return;
        }
        const nextPage = Number(btn.dataset.page);
        if (Number.isFinite(nextPage) && nextPage >= 1 && nextPage !== state.page) {
            state.page = nextPage;
            load();
        }
    });

    return {
        load,
        reload: async (opts = {}) => {
            await load();
            if (opts && opts.highlightFirst && tbody) {
                highlightTableRow(tbody.querySelector('tr'));
            }
        },
        resetToFirstPage: async (opts = {}) => {
            state.page = 1;
            await load();
            if (opts && opts.highlightFirst && tbody) {
                highlightTableRow(tbody.querySelector('tr'));
            }
        },
    };
}

/**
 * Resalta suavemente (~2s) una fila de tabla recién creada o editada.
 * @param {HTMLElement|null} row
 */
export function highlightTableRow(row) {
    if (!row) return;
    row.classList.remove('erp-row-highlight');
    void row.offsetWidth;
    row.classList.add('erp-row-highlight');
    window.setTimeout(() => row.classList.remove('erp-row-highlight'), 2100);
}

/**
 * Escapa texto HTML de forma segura para renderizado en filas dinámicas.
 * @param {unknown} value
 * @returns {string}
 */
export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
