/**
 * Módulo Directorio — Vista principal y modal de alta/edición de Terceros con consulta DNI/RUC.
 * Cumple DESIGN_SYSTEM.md: iconos resueltos por clave semántica, sin colores hexadecimales.
 */
import { apiFetch } from '../core/api.js';
import { abreviarRazonSocial } from '../core/formatters.js';
import { renderIcon } from '../core/icons.js';
import { createServerTable, escapeHtml } from '../core/table.js';
import { confirmarAccion, mostrarAlerta, mostrarToast } from '../core/ui.js';
import { createFichaEmpleadoModal } from './ficha_empleado.js';

const ROLE_META = Object.freeze({
    CLIENTE: { etiqueta: 'Cliente', icono: 'cliente', badgeClass: 'erp-badge-info' },
    PROVEEDOR: { etiqueta: 'Proveedor', icono: 'proveedor', badgeClass: 'erp-badge-warning' },
    DISTRIBUIDOR: { etiqueta: 'Distribuidor', icono: 'distribuidor', badgeClass: 'erp-badge-secondary' },
    EMPLEADO: { etiqueta: 'Empleado', icono: 'empleado', badgeClass: 'erp-badge-success' },
});

const DOC_CONFIG = Object.freeze({
    DNI: {
        maxlength: 8,
        inputmode: 'numeric',
        placeholder: 'Ej. 45678912',
        help: 'Ingresa 8 dígitos numéricos para DNI. Puedes usar "Buscar" o capturar los datos manualmente.',
        soportaApi: true,
    },
    RUC: {
        maxlength: 11,
        inputmode: 'numeric',
        placeholder: 'Ej. 20600000001',
        help: 'Ingresa 11 dígitos (RUC 20: Persona jurídica · RUC 10/15/16/17: Persona natural). Puedes buscar en padrón o ingresar a mano.',
        soportaApi: true,
    },
    CE: {
        maxlength: 12,
        inputmode: 'text',
        placeholder: 'Ej. 001234567',
        help: 'Registro manual directo (la consulta automática aplica solo a DNI y RUC). 8 a 12 caracteres alfanuméricos sin espacios ni guiones.',
        soportaApi: false,
    },
    PASAPORTE: {
        maxlength: 15,
        inputmode: 'text',
        placeholder: 'Ej. A12345678',
        help: 'Registro manual directo (la consulta automática aplica solo a DNI y RUC). 6 a 15 caracteres alfanuméricos sin espacios ni guiones.',
        soportaApi: false,
    },
    SIN_DOC: {
        maxlength: 20,
        inputmode: 'text',
        placeholder: '',
        help: 'Cliente sin RUC/DNI por ahora. Ingresa un alias o nombre y al menos teléfono o dirección/referencia.',
        soportaApi: false,
    },
});

const rootEl = document.getElementById('erpTercerosApp');

if (rootEl) {
    const baseUrl = document.body?.dataset?.baseUrl ?? '';
    const perms = parseJsonSafe(rootEl.dataset.permissions, {});
    const tieneMultiplesSucursales = rootEl.dataset.multipleSucursales === '1';
    const cache = new Map();
    const fichaEmpleadoModal = perms.ficha_ver
        ? createFichaEmpleadoModal({ baseUrl, puedeEditar: Boolean(perms.ficha_editar) })
        : null;

    // KPIs y tabla principal
    const kpiActivos = document.getElementById('kpiTercerosActivos');
    const kpiClientes = document.getElementById('kpiTercerosClientes');
    const kpiProveedores = document.getElementById('kpiTercerosProveedores');
    const kpiDistribuidores = document.getElementById('kpiTercerosDistribuidores');
    const kpiEmpleados = document.getElementById('kpiTercerosEmpleados');

    const tbody = document.getElementById('tercerosTableBody');
    const tableWrapper = document.getElementById('tercerosTableWrapper');
    const stateEl = document.getElementById('tercerosTableState');
    const summaryEl = document.getElementById('tercerosSummary');
    const paginationEl = document.getElementById('tercerosPagination');
    const perPageSelect = document.getElementById('tercerosPerPage');
    const searchInput = document.getElementById('tercerosSearch');
    const filterRol = document.getElementById('tercerosFilterRol');
    const filterTipoPersona = document.getElementById('tercerosFilterTipoPersona');
    const filterTipoDoc = document.getElementById('tercerosFilterTipoDoc');
    const filterEstado = document.getElementById('tercerosFilterEstado');
    const btnLimpiar = document.getElementById('btnLimpiarFiltrosTerceros');
    const btnNuevo = document.getElementById('btnNuevoTercero');

    // Modal y controles de formulario
    const modalEl = document.getElementById('modalTercero');
    const modal = modalEl ? new window.bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('formTercero');
    const modalTitleText = document.getElementById('modalTerceroTitleText');
    const btnGuardar = document.getElementById('btnGuardarTercero');

    const inputId = document.getElementById('ter_id');
    const inputTipoPersona = document.getElementById('ter_tipo_persona');
    const inputOrigenDatos = document.getElementById('ter_origen_datos');
    const inputEstadoSunat = document.getElementById('ter_estado_sunat');
    const inputCondicionSunat = document.getElementById('ter_condicion_sunat');
    const badgeTipoPersona = document.getElementById('terTipoPersonaBadge');

    const selectTipoDoc = document.getElementById('ter_tipo_documento');
    const colNumDoc = document.getElementById('terColNumeroDocumento');
    const sinDocRefWrap = document.getElementById('terSinDocRefWrap');
    const sinDocRefText = document.getElementById('terSinDocRefText');
    const inputNumDoc = document.getElementById('ter_numero_documento');
    const numDocReq = document.getElementById('terNumDocReq');
    const nombresReq = document.getElementById('terNombresReq');
    const apePatReq = document.getElementById('terApePatReq');
    const btnConsultarDoc = document.getElementById('btnConsultarDocTercero');
    const docHelpEl = document.getElementById('terDocHelp');
    const lookupFeedbackEl = document.getElementById('terLookupFeedback');

    const roleCheckboxes = Array.from(document.querySelectorAll('.erp-tercero-role-checkbox'));
    const roleEmpleadoCheck = document.getElementById('ter_rol_empleado');
    const roleEmpleadoCard = document.querySelector('[data-role-card="EMPLEADO"]');
    const rolesInactivosInfoEl = document.getElementById('terRolesInactivosInfo');
    const rolesInactivosTextEl = document.getElementById('terRolesInactivosText');
    const bloqueUbicacionGeoEl = document.getElementById('terBloqueUbicacionGeo');
    const collapseUbicacionGeoEl = document.getElementById('terCollapseUbicacionGeo');

    const bloqueNatural = document.getElementById('terBloqueNatural');
    const bloqueJuridica = document.getElementById('terBloqueJuridica');
    const razonSocialReq = document.getElementById('terRazonSocialReq');
    const labelApePatText = document.getElementById('terLabelApePatText');
    const labelApeMatText = document.getElementById('terLabelApeMatText');

    const inputNombres = document.getElementById('ter_nombres');
    const inputApePat = document.getElementById('ter_apellido_paterno');
    const inputApeMat = document.getElementById('ter_apellido_materno');
    const inputRazonSocial = document.getElementById('ter_razon_social');
    const colNombreComercial = document.getElementById('terColNombreComercial');
    const inputNombreComercial = document.getElementById('ter_nombre_comercial');
    const selectSucursal = document.getElementById('ter_sucursal_id');
    const inputTelefono = document.getElementById('ter_telefono');
    const inputCorreo = document.getElementById('ter_correo');
    const inputDireccion = document.getElementById('ter_direccion');
    const inputUbigeo = document.getElementById('ter_ubigeo');
    const inputDepartamento = document.getElementById('ter_departamento');
    const inputProvincia = document.getElementById('ter_provincia');
    const inputDistrito = document.getElementById('ter_distrito');
    const inputObservaciones = document.getElementById('ter_observaciones');

    const CAMPOS_AUTOCOMPLETABLES = [
        inputNombres,
        inputApePat,
        inputApeMat,
        inputRazonSocial,
        inputDireccion,
        inputUbigeo,
        inputDepartamento,
        inputProvincia,
        inputDistrito,
    ];

    let isDirty = false;
    let docBloqueadoActual = false;
    let refsActuales = 0;
    let codigoInternoActual = '';
    let consultandoDoc = false;
    let autocompletadoDesdeApi = false;

    function parseJsonSafe(raw, fallback) {
        try {
            return raw ? JSON.parse(raw) : fallback;
        } catch {
            return fallback;
        }
    }

    function clearFormErrors() {
        if (!form) {
            return;
        }
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
        });
    }

    function clearFieldError(field) {
        if (!form) {
            return;
        }
        const input = form.querySelector(`[name="${field}"]`);
        if (input) {
            input.classList.remove('is-invalid');
        }
        const feedback = form.querySelector(`[data-error-for="${field}"]`);
        if (feedback) {
            feedback.textContent = '';
        }
    }

    function applyFormErrors(errors) {
        if (!form || !errors || typeof errors !== 'object') {
            return;
        }
        for (const [field, message] of Object.entries(errors)) {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) {
                input.classList.add('is-invalid');
            }
            const feedback = form.querySelector(`[data-error-for="${field}"]`);
            if (feedback) {
                feedback.textContent = String(message);
            }
        }
    }

    function setSaving(busy, label = 'Guardando...') {
        if (!btnGuardar) {
            return;
        }
        if (busy) {
            if (!btnGuardar.dataset.originalHtml) {
                btnGuardar.dataset.originalHtml = btnGuardar.innerHTML;
            }
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>${escapeHtml(label)}</span>`;
        } else {
            btnGuardar.disabled = false;
            if (btnGuardar.dataset.originalHtml) {
                btnGuardar.innerHTML = btnGuardar.dataset.originalHtml;
            }
        }
    }

    function setLookupBusy(busy) {
        consultandoDoc = busy;
        if (!btnConsultarDoc) {
            return;
        }
        if (busy) {
            if (!btnConsultarDoc.dataset.originalHtml) {
                btnConsultarDoc.dataset.originalHtml = btnConsultarDoc.innerHTML;
            }
            btnConsultarDoc.disabled = true;
            btnConsultarDoc.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Buscando...</span>`;
        } else {
            btnConsultarDoc.disabled = false;
            if (btnConsultarDoc.dataset.originalHtml) {
                btnConsultarDoc.innerHTML = btnConsultarDoc.dataset.originalHtml;
            }
        }
    }

    function renderLookupFeedback(tipo, htmlContenido) {
        if (!lookupFeedbackEl) {
            return;
        }
        const claseTipo = tipo === 'success'
            ? 'is-success'
            : (tipo === 'warning' ? 'is-warning' : (tipo === 'muted' ? 'is-muted' : ''));
        const icono = tipo === 'success'
            ? 'exito'
            : (tipo === 'warning' ? 'advertencia' : 'info');

        lookupFeedbackEl.className = `erp-tercero-inline-notice ${claseTipo} mt-2`;
        lookupFeedbackEl.innerHTML = `
            ${renderIcon(icono, 'flex-shrink-0 mt-1')}
            <div class="flex-grow-1">${htmlContenido}</div>
        `;
    }

    function resetLookupFeedback() {
        if (!lookupFeedbackEl) {
            return;
        }
        lookupFeedbackEl.className = 'd-none mt-2';
        lookupFeedbackEl.innerHTML = '';
    }

    function resolverTipoPersona(tipoDoc, numDoc) {
        if (tipoDoc === 'RUC') {
            const limpio = String(numDoc ?? '').replace(/\D+/g, '');
            if (limpio.startsWith('20')) {
                return 'JURIDICA';
            }
            if (/^(10|15|16|17)/.test(limpio)) {
                return 'NATURAL';
            }
            return 'JURIDICA';
        }
        return 'NATURAL';
    }

    function syncRoleCardsUi() {
        roleCheckboxes.forEach((chk) => {
            const card = chk.closest('.erp-tercero-role-card');
            if (!card) {
                return;
            }
            card.classList.toggle('is-selected', chk.checked && !chk.disabled);
            card.classList.toggle('is-disabled', chk.disabled);
        });

        const rolesActivos = roleCheckboxes
            .filter((chk) => chk.checked && !chk.disabled)
            .map((chk) => chk.value);

        const tieneAlgunRol = rolesActivos.length > 0;
        const tieneRolComercial = rolesActivos.includes('CLIENTE')
            || rolesActivos.includes('PROVEEDOR')
            || rolesActivos.includes('DISTRIBUIDOR');
        const esSinDoc = selectTipoDoc?.value === 'SIN_DOC';
        if (colNombreComercial) {
            colNombreComercial.classList.toggle('d-none', !tieneRolComercial && !esSinDoc);
        }
        if (tieneAlgunRol && !tieneRolComercial && !esSinDoc && inputNombreComercial) {
            inputNombreComercial.value = '';
        }

        if (bloqueUbicacionGeoEl) {
            bloqueUbicacionGeoEl.classList.toggle('d-none', !tieneRolComercial);
        }
    }

    function syncDocumentoYTipoPersonaUi() {
        if (!selectTipoDoc || !inputNumDoc) {
            return;
        }

        const tipoDoc = selectTipoDoc.value;
        const cfg = DOC_CONFIG[tipoDoc] ?? DOC_CONFIG.DNI;
        const esExtranjero = tipoDoc === 'CE' || tipoDoc === 'PASAPORTE';
        const esSinDoc = tipoDoc === 'SIN_DOC';

        // Ocultar el campo de documento fiscal cuando se elige SIN_DOC (no mostrar código interno como input)
        if (colNumDoc) {
            colNumDoc.classList.toggle('d-none', esSinDoc);
        }
        if (sinDocRefWrap) {
            const mostrarRef = esSinDoc && codigoInternoActual !== '';
            sinDocRefWrap.classList.toggle('d-none', !mostrarRef);
            if (sinDocRefText) {
                sinDocRefText.innerHTML = mostrarRef
                    ? `Referencia interna: <span class="erp-mono fw-semibold">${escapeHtml(codigoInternoActual)}</span>`
                    : '';
            }
        }

        inputNumDoc.maxLength = cfg.maxlength;
        inputNumDoc.inputMode = cfg.inputmode;
        inputNumDoc.placeholder = cfg.placeholder;
        inputNumDoc.required = !esSinDoc;
        if (esSinDoc) {
            inputNumDoc.value = '';
            inputNumDoc.readOnly = true;
        } else if (!docBloqueadoActual) {
            inputNumDoc.readOnly = false;
        }

        if (numDocReq) numDocReq.classList.toggle('d-none', esSinDoc);
        if (nombresReq) nombresReq.classList.toggle('d-none', esSinDoc);
        if (apePatReq) apePatReq.classList.toggle('d-none', esSinDoc);

        // Botón de consulta externa visible únicamente para DNI y RUC (oculto en CE, Pasaporte y SIN_DOC)
        if (btnConsultarDoc) {
            const mostrarBuscar = Boolean(cfg.soportaApi) && !docBloqueadoActual && !esSinDoc;
            btnConsultarDoc.classList.toggle('d-none', !mostrarBuscar);
            btnConsultarDoc.disabled = esSinDoc || docBloqueadoActual;
        }

        const tipoPersona = esSinDoc ? 'NATURAL' : resolverTipoPersona(tipoDoc, inputNumDoc.value);
        if (inputTipoPersona) {
            inputTipoPersona.value = tipoPersona;
        }

        if (badgeTipoPersona) {
            if (esSinDoc) {
                badgeTipoPersona.textContent = 'Sin RUC/DNI';
                badgeTipoPersona.className = 'badge erp-badge-warning ms-auto';
            } else {
                badgeTipoPersona.textContent = tipoPersona === 'JURIDICA' ? 'Persona jurídica' : 'Persona natural';
                badgeTipoPersona.className = tipoPersona === 'JURIDICA'
                    ? 'badge erp-badge-primary ms-auto'
                    : 'badge erp-badge-info ms-auto';
            }
        }

        if (labelApePatText) {
            labelApePatText.textContent = esExtranjero ? 'Primer apellido' : 'Apellido paterno';
        }
        if (labelApeMatText) {
            labelApeMatText.textContent = esExtranjero ? 'Segundo apellido (opcional)' : 'Apellido materno';
        }

        const esJuridica = tipoPersona === 'JURIDICA';
        const esRucNatural = tipoDoc === 'RUC' && !esJuridica;

        if (bloqueNatural) {
            bloqueNatural.classList.toggle('d-none', esJuridica);
        }
        if (bloqueJuridica) {
            bloqueJuridica.classList.toggle('d-none', !esJuridica && !esRucNatural);
        }
        if (razonSocialReq) {
            razonSocialReq.classList.toggle('d-none', !esJuridica);
        }

        // Persona jurídica (RUC 20) no puede tener rol EMPLEADO
        if (roleEmpleadoCheck) {
            roleEmpleadoCheck.disabled = esJuridica;
            if (esJuridica && roleEmpleadoCheck.checked) {
                roleEmpleadoCheck.checked = false;
            }
            if (roleEmpleadoCard) {
                roleEmpleadoCard.title = esJuridica
                    ? 'El rol Empleado solo aplica a personas naturales (DNI, CE, Pasaporte o RUC 10).'
                    : '';
            }
        }

        if (docHelpEl) {
            if (docBloqueadoActual) {
                docHelpEl.textContent = `Documento bloqueado: este tercero ya tiene ${refsActuales} referencia(s) operativa(s). Solo puedes editar sus demás datos y roles.`;
            } else {
                docHelpEl.textContent = cfg.help;
            }
        }

        syncRoleCardsUi();
    }

    function asegurarCamposEditablesManualmente() {
        CAMPOS_AUTOCOMPLETABLES.forEach((el) => {
            if (!el) {
                return;
            }
            el.readOnly = false;
            el.disabled = false;
        });
        [inputNombreComercial, selectSucursal, inputTelefono, inputCorreo, inputObservaciones].forEach((el) => {
            if (!el) {
                return;
            }
            if ('readOnly' in el) {
                el.readOnly = false;
            }
            el.disabled = false;
        });
    }

    function tieneDatosIdentidadEscritos() {
        return Boolean(
            inputNombres.value.trim()
            || inputApePat.value.trim()
            || inputApeMat.value.trim()
            || inputRazonSocial.value.trim()
        );
    }

    function aplicarDatosLookup(datos, soloVacios = false) {
        const asignar = (el, valor) => {
            if (!el || !valor) {
                return;
            }
            if (soloVacios && el.value.trim() !== '') {
                return;
            }
            el.value = String(valor);
        };

        asignar(inputNombres, datos.nombres);
        asignar(inputApePat, datos.apellido_paterno);
        asignar(inputApeMat, datos.apellido_materno);
        asignar(inputRazonSocial, datos.razon_social);
        asignar(inputNombreComercial, datos.nombre_comercial);
        asignar(inputDireccion, datos.direccion);
        asignar(inputUbigeo, datos.ubigeo);
        asignar(inputDepartamento, datos.departamento);
        asignar(inputProvincia, datos.provincia);
        asignar(inputDistrito, datos.distrito);

        inputEstadoSunat.value = datos.estado_sunat ? String(datos.estado_sunat) : '';
        inputCondicionSunat.value = datos.condicion_sunat ? String(datos.condicion_sunat) : '';
        inputOrigenDatos.value = datos.tipo_documento === 'RUC' ? 'API_RUC' : 'API_DNI';
        autocompletadoDesdeApi = true;
        isDirty = true;

        asegurarCamposEditablesManualmente();
        syncDocumentoYTipoPersonaUi();
    }

    function renderBloqueRelacionadoHtml(rel) {
        if (!rel || !rel.id) {
            return '';
        }
        const rolesTexto = Array.isArray(rel.roles) && rel.roles.length > 0
            ? rel.roles.map((r) => ROLE_META[r]?.etiqueta ?? r).join(', ')
            : 'Sin roles activos';

        return `
            <div class="mt-2 pt-2 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span>
                    Posible registro relacionado (DNI / RUC 10): <strong>${escapeHtml(rel.nombre_completo)}</strong>
                    (<span class="erp-mono">${escapeHtml(rel.tipo_documento)} ${escapeHtml(rel.numero_documento)}</span> · ${escapeHtml(rolesTexto)}).
                </span>
                ${perms.editar
                    ? `<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-open-existing-id="${Number(rel.id)}">${renderIcon('editar', 'me-1')}Abrir ficha</button>`
                    : ''}
            </div>
        `;
    }

    async function consultarDocumentoExterno() {
        if (consultandoDoc || !selectTipoDoc || !inputNumDoc) {
            return;
        }

        const tipoDoc = selectTipoDoc.value;
        if (!['DNI', 'RUC'].includes(tipoDoc)) {
            return;
        }

        clearFieldError('numero_documento');
        clearFieldError('tipo_documento');

        const numero = inputNumDoc.value.replace(/\D+/g, '').trim();
        inputNumDoc.value = numero;
        syncDocumentoYTipoPersonaUi();

        if (tipoDoc === 'DNI' && numero.length !== 8) {
            applyFormErrors({ numero_documento: 'Ingresa los 8 dígitos del DNI antes de buscar.' });
            inputNumDoc.focus();
            return;
        }
        if (tipoDoc === 'RUC' && numero.length !== 11) {
            applyFormErrors({ numero_documento: 'Ingresa los 11 dígitos del RUC antes de buscar.' });
            inputNumDoc.focus();
            return;
        }

        const idActual = Number(inputId.value || 0);
        resetLookupFeedback();
        setLookupBusy(true);

        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/consultar-documento`, {
                method: 'POST',
                bodyJson: {
                    tipo_documento: tipoDoc,
                    numero_documento: numero,
                    excluir_id: idActual > 0 ? idActual : null,
                },
            });

            if (!res.ok) {
                applyFormErrors(res.errors);
                resetLookupFeedback();
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    renderLookupFeedback(
                        'warning',
                        `${escapeHtml(res.message || 'No se pudo completar la consulta.')} Puedes ingresar los datos manualmente.`
                    );
                }
                return;
            }

            const payload = res.data ?? {};
            const estado = String(payload.estado_consulta ?? 'SERVICIO_NO_DISPONIBLE');

            if (estado === 'YA_REGISTRADO' && payload.existente) {
                const ex = payload.existente;
                const rolesTxt = Array.isArray(ex.roles) && ex.roles.length > 0
                    ? ex.roles.map((r) => ROLE_META[r]?.etiqueta ?? r).join(', ')
                    : 'Sin roles activos';
                const btnAbrir = perms.editar
                    ? `<button type="button" class="btn btn-sm btn-primary py-0 px-2 mt-2" data-open-existing-id="${Number(ex.id)}">${renderIcon('editar', 'me-1')}Abrir ficha existente</button>`
                    : '';

                renderLookupFeedback(
                    'warning',
                    `<div>
                        <strong>Documento ya registrado:</strong> ${escapeHtml(ex.nombre_completo)}
                        (<span class="erp-mono">${escapeHtml(ex.tipo_documento)} ${escapeHtml(ex.numero_documento)}</span> · ${escapeHtml(ex.estado)} · Roles: ${escapeHtml(rolesTxt)}).
                    </div>
                    ${btnAbrir}`
                );
                return;
            }

            if (estado === 'ENCONTRADO' && payload.datos) {
                const datos = payload.datos;
                let soloVacios = false;

                if (tieneDatosIdentidadEscritos()) {
                    const reemplazar = await confirmarAccion({
                        titulo: '¿Reemplazar datos actuales?',
                        texto: 'Ya existen datos ingresados en este formulario. ¿Deseas reemplazarlos con la información del padrón o completar solo los campos vacíos?',
                        textoConfirmar: 'Reemplazar con padrón',
                        textoCancelar: 'Solo completar vacíos',
                        icono: 'question',
                        peligro: false,
                    });
                    soloVacios = !reemplazar;
                }

                aplicarDatosLookup(datos, soloVacios);

                const alertasSunat = [];
                const estSunat = String(datos.estado_sunat ?? '').trim().toUpperCase();
                const condSunat = String(datos.condicion_sunat ?? '').trim().toUpperCase();
                if (estSunat !== '' && estSunat !== 'ACTIVO') {
                    alertasSunat.push(`Estado SUNAT: ${estSunat}`);
                }
                if (condSunat !== '' && condSunat !== 'HABIDO') {
                    alertasSunat.push(`Condición: ${condSunat}`);
                }

                const badgeSunatHtml = alertasSunat.length > 0
                    ? `<div><span class="badge erp-badge-warning">${renderIcon('advertencia', 'me-1')}${escapeHtml(alertasSunat.join(' · '))}</span></div>`
                    : '';
                const relacionadoHtml = renderBloqueRelacionadoHtml(payload.posible_relacionado);

                if (badgeSunatHtml !== '' || relacionadoHtml !== '') {
                    renderLookupFeedback('warning', `${badgeSunatHtml}${relacionadoHtml}`);
                } else {
                    resetLookupFeedback();
                }

                return;
            }

            // NO_ENCONTRADO | NO_CONFIGURADO | CUOTA_AGOTADA | LIMITE_USUARIO | SERVICIO_NO_DISPONIBLE
            const mensajeFallback = payload.mensaje || 'No se obtuvieron datos del servicio externo. Puedes ingresar todos los datos manualmente.';
            renderLookupFeedback(
                'warning',
                `<div>${escapeHtml(mensajeFallback)}</div>${renderBloqueRelacionadoHtml(payload.posible_relacionado)}`
            );
        } catch {
            renderLookupFeedback(
                'warning',
                'No fue posible conectar con el servicio de consulta en este momento. Todos los campos permanecen habilitados para registro manual.'
            );
        } finally {
            setLookupBusy(false);
            asegurarCamposEditablesManualmente();
        }
    }

    function abrirModalNuevo() {
        if (!form || !modal) {
            return;
        }

        form.reset();
        clearFormErrors();
        resetLookupFeedback();
        setLookupBusy(false);

        inputId.value = '';
        inputOrigenDatos.value = 'MANUAL';
        inputEstadoSunat.value = '';
        inputCondicionSunat.value = '';
        selectTipoDoc.value = 'DNI';
        selectTipoDoc.disabled = false;
        inputNumDoc.readOnly = false;
        docBloqueadoActual = false;
        refsActuales = 0;
        codigoInternoActual = '';
        autocompletadoDesdeApi = false;

        roleCheckboxes.forEach((chk) => {
            chk.checked = false;
            chk.disabled = false;
        });

        if (rolesInactivosInfoEl) {
            rolesInactivosInfoEl.classList.add('d-none');
        }
        if (collapseUbicacionGeoEl) {
            collapseUbicacionGeoEl.classList.remove('show');
        }

        if (selectSucursal && Number(selectSucursal.dataset.unicaId || 0) > 0) {
            selectSucursal.value = selectSucursal.dataset.unicaId;
        }

        asegurarCamposEditablesManualmente();
        modalTitleText.textContent = 'Nuevo tercero';
        syncDocumentoYTipoPersonaUi();
        syncRoleCardsUi();
        isDirty = false;
        modal.show();
    }

    async function abrirModalEditar(itemCacheado) {
        if (!form || !modal) {
            return;
        }

        let item = itemCacheado;
        try {
            const res = await apiFetch(`${baseUrl}/directorio/terceros/detalle?id=${encodeURIComponent(String(itemCacheado.id))}`);
            if (res.ok && res.data && res.data.id) {
                item = res.data;
            }
        } catch {
            // Respaldo silencioso con los datos cacheados de la fila
        }

        form.reset();
        clearFormErrors();
        resetLookupFeedback();
        setLookupBusy(false);

        inputId.value = String(item.id);
        inputOrigenDatos.value = item.origen_datos || 'MANUAL';
        inputEstadoSunat.value = item.estado_sunat || '';
        inputCondicionSunat.value = item.condicion_sunat || '';
        autocompletadoDesdeApi = String(item.origen_datos || '').startsWith('API_');

        selectTipoDoc.value = item.tipo_documento || 'DNI';
        codigoInternoActual = item.codigo_interno || '';
        inputNumDoc.value = item.tipo_documento === 'SIN_DOC'
            ? ''
            : (item.numero_documento || '');

        refsActuales = Number(item.referencias_total ?? 0);
        // Un tercero SIN_DOC SÍ puede regularizarse asignándole DNI/RUC incluso si ya tiene historial,
        // siempre que el usuario cuente con el permiso `directorio.terceros.regularizar_doc`.
        const sinPermisoRegularizar = item.tipo_documento === 'SIN_DOC' && !perms.regularizar_doc;
        docBloqueadoActual = (item.tipo_documento !== 'SIN_DOC' && refsActuales > 0) || sinPermisoRegularizar;
        selectTipoDoc.disabled = docBloqueadoActual;
        inputNumDoc.readOnly = docBloqueadoActual || item.tipo_documento === 'SIN_DOC';

        inputNombres.value = item.nombres ?? '';
        inputApePat.value = item.apellido_paterno ?? '';
        inputApeMat.value = item.apellido_materno ?? '';
        inputRazonSocial.value = item.razon_social ?? '';
        inputNombreComercial.value = item.nombre_comercial ?? '';
        const sucursalUnicaId = Number(selectSucursal?.dataset.unicaId || 0);
        selectSucursal.value = item.sucursal_id
            ? String(item.sucursal_id)
            : (sucursalUnicaId > 0 ? String(sucursalUnicaId) : '');
        inputTelefono.value = item.telefono ?? '';
        inputCorreo.value = item.correo ?? '';
        inputDireccion.value = item.direccion ?? '';
        inputUbigeo.value = item.ubigeo ?? '';
        inputDepartamento.value = item.departamento ?? '';
        inputProvincia.value = item.provincia ?? '';
        inputDistrito.value = item.distrito ?? '';
        inputObservaciones.value = item.observaciones ?? '';

        const rolesActivos = Array.isArray(item.roles) ? item.roles : [];
        roleCheckboxes.forEach((chk) => {
            chk.checked = rolesActivos.includes(chk.value);
        });

        const rolesInactivos = Array.isArray(item.roles_inactivos) ? item.roles_inactivos : [];
        if (rolesInactivosInfoEl && rolesInactivosTextEl) {
            if (rolesInactivos.length > 0) {
                const etiquetas = rolesInactivos.map((r) => ROLE_META[r]?.etiqueta ?? r).join(', ');
                rolesInactivosTextEl.textContent = `Roles con historial inactivo: ${etiquetas}. Puedes reactivarlos marcando su interruptor.`;
                rolesInactivosInfoEl.classList.remove('d-none');
            } else {
                rolesInactivosInfoEl.classList.add('d-none');
            }
        }

        if (collapseUbicacionGeoEl) {
            collapseUbicacionGeoEl.classList.remove('show');
        }

        asegurarCamposEditablesManualmente();
        modalTitleText.textContent = `Editar tercero — ${item.nombre_completo}`;
        syncDocumentoYTipoPersonaUi();
        syncRoleCardsUi();
        isDirty = false;
        modal.show();
    }

    // Eventos reactivos dentro del formulario
    selectTipoDoc?.addEventListener('change', () => {
        resetLookupFeedback();
        clearFieldError('numero_documento');
        if (inputNumDoc) {
            if (selectTipoDoc.value === 'SIN_DOC') {
                inputNumDoc.value = '';
                inputEstadoSunat.value = '';
                inputCondicionSunat.value = '';
            } else if (['DNI', 'RUC'].includes(selectTipoDoc.value)) {
                inputNumDoc.value = inputNumDoc.value.replace(/\D+/g, '');
            } else {
                inputNumDoc.value = inputNumDoc.value.replace(/[^A-Za-z0-9]+/g, '').toUpperCase();
                // Limpiar metadatos exclusivos de RUC al pasar a documento extranjero
                inputEstadoSunat.value = '';
                inputCondicionSunat.value = '';
            }
        }
        syncDocumentoYTipoPersonaUi();
    });

    inputNumDoc?.addEventListener('input', () => {
        if (selectTipoDoc) {
            if (['DNI', 'RUC'].includes(selectTipoDoc.value)) {
                const soloDigitos = inputNumDoc.value.replace(/\D+/g, '');
                if (soloDigitos !== inputNumDoc.value) {
                    inputNumDoc.value = soloDigitos;
                }
            } else {
                const alfanum = inputNumDoc.value.replace(/[^A-Za-z0-9]+/g, '');
                if (alfanum !== inputNumDoc.value) {
                    inputNumDoc.value = alfanum;
                }
            }
        }
        syncDocumentoYTipoPersonaUi();
    });

    inputNumDoc?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (selectTipoDoc && ['DNI', 'RUC'].includes(selectTipoDoc.value) && !docBloqueadoActual) {
                consultarDocumentoExterno();
            }
        }
    });

    btnConsultarDoc?.addEventListener('click', consultarDocumentoExterno);

    // Abrir ficha existente o relacionada directamente desde el aviso inline
    lookupFeedbackEl?.addEventListener('click', async (event) => {
        const btnAbrir = event.target.closest('button[data-open-existing-id]');
        if (!btnAbrir) {
            return;
        }
        const existingId = Number(btnAbrir.dataset.openExistingId || 0);
        if (existingId <= 0) {
            return;
        }
        const existenteCache = cache.get(existingId) ?? { id: existingId, nombre_completo: 'Tercero' };
        isDirty = false;
        await abrirModalEditar(existenteCache);
    });

    // Trazabilidad: si el usuario edita manualmente un dato traído del API, marcar API_EDITADO
    CAMPOS_AUTOCOMPLETABLES.forEach((el) => {
        el?.addEventListener('input', () => {
            if (autocompletadoDesdeApi && ['API_DNI', 'API_RUC'].includes(inputOrigenDatos.value)) {
                inputOrigenDatos.value = 'API_EDITADO';
            }
        });
    });

    roleCheckboxes.forEach((chk) => {
        chk.addEventListener('change', syncRoleCardsUi);
    });

    form?.addEventListener('input', () => {
        isDirty = true;
    });
    form?.addEventListener('change', () => {
        isDirty = true;
    });

    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!isDirty) {
            return;
        }
        event.preventDefault();
        confirmarAccion({
            titulo: 'Cambios sin guardar',
            texto: 'Tienes cambios pendientes en el formulario del tercero. ¿Deseas descartarlos?',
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

    window.addEventListener('erp:force-close-modals', () => {
        isDirty = false;
    });

    async function enviarFormularioTercero(confirmarDuplicado = false) {
        clearFormErrors();

        const id = Number(inputId.value || 0);
        const esEdicion = id > 0;
        const rolesSeleccionados = roleCheckboxes
            .filter((chk) => chk.checked && !chk.disabled)
            .map((chk) => chk.value);

        const payload = {
            id,
            tipo_documento: selectTipoDoc.value,
            numero_documento: selectTipoDoc.value === 'SIN_DOC' ? '' : inputNumDoc.value.trim(),
            tipo_persona: inputTipoPersona.value,
            nombres: inputNombres.value.trim(),
            apellido_paterno: inputApePat.value.trim(),
            apellido_materno: inputApeMat.value.trim(),
            razon_social: inputRazonSocial.value.trim(),
            nombre_comercial: inputNombreComercial.value.trim(),
            sucursal_id: selectSucursal.value ? Number(selectSucursal.value) : null,
            telefono: inputTelefono.value.trim(),
            correo: inputCorreo.value.trim(),
            direccion: inputDireccion.value.trim(),
            ubigeo: inputUbigeo.value.trim(),
            departamento: inputDepartamento.value.trim(),
            provincia: inputProvincia.value.trim(),
            distrito: inputDistrito.value.trim(),
            observaciones: inputObservaciones.value.trim(),
            origen_datos: inputOrigenDatos.value || 'MANUAL',
            estado_sunat: inputEstadoSunat.value.trim(),
            condicion_sunat: inputCondicionSunat.value.trim(),
            roles: rolesSeleccionados,
            confirmar_duplicado_sin_doc: confirmarDuplicado,
        };

        setSaving(true, esEdicion ? 'Actualizando...' : 'Guardando...');
        try {
            const url = `${baseUrl}/directorio/terceros/${esEdicion ? 'editar' : 'crear'}`;
            const res = await apiFetch(url, { method: 'POST', bodyJson: payload });

            if (!res.ok) {
                if (res.data?.requiere_confirmacion_duplicado && Array.isArray(res.data?.posibles_duplicados)) {
                    const lista = res.data.posibles_duplicados
                        .map((d) => {
                            const idTxt = d.tipo_documento === 'SIN_DOC'
                                ? `Sin RUC/DNI · ${d.codigo_interno || ''}`
                                : `${d.tipo_documento} ${d.numero_documento || ''}`;
                            const extra = [d.telefono, d.direccion].filter(Boolean).join(' · ');
                            return `• ${d.nombre_completo} (${idTxt}${extra ? ' · ' + extra : ''})`;
                        })
                        .join('\n');
                    const confirmar = await confirmarAccion({
                        titulo: 'Posibles duplicados encontrados',
                        texto: `${res.message}\n\n${lista}\n\n¿Deseas crear este registro de todas formas?`,
                        textoConfirmar: 'Sí, crear igual',
                        textoCancelar: 'Cancelar y revisar',
                        icono: 'warning',
                        peligro: false,
                    });
                    if (confirmar) {
                        await enviarFormularioTercero(true);
                    }
                    return;
                }

                applyFormErrors(res.errors);
                if (!res.errors || Object.keys(res.errors).length === 0) {
                    mostrarToast({ mensaje: res.message || 'No se pudo guardar el tercero.', tipo: 'error' });
                }
                return;
            }

            isDirty = false;
            modal?.hide();
            mostrarToast({ mensaje: res.message, tipo: 'exito' });
            await tabla.reload();

            const rel = res.data?.posible_relacionado;
            if (!esEdicion && rel && rel.numero_documento) {
                await mostrarAlerta({
                    titulo: 'Posible registro relacionado (DNI / RUC 10)',
                    texto: `Se guardó el tercero correctamente. Ten en cuenta que ya existe en el directorio "${rel.nombre_completo}" con ${rel.tipo_documento} ${rel.numero_documento}.`,
                    icono: 'info',
                    textoBoton: 'Entendido',
                });
            }
        } catch {
            mostrarToast({ mensaje: 'Error de conexión al guardar el tercero.', tipo: 'error' });
        } finally {
            setSaving(false);
        }
    }

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        await enviarFormularioTercero(false);
    });

    function renderRoleBadges(roles) {
        if (!Array.isArray(roles) || roles.length === 0) {
            return '<span class="small text-muted">Sin roles activos</span>';
        }

        const html = roles.map((rol) => {
            const meta = ROLE_META[rol] ?? { etiqueta: rol, icono: 'terceros', badgeClass: 'erp-badge-primary' };
            return `<span class="badge ${meta.badgeClass} erp-terceros-role-badge">${renderIcon(meta.icono)}${escapeHtml(meta.etiqueta)}</span>`;
        });

        return `<div class="erp-terceros-roles-wrap">${html.join('')}</div>`;
    }

    function renderSunatAlert(item) {
        const estadoSunat = String(item.estado_sunat ?? '').trim().toUpperCase();
        const condicionSunat = String(item.condicion_sunat ?? '').trim().toUpperCase();
        const alertas = [];

        if (estadoSunat !== '' && estadoSunat !== 'ACTIVO') {
            alertas.push(`SUNAT: ${estadoSunat}`);
        }
        if (condicionSunat !== '' && condicionSunat !== 'HABIDO') {
            alertas.push(condicionSunat);
        }

        if (alertas.length === 0) {
            return '';
        }

        return `<div class="mt-1"><span class="badge erp-badge-warning">${renderIcon('advertencia', 'me-1')}${escapeHtml(alertas.join(' · '))}</span></div>`;
    }

    const tabla = createServerTable({
        endpoint: `${baseUrl}/directorio/terceros/listar`,
        tbody,
        tableWrapper,
        stateEl,
        summaryEl,
        paginationEl,
        perPageSelect,
        searchInput,
        clearFiltersBtn: btnLimpiar,
        extraFilters: [
            { name: 'rol', element: filterRol },
            { name: 'tipo_persona', element: filterTipoPersona },
            { name: 'tipo_documento', element: filterTipoDoc },
            { name: 'estado', element: filterEstado },
        ],
        emptyTitle: 'Sin terceros registrados',
        emptyMessage: 'Aún no hay clientes, proveedores, distribuidores ni empleados en el directorio.',
        emptyFilteredMessage: 'No se encontraron terceros con los filtros aplicados.',
        onLoaded: ({ items, data }) => {
            cache.clear();
            items.forEach((it) => cache.set(Number(it.id), it));

            const r = data?.resumen ?? {};
            if (kpiActivos) kpiActivos.textContent = String(r.activos ?? 0);
            if (kpiClientes) kpiClientes.textContent = String(r.clientes ?? 0);
            if (kpiProveedores) kpiProveedores.textContent = String(r.proveedores ?? 0);
            if (kpiDistribuidores) kpiDistribuidores.textContent = String(r.distribuidores ?? 0);
            if (kpiEmpleados) kpiEmpleados.textContent = String(r.empleados ?? 0);
        },
        renderRow: (item) => {
            const id = Number(item.id);
            const activo = item.estado === 'ACTIVO';
            const tipoPersonaTexto = item.tipo_persona === 'JURIDICA' ? 'Persona jurídica' : 'Persona natural';
            const badgeEstado = activo
                ? `<span class="badge erp-badge-success">${renderIcon('activo', 'me-1')}ACTIVO</span>`
                : `<span class="badge erp-badge-danger">${renderIcon('inactivo', 'me-1')}INACTIVO</span>`;

            const nombreRaw = String(item.nombre_completo ?? '').trim();
            const nombreVis = abreviarRazonSocial(nombreRaw) || '—';
            const nombreTitleAttr = nombreRaw !== '' && nombreRaw !== nombreVis
                ? ` title="${escapeHtml(nombreRaw)}"`
                : '';

            const comercialHtml = item.nombre_comercial
                && item.nombre_comercial.toLowerCase() !== nombreRaw.toLowerCase()
                && item.nombre_comercial.toLowerCase() !== nombreVis.toLowerCase()
                ? `<div class="small text-secondary">${escapeHtml(item.nombre_comercial)}</div>`
                : '';

            const sucursalHtml = tieneMultiplesSucursales && item.sucursal_nombre
                ? `<div class="erp-terceros-doc-meta">${renderIcon('sucursales', 'me-1')}${escapeHtml(item.sucursal_nombre)}</div>`
                : '';

            const contactoLineas = [];
            if (item.telefono) {
                contactoLineas.push(
                    `<div class="erp-terceros-contact-line erp-mono text-dark">${renderIcon('telefono', 'text-secondary')}${escapeHtml(item.telefono)}</div>`
                );
            }
            if (item.correo) {
                contactoLineas.push(
                    `<div class="erp-terceros-contact-line text-secondary">${renderIcon('correo', 'text-secondary')}${escapeHtml(item.correo)}</div>`
                );
            }
            const dist = String(item.distrito ?? '').trim();
            const prov = String(item.provincia ?? '').trim();
            const partesGeo = [];
            if (dist) {
                partesGeo.push(dist);
            }
            if (prov && prov.toUpperCase() !== dist.toUpperCase()) {
                partesGeo.push(prov);
            }
            const dir = String(item.direccion ?? '').trim();
            const ubicacion = dir || partesGeo.join(', ');
            if (ubicacion) {
                contactoLineas.push(
                    `<div class="erp-terceros-contact-line text-muted">${renderIcon('ubicacion', 'text-secondary')}${escapeHtml(ubicacion)}</div>`
                );
            }

            const btns = [];
            const rolesActivos = Array.isArray(item.roles) ? item.roles : [];
            const rolesInactivos = Array.isArray(item.roles_inactivos) ? item.roles_inactivos : [];
            const esEmpleado = item.tipo_persona === 'NATURAL'
                && (rolesActivos.includes('EMPLEADO') || rolesInactivos.includes('EMPLEADO'));
            if (perms.ficha_ver && esEmpleado) {
                btns.push(
                    `<button type="button" class="btn btn-outline-secondary erp-org-action-btn" data-action="ficha-empleado" data-id="${id}" title="Ver ficha de identificación del empleado">${renderIcon('empleado')}</button>`
                );
            }
            if (perms.editar) {
                btns.push(
                    `<button type="button" class="btn btn-outline-primary erp-org-action-btn" data-action="editar" data-id="${id}" title="Editar tercero">${renderIcon('editar')}</button>`
                );
            }
            if (perms.estado) {
                if (activo) {
                    btns.push(
                        `<button type="button" class="btn btn-outline-warning erp-org-action-btn" data-action="estado" data-id="${id}" data-next="INACTIVO" title="Desactivar tercero">${renderIcon('inactivo')}</button>`
                    );
                } else {
                    btns.push(
                        `<button type="button" class="btn btn-outline-success erp-org-action-btn" data-action="estado" data-id="${id}" data-next="ACTIVO" title="Activar tercero">${renderIcon('activo')}</button>`
                    );
                }
            }
            const refsTotal = Number(item.referencias_total ?? 0);
            if (perms.eliminar && refsTotal === 0) {
                btns.push(
                    `<button type="button" class="btn btn-outline-danger erp-org-action-btn" data-action="eliminar" data-id="${id}" title="Eliminar tercero sin referencias vinculadas">${renderIcon('eliminar')}</button>`
                );
            }

            const esSinDoc = item.tipo_documento === 'SIN_DOC';
            const docCellHtml = esSinDoc
                ? `<div class="erp-mono fw-semibold text-warning-emphasis">
                        <span class="badge erp-badge-warning me-1">Sin RUC/DNI</span>${escapeHtml(item.codigo_interno || '—')}
                   </div>
                   <div class="erp-terceros-doc-meta">Regularización pendiente</div>`
                : `<div class="erp-mono fw-semibold text-primary">
                        <span class="badge bg-light text-secondary border me-1">${escapeHtml(item.tipo_documento)}</span>${escapeHtml(item.numero_documento)}
                   </div>
                   <div class="erp-terceros-doc-meta">${escapeHtml(tipoPersonaTexto)}</div>`;

            return `
                <tr>
                    <td class="text-nowrap">
                        ${docCellHtml}
                        ${renderSunatAlert(item)}
                    </td>
                    <td>
                        <div class="fw-semibold text-dark"${nombreTitleAttr}>${escapeHtml(nombreVis)}</div>
                        ${comercialHtml}
                        ${sucursalHtml}
                    </td>
                    <td>${renderRoleBadges(item.roles)}</td>
                    <td class="small">${contactoLineas.length ? contactoLineas.join('') : '<span class="text-muted">Sin datos de contacto</span>'}</td>
                    <td class="text-center">${badgeEstado}</td>
                    <td class="text-end"><div class="erp-org-actions">${btns.join('')}</div></td>
                </tr>
            `;
        },
    });

    btnNuevo?.addEventListener('click', abrirModalNuevo);

    tbody.addEventListener('click', async (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn) {
            return;
        }

        const id = Number(btn.dataset.id);
        const item = cache.get(id);
        if (!item) {
            return;
        }

        if (btn.dataset.action === 'ficha-empleado') {
            await fichaEmpleadoModal?.abrir(id);
            return;
        }

        if (btn.dataset.action === 'editar') {
            await abrirModalEditar(item);
            return;
        }

        if (btn.dataset.action === 'estado') {
            const nextEstado = String(btn.dataset.next ?? '');
            const desactivar = nextEstado === 'INACTIVO';
            const ok = await confirmarAccion({
                titulo: desactivar ? '¿Desactivar tercero?' : '¿Activar tercero?',
                texto: desactivar
                    ? `"${item.nombre_completo}" (${item.tipo_documento === 'SIN_DOC' ? 'Sin RUC/DNI ' + (item.codigo_interno || '') : item.tipo_documento + ' ' + item.numero_documento}) dejará de estar disponible para nuevas operaciones, conservando su historial y roles.`
                    : `"${item.nombre_completo}" volverá a estar disponible en el directorio.`,
                textoConfirmar: desactivar ? 'Desactivar' : 'Activar',
                icono: desactivar ? 'warning' : 'question',
                peligro: desactivar,
            });
            if (!ok) {
                return;
            }

            try {
                const res = await apiFetch(`${baseUrl}/directorio/terceros/estado`, {
                    method: 'POST',
                    bodyJson: { id, estado: nextEstado },
                });
                if (!res.ok) {
                    mostrarToast({ mensaje: res.message || 'No se pudo cambiar el estado.', tipo: 'error' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al cambiar el estado del tercero.', tipo: 'error' });
            }
            return;
        }

        if (btn.dataset.action === 'eliminar') {
            const ok = await confirmarAccion({
                titulo: '¿Eliminar tercero?',
                texto: `Se eliminará lógicamente "${item.nombre_completo}" (${item.tipo_documento === 'SIN_DOC' ? 'Sin RUC/DNI ' + (item.codigo_interno || '') : item.tipo_documento + ' ' + item.numero_documento}) al no tener operaciones vinculadas. Esta acción quedará registrada en Auditoría.`,
                textoConfirmar: 'Sí, eliminar',
                icono: 'warning',
                peligro: true,
            });
            if (!ok) {
                return;
            }

            try {
                const res = await apiFetch(`${baseUrl}/directorio/terceros/eliminar`, {
                    method: 'POST',
                    bodyJson: { id },
                });
                if (!res.ok) {
                    mostrarToast({ mensaje: res.message || 'No se pudo eliminar el tercero.', tipo: 'error' });
                    return;
                }
                mostrarToast({ mensaje: res.message, tipo: 'exito' });
                await tabla.reload();
            } catch {
                mostrarToast({ mensaje: 'Error de conexión al eliminar el tercero.', tipo: 'error' });
            }
        }
    });

    tabla.load();
}
