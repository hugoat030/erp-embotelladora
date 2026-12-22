(() => {
    const app = document.getElementById('ventasApp');
    if (!app) return;

    const csrfToken = app.dataset.csrf || '';
    const permisos = window.VENTAS_PERMISOS || {};
    const catalogoItems = Array.isArray(window.VENTAS_CATALOGO_ITEMS) ? window.VENTAS_CATALOGO_ITEMS : [];
    const baseUrl = window.location.pathname.replace(/\/ventas.*$/, '');

    const tbody = document.querySelector('#tablaVentas tbody');
    const tbodyLineas = document.querySelector('#tablaLineasVenta tbody');
    const modalEl = document.getElementById('modalVenta');
    const modal = modalEl && window.bootstrap ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formVenta');

    const headersJson = {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken
    };

    const fmt = (n) => Number(n || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esRespuestaOk = (json) => Boolean(json && (json.success ?? json.ok));
    const normalizarLista = (data) => {
        if (Array.isArray(data)) return data;
        if (data && Array.isArray(data.items)) return data.items;
        return [];
    };

    function crearFilaLinea(linea = {}) {
        const tr = document.createElement('tr');
        const options = catalogoItems.map((it) => {
            const sel = Number(it.id) === Number(linea.item_id) ? 'selected' : '';
            const label = `${it.sku || ''} - ${it.nombre || ''}`;
            return `<option value="${it.id}" data-unidad="${it.unidad_base_id || 1}" ${sel}>${label}</option>`;
        }).join('');

        tr.innerHTML = `
            <td><select class="form-select form-select-sm linea-item" required><option value="">Selecciona...</option>${options}</select></td>
            <td><input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm linea-cant" value="${linea.cantidad ?? 1}" required></td>
            <td><input type="number" step="0.0001" min="0" class="form-control form-control-sm linea-precio" value="${linea.precio_unitario ?? 0}" required></td>
            <td><input type="text" class="form-control form-control-sm linea-lote" value="${linea.lote_codigo || ''}" placeholder="Opcional"></td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger btn-quitar-linea">×</button></td>
        `;
        tr.querySelector('.btn-quitar-linea')?.addEventListener('click', () => tr.remove());
        tbodyLineas?.appendChild(tr);
    }

    async function cargarVentas() {
        if (!tbody) return;

        const params = new URLSearchParams({
            q: document.getElementById('filtroQ')?.value || '',
            estado: document.getElementById('filtroEstado')?.value || '',
            fecha_desde: document.getElementById('filtroDesde')?.value || '',
            fecha_hasta: document.getElementById('filtroHasta')?.value || '',
        });

        try {
            const res = await fetch(`${baseUrl}/ventas/listar?${params.toString()}`);
            const json = await res.json();
            if (!res.ok || !esRespuestaOk(json)) {
                tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">${json.message || 'No se pudieron cargar las ventas.'}</td></tr>`;
                return;
            }

            const r = json.resumen || json.meta || {};
            const kpiTotal = document.getElementById('kpiTotalDocs');
            const kpiBorr = document.getElementById('kpiBorradores');
            const kpiConf = document.getElementById('kpiConfirmadasMes');
            const kpiMonto = document.getElementById('kpiMontoMes');

            if (kpiTotal) kpiTotal.textContent = r.total_docs ?? r.total ?? 0;
            if (kpiBorr) kpiBorr.textContent = r.borradores ?? 0;
            if (kpiConf) kpiConf.textContent = r.confirmadas_mes ?? 0;
            if (kpiMonto) kpiMonto.textContent = fmt(r.monto_mes);

            const rows = normalizarLista(json.data);
            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">No hay ventas registradas.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.map((v) => {
                const acciones = [];
                if (v.estado === 'BORRADOR') {
                    if (permisos.confirmar) acciones.push(`<button class="btn btn-sm btn-success btn-confirmar" data-id="${v.id}">Confirmar</button>`);
                    if (permisos.eliminar) acciones.push(`<button class="btn btn-sm btn-outline-danger btn-eliminar" data-id="${v.id}">Eliminar</button>`);
                }
                if (v.estado === 'CONFIRMADO' && permisos.anular) {
                    acciones.push(`<button class="btn btn-sm btn-outline-warning btn-anular" data-id="${v.id}">Anular</button>`);
                }
                return `
                    <tr>
                        <td class="fw-semibold">${v.codigo_venta}</td>
                        <td>${v.fecha_emision}</td>
                        <td>${v.cliente_nombre}</td>
                        <td>${v.comprobante_texto}</td>
                        <td>${v.almacen_codigo || '—'}</td>
                        <td>${v.moneda}</td>
                        <td class="text-end">${fmt(v.total)}</td>
                        <td><span class="badge bg-secondary">${v.estado}</span></td>
                        <td class="text-end">${acciones.join(' ')}</td>
                    </tr>
                `;
            }).join('');
        } catch (err) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">Error de conexión al cargar ventas.</td></tr>';
        }
    }

    document.getElementById('btnNuevaVenta')?.addEventListener('click', () => {
        form?.reset();
        const ventaId = document.getElementById('ventaId');
        const ventaFecha = document.getElementById('ventaFecha');
        if (ventaId) ventaId.value = '';
        if (ventaFecha) ventaFecha.value = new Date().toISOString().slice(0, 10);
        if (tbodyLineas) tbodyLineas.innerHTML = '';
        crearFilaLinea();
        modal?.show();
    });

    document.getElementById('btnAgregarLinea')?.addEventListener('click', () => crearFilaLinea());
    document.getElementById('btnFiltrar')?.addEventListener('click', cargarVentas);

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const lineas = Array.from(tbodyLineas?.querySelectorAll('tr') || []).map((tr) => {
            const sel = tr.querySelector('.linea-item');
            const opt = sel?.selectedOptions?.[0];
            return {
                item_id: Number(sel?.value || 0),
                unidad_id: Number(opt?.dataset?.unidad || 1),
                cantidad: Number(tr.querySelector('.linea-cant')?.value || 0),
                precio_unitario: Number(tr.querySelector('.linea-precio')?.value || 0),
                lote_codigo: tr.querySelector('.linea-lote')?.value || null,
            };
        });

        const id = Number(document.getElementById('ventaId')?.value || 0);
        const url = id > 0 ? `${baseUrl}/ventas/editar` : `${baseUrl}/ventas/crear`;
        const payload = {
            id,
            tercero_id: Number(document.getElementById('ventaCliente')?.value || 0),
            almacen_origen_id: document.getElementById('ventaAlmacen')?.value || null,
            tipo_comprobante: document.getElementById('ventaTipoComp')?.value || 'NOTA_VENTA',
            fecha_emision: document.getElementById('ventaFecha')?.value || '',
            moneda: document.getElementById('ventaMoneda')?.value || 'PEN',
            tipo_cambio_snapshot: Number(document.getElementById('ventaTc')?.value || 1),
            condicion_pago: document.getElementById('ventaCondicion')?.value || 'CONTADO',
            modo_igv: document.getElementById('ventaModoIgv')?.value || 'INCLUYE_IGV',
            serie_comprobante: document.getElementById('ventaSerie')?.value || null,
            numero_comprobante: document.getElementById('ventaNumero')?.value || null,
            observaciones: document.getElementById('ventaObs')?.value || null,
            lineas,
        };

        try {
            const res = await fetch(url, { method: 'POST', headers: headersJson, body: JSON.stringify(payload) });
            const json = await res.json();
            const ok = res.ok && esRespuestaOk(json);
            alert(json.message || (ok ? 'Guardado' : 'Error'));
            if (ok) {
                modal?.hide();
                cargarVentas();
            }
        } catch (err) {
            alert('Error de conexión al guardar la venta.');
        }
    });

    tbody?.addEventListener('click', async (e) => {
        const btn = e.target.closest('button');
        if (!btn) return;
        const id = Number(btn.dataset.id || 0);
        if (!id) return;

        try {
            if (btn.classList.contains('btn-confirmar')) {
                const res = await fetch(`${baseUrl}/ventas/confirmar`, { method: 'POST', headers: headersJson, body: JSON.stringify({ id }) });
                const json = await res.json();
                alert(json.message || '');
                cargarVentas();
            } else if (btn.classList.contains('btn-eliminar')) {
                if (!confirm('¿Eliminar este borrador?')) return;
                const res = await fetch(`${baseUrl}/ventas/eliminar`, { method: 'POST', headers: headersJson, body: JSON.stringify({ id }) });
                const json = await res.json();
                alert(json.message || '');
                cargarVentas();
            } else if (btn.classList.contains('btn-anular')) {
                const motivo = prompt('Motivo de anulación:');
                if (!motivo || motivo.trim().length < 3) return;
                const res = await fetch(`${baseUrl}/ventas/anular`, { method: 'POST', headers: headersJson, body: JSON.stringify({ id, motivo }) });
                const json = await res.json();
                alert(json.message || '');
                cargarVentas();
            }
        } catch (err) {
            alert('Error de conexión al procesar la acción.');
        }
    });

    cargarVentas();
})();