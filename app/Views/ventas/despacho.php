<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $formato */
/** @var int $copias */

$es80mm = ($formato ?? 'a4') === '80mm';
$copias = max(1, min(10, (int) ($copias ?? 2)));
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));
$pesoTotalKg = (float) ($venta['peso_total_kg'] ?? 0);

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

$docTipo = 'ORDEN DE DESPACHO';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = '';

$etiquetaCopia = static function (int $num): string {
    return match ($num) {
        1 => 'COPIA 1 — CHOFER',
        2 => 'COPIA 2 — ESTIBADORES / ALMACÉN',
        default => 'COPIA ' . $num . ' — COPIA',
    };
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orden de Despacho <?= $esc($docNumero) ?></title>
    <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
    <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
    <style>
        .erp-print-sheet.is-despacho-bw {
            color: #111827;
        }
        .is-despacho-bw .erp-doc-box,
        .is-despacho-bw .erp-doc-meta-card,
        .is-despacho-bw .erp-doc-obs {
            background: #ffffff !important;
            border: 1px solid #1f2937 !important;
            color: #111827 !important;
        }
        .is-despacho-bw .erp-doc-table th {
            background: #f3f4f6 !important;
            color: #111827 !important;
            border: 1px solid #9ca3af !important;
        }
        .is-despacho-bw .erp-doc-table td {
            border-color: #d1d5db !important;
        }
        .is-despacho-bw .erp-doc-company-name,
        .is-despacho-bw .erp-doc-box-ruc,
        .is-despacho-bw .erp-doc-box-type,
        .is-despacho-bw .erp-doc-box-number {
            color: #111827 !important;
        }
        .is-despacho-bw .erp-doc-box-type {
            background: #f3f4f6 !important;
            border-top: 1px solid #9ca3af !important;
            border-bottom: 1px solid #9ca3af !important;
        }
        .erp-copy-badge {
            display: inline-block;
            border: 1px solid #111827;
            background: #f3f4f6;
            color: #111827;
            padding: 2px 10px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.04em;
            margin-bottom: 8px;
            border-radius: 2px;
        }
        .erp-copy-cut {
            border-top: 2px dashed #9ca3af;
            margin: 18px 0;
            text-align: center;
            font-size: 10px;
            color: #6b7280;
            padding-top: 4px;
        }
        .erp-doc-table th.num,
        .erp-doc-table td.num {
            padding-left: 10px;
            white-space: nowrap;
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
        <div class="erp-print-sheet is-despacho-bw<?= (!$es80mm && !$esUltimaCopia) ? ' erp-copy-break-a4' : '' ?>">
            <div class="erp-print-content">
                <?php if ($copias >= 2): ?>
                    <div style="text-align: center;">
                        <span class="erp-copy-badge erp-mono"><?= $esc($etiquetaCopia($copiaIdx)) ?></span>
                    </div>
                <?php endif; ?>

                <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

                <section class="erp-doc-meta-card">
                    <div class="erp-doc-meta-item <?= !$es80mm ? 'is-span-2' : '' ?>">
                        <div class="erp-doc-meta-label">Destinatario / Cliente</div>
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
                    <div class="erp-doc-meta-item">
                        <div class="erp-doc-meta-label">Peso Total</div>
                        <div class="erp-doc-meta-value erp-mono"><strong><?= number_format($pesoTotalKg, 2) ?> kg</strong></div>
                    </div>
                    <?php if ($direccionCliente !== ''): ?>
                        <div class="erp-doc-meta-item <?= !$es80mm ? 'is-span-2' : '' ?>">
                            <div class="erp-doc-meta-label">Dirección de Entrega</div>
                            <div class="erp-doc-meta-value"><?= $esc($direccionCliente) ?></div>
                        </div>
                    <?php endif; ?>
                </section>

                <table class="erp-doc-table">
                    <thead>
                        <tr>
                            <?php if (!$es80mm): ?><th class="center" style="width: 42px;">N°</th><?php endif; ?>
                            <th>Descripción del Producto</th>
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
                                    <?php if ($bonif > 0): ?>
                                        <div class="erp-doc-item-sub erp-mono">(<?= $esc($fmtCant($cant)) ?> + <?= $esc($fmtCant($bonif)) ?> bonif.)</div>
                                    <?php endif; ?>
                                </td>
                                <td class="num erp-mono"><strong><?= $esc($fmtCant($fisica)) ?></strong></td>
                                <td class="num erp-mono"><?= number_format((float) ($d['peso_subtotal_kg'] ?? 0), 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($observaciones !== ''): ?>
                    <div class="erp-doc-obs" style="margin-top: 12px;">
                        <div class="erp-doc-obs-title">Observaciones de Entrega / Despacho</div>
                        <div><?= nl2br($esc($observaciones)) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$esUltimaCopia): ?>
            <div class="erp-copy-cut<?= !$es80mm ? ' erp-copy-cut-a4' : '' ?>">✂ ─ ─ ─ Corte de copia ─ ─ ─</div>
        <?php endif; ?>
    <?php endfor; ?>
</body>
</html>
