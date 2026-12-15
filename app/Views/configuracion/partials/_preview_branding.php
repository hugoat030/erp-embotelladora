<?php

declare(strict_types=1);

/**
 * Partial: Vista previa en vivo del Login, Cabecera de Sidebar y Pestaña del Navegador.
 */
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, mixed> $config */
$config = isset($config) && is_array($config) ? $config : [];

$nombreComercial = (string) ($config['nombre_comercial'] ?? 'ERP Embotelladora');
$subtitulo = (string) ($config['subtitulo_login'] ?? '');
$pie = (string) ($config['pie_login'] ?? '');
$ruc = trim((string) ($config['ruc'] ?? ''));
$logoUrl = is_string($config['logo_url'] ?? null) && $config['logo_url'] !== '' ? $config['logo_url'] : null;
$loginBgUrl = is_string($config['login_bg_url'] ?? null) && $config['login_bg_url'] !== '' ? $config['login_bg_url'] : null;
$faviconUrl = is_string($config['favicon_url'] ?? null) && $config['favicon_url'] !== '' ? $config['favicon_url'] : null;
?>
<div class="erp-branding-preview-sticky">
    <div class="erp-card p-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['ver'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Vista previa en vivo
            </h2>
            <span class="badge erp-badge-info">Tiempo real</span>
        </div>

        <!-- 1. Pestaña del navegador -->
        <div class="mb-3">
            <div class="small text-secondary fw-medium mb-1">Pestaña del navegador (Favicon)</div>
            <div class="border-bottom">
                <div class="erp-preview-browser-tab">
                    <img
                        id="previewTabFaviconImg"
                        src="<?= htmlspecialchars($faviconUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        alt=""
                        class="erp-preview-favicon<?= $faviconUrl === null ? ' d-none' : '' ?>"
                    >
                    <i
                        id="previewTabFaviconIcon"
                        class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary<?= $faviconUrl !== null ? ' d-none' : '' ?>"
                        aria-hidden="true"
                    ></i>
                    <span class="text-truncate" id="previewTabTitle">
                        Iniciar Sesión | <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- 2. Mini Login con curva S -->
        <div class="mb-3">
            <div class="small text-secondary fw-medium mb-1">Pantalla de Login</div>
            <div class="erp-preview-login-stage">
                <div class="erp-preview-login-card">
                    <div class="erp-preview-login-left">
                        <div
                            id="previewLoginBg"
                            class="erp-preview-login-bg<?= $loginBgUrl === null ? ' d-none' : '' ?>"
                            <?= $loginBgUrl !== null ? 'style="background-image: url(\'' . htmlspecialchars($loginBgUrl, ENT_QUOTES, 'UTF-8') . '\');"' : '' ?>
                        ></div>

                        <div class="erp-preview-login-left-top">
                            <div id="previewLoginLogoBox" class="erp-preview-logo-box<?= $logoUrl === null ? ' d-none' : '' ?>">
                                <img id="previewLoginLogoImg" src="<?= htmlspecialchars($logoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>" alt="" class="erp-preview-logo-img">
                            </div>
                            <div>
                                <span class="erp-preview-brand-pill">
                                    <i id="previewLoginFallbackIcon" class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?><?= $logoUrl !== null ? ' d-none' : '' ?>" aria-hidden="true"></i>
                                    <span id="previewLoginBrandName"><?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></span>
                                </span>
                            </div>
                        </div>

                        <div class="erp-preview-login-left-bottom">
                            <div id="previewLoginSubtitle" class="erp-preview-subtitle">
                                <?= htmlspecialchars($subtitulo, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <div id="previewLoginRuc" class="erp-preview-ruc erp-mono<?= $ruc === '' ? ' d-none' : '' ?>">
                                <?= $ruc !== '' ? 'RUC ' . htmlspecialchars($ruc, ENT_QUOTES, 'UTF-8') : '' ?>
                            </div>
                        </div>

                        <svg class="erp-preview-wave" viewBox="0 0 120 600" preserveAspectRatio="none" aria-hidden="true">
                            <path d="M 72,0 C 16,125 16,225 64,312 C 110,398 112,505 68,600 L 120,600 L 120,0 Z"></path>
                        </svg>
                    </div>

                    <div class="erp-preview-login-right">
                        <div class="fw-semibold small">Bienvenido</div>
                        <div class="erp-preview-fake-input"></div>
                        <div class="erp-preview-fake-input"></div>
                        <div class="erp-preview-fake-btn"></div>
                        <div id="previewLoginFooter" class="erp-preview-footer-text">
                            <?= htmlspecialchars($pie, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Cabecera del Sidebar -->
        <div>
            <div class="small text-secondary fw-medium mb-1">Cabecera del Sidebar</div>
            <div class="erp-preview-sidebar-header">
                <span id="previewSidebarBadge" class="erp-preview-sidebar-badge<?= $logoUrl !== null ? ' has-logo' : '' ?>">
                    <img id="previewSidebarLogoImg" src="<?= htmlspecialchars($logoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>" alt="" class="<?= $logoUrl === null ? 'd-none' : '' ?>">
                    <i id="previewSidebarFallbackIcon" class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?><?= $logoUrl !== null ? ' d-none' : '' ?>" aria-hidden="true"></i>
                </span>
                <span id="previewSidebarName" class="small fw-bold text-truncate">
                    <?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
        </div>
    </div>
</div>
