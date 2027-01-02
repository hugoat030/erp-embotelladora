<?php

declare(strict_types=1);

use App\Core\TextNormalizer;

/** @var array<string, mixed> $compra */
/** @var array<int, array<string, mixed>> $detalles */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $formato */

$es80mm = ($formato ?? 'a4') === '80mm';
$comp = trim(implode('-', array_filter([
    (string) ($compra['serie_comprobante'] ?? ''),
    (string) ($compra['numero_comprobante'] ?? ''),
])));
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));
$observaciones = trim((string) ($compra['observaciones'] ?? ''));

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};

$docTipo = 'REGISTRO DE COMPRA';
$docNumero = (string) $compra['codigo_compra'];
$docEstado = (string) $compra['estado'];
$monCod = strtoupper(trim((string) ($compra['moneda'] ?? 'PEN')));
$sym = $monCod === 'USD' ? 'US$ ' : 'S/ ';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compra <?= $esc($docNumero) ?></title>
    <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
    <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
</head>
<body class="erp-print-body <?= $es80mm ? 'is-80mm' : '' ?>">
    <div class="erp-print-toolbar">
        <div class="erp-print-toolbar-group">
            <a class="erp-print-btn <?= !$es80mm ? 'is-active' : '' ?>" href="?id=<?= (int) $compra['id'] ?>&formato=a4">Formato A4 / A5</a>
            <a class="erp-print-btn <?= $es80mm ? 'is-active' : '' ?>" href="?id=<?= (int) $compra['id'] ?>&formato=80mm">Ticket 80mm</a>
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

            <section class="erp-doc-meta-card">
                <div class="erp-doc-meta-item <?= !$es80mm ? 'is-span-2' : '' ?>">
                    <div class="erp-doc-meta-label">Proveedor</div>
                    <div class="erp-doc-meta-value"><?= $esc(TextNormalizer::abreviarRazonSocial((string) $compra['proveedor_nombre'])) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">RUC / Doc.</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc((string) $compra['proveedor_documento']) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Fecha Emisión</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc(date('d/m/Y', strtotime((string) $compra['fecha_emision']))) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Comprobante</div>
                    <div class="erp-doc-meta-value"><?= $esc((string) $compra['tipo_etiqueta']) ?><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?></div>
                </div>
                <?php if (!$es80mm): ?>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Doc. Estado</div>
                        <div class="erp-doc-meta-value"><?= $esc((string) ($compra['estado_documental'] ?? 'COMPLETO')) ?></div>
                    </div>
                <?php endif; ?>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Guía Ref.</div>
                    <div class="erp-doc-meta-value erp-mono"><?= $esc((string) (($compra['nro_guia_referencia'] ?? '') !== '' ? $compra['nro_guia_referencia'] : '—')) ?></div>
                </div>
                <div class="erp-doc-meta-item">
                    <div class="erp-doc-meta-label">Pago</div>
                    <div class="erp-doc-meta-value"><?= $esc((string) $compra['condicion_pago']) ?> (<?= $esc((string) ($compra['estado_pago'] ?? 'PENDIENTE')) ?>)</div>
                </div>
                <?php if (!$es80mm): ?>
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Almacén / IGV</div>
                        <div class="erp-doc-meta-value">
                            <?= $esc($compra['almacen_nombre'] !== '' ? ($compra['almacen_codigo'] . ' — ' . $compra['almacen_nombre']) : 'Solo servicios') ?>
                            · <?= $esc((string) $compra['modo_igv_etiqueta']) ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <table class="erp-doc-table">
                <thead>
                    <tr>
                        <?php if (!$es80mm): ?><th class="center" style="width: 42px;">N°</th><?php endif; ?>
                        <th>Ítem / Presentación</th>
                        <th class="num">Cant.</th>
                        <?php if (!$es80mm): ?><th class="num">Precio Unit.</th><?php endif; ?>
                        <?php if (!$es80mm): ?><th class="num">Costo Base</th><?php endif; ?>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $idx => $d): ?>
                        <?php
                        $etqPres = trim((string) ($d['presentacion_etiqueta'] ?? ''));
                        $factorLn = (float) ($d['factor_conversion'] ?? 1);
                        $undLineaTxt = (string) $d['unidad_abrev'];
                        if ($etqPres !== '') {
                            $undLineaTxt .= ' — ' . $etqPres;
                        }
                        if (abs($factorLn - 1.0) > 0.0001) {
                            $undLineaTxt .= ' (×' . rtrim(rtrim(number_format($factorLn, 4, '.', ''), '0'), '.') . ' ' . (string) $d['unidad_base_abrev'] . ')';
                        }
                        ?>
                        <tr>
                            <?php if (!$es80mm): ?>
                                <td class="center erp-mono"><?= $idx + 1 ?></td>
                            <?php endif; ?>
                            <td>
                                <div class="erp-doc-item-name"><?= $esc((string) $d['item_nombre']) ?></div>
                                <div class="erp-doc-item-sub erp-mono"><?= $esc((string) $d['sku']) ?> · <?= $esc($undLineaTxt) ?></div>
                            </td>
                            <td class="num erp-mono"><?= number_format((float) $d['cantidad'], 2) ?></td>
                            <?php if (!$es80mm): ?>
                                <td class="num erp-mono"><?= $esc($sym) ?><?= number_format((float) $d['precio_unitario_ingresado'], 4) ?></td>
                                <td class="num erp-mono"><?= $esc($sym) ?><?= number_format((float) $d['costo_unitario_base'], 4) ?></td>
                            <?php endif; ?>
                            <td class="num erp-mono"><strong><?= $esc($sym) ?><?= number_format((float) $d['total_linea'], 2) ?></strong></td>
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
                        <td class="val"><?= $esc($sym) ?><?= number_format((float) $compra['subtotal_neto'], 2) ?></td>
                    </tr>
                    <tr>
                        <td class="label">IGV (18%)</td>
                        <td class="val"><?= $esc($sym) ?><?= number_format((float) $compra['igv_monto'], 2) ?></td>
                    </tr>
                    <tr class="grand">
                        <td>TOTAL <?= $esc($monCod) ?></td>
                        <td class="val"><?= $esc($sym) ?><?= number_format((float) $compra['total'], 2) ?></td>
                    </tr>
                </table>
            </div>

            <?php if (!$es80mm): ?>
                <section class="erp-doc-signatures" style="grid-template-columns: repeat(2, 1fr);">
                    <div class="erp-doc-sign-item">
                        <div class="erp-doc-sign-line">Registrado por</div>
                        <div class="erp-doc-sign-sub">Compras / Administración</div>
                    </div>
                    <div class="erp-doc-sign-item">
                        <div class="erp-doc-sign-line">Recepción en Almacén</div>
                        <div class="erp-doc-sign-sub">Nombre, firma y fecha</div>
                    </div>
                </section>
            <?php endif; ?>

            <?php require dirname(__DIR__) . '/components/print_footer.php'; ?>
        </div>
    </div>

    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
