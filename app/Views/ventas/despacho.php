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
$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));
$pesoTotalKg = (float) ($venta['peso_total_kg'] ?? 0);
$fechaDespacho = !empty($venta['fecha_despacho']) ? (string) $venta['fecha_despacho'] : '';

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

$docTipo = 'ORDEN DE DESPACHO';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = '';

// Agrupar detalles por almacén para ventas multi-almacén
$gruposAlmacen = [];
foreach ($detalles as $d) {
    $almIdKey = (int) ($d['almacen_id'] ?? $venta['almacen_origen_id'] ?? 0);
    $almCod = trim((string) ($d['almacen_codigo'] ?? $venta['almacen_codigo'] ?? ''));
    $almNom = trim((string) ($d['almacen_nombre'] ?? $venta['almacen_nombre'] ?? ''));
    if ($almIdKey <= 0 && $almCod === '' && $almNom === '') {
        $almKey = 'SIN_ALMACEN';
        $almLabel = 'SIN ALMACÉN ASIGNADO / SERVICIOS';
    } else {
        $almKey = 'ALM_' . $almIdKey;
        $almLabel = trim(($almCod !== '' ? $almCod . ' — ' : '') . $almNom);
    }
    if (!isset($gruposAlmacen[$almKey])) {
        $gruposAlmacen[$almKey] = [
            'label'      => $almLabel,
            'peso_total' => 0.0,
            'items'      => [],
        ];
    }
    $gruposAlmacen[$almKey]['items'][] = $d;
    $gruposAlmacen[$almKey]['peso_total'] += (float) ($d['peso_subtotal_kg'] ?? 0);
}
$esMultiAlmacen = count($gruposAlmacen) > 1;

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
    <title>Orden de Despacho <?= $esc($docNumero) ?></title>
    <style>
        @page {
            <?= $es80mm ? 'margin: 3mm 2.5mm;' : 'size: A4 portrait; margin: 8mm 10mm;' ?>
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: <?= $es80mm ? '8.5pt' : '9pt' ?>;
            line-height: 1.3;
            color: #111827;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        .pdf-mono {
            font-family: "DejaVu Sans Mono", "DejaVu Sans", monospace;
        }
        .pdf-page-break {
            page-break-after: always;
        }

        /* Encabezado A4 (B/N para despacho) */
        .pdf-header-table {
            border-bottom: 1.5px solid #111827;
            margin-bottom: 8px;
            padding-bottom: 6px;
        }
        .pdf-header-table td {
            vertical-align: middle;
            padding-bottom: 6px;
        }
        .pdf-header-logo-cell {
            width: 120px;
            padding-right: 10px;
        }
        .pdf-logo {
            max-width: 112px;
            max-height: 52px;
        }
        .pdf-logo-fallback {
            font-size: 13pt;
            font-weight: bold;
            color: #111827;
        }
        .pdf-header-company-cell {
            padding-right: 10px;
        }
        .pdf-company-name {
            font-size: 10pt;
            font-weight: bold;
            color: #111827;
            margin-bottom: 2px;
        }
        .pdf-company-sub {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #374151;
            margin-bottom: 2px;
        }
        .pdf-company-line {
            font-size: 7.5pt;
            color: #374151;
        }
        .pdf-header-box-cell {
            width: 190px;
        }
        .pdf-doc-box {
            border: 1.5px solid #111827;
            width: 100%;
        }
        .pdf-doc-box td {
            text-align: center;
            padding: 3px 6px;
            border: none;
        }
        .pdf-doc-box-copy {
            background: #f3f4f6;
            border-bottom: 1px solid #9ca3af !important;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #111827;
        }
        .pdf-doc-box-ruc {
            font-size: 8.5pt;
            font-weight: bold;
            color: #111827;
        }
        .pdf-doc-box-type {
            background: #f3f4f6;
            border-top: 1px solid #9ca3af !important;
            border-bottom: 1px solid #9ca3af !important;
            font-size: 8.5pt;
            font-weight: bold;
            color: #111827;
            letter-spacing: 0.4px;
        }
        .pdf-doc-box-number {
            font-size: 10pt;
            font-weight: bold;
            color: #111827;
            padding: 4px 6px !important;
        }
        .pdf-doc-box-status {
            font-size: 7pt;
            font-weight: bold;
            color: #4b5563;
            text-transform: uppercase;
        }

        /* Encabezado 80mm */
        .pdf-header-80 {
            text-align: center;
            margin-bottom: 6px;
        }
        .pdf-logo-80 {
            max-width: 100px;
            max-height: 40px;
            margin-bottom: 4px;
        }
        .pdf-company-name-80 {
            font-size: 9pt;
            font-weight: bold;
        }
        .pdf-company-line-80 {
            font-size: 7.5pt;
        }
        .pdf-80-divider {
            border-top: 1px dashed #111827;
            margin: 5px 0;
        }
        .pdf-80-title {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
        }
        .pdf-80-number {
            font-size: 9pt;
            font-weight: bold;
        }
        .pdf-muted-80 {
            font-size: 7pt;
            color: #374151;
        }

        /* Tarjeta de metadatos */
        .pdf-meta-table {
            border: 1px solid #1f2937;
            margin-bottom: 8px;
        }
        .pdf-meta-table td {
            padding: 4px 7px;
            font-size: 8pt;
            vertical-align: top;
            border-bottom: 1px solid #e5e7eb;
        }
        .pdf-meta-table tr:last-child td {
            border-bottom: none;
        }
        .pdf-meta-label {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 7pt;
            color: #374151;
        }
        .pdf-meta-table-80 {
            border-bottom: 1px dashed #111827;
            margin-bottom: 6px;
            padding-bottom: 4px;
        }
        .pdf-meta-table-80 td {
            padding: 1.5px 0;
            font-size: 7.5pt;
        }

        /* Tabla de ítems */
        .pdf-items-table {
            width: 100%;
            margin-bottom: 8px;
        }
        .pdf-items-table th {
            background: #f3f4f6;
            color: #111827;
            border: 1px solid #9ca3af;
            padding: 4px 6px;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: left;
        }
        .pdf-items-table td {
            border-bottom: 1px solid #d1d5db;
            padding: 4px 6px;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .pdf-items-table-80 th {
            border-top: 1px dashed #111827;
            border-bottom: 1px dashed #111827;
            padding: 3px 2px;
            font-size: 7.5pt;
            text-transform: uppercase;
            text-align: left;
        }
        .pdf-items-table-80 td {
            border-bottom: 1px dotted #9ca3af;
            padding: 3px 2px;
            font-size: 7.5pt;
            vertical-align: top;
        }
        .pdf-num {
            text-align: right !important;
            white-space: nowrap;
        }
        .pdf-center {
            text-align: center !important;
        }
        .pdf-group-row td {
            background: #e5e7eb;
            color: #111827;
            font-weight: bold;
            font-size: 7.5pt;
            text-transform: uppercase;
            border-top: 1px solid #6b7280;
            border-bottom: 1px solid #6b7280;
            padding: 3px 6px;
        }
        .pdf-bonif-inline {
            font-size: 7.5pt;
            color: #6b7280;
            margin-left: 4px;
        }

        /* Observaciones */
        .pdf-obs-box {
            border: 1px solid #1f2937;
            padding: 5px 8px;
            margin-top: 6px;
            font-size: 8pt;
        }
        .pdf-obs-title {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        /* Corte 80mm */
        .pdf-cut-80 {
            border-top: 1px dashed #6b7280;
            text-align: center;
            font-size: 7pt;
            color: #4b5563;
            margin: 10px 0;
            padding-top: 3px;
        }
    </style>
</head>
<body>
    <?php for ($copiaIdx = 1; $copiaIdx <= $copias; $copiaIdx++): ?>
        <?php
        $esUltimaCopia = $copiaIdx === $copias;
        $docCopiaBadge = $copias >= 2 ? $etiquetaCopia($copiaIdx) : '';
        ?>
        <div class="<?= (!$es80mm && !$esUltimaCopia) ? 'pdf-page-break' : '' ?>">
            <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

            <?php if (!$es80mm): ?>
                <table class="pdf-meta-table">
                    <tr>
                        <td colspan="2">
                            <span class="pdf-meta-label">Destinatario / Cliente:</span>
                            <strong><?= $esc((string) $venta['cliente_nombre']) ?></strong>
                        </td>
                        <td style="width: 30%;">
                            <span class="pdf-meta-label"><?= $esc($docEtiqueta) ?>:</span>
                            <span class="pdf-mono"><?= $esc($docValor !== '' ? $docValor : '—') ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td style="width: 33%;">
                            <span class="pdf-meta-label">Fecha Emisión:</span>
                            <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></span>
                        </td>
                        <?php if ($fechaDespacho !== ''): ?>
                            <td style="width: 37%;">
                                <span class="pdf-meta-label">Fecha Despacho:</span>
                                <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime($fechaDespacho))) ?></span>
                            </td>
                            <td style="width: 30%;">
                                <span class="pdf-meta-label">Peso Total:</span>
                                <strong class="pdf-mono"><?= number_format($pesoTotalKg, 2) ?> kg</strong>
                            </td>
                        <?php else: ?>
                            <td colspan="2">
                                <span class="pdf-meta-label">Peso Total:</span>
                                <strong class="pdf-mono"><?= number_format($pesoTotalKg, 2) ?> kg</strong>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php if ($direccionCliente !== ''): ?>
                        <tr>
                            <td colspan="3">
                                <span class="pdf-meta-label">Dirección de Entrega:</span>
                                <?= $esc($direccionCliente) ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
            <?php else: ?>
                <table class="pdf-meta-table-80">
                    <tr><td><strong>Cliente:</strong> <?= $esc((string) $venta['cliente_nombre']) ?></td></tr>
                    <tr><td><strong><?= $esc($docEtiqueta) ?>:</strong> <span class="pdf-mono"><?= $esc($docValor !== '' ? $docValor : '—') ?></span></td></tr>
                    <tr><td><strong>Emisión:</strong> <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></span></td></tr>
                    <?php if ($fechaDespacho !== ''): ?>
                        <tr><td><strong>Despacho:</strong> <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime($fechaDespacho))) ?></span></td></tr>
                    <?php endif; ?>
                    <tr><td><strong>Peso Total:</strong> <strong class="pdf-mono"><?= number_format($pesoTotalKg, 2) ?> kg</strong></td></tr>
                    <?php if ($direccionCliente !== ''): ?>
                        <tr><td><strong>Dirección:</strong> <?= $esc($direccionCliente) ?></td></tr>
                    <?php endif; ?>
                </table>
            <?php endif; ?>

            <table class="<?= $es80mm ? 'pdf-items-table-80' : 'pdf-items-table' ?>">
                <thead>
                    <tr>
                        <?php if (!$es80mm): ?><th class="pdf-center" style="width: 5%;">N°</th><?php endif; ?>
                        <th<?= !$es80mm ? ' style="width: 69%;"' : '' ?>>Descripción del Producto</th>
                        <th class="pdf-num"<?= !$es80mm ? ' style="width: 13%;"' : ' style="width: 22%;"' ?>>Cant. Física</th>
                        <th class="pdf-num"<?= !$es80mm ? ' style="width: 13%;"' : ' style="width: 22%;"' ?>>Peso (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($esMultiAlmacen): ?>
                        <?php $colSpan = $es80mm ? 3 : 4; $rowNum = 0; ?>
                        <?php foreach ($gruposAlmacen as $grupo): ?>
                            <tr class="pdf-group-row">
                                <td colspan="<?= $colSpan ?>">
                                    <table>
                                        <tr>
                                            <td style="border: none; padding: 0; font-weight: bold;">ALMACÉN: <?= $esc((string) $grupo['label']) ?></td>
                                            <td style="border: none; padding: 0; text-align: right; font-weight: bold;" class="pdf-mono"><?= number_format((float) $grupo['peso_total'], 2) ?> kg</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <?php foreach ($grupo['items'] as $d): ?>
                                <?php
                                $rowNum++;
                                $cant = (float) $d['cantidad'];
                                $bonif = (float) ($d['cantidad_bonificada'] ?? 0);
                                $fisica = $cant + $bonif;
                                ?>
                                <tr>
                                    <?php if (!$es80mm): ?>
                                        <td class="pdf-center pdf-mono"><?= $rowNum ?></td>
                                    <?php endif; ?>
                                    <td>
                                        <strong><?= $esc((string) $d['item_nombre']) ?></strong>
                                        <?php if ($bonif > 0): ?>
                                            <span class="pdf-bonif-inline pdf-mono">(<?= $esc($fmtCant($cant)) ?> + <?= $esc($fmtCant($bonif)) ?> bonif.)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pdf-num pdf-mono"><strong><?= $esc($fmtCant($fisica)) ?></strong></td>
                                    <td class="pdf-num pdf-mono"><?= number_format((float) ($d['peso_subtotal_kg'] ?? 0), 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($detalles as $idx => $d): ?>
                            <?php
                            $cant = (float) $d['cantidad'];
                            $bonif = (float) ($d['cantidad_bonificada'] ?? 0);
                            $fisica = $cant + $bonif;
                            ?>
                            <tr>
                                <?php if (!$es80mm): ?>
                                    <td class="pdf-center pdf-mono"><?= $idx + 1 ?></td>
                                <?php endif; ?>
                                <td>
                                    <strong><?= $esc((string) $d['item_nombre']) ?></strong>
                                    <?php if ($bonif > 0): ?>
                                        <span class="pdf-bonif-inline pdf-mono">(<?= $esc($fmtCant($cant)) ?> + <?= $esc($fmtCant($bonif)) ?> bonif.)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pdf-num pdf-mono"><strong><?= $esc($fmtCant($fisica)) ?></strong></td>
                                <td class="pdf-num pdf-mono"><?= number_format((float) ($d['peso_subtotal_kg'] ?? 0), 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($observaciones !== ''): ?>
                <div class="pdf-obs-box">
                    <div class="pdf-obs-title">Observaciones de Entrega / Despacho</div>
                    <div><?= nl2br($esc($observaciones)) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($es80mm && !$esUltimaCopia): ?>
            <div class="pdf-cut-80">--- Corte de copia ---</div>
        <?php endif; ?>
    <?php endfor; ?>
</body>
</html>
