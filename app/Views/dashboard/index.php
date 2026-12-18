<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, mixed> $usuarioActual */
$usuarioActual = isset($usuarioActual) && is_array($usuarioActual) ? $usuarioActual : [];

$nombreUsuario = (string) ($usuarioActual['nombre'] ?? 'Usuario');
$cargoUsuario = (string) ($usuarioActual['cargo_nombre'] ?? '');
$puedeVerCumpleanos = isset($puedeVerCumpleanos) ? (bool) $puedeVerCumpleanos : false;
$cumpleanosMes = isset($cumpleanosMes) && is_array($cumpleanosMes) ? $cumpleanosMes : null;
$almacenKpis = isset($almacenKpis) && is_array($almacenKpis) ? $almacenKpis : [];
$kpiItems = (int) ($almacenKpis['items_activos'] ?? 0);
$kpiAlertas = (int) ($almacenKpis['alertas_stock'] ?? 0);
$kpiCaducidad = (int) ($almacenKpis['alertas_caducidad'] ?? 0);
$kpiLotesVencidos = (int) ($almacenKpis['lotes_vencidos'] ?? 0);
$kpiLotesPorVencer = (int) ($almacenKpis['lotes_por_vencer'] ?? 0);
$kpiMovHoy = (int) ($almacenKpis['movimientos_hoy'] ?? 0);
$kpiEnvTotal = (float) ($almacenKpis['envases_total'] ?? 0);
$kpiEnvTer = (float) ($almacenKpis['envases_en_terceros'] ?? 0);
$baseUrl = defined('BASE_URL') ? (string) BASE_URL : '';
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

<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-5 g-3">
    <div class="col">
        <a href="<?= htmlspecialchars($baseUrl . '/almacen/items', ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
            <div class="erp-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-secondary fw-medium">Catálogo de Ítems</span>
                    <span class="badge erp-badge-info">
                        <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="h4 fw-bold erp-mono mb-1"><?= number_format($kpiItems, 0) ?></div>
                <div class="small text-muted">Ítems activos en catálogo</div>
            </div>
        </a>
    </div>

    <div class="col">
        <a href="<?= htmlspecialchars($baseUrl . '/almacen/stock', ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
            <div class="erp-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-secondary fw-medium">Alertas de Reposición</span>
                    <span class="badge <?= $kpiAlertas > 0 ? 'erp-badge-danger' : 'erp-badge-warning' ?>">
                        <i class="<?= htmlspecialchars($icons['alerta_stock'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="h4 fw-bold erp-mono mb-1 <?= $kpiAlertas > 0 ? 'text-danger' : '' ?>"><?= number_format($kpiAlertas, 0) ?></div>
                <div class="small text-muted">Ítems con umbral (sin cuarentena)</div>
            </div>
        </a>
    </div>

    <div class="col">
        <a href="<?= htmlspecialchars($baseUrl . '/almacen/stock?tab=lotes', ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
            <div class="erp-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-secondary fw-medium">Alertas de Caducidad</span>
                    <span class="badge <?= $kpiLotesVencidos > 0 ? 'erp-badge-danger' : ($kpiLotesPorVencer > 0 ? 'erp-badge-warning' : 'erp-badge-success') ?>">
                        <i class="<?= htmlspecialchars($icons['lote'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="h4 fw-bold erp-mono mb-1 <?= $kpiLotesVencidos > 0 ? 'text-danger' : ($kpiLotesPorVencer > 0 ? 'text-warning' : '') ?>"><?= number_format($kpiCaducidad, 0) ?></div>
                <div class="small text-muted"><?= number_format($kpiLotesVencidos, 0) ?> vencidos · <?= number_format($kpiLotesPorVencer, 0) ?> por vencer (≤ 30d)</div>
            </div>
        </a>
    </div>

    <div class="col">
        <a href="<?= htmlspecialchars($baseUrl . '/almacen/kardex', ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
            <div class="erp-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-secondary fw-medium">Movimientos Kardex (Hoy)</span>
                    <span class="badge erp-badge-success">
                        <i class="<?= htmlspecialchars($icons['kardex'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="h4 fw-bold erp-mono mb-1"><?= number_format($kpiMovHoy, 0) ?></div>
                <div class="small text-muted">Entradas, salidas y transferencias</div>
            </div>
        </a>
    </div>

    <div class="col">
        <a href="<?= htmlspecialchars($baseUrl . '/almacen/envases', ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-reset">
            <div class="erp-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-secondary fw-medium">Envases Retornables</span>
                    <span class="badge erp-badge-info">
                        <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="h4 fw-bold erp-mono mb-1"><?= number_format($kpiEnvTotal, 0) ?></div>
                <div class="small text-muted"><?= number_format($kpiEnvTer, 0) ?> en poder de terceros</div>
            </div>
        </a>
    </div>
</div>

<?php if ($puedeVerCumpleanos && $cumpleanosMes !== null): ?>
    <?php
    $cumpleItems = is_array($cumpleanosMes['items'] ?? null) ? $cumpleanosMes['items'] : [];
    $mesNombre = (string) ($cumpleanosMes['mes_nombre'] ?? '');
    $hoyTotal = (int) ($cumpleanosMes['hoy_total'] ?? 0);
    ?>
    <div class="row g-3 mt-1">
        <div class="col-12 col-lg-6">
            <div class="erp-card p-4 h-100">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                    <div>
                        <h3 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="<?= htmlspecialchars($icons['cumpleanos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                            <span>Cumpleaños de <?= htmlspecialchars($mesNombre !== '' ? $mesNombre : 'este mes', ENT_QUOTES, 'UTF-8') ?></span>
                        </h3>
                        <p class="small text-secondary mb-0">
                            Personal activo con fecha registrada (solo día y mes).
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <?php if ($hoyTotal > 0): ?>
                            <span class="badge erp-badge-success">
                                <?= $hoyTotal ?> hoy
                            </span>
                        <?php endif; ?>
                        <span class="badge erp-badge-info erp-mono">
                            <?= count($cumpleItems) ?>
                        </span>
                    </div>
                </div>

                <?php if (empty($cumpleItems)): ?>
                    <div class="text-center py-4 text-secondary small">
                        <div class="fs-4 text-muted mb-1">
                            <i class="<?= htmlspecialchars($icons['calendario'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </div>
                        <div>No hay cumpleaños del personal registrados para <?= htmlspecialchars($mesNombre !== '' ? $mesNombre : 'este mes', ENT_QUOTES, 'UTF-8') ?>.</div>
                    </div>
                <?php else: ?>
                    <div class="erp-cumple-list">
                        <?php foreach ($cumpleItems as $c): ?>
                            <?php
                            $estadoFecha = (string) ($c['estado_fecha'] ?? 'PROXIMO');
                            $itemClass = $estadoFecha === 'HOY'
                                ? 'is-hoy'
                                : ($estadoFecha === 'PASADO' ? 'is-pasado' : '');
                            $badgeClass = $estadoFecha === 'HOY'
                                ? 'erp-badge-success'
                                : ($estadoFecha === 'PROXIMO' ? 'erp-badge-info' : 'bg-light text-secondary border');
                            $subInfo = array_values(array_filter([
                                (string) ($c['puesto_interno'] ?? ''),
                                (string) ($c['area_trabajo'] ?? ''),
                            ]));
                            ?>
                            <div class="erp-cumple-item <?= $itemClass ?>">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <span class="erp-cumple-fecha-pill">
                                        <?= htmlspecialchars((string) ($c['fecha_corta'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-dark small text-truncate">
                                            <?= htmlspecialchars((string) ($c['nombre_completo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                        <?php if (!empty($subInfo)): ?>
                                            <div class="small text-secondary text-truncate">
                                                <?= htmlspecialchars(implode(' · ', $subInfo), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="badge <?= $badgeClass ?> flex-shrink-0">
                                    <?= htmlspecialchars((string) ($c['etiqueta_cuando'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
