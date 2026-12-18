<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, mixed> $perfil */
$perfil = isset($perfil) && is_array($perfil) ? $perfil : [];
/** @var array<int, array<string, mixed>> $sesiones */
$sesiones = isset($sesiones) && is_array($sesiones) ? $sesiones : [];
/** @var array<string, string> $flashErrors */
$flashErrors = isset($flashErrors) && is_array($flashErrors) ? $flashErrors : [];

$csrfToken = (string) ($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$flashSuccess = $flashSuccess ?? null;
$flashError = $flashError ?? null;
$debeCambiarClave = !empty($perfil['debe_cambiar_clave']);
?>

<?php if ($debeCambiarClave): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2 mb-4" role="alert">
        <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
        <div>
            <strong>Cambio de contraseña obligatorio:</strong>
            Tu contraseña actual es temporal. Debes establecer una nueva contraseña personal antes de continuar usando el sistema.
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($flashSuccess)): ?>
    <div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="status">
        <i class="<?= htmlspecialchars($icons['exito'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0" aria-hidden="true"></i>
        <span><?= htmlspecialchars((string) $flashSuccess, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="<?= htmlspecialchars($icons['error'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0" aria-hidden="true"></i>
        <span><?= htmlspecialchars((string) $flashError, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Datos de perfil -->
    <div class="col-12 col-lg-5">
        <div class="erp-card p-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom">
                <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['mi_cuenta'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    Datos de tu cuenta
                </h2>
                <span class="badge erp-badge-success">
                    <?= htmlspecialchars((string) ($perfil['estado'] ?? 'ACTIVO'), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>

            <dl class="row mb-0 small">
                <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Nombre completo</dt>
                <dd class="col-7 fw-semibold py-2 mb-0 border-bottom">
                    <?= htmlspecialchars((string) ($perfil['nombre_completo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </dd>

                <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Usuario</dt>
                <dd class="col-7 erp-mono py-2 mb-0 border-bottom">
                    <?= htmlspecialchars((string) ($perfil['usuario'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </dd>

                <?php if (!empty($perfil['documento_tipo']) && !empty($perfil['documento_numero'])): ?>
                    <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Documento</dt>
                    <dd class="col-7 erp-mono py-2 mb-0 border-bottom">
                        <?= htmlspecialchars((string) $perfil['documento_tipo'] . ' ' . (string) $perfil['documento_numero'], ENT_QUOTES, 'UTF-8') ?>
                    </dd>
                <?php endif; ?>

                <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Roles asignados</dt>
                <dd class="col-7 py-2 mb-0 border-bottom">
                    <?php if (!empty($perfil['roles']) && is_array($perfil['roles'])): ?>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach ($perfil['roles'] as $rol): ?>
                                <span class="badge <?= !empty($rol['es_principal']) ? 'erp-badge-info' : 'bg-light text-secondary border' ?>">
                                    <?= htmlspecialchars((string) ($rol['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?= htmlspecialchars((string) ($perfil['cargo_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </dd>

                <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Correo</dt>
                <dd class="col-7 py-2 mb-0 border-bottom">
                    <?= htmlspecialchars((string) ($perfil['correo'] ?? 'No registrado'), ENT_QUOTES, 'UTF-8') ?>
                </dd>

                <dt class="col-5 text-secondary fw-medium py-2 border-bottom">Celular</dt>
                <dd class="col-7 erp-mono py-2 mb-0 border-bottom">
                    <?= htmlspecialchars((string) ($perfil['celular'] ?? 'No registrado'), ENT_QUOTES, 'UTF-8') ?>
                </dd>

                <dt class="col-5 text-secondary fw-medium pt-2">Último acceso</dt>
                <dd class="col-7 erp-mono pt-2 mb-0 text-secondary">
                    <?= htmlspecialchars((string) ($perfil['ultimo_acceso_ui'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </dd>
            </dl>
            <?php if (!empty($perfil['tercero_id'])): ?>
                <?php $fichaEm = is_array($perfil['ficha_emergencia'] ?? null) ? $perfil['ficha_emergencia'] : null; ?>
                <?php if ($fichaEm !== null && (!empty($fichaEm['emergencia_contacto_nombre']) || !empty($fichaEm['emergencia_telefono']) || !empty($fichaEm['grupo_sanguineo']))): ?>
                    <div class="mt-3 pt-3 border-top small">
                        <div class="fw-semibold text-dark mb-1 d-flex align-items-center gap-1">
                            <i class="<?= htmlspecialchars($icons['emergencia'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-danger" aria-hidden="true"></i>
                            <span>Tu contacto de emergencia registrado</span>
                        </div>
                        <div class="text-secondary">
                            <?php if (!empty($fichaEm['emergencia_contacto_nombre'])): ?>
                                <strong class="text-dark"><?= htmlspecialchars((string) $fichaEm['emergencia_contacto_nombre'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if (!empty($fichaEm['emergencia_parentesco'])): ?>
                                    (<?= htmlspecialchars((string) $fichaEm['emergencia_parentesco'], ENT_QUOTES, 'UTF-8') ?>)
                                <?php endif; ?>
                                ·
                            <?php endif; ?>
                            <?php if (!empty($fichaEm['emergencia_telefono'])): ?>
                                <span class="erp-mono"><?= htmlspecialchars((string) $fichaEm['emergencia_telefono'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <?php if (!empty($fichaEm['grupo_sanguineo'])): ?>
                                <span class="badge erp-badge-danger erp-mono ms-1"><?= htmlspecialchars((string) $fichaEm['grupo_sanguineo'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="mt-3 pt-3 border-top small text-secondary d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-info flex-shrink-0" aria-hidden="true"></i>
                    <span>Tus datos personales y contacto de emergencia se actualizan a través de Administración / Jefatura.</span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Cambio de contraseña -->
    <div class="col-12 col-lg-7">
        <div class="erp-card p-4 h-100">
            <div class="mb-3 pb-3 border-bottom">
                <h2 class="h6 fw-bold mb-1 d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['password'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    Cambiar contraseña
                </h2>
                <p class="small text-secondary mb-0">
                    Usa al menos 8 caracteres combinando mayúsculas, minúsculas y números.
                </p>
            </div>

            <form id="erpCambiarClaveForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/mi-cuenta/cambiar-clave', ENT_QUOTES, 'UTF-8') ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="mb-3">
                    <label for="clave_actual" class="form-label small fw-semibold">Contraseña actual</label>
                    <div class="input-group">
                        <input
                            type="password"
                            class="form-control<?= isset($flashErrors['clave_actual']) ? ' is-invalid' : '' ?>"
                            id="clave_actual"
                            name="clave_actual"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="btn btn-outline-secondary" data-erp-toggle-password="clave_actual" aria-label="Mostrar contraseña actual">
                            <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </button>
                    </div>
                    <?php if (isset($flashErrors['clave_actual'])): ?>
                        <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['clave_actual'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label for="clave_nueva" class="form-label small fw-semibold">Nueva contraseña</label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control<?= isset($flashErrors['clave_nueva']) ? ' is-invalid' : '' ?>"
                                id="clave_nueva"
                                name="clave_nueva"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="btn btn-outline-secondary" data-erp-toggle-password="clave_nueva" aria-label="Mostrar nueva contraseña">
                                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                        <?php if (isset($flashErrors['clave_nueva'])): ?>
                            <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['clave_nueva'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="confirmar_clave" class="form-label small fw-semibold">Confirmar nueva contraseña</label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control<?= isset($flashErrors['confirmar_clave']) ? ' is-invalid' : '' ?>"
                                id="confirmar_clave"
                                name="confirmar_clave"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="btn btn-outline-secondary" data-erp-toggle-password="confirmar_clave" aria-label="Mostrar confirmación">
                                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                        <?php if (isset($flashErrors['confirmar_clave'])): ?>
                            <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['confirmar_clave'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="cerrar_otras" name="cerrar_otras" value="1" checked>
                    <label class="form-check-label small text-secondary" for="cerrar_otras">
                        Cerrar sesión automáticamente en mis otros dispositivos al guardar
                    </label>
                </div>

                <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Actualizar contraseña</span>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Dispositivos y sesiones activas -->
<div class="erp-card p-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3 pb-3 border-bottom">
        <div>
            <h2 class="h6 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['dispositivos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Sesiones activas y dispositivos
            </h2>
            <p class="small text-secondary mb-0">
                Equipos y navegadores donde tu cuenta tiene una sesión vigente.
            </p>
        </div>

        <form id="erpCerrarDispositivosForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/mi-cuenta/cerrar-dispositivos', ENT_QUOTES, 'UTF-8') ?>" class="m-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-danger btn-sm px-3 d-inline-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['logout'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Cerrar sesión en todos los dispositivos</span>
            </button>
        </form>
    </div>

    <?php if (empty($sesiones)): ?>
        <p class="small text-muted mb-0">No se encontraron sesiones activas registradas.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Dispositivo / Navegador</th>
                        <th>Dirección IP</th>
                        <th>Inicio de sesión</th>
                        <th>Última actividad</th>
                        <th class="text-end">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sesiones as $sesion): ?>
                        <tr>
                            <td class="fw-medium">
                                <i class="<?= htmlspecialchars($icons['dispositivos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-secondary me-2" aria-hidden="true"></i>
                                <?= htmlspecialchars((string) ($sesion['dispositivo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="erp-mono text-secondary">
                                <?= htmlspecialchars((string) ($sesion['ip_address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="erp-mono text-secondary">
                                <?= htmlspecialchars((string) ($sesion['iniciada_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="erp-mono text-secondary">
                                <?= htmlspecialchars((string) ($sesion['ultima_actividad'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="text-end">
                                <?php if (!empty($sesion['es_actual'])): ?>
                                    <span class="badge erp-badge-success">Este dispositivo</span>
                                <?php else: ?>
                                    <span class="badge erp-badge-info">Activa</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
