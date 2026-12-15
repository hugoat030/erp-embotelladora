<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, mixed> $usuarioActual */
$usuarioActual = isset($usuarioActual) && is_array($usuarioActual) ? $usuarioActual : [];

$nombreUsuario = (string) ($usuarioActual['nombre'] ?? 'Usuario');
$cargoUsuario = (string) ($usuarioActual['cargo_nombre'] ?? '');
?>
<div class="erp-card p-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div>
            <h2 class="h5 fw-bold mb-1">
                Bienvenido, <?= htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <p class="text-secondary small mb-0">
                Sesión activa como <strong><?= htmlspecialchars($cargoUsuario !== '' ? $cargoUsuario : 'Usuario', ENT_QUOTES, 'UTF-8') ?></strong>.
                Usa el menú lateral para navegar por los módulos del ERP.
            </p>
        </div>
        <span class="badge erp-badge-success px-3 py-2 align-self-start align-self-md-center">
            <i class="<?= htmlspecialchars($icons['activo'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
            Sistema operativo
        </span>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="erp-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small text-secondary fw-medium">Catálogo de Ítems</span>
                <span class="badge erp-badge-info">
                    <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                </span>
            </div>
            <div class="h4 fw-bold erp-mono mb-1">0</div>
            <div class="small text-muted">Módulo Almacén — Etapa 1</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="erp-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small text-secondary fw-medium">Alertas de Stock Mínimo</span>
                <span class="badge erp-badge-warning">
                    <i class="<?= htmlspecialchars($icons['alerta_stock'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                </span>
            </div>
            <div class="h4 fw-bold erp-mono mb-1">0</div>
            <div class="small text-muted">Monitoreo por almacén</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="erp-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small text-secondary fw-medium">Movimientos Kardex (Hoy)</span>
                <span class="badge erp-badge-success">
                    <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                </span>
            </div>
            <div class="h4 fw-bold erp-mono mb-1">0</div>
            <div class="small text-muted">Entradas, salidas y transferencias</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="erp-card p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small text-secondary fw-medium">Envases Retornables</span>
                <span class="badge erp-badge-info">
                    <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                </span>
            </div>
            <div class="h4 fw-bold erp-mono mb-1">0</div>
            <div class="small text-muted">Bidones llenos, vacíos y dañados</div>
        </div>
    </div>
</div>
