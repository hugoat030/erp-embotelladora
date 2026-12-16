<?php

declare(strict_types=1);

/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, mixed> $info */
$info = isset($info) && is_array($info) ? $info : ['estado' => 'INVALIDO', 'mensaje' => 'Enlace no válido.'];
/** @var array<string, string> $flashErrors */
$flashErrors = isset($flashErrors) && is_array($flashErrors) ? $flashErrors : [];

$token = (string) ($token ?? '');
$flashError = $flashError ?? null;
$estado = (string) ($info['estado'] ?? 'INVALIDO');
$mensajeEstado = (string) ($info['mensaje'] ?? '');
$usuarioInfo = is_array($info['usuario'] ?? null) ? $info['usuario'] : null;
$tokenInfo = is_array($info['token'] ?? null) ? $info['token'] : null;
$roles = is_array($info['roles'] ?? null) ? $info['roles'] : [];

$nombreComercial = (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora');
$subtitulo = (string) ($branding['subtitulo'] ?? 'Gestión Industrial y Almacén');
$piePagina = (string) ($branding['pie'] ?? 'Plataforma interna de uso autorizado');
$rucEmpresa = trim((string) ($branding['ruc'] ?? ''));
$soporteNombre = (string) ($branding['soporte_nombre'] ?? 'Administración de Sistemas');
$soporteTelefono = (string) ($branding['soporte_telefono'] ?? '');
$soporteCorreo = (string) ($branding['soporte_correo'] ?? '');
$soporteHorario = (string) ($branding['soporte_horario'] ?? '');
$logoUrl = is_string($branding['logo_url'] ?? null) && $branding['logo_url'] !== '' ? $branding['logo_url'] : null;
$faviconUrl = is_string($branding['favicon_url'] ?? null) && $branding['favicon_url'] !== '' ? $branding['favicon_url'] : null;
$loginBgUrl = isset($loginBgUrl) && is_string($loginBgUrl) && $loginBgUrl !== '' ? $loginBgUrl : null;
$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');

$esRecuperacion = (($tokenInfo['tipo'] ?? '') === 'RECUPERACION');
$tituloPagina = $esRecuperacion ? 'Restablecer Contraseña' : 'Activar Cuenta';

$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></title>
    <?php if ($faviconUrl !== null): ?>
        <link rel="icon" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap/css/bootstrap.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/tokens.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/components.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/seguridad/login.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
</head>
<body class="erp-login-page<?= $loginBgUrl !== null ? ' erp-has-bg-photo' : '' ?>"<?= $loginBgUrl !== null ? ' style="--erp-login-bg-image: url(\'' . htmlspecialchars($loginBgUrl, ENT_QUOTES, 'UTF-8') . '\');"' : '' ?>>
    <main class="erp-login-wrapper">
        <section class="erp-login-card" aria-label="<?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?>">
            <div class="erp-login-visual">
                <div class="erp-login-visual-photo" aria-hidden="true"></div>
                <div class="erp-login-visual-pattern" aria-hidden="true"></div>

                <div class="erp-login-visual-content">
                    <?php if ($logoUrl !== null): ?>
                        <div class="erp-login-logo-box mb-3">
                            <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?>" class="erp-login-logo-img">
                        </div>
                    <?php endif; ?>
                    <span class="erp-login-brand-pill">
                        <?php if ($logoUrl === null): ?>
                            <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <?php endif; ?>
                        <span><?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                </div>

                <div class="erp-login-visual-caption">
                    <div><?= htmlspecialchars($subtitulo, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php if ($rucEmpresa !== ''): ?>
                        <div class="erp-login-ruc erp-mono mt-1">RUC <?= htmlspecialchars($rucEmpresa, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>

                <svg class="erp-login-wave-desktop" viewBox="0 0 120 600" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M 72,0 C 16,125 16,225 64,312 C 110,398 112,505 68,600 L 120,600 L 120,0 Z"></path>
                </svg>

                <svg class="erp-login-wave-mobile" viewBox="0 0 400 40" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M 0,16 C 110,42 260,-4 400,20 L 400,40 L 0,40 Z"></path>
                </svg>
            </div>

            <div class="erp-login-panel">
                <div class="erp-login-form-box">
                    <?php if ($estado === 'VALIDO' && $usuarioInfo !== null): ?>
                        <div class="text-center mb-3">
                            <h1 class="erp-login-title"><?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?></h1>
                            <p class="erp-login-subtitle mb-0">
                                Crea tu contraseña personal de acceso (enlace de un solo uso)
                            </p>
                        </div>

                        <div class="border rounded-3 p-3 bg-light mb-3 small">
                            <div class="fw-semibold text-dark">
                                <?= htmlspecialchars((string) $usuarioInfo['nombre_completo'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <div class="text-secondary mt-1">
                                Usuario: <span class="erp-mono fw-semibold text-dark">@<?= htmlspecialchars((string) $usuarioInfo['usuario'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <?php if (!empty($roles)): ?>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <?php foreach ($roles as $rol): ?>
                                        <span class="badge <?= !empty($rol['es_principal']) ? 'erp-badge-info' : 'bg-white text-secondary border' ?>">
                                            <?= htmlspecialchars((string) ($rol['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($tokenInfo['expira_at_ui'])): ?>
                                <div class="text-secondary mt-2 pt-2 border-top d-flex align-items-center gap-1">
                                    <i class="<?= htmlspecialchars($icons['reloj'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-warning" aria-hidden="true"></i>
                                    <span>Enlace vigente hasta <strong class="erp-mono"><?= htmlspecialchars((string) $tokenInfo['expira_at_ui'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($flashError)): ?>
                            <div class="erp-login-alert-error mb-3" role="alert">
                                <i class="<?= htmlspecialchars($icons['error'] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                                <span><?= htmlspecialchars((string) $flashError, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endif; ?>

                        <form id="erpActivarCuentaForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/activar-cuenta', ENT_QUOTES, 'UTF-8') ?>" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">

                            <div class="mb-3">
                                <label for="act_clave_nueva" class="form-label small fw-semibold">
                                    Nueva contraseña personal <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input
                                        type="password"
                                        class="form-control<?= isset($flashErrors['clave_nueva']) ? ' is-invalid' : '' ?>"
                                        id="act_clave_nueva"
                                        name="clave_nueva"
                                        autocomplete="new-password"
                                        placeholder="Mínimo 8 caracteres"
                                        required
                                        autofocus
                                    >
                                    <button type="button" class="btn btn-outline-secondary" data-act-toggle="act_clave_nueva" aria-label="Mostrar contraseña">
                                        <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="form-text small">Debe incluir al menos 8 caracteres, una mayúscula, una minúscula y un número.</div>
                                <?php if (isset($flashErrors['clave_nueva'])): ?>
                                    <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['clave_nueva'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="mb-4">
                                <label for="act_confirmar_clave" class="form-label small fw-semibold">
                                    Confirmar contraseña <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input
                                        type="password"
                                        class="form-control<?= isset($flashErrors['confirmar_clave']) ? ' is-invalid' : '' ?>"
                                        id="act_confirmar_clave"
                                        name="confirmar_clave"
                                        autocomplete="new-password"
                                        placeholder="Repite tu nueva contraseña"
                                        required
                                    >
                                    <button type="button" class="btn btn-outline-secondary" data-act-toggle="act_confirmar_clave" aria-label="Mostrar confirmación">
                                        <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <?php if (isset($flashErrors['confirmar_clave'])): ?>
                                    <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['confirmar_clave'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="erp-login-submit-wrap">
                                <button type="submit" class="btn erp-login-submit d-inline-flex align-items-center justify-content-center gap-2" id="btnConfirmarActivacion">
                                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Guardar contraseña y activar</span>
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <?php
                        $esUsado = $estado === 'USADO';
                        $alertCls = $esUsado ? 'erp-login-alert-success' : 'erp-login-alert-warning';
                        $iconKey = $esUsado ? 'exito' : 'advertencia';
                        $heading = match ($estado) {
                            'USADO'            => 'Cuenta ya activada',
                            'VENCIDO'          => 'Enlace vencido',
                            'REVOCADO'         => 'Enlace reemplazado',
                            'USUARIO_INACTIVO' => 'Cuenta inactiva',
                            default            => 'Enlace no válido',
                        };
                        ?>
                        <div class="text-center mb-3">
                            <h1 class="erp-login-title"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
                            <p class="erp-login-subtitle mb-0">Verificación de acceso seguro</p>
                        </div>

                        <div class="<?= htmlspecialchars($alertCls, ENT_QUOTES, 'UTF-8') ?> mb-3" role="status">
                            <i class="<?= htmlspecialchars($icons[$iconKey] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                            <span><?= htmlspecialchars($mensajeEstado, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>

                        <?php if (!$esUsado): ?>
                            <div class="border rounded-3 p-3 bg-light mb-4 small">
                                <div class="fw-semibold text-dark mb-2 d-flex align-items-center gap-1">
                                    <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                    <span>¿Necesitas un nuevo enlace? Contacta a Soporte:</span>
                                </div>
                                <div class="text-dark fw-medium"><?= htmlspecialchars($soporteNombre, ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if ($soporteTelefono !== ''): ?>
                                    <div class="text-secondary erp-mono mt-1">
                                        <i class="<?= htmlspecialchars($icons['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                        <?= htmlspecialchars($soporteTelefono, ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($soporteCorreo !== ''): ?>
                                    <div class="text-secondary mt-1">
                                        <i class="<?= htmlspecialchars($icons['correo'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                        <?= htmlspecialchars($soporteCorreo, ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($soporteHorario !== ''): ?>
                                    <div class="text-muted mt-1"><?= htmlspecialchars($soporteHorario, ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="erp-login-submit-wrap">
                            <a href="<?= htmlspecialchars(BASE_URL . '/login', ENT_QUOTES, 'UTF-8') ?>" class="btn erp-login-submit d-inline-flex align-items-center justify-content-center gap-2 text-decoration-none">
                                <i class="<?= htmlspecialchars($icons['login'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Ir al Inicio de Sesión</span>
                            </a>
                        </div>
                    <?php endif; ?>

                    <footer class="erp-login-footer">
                        <?= htmlspecialchars($piePagina, ENT_QUOTES, 'UTF-8') ?>
                    </footer>
                </div>
            </div>
        </section>
    </main>

    <script>
        (function () {
            document.querySelectorAll('[data-act-toggle]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var target = document.getElementById(btn.getAttribute('data-act-toggle'));
                    if (!target) return;
                    var show = target.type === 'password';
                    target.type = show ? 'text' : 'password';
                    var icon = btn.querySelector('i');
                    if (icon) {
                        icon.className = show
                            ? <?= json_encode($icons['ocultar'] ?? '', JSON_UNESCAPED_UNICODE) ?>
                            : <?= json_encode($icons['ver'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
                    }
                });
            });
            var form = document.getElementById('erpActivarCuentaForm');
            var submitBtn = document.getElementById('btnConfirmarActivacion');
            if (form && submitBtn) {
                form.addEventListener('submit', function () {
                    submitBtn.disabled = true;
                });
            }
        })();
    </script>
</body>
</html>
