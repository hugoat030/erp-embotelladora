<?php

declare(strict_types=1);

/**
 * Plantilla reutilizable para páginas de error HTTP (403, 404, 500).
 */
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];

$nombreComercial = (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora');
$faviconUrl = is_string($branding['favicon_url'] ?? null) && $branding['favicon_url'] !== '' ? $branding['favicon_url'] : null;
$errorCode = (int) ($errorCode ?? 404);
$errorTitle = (string) ($errorTitle ?? 'Página no encontrada');
$errorMessage = (string) ($errorMessage ?? 'La ruta solicitada no existe o no está disponible.');
$errorIconKey = (string) ($errorIconKey ?? 'advertencia');
$errorBadgeClass = (string) ($errorBadgeClass ?? 'erp-badge-warning');
$estaAutenticado = !empty($_SESSION['user_id']);
$baseUrl = defined('BASE_URL') ? (string) BASE_URL : '';
$volverUrl = $estaAutenticado ? $baseUrl . '/dashboard' : $baseUrl . '/login';
$volverTexto = $estaAutenticado ? 'Volver al Dashboard' : 'Ir al Inicio de Sesión';

$assetUrl = static function (string $relativePath) use ($baseUrl): string {
    $fullPath = dirname(__DIR__, 4) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return $baseUrl . $relativePath . ($version > 0 ? '?v=' . $version : '');
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error <?= $errorCode ?> | <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></title>
    <?php if ($faviconUrl !== null): ?>
        <link rel="icon" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap/css/bootstrap.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/tokens.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <link href="<?= htmlspecialchars($assetUrl('/assets/css/core/components.css'), ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
</head>
<body class="erp-error-page">
    <main class="erp-error-card" role="main">
        <div class="erp-error-icon <?= htmlspecialchars($errorBadgeClass, ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
            <i class="<?= htmlspecialchars($icons[$errorIconKey] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
        </div>

        <div class="erp-error-code"><?= $errorCode ?></div>
        <h1 class="h5 fw-bold mb-2"><?= htmlspecialchars($errorTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="small text-secondary mb-4"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>

        <div class="d-flex flex-wrap justify-content-center gap-2">
            <a href="<?= htmlspecialchars($volverUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary px-4 d-inline-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['volver'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span><?= htmlspecialchars($volverTexto, ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </div>
    </main>
</body>
</html>
