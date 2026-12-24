<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $formato */

$es80mm = ($formato ?? 'a4') === '80mm';
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));
$almacenTexto = $venta['almacen_nombre'] !== ''
    ? ($venta['almacen_codigo'] . ' — ' . $venta['almacen_nombre'])
    : 'Sin almacén';
$kardexTexto = (string) (($venta['kardex_codigo'] ?? '') !== '' ? $venta['kardex_codigo'] : 'Pendiente');

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};

$esBorrador = in_array((string) ($venta['estado'] ?? ''), ['BORRADOR', 'PROFORMA'], true);
$docTipo = $esBorrador ? 'PRE-DESPACHO (POR CONFIRMAR)' : 'ORDEN DE DESPACHO';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = (string) $venta['estado'];
$docAvisoPie = $esBorrador
    ? 'PRE-DESPACHO referencial — pendiente de confirmación y salida de Kardex.'
    : 'Documento interno de control de despacho y entrega — No reemplaza guía electrónica SUNAT.';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esBorrador ? 'Pre-Despacho' : 'Orden de Despacho' ?> <?= $esc($docNumero) ?></title>
    <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
    <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
</head>
<body class="erp-print-body <?= $es80mm ? 'is-80mm' : '' ?>">
    <div class="erp-print-toolbar">
        <div class="erp-print-toolbar-group">
            <a class="erp-print-btn <?= !$es80mm ? 'is-active' : '' ?>" href="?id=<?= (int) $venta['id'] ?>&formato=a4">Formato A4 / A5</a>
            <a class="erp-print-btn <?= $es80mm ? 'is-active' : '' ?>" href="?id=<?= (int) $venta['id'] ?>&formato=80mm">Ticket 80mm</a>
        </div>
        <div class="erp-print-toolbar-group">
            <button type="button" class="erp-print-btn erp-print-btn-primary" onclick="window.print()">Imprimir Despacho</button>
        </div>
    </div>

    <div class="erp-print-sheet">
        <?php if (!$es80mm): ?>
            <div class="erp-print-accent-bar">
                <span class="erp-print-accent-primary"></span>
                <span class="erp-print-accent-secondary"></span>
            </div>
        <?php endif; ?>

        <div class="erp-print-content">
            <?php if (!$es80mm && $logoUrl !== ''): ?>
                <div class="erp-print-watermark" aria-hidden="true">
                    <img src="<?= $esc($logoUrl) ?>" alt="">
                </div>
            <?php endif; ?>

            <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

            <section class="erp-doc-meta-card">
                <div class="erp-doc-meta-item <?= !$es80mm ? 'is-span-2' : '' ?>">
                    <div class="erp-doc-meta-label">Destinatario / Cliente</div>
                    <div class="erp-doc-meta-value"><?= $esc((string) $venta['cliente_nombre']) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">DNI / RUC</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc((string) $venta['cliente_documento']) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Fecha Emisión</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Kardex</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc($kardexTexto) ?></div>
                </div>
                <?php if (!$es80mm): ?>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Almacén de Salida</div>
                        <div class="erp-doc-meta-value"><?= $esc($almacenTexto) ?></div>
                    </div>
                    <div class="erp-doc-meta-item is-span-3">
                        <div class="erp-doc-meta-label">Dirección de Entrega</div>
                        <div class="erp-doc-meta-value"><?= $esc($direccionCliente !== '' ? $direccionCliente : 'RECOJO EN PLANTA / SIN DIRECCIÓN REGISTRADA') ?></div>
                    </div>
                <?php elseif ($direccionCliente !== ''): ?>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Dirección</div>
                        <div class="erp-doc-meta-value"><?= $esc($direccionCliente) ?></div>
                    </div>
                <?php endif; ?>
            </section>

            <table class="erp-doc-table">
                <thead>
                    <tr>
                        <?php if (!$es80mm): ?><th class="center" style="width: 42px;">N°</th><?php endif; ?>
                        <th>Descripción del Producto / Lote</th>
                        <th class="num">Cant. Física</th>
                        <th class="num">Peso (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $idx => $d): ?>
                        <?php
                        $cant = (float) $d['cantidad'];
                        $bonif = (float) ($d['cantidad_bonificada'] ?? 0);
                        $fisica = $cant + $bonif;
                        ?>
                        <tr>
                            <?php if (!$es80mm): ?>
                                <td class="center erp-mono"><?= $idx + 1 ?></td>
                            <?php endif; ?>
                            <td>
                                <div class="erp-doc-item-name"><?= $esc((string) $d['item_nombre']) ?></div>
                                <div class="erp-doc-item-sub erp-mono">
                                    <?= $esc((string) $d['sku']) ?> · <?= $esc((string) $d['unidad_abrev']) ?>
                                    <?= $d['lote_codigo'] !== '' ? ' · Lote: ' . $esc((string) $d['lote_codigo']) : '' ?>
                                </div>
                                <?php if ($bonif > 0): ?>
                                    <div class="erp-doc-item-sub erp-mono">(<?= number_format($cant, 2) ?> + <?= number_format($bonif, 2) ?> bonif.)</div>
                                <?php endif; ?>
                            </td>
                            <td class="num erp-mono"><strong><?= number_format($fisica, 2) ?></strong></td>
                            <td class="num erp-mono"><?= number_format((float) ($d['peso_subtotal_kg'] ?? 0), 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="erp-doc-bottom-grid">
                <div class="erp-doc-obs">
                    <div class="erp-doc-obs-title">Observaciones de Entrega / Despacho</div>
                    <div><?= $observaciones !== '' ? nl2br($esc($observaciones)) : '<span class="erp-muted">Sin observaciones registradas.</span>' ?></div>
                </div>

                <div class="erp-doc-weight-box">
                    <div class="erp-doc-weight-label">Peso Bruto Total (KGM)</div>
                    <div class="erp-doc-weight-value"><?= number_format((float) ($venta['peso_total_kg'] ?? 0), 2) ?> kg</div>
                </div>
            </div>

            <?php if (!$es80mm): ?>
                <section class="erp-doc-returnables">
                    <div class="erp-doc-returnables-title">Control de Envases Retornables (Bidones)</div>
                    <div class="erp-doc-returnables-grid">
                        <div class="erp-doc-returnables-cell">
                            Entregados llenos
                            <span class="erp-doc-returnables-line"></span>
                        </div>
                        <div class="erp-doc-returnables-cell">
                            Vacíos devueltos
                            <span class="erp-doc-returnables-line"></span>
                        </div>
                        <div class="erp-doc-returnables-cell">
                            Saldo pendiente
                            <span class="erp-doc-returnables-line"></span>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <section class="erp-doc-signatures">
                <div class="erp-doc-sign-item">
                    <div class="erp-doc-sign-line">Despachado por</div>
                    <div class="erp-doc-sign-sub">Almacén / Planta</div>
                </div>
                <div class="erp-doc-sign-item">
                    <div class="erp-doc-sign-line">Transportista / Repartidor</div>
                    <div class="erp-doc-sign-sub">Nombre y DNI</div>
                </div>
                <div class="erp-doc-sign-item">
                    <div class="erp-doc-sign-line">Recibí conforme</div>
                    <div class="erp-doc-sign-sub">Firma, DNI y hora</div>
                </div>
            </section>

            <?php require dirname(__DIR__) . '/components/print_footer.php'; ?>
        </div>
    </div>

    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
