<?php

declare(strict_types=1);

/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sidebarMenu */
$sidebarMenu = isset($sidebarMenu) && is_array($sidebarMenu) ? $sidebarMenu : [];
/** @var array<string, mixed> $usuarioActual */
$usuarioActual = isset($usuarioActual) && is_array($usuarioActual) ? $usuarioActual : [];
$csrfToken = (string) ($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$rutaActual = (string) ($rutaActual ?? '/dashboard');

$nombreComercial = (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora');
$logoUrl = is_string($branding['logo_url'] ?? null) && $branding['logo_url'] !== '' ? $branding['logo_url'] : null;
$nombreUsuario = (string) ($usuarioActual['nombre'] ?? 'Usuario');
$loginUsuario = (string) ($usuarioActual['usuario'] ?? '');
$cargoUsuario = (string) ($usuarioActual['cargo_nombre'] ?? '');
$rolesDetalle = (string) ($usuarioActual['roles_detalle'] ?? $cargoUsuario);

$partesNombre = preg_split('/\s+/', trim($nombreUsuario)) ?: [];
$conectores = ['de', 'del', 'la', 'las', 'los', 'y'];
$palabrasClave = array_values(array_filter(
    $partesNombre,
    static fn (string $p): bool => $p !== '' && !in_array(mb_strtolower($p, 'UTF-8'), $conectores, true)
));
if (empty($palabrasClave)) {
    $palabrasClave = $partesNombre;
}
$iniciales = '';
foreach (array_slice($palabrasClave, 0, 2) as $parte) {
    if ($parte !== '') {
        $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1, 'UTF-8'), 'UTF-8');
    }
}
if ($iniciales === '') {
    $iniciales = 'U';
}

$miCuentaActiva = $rutaActual === '/mi-cuenta' || str_starts_with($rutaActual, '/mi-cuenta/');
?>
<aside class="erp-sidebar" id="erpSidebar" aria-label="Menú principal de navegación">
    <!-- Cabecera fija: Marca + botón colapsar (escritorio) / cerrar (móvil) -->
    <div class="erp-sidebar-header">
        <a href="<?= htmlspecialchars(BASE_URL . '/dashboard', ENT_QUOTES, 'UTF-8') ?>" class="erp-sidebar-brand" title="<?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?>">
            <span class="erp-sidebar-brand-icon<?= $logoUrl !== null ? ' has-logo' : '' ?>" aria-hidden="true">
                <?php if ($logoUrl !== null): ?>
                    <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?>" class="erp-sidebar-brand-logo">
                <?php else: ?>
                    <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                <?php endif; ?>
            </span>
            <span class="erp-sidebar-brand-text"><?= htmlspecialchars($nombreComercial, ENT_QUOTES, 'UTF-8') ?></span>
        </a>

        <button
            type="button"
            class="erp-sidebar-toggle-btn d-none d-lg-inline-flex"
            id="btnToggleSidebar"
            aria-label="Colapsar menú lateral"
            aria-expanded="true"
            title="Colapsar menú"
        >
            <i id="iconToggleSidebar" class="<?= htmlspecialchars($icons['chevron_izquierda'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
        </button>

        <button
            type="button"
            class="erp-sidebar-toggle-btn d-inline-flex d-lg-none"
            id="btnCloseMobileSidebar"
            aria-label="Cerrar menú lateral"
            title="Cerrar menú"
        >
            <i class="<?= htmlspecialchars($icons['cerrar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
        </button>
    </div>

    <!-- Navegación central: secciones siempre abiertas con subtítulos en mayúsculas -->
    <nav class="erp-sidebar-nav" aria-label="Módulos del ERP">
        <?php foreach ($sidebarMenu as $seccion): ?>
            <div class="erp-sidebar-section">
                <div class="erp-sidebar-section-title" aria-hidden="true">
                    <span><?= htmlspecialchars((string) ($seccion['titulo'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <ul class="erp-sidebar-list">
                    <?php foreach ((array) ($seccion['items'] ?? []) as $item): ?>
                        <?php
                        $etiqueta = (string) ($item['etiqueta'] ?? '');
                        $rutaItem = (string) ($item['ruta'] ?? '#');
                        $iconoKey = (string) ($item['icono'] ?? 'dashboard');
                        $activo = (bool) ($item['activo'] ?? false);
                        $disponible = (bool) ($item['disponible'] ?? false);
                        $badge = isset($item['badge']) && is_array($item['badge']) ? $item['badge'] : null;
                        $href = $disponible ? BASE_URL . $rutaItem : '#';
                        ?>
                        <li class="erp-sidebar-item">
                            <a
                                href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
                                class="erp-sidebar-link<?= $activo ? ' active' : '' ?><?= !$disponible ? ' is-pending' : '' ?>"
                                data-erp-tooltip="<?= htmlspecialchars($etiqueta . (!$disponible ? ' (Próximamente)' : ''), ENT_QUOTES, 'UTF-8') ?>"
                                <?php if ($activo): ?>aria-current="page"<?php endif; ?>
                                <?php if (!$disponible): ?>data-erp-pending="true" data-erp-module-name="<?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>
                            >
                                <span class="erp-sidebar-icon" aria-hidden="true">
                                    <i class="<?= htmlspecialchars($icons[$iconoKey] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                                </span>
                                <span class="erp-sidebar-label"><?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?></span>

                                <?php if ($badge !== null): ?>
                                    <span class="erp-sidebar-badge erp-badge-<?= htmlspecialchars((string) ($badge['tipo'] ?? 'info'), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) ($badge['texto'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php elseif (!$disponible): ?>
                                    <span class="erp-sidebar-soon">Pronto</span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>
    <script>
        (function () {
            try {
                var nav = document.querySelector('#erpSidebar .erp-sidebar-nav');
                if (!nav) return;
                var raw = window.sessionStorage.getItem('erp_sidebar_scroll_top');
                if (raw === null) return;
                var pos = Number(raw);
                if (Number.isFinite(pos) && pos >= 0) {
                    nav.scrollTop = pos;
                    nav.dataset.scrollRestored = '1';
                }
            } catch (e) {}
        })();
    </script>

    <!-- Pie fijo inferior: Usuario actual + Mi Cuenta + Cerrar sesión -->
    <div class="erp-sidebar-footer">
        <div class="erp-sidebar-user" title="<?= htmlspecialchars($nombreUsuario . ($loginUsuario !== '' ? ' (' . $loginUsuario . ')' : '') . ($rolesDetalle !== '' ? ' — ' . $rolesDetalle : ''), ENT_QUOTES, 'UTF-8') ?>">
            <span class="erp-sidebar-avatar" aria-hidden="true"><?= htmlspecialchars($iniciales, ENT_QUOTES, 'UTF-8') ?></span>
            <div class="erp-sidebar-user-meta">
                <div class="erp-sidebar-user-name"><?= htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($cargoUsuario !== '' || $loginUsuario !== ''): ?>
                    <div class="erp-sidebar-user-role">
                        <?php if ($loginUsuario !== ''): ?>
                            <span class="erp-mono"><?= htmlspecialchars($loginUsuario, ENT_QUOTES, 'UTF-8') ?></span><?= $cargoUsuario !== '' ? ' · ' : '' ?>
                        <?php endif; ?>
                        <?= htmlspecialchars($cargoUsuario, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="erp-sidebar-footer-actions">
            <a
                href="<?= htmlspecialchars(BASE_URL . '/mi-cuenta', ENT_QUOTES, 'UTF-8') ?>"
                class="erp-sidebar-link<?= $miCuentaActiva ? ' active' : '' ?>"
                data-erp-tooltip="Mi Cuenta"
                <?php if ($miCuentaActiva): ?>aria-current="page"<?php endif; ?>
            >
                <span class="erp-sidebar-icon" aria-hidden="true">
                    <i class="<?= htmlspecialchars($icons['mi_cuenta'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                </span>
                <span class="erp-sidebar-label">Mi Cuenta</span>
            </a>

            <form id="erpLogoutForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/logout', ENT_QUOTES, 'UTF-8') ?>" class="m-0" data-erp-confirm-logout="true">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button
                    type="submit"
                    class="erp-sidebar-link erp-sidebar-logout w-100"
                    data-erp-tooltip="Cerrar sesión"
                >
                    <span class="erp-sidebar-icon" aria-hidden="true">
                        <i class="<?= htmlspecialchars($icons['logout'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                    </span>
                    <span class="erp-sidebar-label">Cerrar sesión</span>
                </button>
            </form>
        </div>
    </div>
</aside>
