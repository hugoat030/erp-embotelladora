<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cargosActivos */
$cargosActivos = isset($cargosActivos) && is_array($cargosActivos) ? $cargosActivos : [];
$puedeVerTerceros = isset($puedeVerTerceros) ? (bool) $puedeVerTerceros : false;
$puedeCrearTercero = isset($puedeCrearTercero) ? (bool) $puedeCrearTercero : false;
$permisosSesionModal = isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])
    ? $_SESSION['user_permissions']
    : null;
$esAdminSesionModal = strtoupper((string) ($_SESSION['user_cargo_codigo'] ?? '')) === 'ADMIN';
// Requiere `ver` (carga de ficha vía /directorio/terceros/detalle) y `editar` (guardado vía /directorio/terceros/editar)
$puedeEditarTercero = isset($puedeEditarTercero)
    ? (bool) $puedeEditarTercero
    : ($permisosSesionModal !== null
        ? in_array('directorio.terceros.ver', $permisosSesionModal, true)
            && in_array('directorio.terceros.editar', $permisosSesionModal, true)
        : $esAdminSesionModal);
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
                                    class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1 flex-shrink-0"
                                    id="btnNuevoTerceroRapido"
                                >
                                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span class="d-sm-none">Nuevo</span>
                                    <span class="d-none d-sm-inline">Nuevo colaborador</span>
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
                        <div class="invalid-feedback d-block" data-error-for="tercero_id"></div>
                    </div>

                    <!-- Tarjeta resumen de solo lectura del tercero seleccionado / vinculado -->
                    <div id="usrTerceroResumenCard" class="erp-usr-tercero-card d-none mt-3">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                            <div class="d-flex align-items-start gap-2 gap-sm-3 min-w-0 flex-grow-1">
                                <span class="erp-seg-avatar erp-usr-tercero-avatar flex-shrink-0" id="usrTerceroAvatar" aria-hidden="true">U</span>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark d-flex flex-wrap align-items-center gap-2">
                                        <span id="usrTerceroNombre" class="text-break">—</span>
                                        <span class="badge erp-badge-info d-none" id="usrTerceroOrigenBadge"></span>
                                    </div>
                                    <div class="small text-secondary mt-1 d-flex flex-wrap align-items-center gap-2">
                                        <span class="erp-mono fw-medium" id="usrTerceroDocumento">—</span>
                                        <span class="badge erp-badge-success">Empleado</span>
                                    </div>
                                </div>
                            </div>

                            <?php if ($puedeEditarTercero): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1 flex-shrink-0"
                                    id="btnEditarTerceroRapido"
                                    title="Editar datos del colaborador"
                                >
                                    <i class="<?= htmlspecialchars($icons['editar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Editar</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <div class="erp-usr-tercero-meta mt-3 pt-2 border-top">
                            <div class="small d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['correo'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-secondary flex-shrink-0" aria-hidden="true"></i>
                                <span id="usrTerceroCorreo" class="text-dark text-break">Sin correo registrado</span>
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

                <!-- Bloque 2: Credenciales, Cargo RBAC y Vigencia de activación -->
                <div class="mt-3 pt-3 border-top">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="usr_usuario" class="form-label small fw-semibold">
                                Nombre de usuario (Login) <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="usr_usuario"
                                name="usuario"
                                maxlength="50"
                                placeholder="ej. watachagua"
                                autocomplete="off"
                                required
                            >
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
                            <div class="invalid-feedback d-block" data-error-for="cargo_id"></div>
                        </div>

                        <div id="usrActivacionSection" class="col-12 col-md-6">
                            <label for="usr_vigencia_horas" class="form-label small fw-semibold d-flex align-items-center gap-1">
                                <i class="<?= htmlspecialchars($icons['enlace'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Vigencia del enlace</span>
                            </label>
                            <select class="form-select form-select-sm" id="usr_vigencia_horas" name="vigencia_horas">
                                <option value="24" selected>24 horas (Recomendado)</option>
                                <option value="48">48 horas</option>
                            </select>
                            <div class="invalid-feedback" data-error-for="vigencia_horas"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-2" id="btnGuardarUsuario">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar usuario</span>
                </button>
            </div>
        </form>
    </div>
</div>
