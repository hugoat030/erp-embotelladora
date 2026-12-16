<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cargosActivos */
$cargosActivos = isset($cargosActivos) && is_array($cargosActivos) ? $cargosActivos : [];
/** @var array<int, array<string, mixed>> $almacenesActivos */
$almacenesActivos = isset($almacenesActivos) && is_array($almacenesActivos) ? $almacenesActivos : [];

$almacenesPorSucursal = [];
foreach ($almacenesActivos as $alm) {
    $sucKey = (string) ($alm['sucursal_nombre'] ?? 'Planta');
    $almacenesPorSucursal[$sucKey][] = $alm;
}
?>
<div class="modal fade" id="modalUsuario" tabindex="-1" aria-labelledby="modalUsuarioTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalUsuarioTitle">
                    <i class="<?= htmlspecialchars($icons['usuarios'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalUsuarioTitleText">Nuevo usuario</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formUsuario" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="usr_id" name="id" value="">

                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="usr_nombres" class="form-label small fw-semibold">
                                Nombres <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="usr_nombres"
                                name="nombres"
                                maxlength="100"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombres"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="usr_apellidos" class="form-label small fw-semibold">
                                Apellidos <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="usr_apellidos"
                                name="apellidos"
                                maxlength="100"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="apellidos"></div>
                        </div>

                        <!-- Aviso preventivo no bloqueante de homónimos -->
                        <div class="col-12 d-none" id="usrHomonimoAlert">
                            <div class="alert alert-warning py-2 px-3 small mb-0 d-flex align-items-start gap-2" role="status">
                                <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                                <div id="usrHomonimoAlertText"></div>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="usr_usuario" class="form-label small fw-semibold">
                                Nombre de usuario (Login) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">@</span>
                                <input
                                    type="text"
                                    class="form-control erp-mono"
                                    id="usr_usuario"
                                    name="usuario"
                                    maxlength="50"
                                    placeholder="ej. jperez"
                                    autocomplete="off"
                                    required
                                >
                            </div>
                            <div class="form-text small">Identificador único de acceso; distingue cuentas homónimas.</div>
                            <div class="invalid-feedback d-block" data-error-for="usuario"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Documento de identidad (opcional)</label>
                            <div class="input-group">
                                <select class="form-select" id="usr_documento_tipo" name="documento_tipo" style="max-width: 130px;" aria-label="Tipo de documento">
                                    <option value="">Tipo...</option>
                                    <option value="DNI">DNI</option>
                                    <option value="CE">CE</option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                </select>
                                <input
                                    type="text"
                                    class="form-control erp-mono"
                                    id="usr_documento_numero"
                                    name="documento_numero"
                                    maxlength="20"
                                    placeholder="Ej. 45891234"
                                    autocomplete="off"
                                >
                            </div>
                            <div class="invalid-feedback d-block" data-error-for="documento_tipo"></div>
                            <div class="invalid-feedback d-block" data-error-for="documento_numero"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="usr_correo" class="form-label small fw-semibold">Correo electrónico</label>
                            <input
                                type="email"
                                class="form-control"
                                id="usr_correo"
                                name="correo"
                                maxlength="120"
                                placeholder="usuario@empresa.pe"
                            >
                            <div class="invalid-feedback" data-error-for="correo"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="usr_celular" class="form-label small fw-semibold">Celular</label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="usr_celular"
                                name="celular"
                                maxlength="20"
                                placeholder="+51999999999"
                            >
                            <div class="form-text small">Se normaliza automáticamente al prefijo +51.</div>
                            <div class="invalid-feedback" data-error-for="celular"></div>
                        </div>
                    </div>

                    <!-- Asignación Multi-Rol RBAC -->
                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <label class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['cargos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Roles / Cargos RBAC asignados <span class="text-danger">*</span></span>
                            </label>
                            <span class="small text-secondary">Los permisos de todos los roles seleccionados se suman automáticamente.</span>
                        </div>

                        <div id="usrCargosBox" class="border rounded p-3 bg-light">
                            <?php if (empty($cargosActivos)): ?>
                                <div class="small text-muted">No hay cargos activos configurados.</div>
                            <?php else: ?>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($cargosActivos as $cargo): ?>
                                        <label class="erp-perm-pill">
                                            <input
                                                type="checkbox"
                                                class="form-check-input js-usr-cargo-check"
                                                name="cargo_ids[]"
                                                value="<?= (int) $cargo['id'] ?>"
                                                data-cargo-nombre="<?= htmlspecialchars((string) $cargo['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-cargo-codigo="<?= htmlspecialchars((string) $cargo['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                            <span class="fw-medium"><?= htmlspecialchars((string) $cargo['nombre'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="erp-mono text-secondary">(<?= htmlspecialchars((string) $cargo['codigo'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="row g-2 align-items-center mt-2 pt-2 border-top d-none" id="usrCargoPrincipalRow">
                                <div class="col-auto">
                                    <label for="usr_cargo_principal_id" class="form-label small fw-semibold mb-0 text-secondary">
                                        Rol principal visible:
                                    </label>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <select class="form-select form-select-sm" id="usr_cargo_principal_id" name="cargo_principal_id"></select>
                                </div>
                            </div>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="cargo_ids"></div>
                    </div>

                    <!-- Alcance físico de almacenes (RBAC operativo) -->
                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <label class="form-label small fw-semibold mb-0 d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['almacenes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Alcance de almacenes físicos</span>
                            </label>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="usr_acceso_todos_almacenes" name="acceso_todos_almacenes" value="1" checked>
                                <label class="form-check-label small fw-medium" for="usr_acceso_todos_almacenes">
                                    Acceso a todos los almacenes activos
                                </label>
                            </div>
                        </div>

                        <div id="usrAlmacenesBox" class="border rounded p-3 bg-light d-none">
                            <?php if (empty($almacenesPorSucursal)): ?>
                                <div class="small text-muted">No hay almacenes activos configurados todavía.</div>
                            <?php else: ?>
                                <?php foreach ($almacenesPorSucursal as $sucNombre => $listaAlm): ?>
                                    <div class="mb-2 last-mb-0">
                                        <div class="small fw-semibold text-secondary mb-1">
                                            <?= htmlspecialchars($sucNombre, ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php foreach ($listaAlm as $alm): ?>
                                                <label class="erp-perm-pill">
                                                    <input
                                                        type="checkbox"
                                                        class="form-check-input js-usr-almacen-check"
                                                        name="almacen_ids[]"
                                                        value="<?= (int) $alm['id'] ?>"
                                                    >
                                                    <span class="erp-mono fw-semibold"><?= htmlspecialchars((string) $alm['codigo'], ENT_QUOTES, 'UTF-8') ?></span>
                                                    <span><?= htmlspecialchars((string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="almacen_ids"></div>
                    </div>

                    <!-- Bloque de contraseña inicial (solo en creación) -->
                    <div id="usrPasswordSection" class="mt-4 pt-3 border-top">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <label for="usr_password_temporal" class="form-label small fw-semibold mb-0">
                                Contraseña temporal inicial <span class="text-danger">*</span>
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnGenerarClaveCrear">
                                <i class="<?= htmlspecialchars($icons['permisos'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                Generar clave segura
                            </button>
                        </div>

                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control erp-mono"
                                id="usr_password_temporal"
                                name="password_temporal"
                                autocomplete="new-password"
                                placeholder="Mínimo 8 caracteres (mayúscula, minúscula y número)"
                            >
                            <button type="button" class="btn btn-outline-secondary" data-erp-toggle-pass="usr_password_temporal" aria-label="Mostrar u ocultar contraseña">
                                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="password_temporal"></div>

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" id="usr_debe_cambiar_clave" name="debe_cambiar_clave" value="1" checked>
                            <label class="form-check-label small text-secondary" for="usr_debe_cambiar_clave">
                                Exigir cambio de contraseña obligatorio en el primer inicio de sesión
                            </label>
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
</div>
