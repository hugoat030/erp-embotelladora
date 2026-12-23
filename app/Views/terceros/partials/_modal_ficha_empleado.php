<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
$puedeEditarFicha = isset($puedeEditarFicha) ? (bool) $puedeEditarFicha : false;
?>
<div class="modal fade" id="modalFichaEmpleado" tabindex="-1" aria-labelledby="modalFichaEmpleadoTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalFichaEmpleadoTitle">
                    <i class="<?= htmlspecialchars($icons['empleado'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Ficha de Identificación — Empleado</span>
                    <span class="badge erp-badge-warning ms-1">Confidencial</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <!-- Estado cargando -->
                <div id="fichaEmpLoading" class="text-center py-5 d-none">
                    <div class="fs-4 text-primary mb-2">
                        <i class="<?= htmlspecialchars($icons['cargando'] ?? '', ENT_QUOTES, 'UTF-8') ?> erp-spin" aria-hidden="true"></i>
                    </div>
                    <div class="small text-secondary">Cargando ficha de identificación...</div>
                </div>

                <!-- Estado error -->
                <div id="fichaEmpError" class="alert alert-danger d-none mb-0" role="alert">
                    <div class="d-flex align-items-start gap-2">
                        <i class="<?= htmlspecialchars($icons['error'] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <div id="fichaEmpErrorText">No se pudo cargar la ficha del empleado.</div>
                    </div>
                </div>

                <!-- Contenido principal -->
                <div id="fichaEmpContent" class="d-none">
                    <!-- Cabecera común del colaborador -->
                    <div class="erp-ficha-header-card mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <span class="erp-ficha-avatar" id="fichaEmpAvatar" aria-hidden="true">E</span>
                                <div>
                                    <div class="fw-bold text-dark d-flex flex-wrap align-items-center gap-2">
                                        <span id="fichaEmpNombre">—</span>
                                        <span class="badge erp-badge-success" id="fichaEmpEstadoBadge">ACTIVO</span>
                                    </div>
                                    <div class="small text-secondary mt-1 d-flex flex-wrap align-items-center gap-2">
                                        <span class="erp-mono fw-medium" id="fichaEmpDoc">—</span>
                                        <span id="fichaEmpUsuarioBadge" class="badge bg-light text-secondary border">Sin usuario ERP</span>
                                    </div>
                                </div>
                            </div>
                            <div class="text-md-end small" id="fichaEmpPuestoHeader"></div>
                        </div>
                    </div>

                    <!-- MODO LECTURA -->
                    <div id="fichaEmpVistaLectura">
                        <div class="row g-3">
                            <!-- Bloque Emergencia y Seguridad (prioridad visual ante incidentes) -->
                            <div class="col-12">
                                <div class="erp-ficha-emergencia-card">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                                        <h3 class="h6 fw-bold mb-0 d-flex align-items-center gap-2 text-dark">
                                            <i class="<?= htmlspecialchars($icons['emergencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                                            <span>Contacto de emergencia y seguridad (Planta / Ruta)</span>
                                        </h3>
                                        <span class="badge erp-badge-danger erp-mono d-none" id="fichaReadGrupoSang"></span>
                                    </div>

                                    <div class="row g-3 small" id="fichaReadEmergenciaBody"></div>
                                </div>
                            </div>

                            <!-- Bloque Datos Personales y Cumpleaños -->
                            <div class="col-12 col-md-6">
                                <div class="erp-ficha-section-card h-100">
                                    <h3 class="small fw-bold text-uppercase text-secondary mb-3 d-flex align-items-center gap-2">
                                        <i class="<?= htmlspecialchars($icons['cumpleanos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                        <span>Datos personales y cumpleaños</span>
                                    </h3>
                                    <dl class="row mb-0 small" id="fichaReadPersonalBody"></dl>
                                </div>
                            </div>

                            <!-- Bloque Laboral y Contacto Base -->
                            <div class="col-12 col-md-6">
                                <div class="erp-ficha-section-card h-100">
                                    <h3 class="small fw-bold text-uppercase text-secondary mb-3 d-flex align-items-center gap-2">
                                        <i class="<?= htmlspecialchars($icons['puesto'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                        <span>Ubicación laboral y contacto</span>
                                    </h3>
                                    <dl class="row mb-0 small" id="fichaReadLaboralBody"></dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- MODO EDICIÓN -->
                    <?php if ($puedeEditarFicha): ?>
                        <form id="fichaEmpForm" class="d-none" novalidate>
                            <input type="hidden" id="femp_tercero_id" name="tercero_id" value="">

                            <!-- Sección 1: Emergencia y datos médicos -->
                            <div class="erp-ficha-section-card mb-3">
                                <h3 class="small fw-bold text-uppercase text-danger mb-3 d-flex align-items-center gap-2">
                                    <i class="<?= htmlspecialchars($icons['emergencia'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>1. Emergencia y salud (Planta / Ruta)</span>
                                </h3>

                                <div class="row g-3">
                                    <div class="col-12 col-md-7">
                                        <label for="femp_emerg_nombre" class="form-label small fw-semibold">Nombre del contacto de emergencia</label>
                                        <input type="text" class="form-control text-uppercase" id="femp_emerg_nombre" name="emergencia_contacto_nombre" maxlength="120" placeholder="Ej. María Quispe Ramos">
                                        <div class="invalid-feedback" data-error-for="emergencia_contacto_nombre"></div>
                                    </div>

                                    <div class="col-12 col-md-5">
                                        <label for="femp_emerg_parentesco" class="form-label small fw-semibold">Parentesco / Relación</label>
                                        <input type="text" class="form-control text-uppercase" id="femp_emerg_parentesco" name="emergencia_parentesco" maxlength="50" placeholder="Ej. Esposa, Madre, Hermano">
                                        <div class="invalid-feedback" data-error-for="emergencia_parentesco"></div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="femp_emerg_tel" class="form-label small fw-semibold">Teléfono de emergencia principal</label>
                                        <input type="text" class="form-control erp-mono" id="femp_emerg_tel" name="emergencia_telefono" maxlength="25" placeholder="+51999999999">
                                        <div class="form-text small">Celulares de 9 dígitos se normalizan a +51.</div>
                                        <div class="invalid-feedback" data-error-for="emergencia_telefono"></div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="femp_emerg_tel_alt" class="form-label small fw-semibold">Teléfono alterno (opcional)</label>
                                        <input type="text" class="form-control erp-mono" id="femp_emerg_tel_alt" name="emergencia_telefono_alt" maxlength="25" placeholder="+51988888888">
                                        <div class="invalid-feedback" data-error-for="emergencia_telefono_alt"></div>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="femp_grupo_sanguineo" class="form-label small fw-semibold">Grupo sanguíneo</label>
                                        <select class="form-select" id="femp_grupo_sanguineo" name="grupo_sanguineo">
                                            <option value="">Sin registrar</option>
                                            <option value="O+">O+</option>
                                            <option value="O-">O-</option>
                                            <option value="A+">A+</option>
                                            <option value="A-">A-</option>
                                            <option value="B+">B+</option>
                                            <option value="B-">B-</option>
                                            <option value="AB+">AB+</option>
                                            <option value="AB-">AB-</option>
                                        </select>
                                        <div class="invalid-feedback" data-error-for="grupo_sanguineo"></div>
                                    </div>

                                    <div class="col-12 col-md-8">
                                        <label for="femp_alergias" class="form-label small fw-semibold">Alergias o condiciones médicas relevantes</label>
                                        <input type="text" class="form-control" id="femp_alergias" name="alergias_o_condiciones" maxlength="255" placeholder="Ej. Alérgico a penicilina / Asma leve / Ninguna conocida">
                                        <div class="invalid-feedback" data-error-for="alergias_o_condiciones"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Sección 2: Cumpleaños y puesto interno -->
                            <div class="erp-ficha-section-card">
                                <h3 class="small fw-bold text-uppercase text-primary mb-3 d-flex align-items-center gap-2">
                                    <i class="<?= htmlspecialchars($icons['puesto'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>2. Datos internos y cumpleaños</span>
                                </h3>

                                <div class="row g-3">
                                    <div class="col-12 col-md-4">
                                        <label for="femp_fecha_nacimiento" class="form-label small fw-semibold">Fecha de nacimiento</label>
                                        <input type="date" class="form-control erp-mono" id="femp_fecha_nacimiento" name="fecha_nacimiento">
                                        <div class="invalid-feedback" data-error-for="fecha_nacimiento"></div>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="femp_fecha_ingreso" class="form-label small fw-semibold">Fecha de ingreso</label>
                                        <input type="date" class="form-control erp-mono" id="femp_fecha_ingreso" name="fecha_ingreso">
                                        <div class="invalid-feedback" data-error-for="fecha_ingreso"></div>
                                    </div>

                                    <div class="col-12 col-md-4 d-flex align-items-end">
                                        <div class="form-check form-switch mb-2">
                                            <input class="form-check-input" type="checkbox" id="femp_mostrar_cumpleanos" name="mostrar_cumpleanos" value="1" checked>
                                            <label class="form-check-label small fw-medium" for="femp_mostrar_cumpleanos">
                                                Mostrar en cumpleaños del mes
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="femp_area_trabajo" class="form-label small fw-semibold">Área de trabajo</label>
                                        <input type="text" class="form-control text-uppercase" id="femp_area_trabajo" name="area_trabajo" maxlength="80" placeholder="Ej. Planta Embotellado, Soplado, Almacén, Reparto">
                                        <div class="invalid-feedback" data-error-for="area_trabajo"></div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="femp_puesto_interno" class="form-label small fw-semibold">Puesto interno</label>
                                        <input type="text" class="form-control text-uppercase" id="femp_puesto_interno" name="puesto_interno" maxlength="80" placeholder="Ej. Operario de soplado, Chofer repartidor">
                                        <div class="invalid-feedback" data-error-for="puesto_interno"></div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="modal-footer">
                <div id="fichaFooterLectura" class="d-flex w-100 justify-content-between align-items-center gap-2">
                    <span class="small text-muted d-none d-sm-inline">
                        <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                        Información visible solo para perfiles autorizados.
                    </span>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                        <?php if ($puedeEditarFicha): ?>
                            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-1 d-none" id="btnEditarFichaEmp">
                                <i class="<?= htmlspecialchars($icons['editar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Editar ficha</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($puedeEditarFicha): ?>
                    <div id="fichaFooterEdicion" class="d-none w-100 d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="btnCancelarEdicionFichaEmp">Cancelar</button>
                        <button type="submit" form="fichaEmpForm" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarFichaEmp">
                            <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Guardar ficha</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
