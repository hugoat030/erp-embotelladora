<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalTerceroRapido" tabindex="-1" aria-labelledby="modalTerceroRapidoTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="formTerceroRapido" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalTerceroRapidoTitle">
                    <i class="<?= htmlspecialchars($icons['empleado'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Nuevo colaborador en Terceros</span>
                    <span class="badge erp-badge-success ms-1">Rol: Empleado</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="trap_origen_datos" name="origen_datos" value="MANUAL">
                <input type="hidden" id="trap_estado_sunat" name="estado_sunat" value="">
                <input type="hidden" id="trap_condicion_sunat" name="condicion_sunat" value="">

                <div class="erp-usr-inline-notice is-info mb-3">
                    <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0 mt-1" aria-hidden="true"></i>
                    <span>
                        Se registrará como <strong>Persona natural</strong> con rol <strong>Empleado</strong> en el Directorio de Terceros y quedará seleccionado automáticamente para crear su cuenta de acceso.
                    </span>
                </div>

                <!-- Identificación + Consulta Decolecta -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label for="trap_tipo_documento" class="form-label small fw-semibold">
                            Tipo de documento <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="trap_tipo_documento" name="tipo_documento" required>
                            <option value="DNI" selected>DNI (8 dígitos)</option>
                            <option value="RUC">RUC natural (10/15/16/17)</option>
                            <option value="CE">Carné de Extranjería (CE)</option>
                            <option value="PASAPORTE">Pasaporte</option>
                        </select>
                        <div class="invalid-feedback" data-error-for="tipo_documento"></div>
                    </div>

                    <div class="col-12 col-md-8">
                        <label for="trap_numero_documento" class="form-label small fw-semibold">
                            Número de documento <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="trap_numero_documento"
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
                                id="btnConsultarDocRapido"
                                title="Consultar padrón RENIEC / SUNAT vía Decolecta (DNI o RUC natural)"
                            >
                                <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Buscar</span>
                            </button>
                        </div>
                        <div class="form-text small" id="trapDocHelp">
                            Ingresa 8 dígitos numéricos para DNI y pulsa «Buscar» para autocompletar desde el padrón.
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="numero_documento"></div>
                        <div id="trapLookupFeedback" class="d-none mt-2" role="status" aria-live="polite"></div>
                    </div>
                </div>

                <!-- Datos de identidad autocompletados por Decolecta -->
                <div class="row g-3 mb-3 pt-3 border-top">
                    <div class="col-12 col-md-4">
                        <label for="trap_nombres" class="form-label small fw-semibold">
                            Nombres <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control text-uppercase"
                            id="trap_nombres"
                            name="nombres"
                            maxlength="100"
                            placeholder="Ej. Juan Carlos"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="nombres"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="trap_apellido_paterno" class="form-label small fw-semibold">
                            <span id="trapLabelApePat">Apellido paterno</span> <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control text-uppercase"
                            id="trap_apellido_paterno"
                            name="apellido_paterno"
                            maxlength="80"
                            placeholder="Ej. Quispe"
                            required
                        >
                        <div class="invalid-feedback" data-error-for="apellido_paterno"></div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="trap_apellido_materno" class="form-label small fw-semibold">
                            <span id="trapLabelApeMat">Apellido materno</span>
                        </label>
                        <input
                            type="text"
                            class="form-control text-uppercase"
                            id="trap_apellido_materno"
                            name="apellido_materno"
                            maxlength="80"
                            placeholder="Ej. Ramos"
                        >
                        <div class="invalid-feedback" data-error-for="apellido_materno"></div>
                    </div>
                </div>

                <!-- Contacto centralizado en Terceros -->
                <div class="row g-3 pt-3 border-top">
                    <div class="col-12 col-md-6">
                        <label for="trap_telefono" class="form-label small fw-semibold">Teléfono / Celular</label>
                        <input
                            type="text"
                            class="form-control erp-mono"
                            id="trap_telefono"
                            name="telefono"
                            maxlength="25"
                            placeholder="+51999999999"
                        >
                        <div class="form-text small">Celulares peruanos de 9 dígitos se normalizan a +51 para WhatsApp.</div>
                        <div class="invalid-feedback" data-error-for="telefono"></div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="trap_correo" class="form-label small fw-semibold">Correo electrónico</label>
                        <input
                            type="email"
                            class="form-control"
                            id="trap_correo"
                            name="correo"
                            maxlength="120"
                            placeholder="colaborador@empresa.pe"
                        >
                        <div class="invalid-feedback" data-error-for="correo"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-1" data-bs-dismiss="modal">
                    <i class="<?= htmlspecialchars($icons['volver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Volver a usuario</span>
                </button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarTerceroRapido">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar y seleccionar</span>
                </button>
            </div>
        </form>
    </div>
</div>
