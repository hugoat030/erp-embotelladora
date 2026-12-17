<?php

declare(strict_types=1);

/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];
/** @var array<string, mixed> $sessionConfig */
$sessionConfig = isset($sessionConfig) && is_array($sessionConfig) ? $sessionConfig : [];
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sidebarMenu */
$sidebarMenu = isset($sidebarMenu) && is_array($sidebarMenu) ? $sidebarMenu : [];
/** @var array<string, mixed> $usuarioActual */
$usuarioActual = isset($usuarioActual) && is_array($usuarioActual) ? $usuarioActual : [];
/** @var array<int, array{etiqueta: string, ruta?: ?string}> $breadcrumbs */
$breadcrumbs = isset($breadcrumbs) && is_array($breadcrumbs) ? $breadcrumbs : [];
/** @var array<int, string> $pageStyles */
$pageStyles = isset($pageStyles) && is_array($pageStyles) ? $pageStyles : [];
/** @var array<int, string> $pageScripts */
$pageScripts = isset($pageScripts) && is_array($pageScripts) ? $pageScripts : [];

$nombreComercial = (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora');
$faviconUrl = is_string($branding['favicon_url'] ?? null) && $branding['favicon_url'] !== '' ? $branding['favicon_url'] : null;
$pageTitle = (string) ($pageTitle ?? 'Panel Principal');
$content = (string) ($content ?? '');
$csrfToken = (string) ($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$rutaActual = (string) ($rutaActual ?? '/dashboard');
$permisosVersion = max(1, (int) ($permisosVersion ?? ($_SESSION['user_permisos_version'] ?? 1)));
$permisosHash = (string) ($permisosHash ?? '');
$sessionLifetimeMinutes = (int) ($sessionConfig['lifetime_minutes'] ?? 30);
$sessionWarningMinutes = (int) ($sessionConfig['warning_minutes'] ?? 2);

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
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></title>
    <?php if ($faviconUrl !== null): ?>
        <link rel="icon" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap/css/bootstrap.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/sweetalert2/sweetalert2.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/tom-select/css/tom-select.bootstrap5.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/tokens.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/layout.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/sidebar.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/components.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/tables.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <?php foreach ($pageStyles as $stylePath): ?>
        <link href="<?= htmlspecialchars($assetUrl((string) $stylePath), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <?php endforeach; ?>
</head>
<body
    data-base-url="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>"
    data-session-lifetime="<?= $sessionLifetimeMinutes ?>"
    data-session-warning="<?= $sessionWarningMinutes ?>"
    data-permisos-version="<?= $permisosVersion ?>"
    data-permisos-hash="<?= htmlspecialchars($permisosHash, ENT_QUOTES, 'UTF-8') ?>"
    data-current-route="<?= htmlspecialchars($rutaActual, ENT_QUOTES, 'UTF-8') ?>"
>
    <script>
        (function () {
            try {
                if (window.innerWidth >= 992 && window.localStorage.getItem('erp_sidebar_collapsed') === '1') {
                    document.body.classList.add('erp-sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    <div class="erp-shell" id="erpShell">
        <?php require __DIR__ . '/partials/_sidebar.php'; ?>

        <div class="erp-sidebar-backdrop" id="erpSidebarBackdrop" aria-hidden="true"></div>

        <div class="erp-main">
            <?php require __DIR__ . '/partials/_topbar.php'; ?>

            <main class="erp-content">
                <?= $content ?>
            </main>
        </div>
    </div>

    <?php require __DIR__ . '/partials/_session_modal.php'; ?>

    <div class="toast-container position-fixed bottom-0 end-0 p-3 erp-toast-layer" id="erpToastContainer" aria-live="polite" aria-atomic="true"></div>

    <script src="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($assetUrl('/assets/vendor/sweetalert2/sweetalert2.all.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script src="<?= htmlspecialchars($assetUrl('/assets/vendor/tom-select/js/tom-select.complete.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script type="module" src="<?= htmlspecialchars($assetUrl('/assets/js/core/sidebar.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <script type="module" src="<?= htmlspecialchars($assetUrl('/assets/js/core/session.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php foreach ($pageScripts as $scriptPath): ?>
        <script type="module" src="<?= htmlspecialchars($assetUrl((string) $scriptPath), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
</body>
</html>
