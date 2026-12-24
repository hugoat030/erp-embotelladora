<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $formato */

$es80mm = ($formato ?? 'a4') === '80mm';
$esBorrador = in_array((string) ($venta['estado'] ?? ''), ['BORRADOR', 'PROFORMA'], true);
$simbolo = ((string) ($venta['moneda'] ?? 'PEN')) === 'USD' ? '$ ' : 'S/ ';
$comp = trim(implode('-', array_filter([
    (string) ($venta['serie_comprobante'] ?? ''),
    (string) ($venta['numero_comprobante'] ?? ''),
])));
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};

$docTipo = $esBorrador ? 'PROFORMA / COTIZACIÓN' : 'NOTA DE VENTA';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = (string) $venta['estado'];
$docAvisoPie = $esBorrador
    ? 'Cotización referencial — precios sujetos a variación.'
    : 'Documento interno de control y despacho — No reemplaza comprobante electrónico SUNAT.';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esBorrador ? 'Proforma / Cotización' : 'Nota de Venta' ?> <?= $esc($docNumero) ?></title>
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
            <button type="button" class="erp-print-btn erp-print-btn-primary" onclick="window.print()">Imprimir</button>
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

            <?php if ($esBorrador && (string) ($venta['fecha_vencimiento'] ?? '') !== ''): ?>
                <div class="erp-doc-notice <?= !empty($venta['proforma_vencida']) ? 'erp-doc-notice-danger' : '' ?>">
                    Válido hasta: <?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_vencimiento']))) ?>
                    <?= !empty($venta['proforma_vencida']) ? ' (VENCIDA)' : '' ?>
                </div>
            <?php endif; ?>

            <section class="erp-doc-meta-card">
                <div class="erp-doc-meta-item <?= !$es80mm ? 'is-span-2' : '' ?>">
                    <div class="erp-doc-meta-label">Cliente</div>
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
                <?php if (!$es80mm): ?>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Comprobante</div>
                        <div class="erp-doc-meta-value"><?= $esc((string) $venta['tipo_etiqueta']) ?><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?></div>
                    </div>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Moneda / IGV</div>
                        <div class="erp-doc-meta-value"><?= $esc((string) $venta['moneda']) ?> · <?= $esc((string) $venta['modo_igv_etiqueta']) ?></div>
                    </div>
                <?php endif; ?>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Condición</div>
                    <div class="erp-doc-meta-value"><?= $esc((string) $venta['condicion_pago']) ?> (<?= $esc((string) ($venta['estado_pago'] ?? 'PENDIENTE')) ?>)</div>
                </div>
                <?php if (!$es80mm && $direccionCliente !== ''): ?>
                    <div class="erp-doc-meta-item is-span-2">
                        <div class="erp-doc-meta-label">Dirección</div>
                        <div class="erp-doc-meta-value"><?= $esc($direccionCliente) ?></div>
                    </div>
                <?php endif; ?>
            </section>

            <table class="erp-doc-table">
                <thead>
                    <tr>
                        <?php if (!$es80mm): ?><th class="center" style="width: 42px;">N°</th><?php endif; ?>
                        <th>Descripción del Producto / Servicio</th>
                        <th class="num">Cant.</th>
                        <?php if (!$es80mm): ?><th class="num">P. Unit.</th><?php endif; ?>
                        <th class="num">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $idx => $d): ?>
                        <tr>
                            <?php if (!$es80mm): ?>
                                <td class="center erp-mono"><?= $idx + 1 ?></td>
                            <?php endif; ?>
                            <td>
                                <div class="erp-doc-item-name"><?= $esc((string) $d['item_nombre']) ?></div>
                                <div class="erp-doc-item-sub erp-mono"><?= $esc((string) $d['sku']) ?> · <?= $esc((string) $d['unidad_abrev']) ?></div>
                            </td>
                            <!-- En la Nota de Venta al cliente se muestra únicamente la cantidad cobrada (sin bonificación). -->
                            <td class="num erp-mono"><?= number_format((float) $d['cantidad'], 2) ?></td>
                            <?php if (!$es80mm): ?>
                                <td class="num erp-mono"><?= $simbolo . number_format((float) $d['precio_unitario_ingresado'], 2) ?></td>
                            <?php endif; ?>
                            <td class="num erp-mono"><strong><?= $simbolo . number_format((float) $d['total_linea'], 2) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="erp-doc-bottom-grid">
                <?php if ($observaciones !== ''): ?>
                    <div class="erp-doc-obs">
                        <div class="erp-doc-obs-title">Observaciones</div>
                        <div><?= nl2br($esc($observaciones)) ?></div>
                    </div>
                <?php endif; ?>

                <table class="erp-doc-totals">
                    <tr>
                        <td class="label">Subtotal Neto</td>
                        <td class="val"><?= $simbolo . number_format((float) $venta['subtotal_neto'], 2) ?></td>
                    </tr>
                    <tr>
                        <td class="label">IGV (18%)</td>
                        <td class="val"><?= $simbolo . number_format((float) $venta['igv_monto'], 2) ?></td>
                    </tr>
                    <tr class="grand">
                        <td>TOTAL (<?= $esc((string) $venta['moneda']) ?>)</td>
                        <td class="val"><?= $simbolo . number_format((float) $venta['total'], 2) ?></td>
                    </tr>
                </table>
            </div>

            <?php require dirname(__DIR__) . '/components/print_footer.php'; ?>
        </div>
    </div>

    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
