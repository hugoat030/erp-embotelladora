<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cargosActivos */
$cargosActivos = isset($cargosActivos) && is_array($cargosActivos) ? $cargosActivos : [];
/** @var array<int, array<string, mixed>> $almacenesActivos */
$almacenesActivos = isset($almacenesActivos) && is_array($almacenesActivos) ? $almacenesActivos : [];
$puedeVerTerceros = isset($puedeVerTerceros) ? (bool) $puedeVerTerceros : false;
$puedeCrearTercero = isset($puedeCrearTercero) ? (bool) $puedeCrearTercero : false;

$almacenesPorSucursal = [];
foreach ($almacenesActivos as $alm) {
    $sucKey = (string) ($alm['sucursal_nombre'] ?? 'Planta');
    $almacenesPorSucursal[$sucKey][] = $alm;
}
?>
<div class="modal fade" id="modalUsuario" tabindex="-1" aria-labelledby="modalUsuarioTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="formUsuario" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalUsuarioTitle">
                    <i class="<?= htmlspecialchars($icons['usuarios'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalUsuarioTitleText">Nuevo usuario</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="usr_id" name="id" value="">

                <!-- Bloque 1: Colaborador (Tercero vinculado) -->
                <div id="usrTerceroSection">
                    <div id="usrTerceroSelectorWrap">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <label for="usr_tercero_id" class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['empleado'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Colaborador (Tercero) <span class="text-danger">*</span></span>
                            </label>

                            <?php if ($puedeCrearTercero): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1"
                                    id="btnNuevoTerceroRapido"
                                >
                                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Nuevo colaborador</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <select
                            id="usr_tercero_id"
                            name="tercero_id"
                            class="form-select"
                            aria-label="Buscar colaborador en Terceros"
                        >
                            <option value="">Buscar por DNI, RUC 10, CE, Pasaporte o nombre...</option>
                        </select>
                        <div class="form-text small">
                            Solo se muestran personas naturales activas con rol <strong>Empleado</strong> sin cuenta de acceso.
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="tercero_id"></div>
                    </div>

                    <!-- Tarjeta resumen de solo lectura del tercero seleccionado / vinculado -->
                    <div id="usrTerceroResumenCard" class="erp-usr-tercero-card d-none mt-3">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-3">
                                <span class="erp-seg-avatar erp-usr-tercero-avatar" id="usrTerceroAvatar" aria-hidden="true">U</span>
                                <div>
                                    <div class="fw-semibold text-dark d-flex flex-wrap align-items-center gap-2">
                                        <span id="usrTerceroNombre">—</span>
                                        <span class="badge erp-badge-info d-none" id="usrTerceroOrigenBadge"></span>
                                    </div>
                                    <div class="small text-secondary mt-1 d-flex flex-wrap align-items-center gap-2">
                                        <span class="erp-mono fw-medium" id="usrTerceroDocumento">—</span>
                                        <span class="badge erp-badge-success">Empleado</span>
                                    </div>
                                </div>
                            </div>

                            <?php if ($puedeVerTerceros): ?>
                                <a
                                    href="<?= htmlspecialchars(BASE_URL . '/directorio/terceros', ENT_QUOTES, 'UTF-8') ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1"
                                    title="Abrir Directorio de Terceros para editar datos personales o de contacto"
                                >
                                    <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Editar en Terceros</span>
                                </a>
                            <?php endif; ?>
                        </div>

                        <div class="erp-usr-tercero-meta mt-3 pt-2 border-top">
                            <div class="small d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['correo'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-secondary flex-shrink-0" aria-hidden="true"></i>
                                <span id="usrTerceroCorreo" class="text-dark">Sin correo registrado</span>
                            </div>
                            <div class="small d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-secondary flex-shrink-0" aria-hidden="true"></i>
                                <span id="usrTerceroTelefono" class="erp-mono text-dark">Sin teléfono registrado</span>
                            </div>
                        </div>

                        <div id="usrTerceroContactoAviso" class="erp-usr-inline-notice is-warning d-none mt-2">
                            <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0 mt-1" aria-hidden="true"></i>
                            <span id="usrTerceroContactoAvisoText"></span>
                        </div>

                        <div id="usrTerceroBloqueoNota" class="small text-muted mt-2 d-none">
                            <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                            La identidad y los datos de contacto se administran desde <strong>Directorio → Terceros</strong> para preservar la trazabilidad forense.
                        </div>
                    </div>

                    <!-- Bloque de compatibilidad solo para cuentas técnicas heredadas sin tercero vinculado (ej. admin) -->
                    <div id="usrLegacyBox" class="d-none">
                        <div class="erp-usr-inline-notice is-info mb-3">
                            <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0 mt-1" aria-hidden="true"></i>
                            <span>
                                <strong>Cuenta técnica sin tercero vinculado:</strong> puedes actualizar sus datos básicos de acceso aquí.
                            </span>
                        </div>
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="usr_nombres" class="form-label small fw-semibold">Nombres</label>
                                <input type="text" class="form-control text-uppercase" id="usr_nombres" name="nombres" maxlength="100">
                                <div class="invalid-feedback" data-error-for="nombres"></div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="usr_apellidos" class="form-label small fw-semibold">Apellidos</label>
                                <input type="text" class="form-control text-uppercase" id="usr_apellidos" name="apellidos" maxlength="100">
                                <div class="invalid-feedback" data-error-for="apellidos"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bloque 2: Credenciales y Cargo RBAC -->
                <div class="mt-4 pt-3 border-top">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="usr_usuario" class="form-label small fw-semibold">
                                Nombre de usuario (Login) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input
                                    type="text"
                                    class="form-control erp-mono"
                                    id="usr_usuario"
                                    name="usuario"
                                    maxlength="50"
                                    placeholder="ej. walter01"
                                    autocomplete="off"
                                    required
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1"
                                    id="btnSugerirUsuario"
                                    title="Autogenerar usuario disponible (nombre+número)"
                                >
                                    <i class="<?= htmlspecialchars($icons['recargar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Sugerir</span>
                                </button>
                            </div>
                            <div class="form-text small">Se sugiere al elegir el colaborador; puedes editarlo libremente.</div>
                            <div class="invalid-feedback d-block" data-error-for="usuario"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="usr_cargo_id" class="form-label small fw-semibold">
                                Cargo / Rol RBAC asignado <span class="text-danger">*</span>
                            </label>
                            <div id="usrCargosBox">
                                <?php if (empty($cargosActivos)): ?>
                                    <div class="border rounded p-2 bg-light small text-muted">No hay cargos activos configurados.</div>
                                <?php else: ?>
                                    <select
                                        id="usr_cargo_id"
                                        name="cargo_id"
                                        class="form-select"
                                        required
                                        aria-label="Seleccionar cargo RBAC"
                                    >
                                        <option value="">Buscar y seleccionar un cargo...</option>
                                        <?php foreach ($cargosActivos as $cargo): ?>
                                            <option value="<?= (int) $cargo['id'] ?>">
                                                <?= htmlspecialchars((string) $cargo['nombre'] . ' (' . (string) $cargo['codigo'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <div class="form-text small">Define los permisos del usuario en el ERP (1 cargo por usuario).</div>
                            <div class="invalid-feedback d-block" data-error-for="cargo_id"></div>
                        </div>
                    </div>
                </div>

                <!-- Bloque 3: Alcance físico de almacenes (RBAC operativo) -->
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <label for="usr_almacen_ids" class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2">
                            <i class="<?= htmlspecialchars($icons['almacenes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                            <span>Alcance de almacenes físicos</span>
                            <span class="badge erp-badge-info erp-mono d-none" id="usrAlmacenesCountBadge">0</span>
                        </label>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" id="usr_acceso_todos_almacenes" name="acceso_todos_almacenes" value="1" checked>
                            <label class="form-check-label small fw-medium" for="usr_acceso_todos_almacenes">
                                Acceso a todos los almacenes activos
                            </label>
                        </div>
                    </div>

                    <div id="usrAlmacenesBox" class="d-none">
                        <?php if (empty($almacenesPorSucursal)): ?>
                            <div class="border rounded p-3 bg-light small text-muted">No hay almacenes activos configurados todavía.</div>
                        <?php else: ?>
                            <select
                                id="usr_almacen_ids"
                                name="almacen_ids[]"
                                class="form-select"
                                multiple
                                aria-label="Seleccionar almacenes permitidos"
                            >
                                <?php foreach ($almacenesPorSucursal as $sucNombre => $listaAlm): ?>
                                    <optgroup label="<?= htmlspecialchars($sucNombre, ENT_QUOTES, 'UTF-8') ?>">
                                        <?php foreach ($listaAlm as $alm): ?>
                                            <option value="<?= (int) $alm['id'] ?>">
                                                <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small">Busca por código, nombre o planta; selecciona todos los almacenes permitidos para este usuario.</div>
                        <?php endif; ?>
                    </div>
                    <div class="invalid-feedback d-block" data-error-for="almacen_ids"></div>
                </div>

                <!-- Bloque 4: Activación por enlace único (solo en creación) -->
                <div id="usrActivacionSection" class="mt-4 pt-3 border-top">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <label for="usr_vigencia_horas" class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2">
                            <i class="<?= htmlspecialchars($icons['enlace'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                            <span>Activación por enlace único (sin contraseña en texto plano)</span>
                        </label>
                        <span class="badge erp-badge-info">1 solo uso</span>
                    </div>

                    <div class="border rounded p-3 bg-light">
                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-sm-7">
                                <div class="small text-secondary">
                                    Al crear la cuenta se generará un enlace seguro listo para enviar al celular o correo registrado en Terceros.
                                </div>
                            </div>
                            <div class="col-12 col-sm-5">
                                <label for="usr_vigencia_horas" class="form-label small fw-semibold mb-1">Vigencia del enlace</label>
                                <select class="form-select form-select-sm" id="usr_vigencia_horas" name="vigencia_horas">
                                    <option value="24" selected>24 horas (Recomendado)</option>
                                    <option value="48">48 horas</option>
                                </select>
                                <div class="invalid-feedback" data-error-for="vigencia_horas"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarUsuario">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar usuario</span>
                </button>
            </div>
        </form>
    </div>
</div>
