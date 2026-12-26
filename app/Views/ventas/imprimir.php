<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $formato */
/** @var int $copias */

$es80mm = ($formato ?? 'a4') === '80mm';
$copias = max(1, min(10, (int) ($copias ?? 1)));
$esBorrador = in_array((string) ($venta['estado'] ?? ''), ['BORRADOR', 'PROFORMA'], true);
$simbolo = ((string) ($venta['moneda'] ?? 'PEN')) === 'USD' ? '$ ' : 'S/ ';
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));
$igvMonto = (float) ($venta['igv_monto'] ?? 0);

$condicionRaw = strtoupper(trim((string) ($venta['condicion_pago'] ?? 'CONTADO')));
$estadoPagoRaw = strtoupper(trim((string) ($venta['estado_pago'] ?? '')));
$condicionCorta = ($condicionRaw === 'CREDITO' && $estadoPagoRaw === 'PENDIENTE')
    ? 'CRÉDITO — PENDIENTE'
    : $condicionRaw;

$docRaw = trim((string) ($venta['cliente_documento'] ?? ''));
$docEtiqueta = 'Documento';
$docValor = $docRaw;
if (preg_match('/^(DNI|RUC|CE|PAS|OTRO)\s+(.+)$/i', $docRaw, $m)) {
    $docEtiqueta = strtoupper($m[1]);
    $docValor = trim($m[2]);
} elseif (preg_match('/^\d{11}$/', $docRaw)) {
    $docEtiqueta = 'RUC';
} elseif (preg_match('/^\d{8}$/', $docRaw)) {
    $docEtiqueta = 'DNI';
}

$fmtCant = static function (float $val): string {
    if (abs($val - round($val)) < 0.0001) {
        return number_format($val, 0);
    }
    return rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.');
};

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};

$docTipo = $esBorrador ? 'PROFORMA / COTIZACIÓN' : 'NOTA DE VENTA';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = $esBorrador ? '' : (string) $venta['estado'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esBorrador ? 'Proforma / Cotización' : 'Nota de Venta' ?> <?= $esc($docNumero) ?></title>
    <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
    <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
    <style>
        .erp-copy-cut {
            border-top: 2px dashed #94a3b8;
            margin: 18px 0;
            text-align: center;
            font-size: 10px;
            color: #64748b;
            padding-top: 4px;
        }
        .erp-doc-table th.num,
        .erp-doc-table td.num {
            padding-left: 10px;
            white-space: nowrap;
        }
        .is-80mm .erp-doc-company-name,
        .is-80mm .erp-doc-box-ruc,
        .is-80mm .erp-doc-table th {
            color: #111827 !important;
            background: transparent !important;
        }
        @media print {
            .erp-copy-break-a4 {
                page-break-after: always;
                break-after: page;
            }
            .erp-copy-cut-a4 {
                display: none;
            }
        }
    </style>
</head>
<body class="erp-print-body <?= $es80mm ? 'is-80mm' : '' ?>">
    <?php for ($copiaIdx = 1; $copiaIdx <= $copias; $copiaIdx++): ?>
        <?php $esUltimaCopia = $copiaIdx === $copias; ?>
        <div class="erp-print-sheet<?= (!$es80mm && !$esUltimaCopia) ? ' erp-copy-break-a4' : '' ?>">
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
                        <div class="erp-doc-meta-label"><?= $esc($docEtiqueta) ?></div>
                        <div class="erp-doc-meta-value erp-mono"><?= $esc($docValor !== '' ? $docValor : '—') ?></div>
                    </div>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Fecha Emisión</div>
                        <div class="erp-doc-meta-value erp-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></div>
                    </div>
                    <?php if (!$esBorrador): ?>
                        <div class="erp-doc-meta-item">
                            <div class="erp-doc-meta-label">Condición</div>
                            <div class="erp-doc-meta-value"><?= $esc($condicionCorta) ?></div>
                        </div>
                    <?php endif; ?>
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
                                </td>
                                <td class="num erp-mono"><?= $esc($fmtCant((float) $d['cantidad'])) ?></td>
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
                        <?php if ($igvMonto > 0.0001): ?>
                            <tr>
                                <td class="label">Subtotal Neto</td>
                                <td class="val"><?= $simbolo . number_format((float) $venta['subtotal_neto'], 2) ?></td>
                            </tr>
                            <tr>
                                <td class="label">IGV (18%)</td>
                                <td class="val"><?= $simbolo . number_format($igvMonto, 2) ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="grand">
                            <td>TOTAL</td>
                            <td class="val"><?= $simbolo . number_format((float) $venta['total'], 2) ?></td>
                        </tr>
                    </table>
                </div>

                <?php if ($esBorrador): ?>
                    <footer class="erp-doc-footer">
                        <div>Cotización referencial — precios sujetos a variación</div>
                    </footer>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$esUltimaCopia): ?>
            <div class="erp-copy-cut<?= !$es80mm ? ' erp-copy-cut-a4' : '' ?>">✂ ─ ─ ─ Corte de copia ─ ─ ─</div>
        <?php endif; ?>
    <?php endfor; ?>
</body>
</html>
