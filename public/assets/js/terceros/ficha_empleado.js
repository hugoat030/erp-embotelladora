/**
 * Componente modular reutilizable para consultar y editar la Ficha de Identificación del Empleado.
 * Se consume desde Directorio -> Terceros y Seguridad -> Usuarios.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarToast } from '../core/ui.js';

/**
 * Inicializa el controlador del modal `#modalFichaEmpleado` si existe en el DOM.
 *
 * @param {{
 *   baseUrl: string,
 *   puedeEditar?: boolean,
 *   onSaved?: (data: any) => void
 * }} config
 * @returns {{ abrir: (terceroId: number) => Promise<void> }}
 */
export function createFichaEmpleadoModal(config) {
    const baseUrl = String(config?.baseUrl ?? '');
    const puedeEditar = Boolean(config?.puedeEditar);
    const onSaved = typeof config?.onSaved === 'function' ? config.onSaved : null;

    const modalEl = document.getElementById('modalFichaEmpleado');
    if (!modalEl || !window.bootstrap?.Modal) {
        return { abrir: async () => {} };
    }

    const modal = new window.bootstrap.Modal(modalEl);
    const loadingEl = document.getElementById('fichaEmpLoading');
    const errorEl = document.getElementById('fichaEmpError');
    const errorTextEl = document.getElementById('fichaEmpErrorText');
    const contentEl = document.getElementById('fichaEmpContent');

    const avatarEl = document.getElementById('fichaEmpAvatar');
    const nombreEl = document.getElementById('fichaEmpNombre');
    const estadoBadgeEl = document.getElementById('fichaEmpEstadoBadge');
    const docEl = document.getElementById('fichaEmpDoc');
    const usuarioBadgeEl = document.getElementById('fichaEmpUsuarioBadge');
    const puestoHeaderEl = document.getElementById('fichaEmpPuestoHeader');

    const vistaLecturaEl = document.getElementById('fichaEmpVistaLectura');
    const readGrupoSangEl = document.getElementById('fichaReadGrupoSang');
    const readEmergenciaBody = document.getElementById('fichaReadEmergenciaBody');
    const readPersonalBody = document.getElementById('fichaReadPersonalBody');
    const readLaboralBody = document.getElementById('fichaReadLaboralBody');

    const footerLectura = document.getElementById('fichaFooterLectura');
    const footerEdicion = document.getElementById('fichaFooterEdicion');
    const btnEditar = document.getElementById('btnEditarFichaEmp');
    const btnCancelarEdicion = document.getElementById('btnCancelarEdicionFichaEmp');
    const btnGuardar = document.getElementById('btnGuardarFichaEmp');

    const form = document.getElementById('fichaEmpForm');
    const inputTerceroId = document.getElementById('femp_tercero_id');
    const inputEmergNombre = document.getElementById('femp_emerg_nombre');
    const inputEmergParentesco = document.getElementById('femp_emerg_parentesco');
    const inputEmergTel = document.getElementById('femp_emerg_tel');
    const inputEmergTelAlt = document.getElementById('femp_emerg_tel_alt');
    const selectGrupoSang = document.getElementById('femp_grupo_sanguineo');
    const inputAlergias = document.getElementById('femp_alergias');
    const inputFechaNac = document.getElementById('femp_fecha_nacimiento');
    const inputFechaIng = document.getElementById('femp_fecha_ingreso');
    const checkMostrarCumple = document.getElementById('femp_mostrar_cumpleanos');
    const inputArea = document.getElementById('femp_area_trabajo');
    const inputPuesto = document.getElementById('femp_puesto_interno');

    let fichaActual = null;
    let enModoEdicion = false;
    let formDirty = false;

    function obtenerIniciales(nombre) {
        const partes = String(nombre ?? '').trim().split(/\s+/).filter(Boolean);
        return partes.slice(0, 2).map((p) => p.charAt(0).toUpperCase()).join('') || 'E';
    }

    function limpiarErrores() {
        if (!form) return;
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
    }

    function aplicarErrores(errors) {
        if (!form || !errors || typeof errors !== 'object') return;
        for (const [field, msg] of Object.entries(errors)) {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) input.classList.add('is-invalid');
            const fb = form.querySelector(`[data-error-for="${field}"]`);
            if (fb) fb.textContent = String(msg);
        }
    }

    function setSaving(busy) {
        if (!btnGuardar) return;
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Guardando...</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
        }
    }

    function construirBotonesTelefono(tel) {
        const limpio = String(tel || '').trim();
        if (!limpio) return '';
        const telHref = limpio.replace(/[^0-9+]/g, '');
        const waDigits = limpio.replace(/[^0-9]/g, '');
        const waBtn = waDigits.length >= 9
            ? `<a href="https://wa.me/${escapeHtml(waDigits)}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm py-0 px-2 ms-1" title="Contactar por WhatsApp">${renderIcon('whatsapp')}</a>`
            : '';
        return `
            <a href="tel:${escapeHtml(telHref)}" class="btn btn-outline-primary btn-sm py-0 px-2 ms-2" title="Llamar ahora">${renderIcon('llamar')}</a>
            ${waBtn}
        `;
    }

    function setModoEdicion(editar) {
        enModoEdicion = Boolean(editar) && Boolean(form) && puedeEditar;
        formDirty = false;
        limpiarErrores();

        vistaLecturaEl?.classList.toggle('d-none', enModoEdicion);
        form?.classList.toggle('d-none', !enModoEdicion);
        footerLectura?.classList.toggle('d-none', enModoEdicion);
        footerEdicion?.classList.toggle('d-none', !enModoEdicion);

        if (enModoEdicion && fichaActual) {
            cargarFormulario(fichaActual);
        }
    }

    function cargarFormulario(data) {
        if (!form) return;
        const t = data?.tercero ?? {};
        const p = data?.perfil ?? {};
        if (inputTerceroId) inputTerceroId.value = String(t.id ?? '');
        if (inputEmergNombre) inputEmergNombre.value = p.emergencia_contacto_nombre ?? '';
        if (inputEmergParentesco) inputEmergParentesco.value = p.emergencia_parentesco ?? '';
        if (inputEmergTel) inputEmergTel.value = p.emergencia_telefono ?? '';
        if (inputEmergTelAlt) inputEmergTelAlt.value = p.emergencia_telefono_alt ?? '';
        if (selectGrupoSang) selectGrupoSang.value = p.grupo_sanguineo ?? '';
        if (inputAlergias) inputAlergias.value = p.alergias_o_condiciones ?? '';
        if (inputFechaNac) inputFechaNac.value = p.fecha_nacimiento ?? '';
        if (inputFechaIng) inputFechaIng.value = p.fecha_ingreso ?? '';
        if (checkMostrarCumple) checkMostrarCumple.checked = p.mostrar_cumpleanos !== false;
        if (inputArea) inputArea.value = p.area_trabajo ?? '';
        if (inputPuesto) inputPuesto.value = p.puesto_interno ?? '';
        formDirty = false;
    }

    function renderFicha(data) {
        fichaActual = data;
        const t = data?.tercero ?? {};
        const u = data?.usuario_vinculado ?? null;
        const p = data?.perfil ?? {};

        if (avatarEl) avatarEl.textContent = obtenerIniciales(t.nombre_completo);
        if (nombreEl) nombreEl.textContent = t.nombre_completo || '—';
        if (docEl) docEl.textContent = `${t.tipo_documento || ''} ${t.numero_documento || ''}`.trim() || '—';

        if (estadoBadgeEl) {
            const activo = t.estado === 'ACTIVO';
            estadoBadgeEl.textContent = activo ? 'ACTIVO' : 'INACTIVO';
            estadoBadgeEl.className = activo ? 'badge erp-badge-success' : 'badge erp-badge-danger';
        }

        if (usuarioBadgeEl) {
            if (u && u.usuario) {
                usuarioBadgeEl.textContent = `Usuario ERP: ${u.usuario}${u.estado === 'INACTIVO' ? ' (Inactivo)' : ''}`;
                usuarioBadgeEl.className = u.estado === 'ACTIVO'
                    ? 'badge erp-badge-info erp-mono'
                    : 'badge erp-badge-danger erp-mono';
            } else {
                usuarioBadgeEl.textContent = 'Sin cuenta ERP';
                usuarioBadgeEl.className = 'badge bg-light text-secondary border';
            }
        }

        if (puestoHeaderEl) {
            const area = String(p.area_trabajo || '').trim();
            const puesto = String(p.puesto_interno || '').trim();
            if (area || puesto) {
                puestoHeaderEl.innerHTML = `
                    <div class="fw-semibold text-dark">${escapeHtml(puesto || 'Puesto no especificado')}</div>
                    <div class="text-secondary">${escapeHtml(area || 'Área no asignada')}</div>
                `;
            } else {
                puestoHeaderEl.innerHTML = '<span class="text-muted">Área / puesto sin registrar</span>';
            }
        }

        // Bloque emergencia
        if (readGrupoSangEl) {
            if (p.grupo_sanguineo) {
                readGrupoSangEl.textContent = `Sangre: ${p.grupo_sanguineo}`;
                readGrupoSangEl.classList.remove('d-none');
            } else {
                readGrupoSangEl.classList.add('d-none');
            }
        }

        if (readEmergenciaBody) {
            const tieneEmerg = Boolean(p.emergencia_contacto_nombre || p.emergencia_telefono);
            const emergHtml = tieneEmerg
                ? `
                    <div class="col-12 col-md-6">
                        <div class="text-secondary mb-1">Persona de contacto</div>
                        <div class="fw-semibold text-dark">${escapeHtml(p.emergencia_contacto_nombre || '—')}</div>
                        ${p.emergencia_parentesco ? `<div class="text-secondary">Parentesco: ${escapeHtml(p.emergencia_parentesco)}</div>` : ''}
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="text-secondary mb-1">Teléfonos de aviso inmediato</div>
                        <div class="d-flex align-items-center flex-wrap">
                            <span class="erp-mono fw-semibold text-dark">${escapeHtml(p.emergencia_telefono || '—')}</span>
                            ${construirBotonesTelefono(p.emergencia_telefono)}
                        </div>
                        ${p.emergencia_telefono_alt
                            ? `<div class="d-flex align-items-center flex-wrap mt-1"><span class="erp-mono text-secondary">${escapeHtml(p.emergencia_telefono_alt)}</span>${construirBotonesTelefono(p.emergencia_telefono_alt)}</div>`
                            : ''}
                    </div>
                `
                : `
                    <div class="col-12 text-muted">
                        Aún no se ha registrado un contacto de emergencia para este colaborador.
                    </div>
                `;

            const alergiasHtml = p.alergias_o_condiciones
                ? `
                    <div class="col-12 pt-2 border-top">
                        <div class="text-secondary mb-1">Alergias / condiciones médicas relevantes</div>
                        <div class="text-dark fw-medium">${escapeHtml(p.alergias_o_condiciones)}</div>
                    </div>
                `
                : '';

            readEmergenciaBody.innerHTML = emergHtml + alergiasHtml;
        }

        // Bloque datos personales y cumpleaños
        if (readPersonalBody) {
            const fechaNacTxt = p.fecha_nacimiento_ui
                ? `${escapeHtml(p.fecha_nacimiento_ui)}${p.edad !== null && p.edad !== undefined ? ` <span class="text-secondary">(${Number(p.edad)} años)</span>` : ''}`
                : '<span class="text-muted">No registrada</span>';
            const cumpleVis = p.mostrar_cumpleanos !== false
                ? '<span class="badge erp-badge-success">Visible en Dashboard</span>'
                : '<span class="badge bg-light text-secondary border">Oculto por privacidad</span>';
            const fechaIngTxt = p.fecha_ingreso_ui
                ? `<span class="erp-mono">${escapeHtml(p.fecha_ingreso_ui)}</span>`
                : '<span class="text-muted">No registrada</span>';

            readPersonalBody.innerHTML = `
                <dt class="col-5 text-secondary fw-medium py-1">Nacimiento</dt>
                <dd class="col-7 py-1 mb-0 erp-mono">${fechaNacTxt}</dd>
                <dt class="col-5 text-secondary fw-medium py-1">Cumpleaños</dt>
                <dd class="col-7 py-1 mb-0">${cumpleVis}</dd>
                <dt class="col-5 text-secondary fw-medium py-1">Ingreso</dt>
                <dd class="col-7 py-1 mb-0">${fechaIngTxt}</dd>
            `;
        }

        // Bloque laboral y contacto desde Terceros
        if (readLaboralBody) {
            readLaboralBody.innerHTML = `
                <dt class="col-4 text-secondary fw-medium py-1">Área</dt>
                <dd class="col-8 py-1 mb-0">${p.area_trabajo ? escapeHtml(p.area_trabajo) : '<span class="text-muted">Sin asignar</span>'}</dd>
                <dt class="col-4 text-secondary fw-medium py-1">Puesto</dt>
                <dd class="col-8 py-1 mb-0">${p.puesto_interno ? escapeHtml(p.puesto_interno) : '<span class="text-muted">Sin asignar</span>'}</dd>
                <dt class="col-4 text-secondary fw-medium py-1">Celular</dt>
                <dd class="col-8 py-1 mb-0 erp-mono">${t.telefono ? escapeHtml(t.telefono) : '<span class="text-muted">No registrado</span>'}</dd>
                <dt class="col-4 text-secondary fw-medium py-1">Correo</dt>
                <dd class="col-8 py-1 mb-0 text-break">${t.correo ? escapeHtml(t.correo) : '<span class="text-muted">No registrado</span>'}</dd>
            `;
        }

        if (btnEditar) {
            const mostrarEditar = puedeEditar && Boolean(t.empleado_activo);
            btnEditar.classList.toggle('d-none', !mostrarEditar);
        }

        setModoEdicion(false);
    }

    async function abrir(terceroId) {
        const id = Number(terceroId || 0);
        if (id <= 0) return;

        fichaActual = null;
        enModoEdicion = false;
        formDirty = false;
        loadingEl?.classList.remove('d-none');
        errorEl?.classList.add('d-none');
        contentEl?.classList.add('d-none');
        btnEditar?.classList.add('d-none');
        footerLectura?.classList.remove('d-none');
        footerEdicion?.classList.add('d-none');

        modal.show();

        try {
            const qs = new URLSearchParams({ tercero_id: String(id) }).toString();
            const res = await apiFetch(`${baseUrl}/directorio/empleados/ficha?${qs}`, { method: 'GET' });
            loadingEl?.classList.add('d-none');

            if (!res.ok) {
                if (errorTextEl) errorTextEl.textContent = res.message || 'No se pudo cargar la ficha del empleado.';
                errorEl?.classList.remove('d-none');
                return;
            }

            contentEl?.classList.remove('d-none');
            renderFicha(res.data);
        } catch {
            loadingEl?.classList.add('d-none');
            if (errorTextEl) errorTextEl.textContent = 'Error de conexión al consultar la ficha del empleado.';
            errorEl?.classList.remove('d-none');
        }
    }

    btnEditar?.addEventListener('click', () => {
        setModoEdicion(true);
    });

    btnCancelarEdicion?.addEventListener('click', async () => {
        if (formDirty) {
            const ok = await confirmarAccion({
                titulo: 'Cambios sin guardar',
                texto: 'Tienes cambios pendientes en la ficha del empleado. ¿Deseas descartarlos?',
                textoConfirmar: 'Descartar',
                textoCancelar: 'Seguir editando',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) return;
        }
        setModoEdicion(false);
    });

    form?.addEventListener('input', () => { formDirty = true; });
    form?.addEventListener('change', () => { formDirty = true; });

    modalEl.addEventListener('hide.bs.modal', (event) => {
        if (!enModoEdicion || !formDirty) return;
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes en la ficha del empleado. ¿Deseas descartarlos?',
            textoConfirmar: 'Descartar',
            textoCancelar: 'Seguir editando',
            icono: 'warning',
            peligro: true,
        }).then((ok) => {
            if (ok) {
                formDirty = false;
                enModoEdicion = false;
                modal.hide();
            }
        });
    });

    window.addEventListener('erp:force-close-modals', () => {
        formDirty = false;
        enModoEdicion = false;
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        limpiarErrores();

        const payload = {
            tercero_id: Number(inputTerceroId?.value || 0),
            fecha_nacimiento: String(inputFechaNac?.value || '').trim(),
            mostrar_cumpleanos: checkMostrarCumple ? checkMostrarCumple.checked : true,
            emergencia_contacto_nombre: String(inputEmergNombre?.value || '').trim(),
            emergencia_parentesco: String(inputEmergParentesco?.value || '').trim(),
            emergencia_telefono: String(inputEmergTel?.value || '').trim(),
            emergencia_telefono_alt: String(inputEmergTelAlt?.value || '').trim(),
            grupo_sanguineo: String(selectGrupoSang?.value || '').trim(),
            alergias_o_condiciones: String(inputAlergias?.value || '').trim(),
            area_trabajo: String(inputArea?.value || '').trim(),
            puesto_interno: String(inputPuesto?.value || '').trim(),
            fecha_ingreso: String(inputFechaIng?.value || '').trim(),
        };

        setSaving(true);
        try {
            const res = await apiFetch(`${baseUrl}/directorio/empleados/ficha/guardar`, {
                method: 'POST',
                bodyJson: payload,
            });

            if (!res.ok) {
                aplicarErrores(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar la ficha.', tipo: 'error' });
                }
                return;
            }

            formDirty = false;
            mostrarToast({ mensaje: res.message || 'Ficha actualizada correctamente.', tipo: 'exito' });
            if (res.data) {
                renderFicha(res.data);
            } else {
                setModoEdicion(false);
            }
            if (onSaved) onSaved(res.data);
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar la ficha.', tipo: 'error' });
        } finally {
            setSaving(false);
        }
    });

    return { abrir };
}
