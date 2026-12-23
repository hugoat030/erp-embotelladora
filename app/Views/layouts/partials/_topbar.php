<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';

$pageTitle = (string) ($pageTitle ?? 'Panel Principal');
?>
<header class="erp-topbar d-lg-none">
    <div class="erp-topbar-left">
        <button
            type="button"
            class="erp-topbar-menu-btn d-inline-flex"
            id="btnOpenMobileSidebar"
            aria-label="Abrir menú de navegación"
            aria-controls="erpSidebar"
            aria-expanded="false"
        >
            <i class="<?= htmlspecialchars($icons['menu'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
        </button>

        <div class="erp-topbar-heading">
            <h1 class="erp-topbar-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    </div>
</header>
