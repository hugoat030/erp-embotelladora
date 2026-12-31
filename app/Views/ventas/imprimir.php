<?php

declare(strict_types=1);

use App\Core\TextNormalizer;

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
$observaciones = trim((string) ($venta['observaciones'] ?? ''));
$direccionCliente = trim((string) ($venta['cliente_direccion'] ?? ''));
$igvMonto = (float) ($venta['igv_monto'] ?? 0);

$condicionRaw = strtoupper(trim((string) ($venta['condicion_pago'] ?? 'CONTADO')));
$estadoPagoRaw = strtoupper(trim((string) ($venta['estado_pago'] ?? '')));
$condicionCorta = ($condicionRaw === 'CREDITO' && $estadoPagoRaw === 'PENDIENTE')
    ? 'CRÉDITO — PENDIENTE'
    : $condicionRaw;

$docRaw = trim((string) ($venta['cliente_documento'] ?? ''));
$esClienteSinDoc = !empty($venta['cliente_sin_doc']) || str_starts_with(strtoupper($docRaw), 'SIN RUC/DNI') || str_starts_with(strtoupper($docRaw), 'SIN_DOC');
$docEtiqueta = 'Documento';
$docValor = $docRaw;
if ($esClienteSinDoc) {
    $docEtiqueta = 'Sin RUC/DNI';
    $codInt = trim((string) ($venta['cliente_codigo_interno'] ?? ''));
    $docValor = $codInt !== '' ? $codInt : 'Pendiente';
} elseif (preg_match('/^(DNI|RUC|CE|PAS|OTRO)\s+(.+)$/i', $docRaw, $m)) {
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

$clienteNombrePdf = TextNormalizer::abreviarRazonSocial((string) $venta['cliente_nombre']);
$docTipo = $esBorrador ? 'PROFORMA / COTIZACIÓN' : 'NOTA DE VENTA';
$docNumero = (string) $venta['codigo_venta'];
$docEstado = $esBorrador ? '' : (string) $venta['estado'];

$agruparPorPresentacion = static function (array $items) : array {
    $grupos = [];
    foreach ($items as $d) {
        $nom = trim((string) ($d['item_nombre'] ?? ''));
        if (preg_match('/(\d+(?:[.,]\d+)?\s*(?:ML|L|LT|LTS|G|GR|KG|OZ|CC)(?:\s*[X×]\s*\d+)?)/iu', $nom, $m)) {
            $pres = mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', $m[1])), 'UTF-8');
            $pres = str_replace(['×', ' X ', 'X'], ['X', ' X ', ' X '], $pres);
            $pres = trim((string) preg_replace('/\s+/', ' ', $pres));
            $pres = (string) preg_replace('/(\d)\s+(ML|L|LT|LTS|G|GR|KG|OZ|CC)\b/iu', '$1$2', $pres);
            $orden = 500000;
            if (preg_match('/^(\d+(?:[.,]\d+)?)(ML|L|LT|LTS|G|GR|KG|OZ|CC)/i', $pres, $um)) {
                $val = (float) str_replace(',', '.', $um[1]);
                $u = strtoupper($um[2]);
                $orden = in_array($u, ['L', 'LT', 'LTS', 'KG'], true) ? $val * 1000 : $val;
            }
        } else {
            $pres = 'OTROS / VARIOS';
            $orden = 999999;
        }
        if (!isset($grupos[$pres])) {
            $grupos[$pres] = [
                'label'    => $pres,
                'orden'    => $orden,
                'subtotal' => 0.0,
                'items'    => [],
            ];
        }
        $grupos[$pres]['items'][] = $d;
        $grupos[$pres]['subtotal'] += (float) ($d['cantidad'] ?? 0);
    }

    foreach ($grupos as &$g) {
        usort($g['items'], static fn (array $a, array $b): int => strcasecmp((string) ($a['item_nombre'] ?? ''), (string) ($b['item_nombre'] ?? '')));
    }
    unset($g);

    uasort($grupos, static function (array $a, array $b): int {
        if ($a['orden'] !== $b['orden']) {
            return $a['orden'] <=> $b['orden'];
        }
        return strcasecmp($a['label'], $b['label']);
    });

    return $grupos;
};

$gruposPresentacion = $agruparPorPresentacion($detalles);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= $esBorrador ? 'Proforma / Cotización' : 'Nota de Venta' ?> <?= $esc($docNumero) ?></title>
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
            color: #1e293b;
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
        .pdf-accent-bar td {
            height: 4px;
            padding: 0;
            border: none;
        }

        /* Encabezado corporativo A4 */
        .pdf-header-table {
            border-bottom: 1.5px solid #cbd5e1;
            margin-top: 8px;
            margin-bottom: 8px;
        }
        .pdf-header-table td {
            vertical-align: middle;
            padding-bottom: 8px;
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
            color: #0f4c81;
        }
        .pdf-header-company-cell {
            padding-right: 10px;
        }
        .pdf-company-name {
            font-size: 10pt;
            font-weight: bold;
            color: #0f4c81;
            margin-bottom: 2px;
        }
        .pdf-company-sub {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0284c7;
            margin-bottom: 2px;
        }
        .pdf-company-line {
            font-size: 7.5pt;
            color: #475569;
        }
        .pdf-header-box-cell {
            width: 190px;
        }
        .pdf-doc-box {
            border: 1.5px solid #0f4c81;
            width: 100%;
        }
        .pdf-doc-box td {
            text-align: center;
            padding: 3px 6px;
            border: none;
        }
        .pdf-doc-box-copy {
            background: #f1f5f9;
            border-bottom: 1px solid #cbd5e1 !important;
            font-size: 7pt;
            font-weight: bold;
            color: #0f4c81;
        }
        .pdf-doc-box-ruc {
            font-size: 8.5pt;
            font-weight: bold;
            color: #0f172a;
        }
        .pdf-doc-box-type {
            background: #0f4c81;
            color: #ffffff;
            font-size: 8.5pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            padding: 4px 6px !important;
        }
        .pdf-doc-box-number {
            font-size: 10pt;
            font-weight: bold;
            color: #0f4c81;
            padding: 4px 6px 2px !important;
        }
        .pdf-doc-box-status {
            font-size: 7pt;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            padding-bottom: 4px !important;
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
            color: #111827;
        }
        .pdf-company-line-80 {
            font-size: 7.5pt;
            color: #111827;
        }
        .pdf-80-divider {
            border-top: 1px dashed #111827;
            margin: 5px 0;
        }
        .pdf-80-title {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #111827;
        }
        .pdf-80-number {
            font-size: 9pt;
            font-weight: bold;
            color: #111827;
        }
        .pdf-muted-80 {
            font-size: 7pt;
            color: #374151;
        }

        /* Avisos / Vigencia */
        .pdf-notice {
            background: #e0f2fe;
            border-left: 3px solid #0284c7;
            color: #0f4c81;
            padding: 4px 8px;
            font-size: 8pt;
            font-weight: bold;
            margin-bottom: 8px;
        }
        .pdf-notice-danger {
            background: #fee2e2;
            border-left-color: #b91c1c;
            color: #b91c1c;
        }

        /* Metadatos */
        .pdf-meta-table {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            margin-bottom: 8px;
        }
        .pdf-meta-table td {
            padding: 4px 7px;
            font-size: 8pt;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        .pdf-meta-table tr:last-child td {
            border-bottom: none;
        }
        .pdf-meta-label {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 7pt;
            color: #64748b;
        }
        .pdf-meta-table-80 {
            border-bottom: 1px dashed #111827;
            margin-bottom: 6px;
        }
        .pdf-meta-table-80 td {
            padding: 1.5px 0;
            font-size: 7.5pt;
            color: #111827;
        }

        /* Tabla de ítems */
        .pdf-items-table {
            width: 100%;
            margin-bottom: 10px;
        }
        .pdf-items-table th {
            background: #eaf3fb;
            color: #0f4c81;
            border-top: 1.5px solid #0f4c81;
            border-bottom: 1.5px solid #0f4c81;
            padding: 4px 6px;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: left;
        }
        .pdf-items-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 4.5px 6px;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .pdf-items-table tbody tr:last-child td {
            border-bottom: 1.5px solid #cbd5e1;
        }
        .pdf-items-table-80 th {
            border-top: 1px dashed #111827;
            border-bottom: 1px dashed #111827;
            padding: 3px 2px;
            font-size: 7.5pt;
            text-transform: uppercase;
            text-align: left;
            color: #111827;
        }
        .pdf-items-table-80 td {
            border-bottom: 1px dotted #9ca3af;
            padding: 3px 2px;
            font-size: 7.5pt;
            vertical-align: top;
            color: #111827;
        }
        .pdf-num {
            text-align: right !important;
            white-space: nowrap;
        }
        .pdf-center {
            text-align: center !important;
        }

        /* Resumen y totales */
        .pdf-bottom-table td {
            vertical-align: top;
            padding: 0;
        }
        .pdf-obs-box {
            background: #f8fafc;
            border-left: 3px solid #0284c7;
            padding: 6px 8px;
            font-size: 8pt;
            margin-right: 14px;
        }
        .pdf-obs-box-80 {
            border: 1px dashed #6b7280;
            padding: 4px 6px;
            font-size: 7.5pt;
            margin-top: 6px;
            margin-bottom: 6px;
        }
        .pdf-obs-title {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0f4c81;
            margin-bottom: 2px;
        }
        .pdf-totals-table {
            width: 100%;
        }
        .pdf-totals-table td {
            padding: 3px 6px;
            font-size: 8.5pt;
        }
        .pdf-totals-table tr.grand td {
            background: #eaf3fb;
            color: #0f4c81;
            border-top: 2px solid #0f4c81;
            font-weight: bold;
            font-size: 10pt;
            padding: 5px 7px;
        }
        .pdf-totals-table-80 {
            width: 100%;
            margin-top: 4px;
        }
        .pdf-totals-table-80 td {
            padding: 2px 2px;
            font-size: 8pt;
            color: #111827;
        }
        .pdf-totals-table-80 tr.grand td {
            border-top: 1px dashed #111827;
            border-bottom: 1px dashed #111827;
            font-weight: bold;
            font-size: 9pt;
            padding: 4px 2px;
        }

        .pdf-footer {
            margin-top: 14px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 7.5pt;
            color: #64748b;
            text-align: center;
        }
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
        <?php $esUltimaCopia = $copiaIdx === $copias; ?>
        <div class="<?= (!$es80mm && !$esUltimaCopia) ? 'pdf-page-break' : '' ?>">
            <?php if (!$es80mm): ?>
                <table class="pdf-accent-bar">
                    <tr>
                        <td style="width: 75%; background: #0f4c81;"></td>
                        <td style="width: 25%; background: #0284c7;"></td>
                    </tr>
                </table>
            <?php endif; ?>

            <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

            <?php if ($esBorrador && (string) ($venta['fecha_vencimiento'] ?? '') !== ''): ?>
                <div class="pdf-notice <?= !empty($venta['proforma_vencida']) ? 'pdf-notice-danger' : '' ?>">
                    Válido hasta: <?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_vencimiento']))) ?>
                    <?= !empty($venta['proforma_vencida']) ? ' (VENCIDA)' : '' ?>
                </div>
            <?php endif; ?>

            <?php if (!$es80mm): ?>
                <table class="pdf-meta-table" style="width: 100%; table-layout: fixed;">
                    <tr>
                        <td style="width: 70%;">
                            <span class="pdf-meta-label">Cliente:</span>
                            <strong><?= $esc($clienteNombrePdf) ?></strong>
                        </td>
                        <td style="width: 30%;">
                            <span class="pdf-meta-label"><?= $esc($docEtiqueta) ?>:</span>
                            <span class="pdf-mono"><?= $esc($docValor !== '' ? $docValor : '—') ?></span>
                        </td>
                    </tr>
                    <?php if ($direccionCliente !== ''): ?>
                        <tr>
                            <td colspan="2">
                                <span class="pdf-meta-label">Dirección:</span>
                                <?= $esc($direccionCliente) ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="width: 70%;">
                            <?php if (!$esBorrador): ?>
                                <span class="pdf-meta-label">Condición:</span>
                                <?= $esc($condicionCorta) ?>
                            <?php else: ?>
                                &nbsp;
                            <?php endif; ?>
                        </td>
                        <td style="width: 30%;">
                            <span class="pdf-meta-label">Fecha Emisión:</span>
                            <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></span>
                        </td>
                    </tr>
                </table>
            <?php else: ?>
                <table class="pdf-meta-table-80">
                    <tr><td><strong>Cliente:</strong> <?= $esc($clienteNombrePdf) ?></td></tr>
                    <tr><td><strong><?= $esc($docEtiqueta) ?>:</strong> <span class="pdf-mono"><?= $esc($docValor !== '' ? $docValor : '—') ?></span></td></tr>
                    <tr><td><strong>Emisión:</strong> <span class="pdf-mono"><?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></span></td></tr>
                    <?php if (!$esBorrador): ?>
                        <tr><td><strong>Condición:</strong> <?= $esc($condicionCorta) ?></td></tr>
                    <?php endif; ?>
                </table>
            <?php endif; ?>

            <table class="<?= $es80mm ? 'pdf-items-table-80' : 'pdf-items-table' ?>">
                <thead>
                    <tr>
                        <?php if (!$es80mm): ?><th class="pdf-center" style="width: 5%;">N°</th><?php endif; ?>
                        <th<?= !$es80mm ? ' style="width: 57%;"' : '' ?>>Descripción del Producto / Servicio</th>
                        <th class="pdf-num"<?= !$es80mm ? ' style="width: 12%;"' : ' style="width: 18%;"' ?>>Cant.</th>
                        <?php if (!$es80mm): ?><th class="pdf-num" style="width: 13%;">P. Unit.</th><?php endif; ?>
                        <th class="pdf-num"<?= !$es80mm ? ' style="width: 13%;"' : ' style="width: 24%;"' ?>>Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $colSpanImp = $es80mm ? 3 : 5;
                    $rowNumImp = 0;
                    ?>
                    <?php foreach ($gruposPresentacion as $grupoPres): ?>
                        <tr style="background: #eef2f7; border-top: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1;">
                            <td colspan="<?= $colSpanImp ?>" style="padding: 3px 6px; font-size: <?= $es80mm ? '7.5pt' : '8pt' ?>; font-weight: bold; color: #0f4c81;">
                                <table>
                                    <tr>
                                        <td style="border: none; padding: 0; font-weight: bold; color: #0f4c81;"><?= $esc((string) $grupoPres['label']) ?></td>
                                        <td style="border: none; padding: 0; text-align: right; font-weight: bold; color: #0f4c81;" class="pdf-mono">Subtotal: <?= $esc($fmtCant((float) $grupoPres['subtotal'])) ?></td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                        <?php foreach ($grupoPres['items'] as $d): ?>
                            <?php $rowNumImp++; ?>
                            <tr>
                                <?php if (!$es80mm): ?>
                                    <td class="pdf-center pdf-mono"><?= $rowNumImp ?></td>
                                <?php endif; ?>
                                <td><strong><?= $esc((string) $d['item_nombre']) ?></strong></td>
                                <td class="pdf-num pdf-mono"><?= $esc($fmtCant((float) $d['cantidad'])) ?></td>
                                <?php if (!$es80mm): ?>
                                    <td class="pdf-num pdf-mono"><?= $simbolo . number_format((float) $d['precio_unitario_ingresado'], 2) ?></td>
                                <?php endif; ?>
                                <td class="pdf-num pdf-mono"><strong><?= $simbolo . number_format((float) $d['total_linea'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (!$es80mm): ?>
                <table class="pdf-bottom-table">
                    <tr>
                        <td style="width: 62%;">
                            <?php if ($observaciones !== ''): ?>
                                <div class="pdf-obs-box">
                                    <div class="pdf-obs-title">Observaciones</div>
                                    <div><?= nl2br($esc($observaciones)) ?></div>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="width: 38%;">
                            <table class="pdf-totals-table">
                                <?php if ($igvMonto > 0.0001): ?>
                                    <tr>
                                        <td>Subtotal Neto</td>
                                        <td class="pdf-num pdf-mono"><strong><?= $simbolo . number_format((float) $venta['subtotal_neto'], 2) ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td>IGV (18%)</td>
                                        <td class="pdf-num pdf-mono"><strong><?= $simbolo . number_format($igvMonto, 2) ?></strong></td>
                                    </tr>
                                <?php endif; ?>
                                <tr class="grand">
                                    <td>TOTAL</td>
                                    <td class="pdf-num pdf-mono"><?= $simbolo . number_format((float) $venta['total'], 2) ?></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            <?php else: ?>
                <table class="pdf-totals-table-80">
                    <?php if ($igvMonto > 0.0001): ?>
                        <tr>
                            <td>Subtotal Neto</td>
                            <td class="pdf-num pdf-mono"><?= $simbolo . number_format((float) $venta['subtotal_neto'], 2) ?></td>
                        </tr>
                        <tr>
                            <td>IGV (18%)</td>
                            <td class="pdf-num pdf-mono"><?= $simbolo . number_format($igvMonto, 2) ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr class="grand">
                        <td>TOTAL</td>
                        <td class="pdf-num pdf-mono"><?= $simbolo . number_format((float) $venta['total'], 2) ?></td>
                    </tr>
                </table>
                <?php if ($observaciones !== ''): ?>
                    <div class="pdf-obs-box-80">
                        <div class="pdf-obs-title" style="color: #111827;">Observaciones</div>
                        <div><?= nl2br($esc($observaciones)) ?></div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

        </div>

        <?php if ($es80mm && !$esUltimaCopia): ?>
            <div class="pdf-cut-80">--- Corte de copia ---</div>
        <?php endif; ?>
    <?php endfor; ?>
</body>
</html>
