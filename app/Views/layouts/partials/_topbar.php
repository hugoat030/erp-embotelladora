<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, mixed> $usuarioActual */
$usuarioActual = isset($usuarioActual) && is_array($usuarioActual) ? $usuarioActual : [];
/** @var array<int, array{etiqueta: string, ruta?: ?string}> $breadcrumbs */
$breadcrumbs = isset($breadcrumbs) && is_array($breadcrumbs) ? $breadcrumbs : [];

$pageTitle = (string) ($pageTitle ?? 'Panel Principal');
$userUsuario = (string) ($usuarioActual['usuario'] ?? '');
$cargoUsuario = (string) ($usuarioActual['roles_detalle'] ?? ($usuarioActual['cargo_nombre'] ?? ''));
?>
<header class="erp-topbar">
    <div class="erp-topbar-left">
        <button
            type="button"
            class="erp-topbar-menu-btn d-inline-flex d-lg-none"
            id="btnOpenMobileSidebar"
            aria-label="Abrir menú de navegación"
            aria-controls="erpSidebar"
            aria-expanded="false"
        >
            <i class="<?= htmlspecialchars($icons['menu'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
        </button>

        <div class="erp-topbar-heading">
            <h1 class="erp-topbar-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
            <?php if (!empty($breadcrumbs)): ?>
                <nav class="erp-topbar-breadcrumb d-none d-sm-flex" aria-label="Ruta actual">
                    <?php foreach ($breadcrumbs as $idx => $crumb): ?>
                        <?php if ($idx > 0): ?>
                            <i class="<?= htmlspecialchars($icons['chevron_derecha'] ?? '', ENT_QUOTES, 'UTF-8') ?> erp-breadcrumb-sep" aria-hidden="true"></i>
                        <?php endif; ?>
                        <?php if (!empty($crumb['ruta'])): ?>
                            <a href="<?= htmlspecialchars(BASE_URL . (string) $crumb['ruta'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((string) $crumb['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        <?php else: ?>
                            <span><?= htmlspecialchars((string) $crumb['etiqueta'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-topbar-right">
        <?php if ($userUsuario !== ''): ?>
            <span class="erp-topbar-user-pill" title="<?= htmlspecialchars($cargoUsuario, ENT_QUOTES, 'UTF-8') ?>">
                <i class="<?= htmlspecialchars($icons['mi_cuenta'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span class="erp-mono">@<?= htmlspecialchars($userUsuario, ENT_QUOTES, 'UTF-8') ?></span>
            </span>
        <?php endif; ?>
    </div>
</header>
