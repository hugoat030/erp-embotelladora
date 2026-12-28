<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sucursales */
$sucursales = isset($sucursales) && is_array($sucursales) ? $sucursales : [];
/** @var array<int, array<string, mixed>> $listasPrecios */
$listasPrecios = isset($listasPrecios) && is_array($listasPrecios) ? $listasPrecios : [];

$rolesDefinicion = [
    'CLIENTE' => [
        'etiqueta'    => 'Cliente',
        'descripcion' => 'Compras de bebidas, despachos y envases retornables',
        'icono'       => 'cliente',
    ],
    'PROVEEDOR' => [
        'etiqueta'    => 'Proveedor',
        'descripcion' => 'Insumos, preformas, tapas, empaques y servicios',
        'icono'       => 'proveedor',
    ],
    'DISTRIBUIDOR' => [
        'etiqueta'    => 'Distribuidor',
        'descripcion' => 'Canal mayorista, rutas y comercialización',
        'icono'       => 'distribuidor',
    ],
    'EMPLEADO' => [
        'etiqueta'    => 'Empleado',
        'descripcion' => 'Colaborador interno del directorio (no otorga acceso de login)',
        'icono'       => 'empleado',
    ],
];
?>
<div class="modal fade" id="modalTercero" tabindex="-1" aria-labelledby="modalTerceroTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <form id="formTercero" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalTerceroTitle">
                    <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalTerceroTitleText">Nuevo tercero</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                    <input type="hidden" id="ter_id" name="id" value="">
                    <input type="hidden" id="ter_tipo_persona" name="tipo_persona" value="NATURAL">
                    <input type="hidden" id="ter_origen_datos" name="origen_datos" value="MANUAL">
                    <input type="hidden" id="ter_estado_sunat" name="estado_sunat" value="">
                    <input type="hidden" id="ter_condicion_sunat" name="condicion_sunat" value="">

                    <!-- Bloque 1: Identificación -->
                    <div class="erp-tercero-section-title">
                        <i class="<?= htmlspecialchars($icons['documento'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span>1. Identificación</span>
                        <span class="badge erp-badge-info ms-auto" id="terTipoPersonaBadge">Persona natural</span>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4" id="terColTipoDocumento">
                            <label for="ter_tipo_documento" class="form-label small fw-semibold">
                                Tipo de documento <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="ter_tipo_documento" name="tipo_documento" required>
                                <option value="DNI" selected>DNI (8 dígitos)</option>
                                <option value="RUC">RUC (11 dígitos)</option>
                                <option value="CE">Carné de Extranjería (CE)</option>
                                <option value="PASAPORTE">Pasaporte</option>
                                <option value="SIN_DOC">Sin documento por ahora</option>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo_documento"></div>
                        </div>

                        <div class="col-12 col-md-8 d-none" id="terSinDocRefWrap">
                            <div class="small text-secondary pt-md-4 mt-md-1" id="terSinDocRefText"></div>
                        </div>

                        <div class="col-12 col-md-8" id="terColNumeroDocumento">
                            <label for="ter_numero_documento" class="form-label small fw-semibold">
                                Número de documento <span class="text-danger" id="terNumDocReq">*</span>
                            </label>
                            <div class="input-group" id="terDocumentoInputGroup">
                                <input
                                    type="text"
                                    class="form-control erp-mono text-uppercase"
                                    id="ter_numero_documento"
                                    name="numero_documento"
                                    maxlength="8"
                                    inputmode="numeric"
                                    placeholder="Ej. 45678912"
                                    autocomplete="off"
                                    required
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-primary d-inline-flex align-items-center gap-1"
                                    id="btnConsultarDocTercero"
                                    title="Consultar padrón RENIEC / SUNAT (solo DNI o RUC)"
                                >
                                    <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Buscar</span>
                                </button>
                            </div>
                            <div class="invalid-feedback d-block" data-error-for="numero_documento"></div>
                            <div id="terLookupFeedback" class="d-none mt-2" role="status" aria-live="polite"></div>
                        </div>
                    </div>

                    <!-- Campos Persona Natural -->
                    <div class="row g-3 mb-3" id="terBloqueNatural">
                        <div class="col-12 col-md-4">
                            <label for="ter_nombres" class="form-label small fw-semibold">
                                Nombres <span class="text-danger" id="terNombresReq">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_nombres"
                                name="nombres"
                                maxlength="100"
                                placeholder="Ej. Juan Carlos"
                            >
                            <div class="invalid-feedback" data-error-for="nombres"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="ter_apellido_paterno" class="form-label small fw-semibold">
                                <span id="terLabelApePatText">Apellido paterno</span> <span class="text-danger" id="terApePatReq">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_apellido_paterno"
                                name="apellido_paterno"
                                maxlength="80"
                                placeholder="Ej. Quispe"
                            >
                            <div class="invalid-feedback" data-error-for="apellido_paterno"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="ter_apellido_materno" class="form-label small fw-semibold">
                                <span id="terLabelApeMatText">Apellido materno</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_apellido_materno"
                                name="apellido_materno"
                                maxlength="80"
                                placeholder="Ej. Ramos"
                            >
                            <div class="invalid-feedback" data-error-for="apellido_materno"></div>
                        </div>
                    </div>

                    <!-- Campos Persona Jurídica / Razón Social -->
                    <div class="row g-3 mb-3 d-none" id="terBloqueJuridica">
                        <div class="col-12">
                            <label for="ter_razon_social" class="form-label small fw-semibold">
                                Razón social <span class="text-danger" id="terRazonSocialReq">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_razon_social"
                                name="razon_social"
                                maxlength="180"
                                placeholder="Ej. DISTRIBUIDORA DEL SUR S.A.C."
                            >
                            <div class="invalid-feedback" data-error-for="razon_social"></div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <label for="ter_direccion" class="form-label small fw-semibold">Dirección</label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_direccion"
                                name="direccion"
                                maxlength="255"
                                placeholder="Av. / Jr. / Mz. y referencia..."
                            >
                            <div class="invalid-feedback" data-error-for="direccion"></div>
                        </div>
                    </div>

                    <!-- Bloque 2: Roles múltiples no excluyentes -->
                    <div class="erp-tercero-section-title">
                        <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span>2. Roles en el directorio <span class="text-danger">*</span></span>
                    </div>

                    <div class="row g-2 mb-2" id="terRolesGrid">
                        <?php foreach ($rolesDefinicion as $codigoRol => $metaRol): ?>
                            <div class="col-6">
                                <label class="erp-tercero-role-card w-100 h-100 mb-0" for="ter_rol_<?= htmlspecialchars(strtolower($codigoRol), ENT_QUOTES, 'UTF-8') ?>" data-role-card="<?= htmlspecialchars($codigoRol, ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="form-check form-switch m-0">
                                            <input
                                                class="form-check-input erp-tercero-role-checkbox"
                                                type="checkbox"
                                                role="switch"
                                                id="ter_rol_<?= htmlspecialchars(strtolower($codigoRol), ENT_QUOTES, 'UTF-8') ?>"
                                                name="roles[]"
                                                value="<?= htmlspecialchars($codigoRol, ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                        </div>
                                        <div class="fw-semibold small text-dark d-flex align-items-center gap-1">
                                            <i class="<?= htmlspecialchars($icons[$metaRol['icono']] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                            <span><?= htmlspecialchars($metaRol['etiqueta'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="invalid-feedback d-block mb-2" data-error-for="roles"></div>

                    <div class="erp-tercero-inline-notice is-muted d-none mb-3" id="terRolesInactivosInfo">
                        <i class="<?= htmlspecialchars($icons['reloj'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-secondary flex-shrink-0" aria-hidden="true"></i>
                        <span id="terRolesInactivosText"></span>
                    </div>

                    <!-- Bloque 3: Contacto y detalles -->
                    <div class="erp-tercero-section-title mt-3">
                        <i class="<?= htmlspecialchars($icons['ubicacion'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span>3. Contacto y detalles</span>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-7 d-none" id="terColNombreComercial">
                            <label for="ter_nombre_comercial" class="form-label small fw-semibold">
                                Nombre comercial / Rótulo
                            </label>
                            <input
                                type="text"
                                class="form-control text-uppercase"
                                id="ter_nombre_comercial"
                                name="nombre_comercial"
                                maxlength="150"
                                placeholder="Ej. Bodega Don Pepe, Distribuidora Norte..."
                            >
                            <div class="invalid-feedback" data-error-for="nombre_comercial"></div>
                        </div>

                        <?php $sucursalUnicaId = count($sucursales) === 1 ? (int) $sucursales[0]['id'] : 0; ?>
                        <div class="col-12 col-md-5<?= $sucursalUnicaId > 0 ? ' d-none' : '' ?>" id="terColSucursal">
                            <label for="ter_sucursal_id" class="form-label small fw-semibold">
                                Sucursal de referencia
                            </label>
                            <select class="form-select" id="ter_sucursal_id" name="sucursal_id" data-unica-id="<?= $sucursalUnicaId ?>">
                                <option value="">Sin sucursal específica</option>
                                <?php foreach ($sucursales as $suc): ?>
                                    <option value="<?= (int) $suc['id'] ?>"<?= $sucursalUnicaId === (int) $suc['id'] ? ' selected' : '' ?>>
                                        <?= htmlspecialchars((string) $suc['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="sucursal_id"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="ter_telefono" class="form-label small fw-semibold">Teléfono / Celular</label>
                            <input
                                type="tel"
                                class="form-control erp-mono"
                                id="ter_telefono"
                                name="telefono"
                                maxlength="25"
                                placeholder="Ej. 999888777"
                            >
                            <div class="invalid-feedback" data-error-for="telefono"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="ter_correo" class="form-label small fw-semibold">Correo electrónico</label>
                            <input
                                type="email"
                                class="form-control"
                                id="ter_correo"
                                name="correo"
                                maxlength="120"
                                placeholder="contacto@ejemplo.pe"
                            >
                            <div class="invalid-feedback" data-error-for="correo"></div>
                        </div>

                        <div class="col-12 d-none" id="terBloqueUbicacionGeo">
                            <button
                                class="btn btn-sm btn-link text-decoration-none px-0 d-inline-flex align-items-center gap-1 fw-semibold text-secondary"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#terCollapseUbicacionGeo"
                                aria-expanded="false"
                                aria-controls="terCollapseUbicacionGeo"
                            >
                                <i class="<?= htmlspecialchars($icons['ubicacion'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Ubicación geográfica / Ubigeo (opcional)</span>
                            </button>

                            <div class="collapse mt-2" id="terCollapseUbicacionGeo">
                                <div class="row g-3">
                                    <div class="col-12 col-md-3">
                                        <label for="ter_ubigeo" class="form-label small fw-semibold">Ubigeo</label>
                                        <input
                                            type="text"
                                            class="form-control erp-mono"
                                            id="ter_ubigeo"
                                            name="ubigeo"
                                            maxlength="6"
                                            inputmode="numeric"
                                            placeholder="150101"
                                        >
                                        <div class="invalid-feedback" data-error-for="ubigeo"></div>
                                    </div>

                                    <div class="col-12 col-md-3">
                                        <label for="ter_departamento" class="form-label small fw-semibold">Departamento</label>
                                        <input
                                            type="text"
                                            class="form-control text-uppercase"
                                            id="ter_departamento"
                                            name="departamento"
                                            maxlength="80"
                                            placeholder="Ej. Lima"
                                        >
                                        <div class="invalid-feedback" data-error-for="departamento"></div>
                                    </div>

                                    <div class="col-12 col-md-3">
                                        <label for="ter_provincia" class="form-label small fw-semibold">Provincia</label>
                                        <input
                                            type="text"
                                            class="form-control text-uppercase"
                                            id="ter_provincia"
                                            name="provincia"
                                            maxlength="80"
                                            placeholder="Ej. Lima"
                                        >
                                        <div class="invalid-feedback" data-error-for="provincia"></div>
                                    </div>

                                    <div class="col-12 col-md-3">
                                        <label for="ter_distrito" class="form-label small fw-semibold">Distrito</label>
                                        <input
                                            type="text"
                                            class="form-control text-uppercase"
                                            id="ter_distrito"
                                            name="distrito"
                                            maxlength="80"
                                            placeholder="Ej. Ate"
                                        >
                                        <div class="invalid-feedback" data-error-for="distrito"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="ter_observaciones" class="form-label small fw-semibold">Observaciones</label>
                            <textarea
                                class="form-control"
                                id="ter_observaciones"
                                name="observaciones"
                                rows="2"
                                maxlength="1000"
                                placeholder="Referencias de entrega, horario de atención o notas internas..."
                            ></textarea>
                            <div class="invalid-feedback" data-error-for="observaciones"></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarTercero">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar tercero</span>
                    </button>
                </div>
        </form>
    </div>
</div>
