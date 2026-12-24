<?php

declare(strict_types=1);

/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';

$nombreComercial = (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora');
$subtitulo = (string) ($branding['subtitulo'] ?? 'Gestión Industrial y Almacén');
$piePagina = (string) ($branding['pie'] ?? 'Plataforma interna de uso autorizado');
$rucEmpresa = trim((string) ($branding['ruc'] ?? ''));
$logoUrl = is_string($branding['logo_url'] ?? null) && $branding['logo_url'] !== '' ? $branding['logo_url'] : null;
$faviconUrl = is_string($branding['favicon_url'] ?? null) && $branding['favicon_url'] !== '' ? $branding['favicon_url'] : null;
$oldUsuario = (string) ($oldUsuario ?? '');
$error = $error ?? null;
/** @var array{tipo: string, mensaje: string}|null $notice */
$notice = isset($notice) && is_array($notice) ? $notice : null;
$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');
$loginBgUrl = isset($loginBgUrl) && is_string($loginBgUrl) && $loginBgUrl !== '' ? $loginBgUrl : null;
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
    <title>Iniciar Sesión | <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></title>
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
        <section class="erp-login-card" aria-label="Inicio de sesión">
            <!-- Panel visual izquierdo con soporte para foto local y curva orgánica -->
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
                            <i class="<?= htmlspecialchars($icons['envases'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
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

                <!-- Curva vertical en S para escritorio -->
                <svg class="erp-login-wave-desktop" viewBox="0 0 120 600" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M 72,0 C 16,125 16,225 64,312 C 110,398 112,505 68,600 L 120,600 L 120,0 Z"></path>
                </svg>

                <!-- Curva horizontal para móvil -->
                <svg class="erp-login-wave-mobile" viewBox="0 0 400 40" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M 0,16 C 110,42 260,-4 400,20 L 400,40 L 0,40 Z"></path>
                </svg>
            </div>

            <!-- Panel derecho blanco con el formulario -->
            <div class="erp-login-panel">
                <div class="erp-login-form-box">
                    <div class="text-center">
                        <h1 class="erp-login-title">Bienvenido</h1>
                        <p class="erp-login-subtitle">Inicia sesión con tu usuario o DNI para continuar</p>
                    </div>

                    <?php if (!empty($error)): ?>
                        <div class="erp-login-alert-error mb-3" role="alert">
                            <i class="<?= htmlspecialchars($icons['error'], ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                            <span><?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php elseif ($notice !== null && !empty($notice['mensaje'])): ?>
                        <?php
                        $noticeTipo = (string) ($notice['tipo'] ?? 'exito');
                        $noticeClass = $noticeTipo === 'advertencia' ? 'erp-login-alert-warning' : 'erp-login-alert-success';
                        $noticeIconKey = $noticeTipo === 'advertencia' ? 'advertencia' : 'exito';
                        ?>
                        <div class="<?= htmlspecialchars($noticeClass, ENT_QUOTES, 'UTF-8') ?> mb-3" role="status">
                            <i class="<?= htmlspecialchars($icons[$noticeIconKey] ?? '', ENT_QUOTES, 'UTF-8') ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
                            <span><?= htmlspecialchars((string) $notice['mensaje'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>

                    <form id="erpLoginForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/login', ENT_QUOTES, 'UTF-8') ?>" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="mb-3">
                            <label for="usuario" class="visually-hidden">Usuario o DNI</label>
                            <div class="erp-login-pill-group">
                                <span class="erp-login-pill-icon" aria-hidden="true">
                                    <i class="<?= htmlspecialchars($icons['mi_cuenta'], ENT_QUOTES, 'UTF-8') ?>"></i>
                                </span>
                                <input
                                    type="text"
                                    class="erp-login-pill-input"
                                    id="usuario"
                                    name="usuario"
                                    value="<?= htmlspecialchars($oldUsuario, ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="Ingresa tu usuario o DNI"
                                    autocomplete="username"
                                    autocapitalize="none"
                                    autocorrect="off"
                                    spellcheck="false"
                                    maxlength="120"
                                    required
                                    <?= $oldUsuario === '' ? 'autofocus' : '' ?>
                                >
                                <button
                                    type="button"
                                    class="erp-login-icon-btn d-none"
                                    id="btnLimpiarUsuario"
                                    aria-label="Limpiar usuario o DNI"
                                    title="Limpiar usuario o DNI"
                                >
                                    <i class="<?= htmlspecialchars($icons['cerrar'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label for="password" class="visually-hidden">Contraseña</label>
                            <div class="erp-login-pill-group">
                                <span class="erp-login-pill-icon" aria-hidden="true">
                                    <i class="<?= htmlspecialchars($icons['password'], ENT_QUOTES, 'UTF-8') ?>"></i>
                                </span>
                                <input
                                    type="password"
                                    class="erp-login-pill-input"
                                    id="password"
                                    name="password"
                                    placeholder="Contraseña"
                                    autocomplete="current-password"
                                    required
                                    <?= $oldUsuario !== '' ? 'autofocus' : '' ?>
                                >
                                <button
                                    type="button"
                                    class="erp-login-icon-btn"
                                    id="btnTogglePassword"
                                    aria-label="Mostrar contraseña"
                                    aria-pressed="false"
                                    title="Mostrar contraseña"
                                >
                                    <i id="iconTogglePassword" class="<?= htmlspecialchars($icons['ver'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div id="capsLockAlert" class="erp-login-capslock d-none" role="status" aria-live="polite">
                                <i class="<?= htmlspecialchars($icons['advertencia'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Bloq Mayús está activado</span>
                            </div>
                        </div>

                        <div class="erp-login-options mb-4">
                            <div class="form-check m-0">
                                <input class="form-check-input" type="checkbox" id="recordarUsuario">
                                <label class="form-check-label" for="recordarUsuario">
                                    Recordar mi usuario
                                </label>
                            </div>

                            <button
                                type="button"
                                class="erp-login-link"
                                data-bs-toggle="modal"
                                data-bs-target="#modalSoporteAcceso"
                            >
                                ¿Olvidaste tu contraseña?
                            </button>
                        </div>

                        <div class="erp-login-submit-wrap">
                            <button type="submit" class="btn erp-login-submit d-inline-flex align-items-center justify-content-center gap-2">
                                <i class="<?= htmlspecialchars($icons['login'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Iniciar Sesión</span>
                            </button>
                        </div>
                    </form>

                    <footer class="erp-login-footer">
                        <?= htmlspecialchars($piePagina, ENT_QUOTES, 'UTF-8') ?>
                    </footer>
                </div>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/partials/_modal_soporte.php'; ?>

    <script src="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script type="module" src="<?= htmlspecialchars($assetUrl('/assets/js/seguridad/login.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
