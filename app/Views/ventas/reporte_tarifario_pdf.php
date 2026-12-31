<?php

declare(strict_types=1);

use App\Core\TextNormalizer;
use App\Services\Documentos\PdfService;

/**
 * Plantilla PDF comercial — Tarifario / Lista de Precios.
 * Formato fijo escalable de 4 columnas: PRODUCTO (45%) | UNIDAD (13%) | CANTIDAD (21%) | PRECIO (21%).
 * - Un único <tbody> y un solo <tr style="page-break-inside: avoid;"> por producto (cero rowspan).
 * - Los tramos se renderizan en una subtabla interna (50% / 50% dentro de la celda colspan="2" de 42%)
 *   para garantizar saltos de página limpios en Dompdf sin desalinear columnas.
 *
 * @var array<string, mixed> $empresa
 * @var array<string, mixed> $branding
 * @var array<string, mixed> $datos
 */

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$datos = is_array($datos ?? null) ? $datos : [];

$modo = (string) ($datos['modo'] ?? 'LISTA');
$tituloComercial = (string) ($datos['titulo_comercial'] ?? 'LISTA DE PRECIOS');
$descripcion = trim((string) ($datos['descripcion'] ?? ''));
$clienteNombre = trim((string) ($datos['cliente_nombre'] ?? ''));
$clienteDocumento = trim((string) ($datos['cliente_documento'] ?? ''));
$fechaEmision = (string) ($datos['fecha_emision'] ?? date('d/m/Y'));
$productos = is_array($datos['productos'] ?? null) ? $datos['productos'] : [];
$mostrarCategorias = !empty($datos['mostrar_categorias']);

// Identidad de marca (reutiliza resolución de logo Base64 compatible con Dompdf)
$razonSocial = trim((string) ($empresa['razon_social'] ?? ''));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));

$logoSrc = '';
$uploadDir = dirname(__DIR__, 3) . '/storage/uploads/branding';
$empresaLogoFile = trim((string) ($empresa['logo_path'] ?? ''));
if ($empresaLogoFile !== '') {
    $logoSrc = PdfService::fileToBase64($uploadDir . DIRECTORY_SEPARATOR . basename($empresaLogoFile));
}
if ($logoSrc === '' && !empty($branding['logo_fisico_path'])) {
    $logoSrc = PdfService::fileToBase64((string) $branding['logo_fisico_path']);
}
if ($logoSrc === '' && !empty($branding['logo_url'])) {
    $logoCandidate = trim((string) $branding['logo_url']);
    $logoSrc = str_starts_with($logoCandidate, 'data:image/')
        ? $logoCandidate
        : PdfService::logoToBase64($logoCandidate);
}

$tituloEmpresa = TextNormalizer::abreviarRazonSocial($razonSocial !== '' ? $razonSocial : $nombreComercial);
$mostrarComercial = $logoSrc !== '' && $nombreComercial !== ''
    && strtoupper($nombreComercial) !== strtoupper($razonSocial !== '' ? $razonSocial : $nombreComercial);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Tarifario — <?= $esc($modo === 'CLIENTE' && $clienteNombre !== '' ? $clienteNombre : $tituloComercial) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 12mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.32;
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
        .pdf-accent-bar td {
            height: 4px;
            padding: 0;
            border: none;
        }
        .pdf-accent-primary {
            width: 72%;
            background: #0f4c81;
        }
        .pdf-accent-secondary {
            width: 28%;
            background: #0284c7;
        }

        /* Cabecera de marca limpia (sin recuadro de RUC / N° documento) */
        .tar-header {
            margin-top: 8px;
            border-bottom: 1.5px solid #cbd5e1;
        }
        .tar-header td {
            vertical-align: middle;
            padding: 4px 6px 10px 6px;
        }
        .tar-logo-cell {
            width: 124px;
            padding-left: 2px !important;
            padding-right: 12px !important;
        }
        .tar-logo {
            max-width: 112px;
            max-height: 52px;
        }
        .tar-logo-fallback {
            font-size: 13pt;
            font-weight: bold;
            color: #0f4c81;
        }
        .tar-company-name {
            font-size: 11pt;
            font-weight: bold;
            color: #0f4c81;
            margin-bottom: 2px;
        }
        .tar-company-sub {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0284c7;
            margin-bottom: 2px;
        }
        .tar-tag-cell {
            width: 145px;
            text-align: right;
            vertical-align: middle;
            padding-right: 2px !important;
        }
        .tar-tag-kicker {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: #64748b;
        }
        .tar-tag-title {
            font-size: 10pt;
            font-weight: bold;
            color: #0f4c81;
            margin-top: 1px;
        }

        /* Subcabecera compacta en una sola fila */
        .tar-subbar {
            margin-top: 0;
            margin-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .tar-subbar td {
            padding: 7px 6px;
            vertical-align: baseline;
            font-size: 8.3pt;
            color: #334155;
        }
        .tar-subbar-left {
            padding-left: 2px !important;
        }
        .tar-subbar-right {
            text-align: right;
            white-space: nowrap;
            padding-right: 2px !important;
        }
        .tar-label {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.3px;
            margin-right: 4px;
        }
        .tar-val {
            font-weight: bold;
            color: #0f172a;
        }
        .tar-sep {
            color: #cbd5e1;
            padding: 0 7px;
        }
        .tar-desc {
            font-weight: normal;
            color: #64748b;
            font-size: 7.8pt;
            margin-left: 5px;
        }

        /* Tabla fija escalable de 4 columnas (sin rowspan: 1 <tr> por producto + subtabla de tramos) */
        .tar-table {
            width: 100%;
            table-layout: fixed;
            margin-bottom: 0;
            border: 1px solid #94a3b8;
        }
        .tar-table thead th {
            background: #eaf3fb;
            color: #0f4c81;
            border-top: 1.5px solid #0f4c81;
            border-bottom: 1.5px solid #0f4c81;
            border-left: 1px solid #cbd5e1;
            border-right: 1px solid #cbd5e1;
            padding: 6.5px 8px;
            font-size: 7.7pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            letter-spacing: 0.25px;
        }
        .tar-prod-row {
            page-break-inside: avoid;
        }
        .tar-prod-row > td {
            border-left: 1px solid #dce3ec;
            border-right: 1px solid #dce3ec;
            border-bottom: 1.5px solid #94a3b8;
            font-size: 8.6pt;
            color: #1e293b;
            vertical-align: middle;
        }
        .tar-prod-row.is-alt > td {
            background: #f8fafc;
        }
        .tar-cat-row {
            page-break-inside: avoid;
            page-break-after: avoid;
        }
        .tar-cat-row > td {
            background: #eef4fa;
            color: #0f4c81;
            font-size: 7.8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            padding: 5.5px 8px;
            border-top: 1.5px solid #94a3b8;
            border-bottom: 1.5px solid #94a3b8;
            border-left: 1px solid #94a3b8;
            border-right: 1px solid #94a3b8;
            text-align: left;
        }
        .tar-cell-prod {
            width: 45%;
            padding: 5.5px 8px;
            vertical-align: middle !important;
            text-align: center !important;
            font-weight: bold;
            color: #0f172a;
            line-height: 1.3;
        }
        .tar-cell-unit {
            width: 13%;
            padding: 5.5px 6px;
            vertical-align: middle !important;
            text-align: center !important;
            color: #334155;
            font-size: 8.2pt;
            font-weight: bold;
            white-space: nowrap;
        }
        .tar-cell-tiers {
            width: 42%;
            padding: 0 !important;
            vertical-align: middle;
        }

        /* Subtabla interna de tramos (50% + 50% de 42% = 21% + 21% exactos) */
        .tar-tiers-subtable {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            border: none;
            margin: 0;
        }
        .tar-tiers-subtable td {
            padding: 5.5px 8px;
            border-top: none;
            border-left: none;
            border-right: none;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
            background: transparent;
        }
        .tar-tiers-subtable tr.is-last-tier td {
            border-bottom: none;
        }
        .tar-tiers-subtable td.tar-range {
            width: 50%;
            border-right: 1px solid #dce3ec;
            text-align: center !important;
            font-family: "DejaVu Sans Mono", "DejaVu Sans", monospace;
            font-size: 8.3pt;
            color: #334155;
            white-space: nowrap;
        }
        .tar-tiers-subtable td.tar-tier-price {
            width: 50%;
            text-align: right !important;
            white-space: nowrap;
        }
        .tar-num {
            text-align: right !important;
            white-space: nowrap;
        }
        .tar-center {
            text-align: center !important;
        }
        .tar-price {
            font-family: "DejaVu Sans Mono", "DejaVu Sans", monospace;
            font-weight: bold;
            color: #0f172a;
            font-size: 8.6pt;
            white-space: nowrap;
        }
        .tar-muted {
            color: #94a3b8;
        }
        .tar-empty {
            padding: 18px 8px !important;
            color: #64748b;
            font-size: 8.5pt;
            border: 1px solid #dce3ec;
        }
    </style>
</head>
<body>
    <table class="pdf-accent-bar" cellpadding="0" cellspacing="0">
        <tr>
            <td class="pdf-accent-primary"></td>
            <td class="pdf-accent-secondary"></td>
        </tr>
    </table>

    <table class="tar-header" cellpadding="0" cellspacing="0">
        <tr>
            <td class="tar-logo-cell">
                <?php if ($logoSrc !== ''): ?>
                    <img src="<?= $esc($logoSrc) ?>" alt="" class="tar-logo">
                <?php else: ?>
                    <div class="tar-logo-fallback"><?= $esc($nombreComercial) ?></div>
                <?php endif; ?>
            </td>
            <td>
                <div class="tar-company-name"><?= $esc($tituloEmpresa) ?></div>
                <?php if ($mostrarComercial): ?>
                    <div class="tar-company-sub"><?= $esc($nombreComercial) ?></div>
                <?php endif; ?>
            </td>
            <td class="tar-tag-cell">
                <div class="tar-tag-kicker">Tarifario Comercial</div>
                <div class="tar-tag-title"><?= $modo === 'CLIENTE' ? 'Tarifa Cliente' : 'Lista de Precios' ?></div>
            </td>
        </tr>
    </table>

    <table class="tar-subbar" cellpadding="0" cellspacing="0">
        <tr>
            <td class="tar-subbar-left">
                <?php if ($modo === 'CLIENTE'): ?>
                    <span class="tar-label">Cliente:</span>
                    <span class="tar-val"><?= $esc($clienteNombre !== '' ? $clienteNombre : '—') ?></span>
                    <?php if ($clienteDocumento !== ''): ?>
                        <span class="tar-desc pdf-mono">(<?= $esc($clienteDocumento) ?>)</span>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="tar-label">Lista:</span>
                    <span class="tar-val"><?= $esc($tituloComercial) ?></span>
                    <?php if ($descripcion !== ''): ?>
                        <span class="tar-desc">— <?= $esc($descripcion) ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
            <td class="tar-subbar-right">
                <span class="tar-label">Moneda:</span>
                <span class="tar-val">Soles (S/)</span>
                <span class="tar-sep">|</span>
                <span class="tar-label">Emisión:</span>
                <span class="tar-val pdf-mono"><?= $esc($fechaEmision) ?></span>
            </td>
        </tr>
    </table>

    <table class="tar-table" cellpadding="0" cellspacing="0">
        <thead>
            <tr>
                <th style="width: 45%;">PRODUCTO</th>
                <th style="width: 13%;">UNIDAD</th>
                <th style="width: 21%;">CANTIDAD</th>
                <th class="tar-num" style="width: 21%;">PRECIO</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($productos)): ?>
                <tr>
                    <td colspan="4" class="tar-center tar-empty">
                        No hay productos configurados en este tarifario.
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $categoriaActual = null;
                $prodIndex = 0;
                ?>
                <?php foreach ($productos as $prod): ?>
                    <?php
                    $catNombre = trim((string) ($prod['categoria_nombre'] ?? ''));
                    if ($mostrarCategorias && $catNombre !== '' && $catNombre !== $categoriaActual):
                        $categoriaActual = $catNombre;
                        $prodIndex = 0;
                    ?>
                        <tr class="tar-cat-row" style="page-break-inside: avoid; page-break-after: avoid;">
                            <td colspan="4"><?= $esc($catNombre) ?></td>
                        </tr>
                    <?php endif; ?>

                    <?php
                    $tramos = is_array($prod['tramos'] ?? null) && !empty($prod['tramos'])
                        ? array_values($prod['tramos'])
                        : [['rango_label' => '—', 'precio_unitario' => null]];
                    $totalTramos = count($tramos);
                    $altCls = ($prodIndex % 2 === 1) ? ' is-alt' : '';
                    $prodIndex++;
                    ?>
                    <tr class="tar-prod-row<?= $altCls ?>" style="page-break-inside: avoid;">
                        <td class="tar-cell-prod"><?= $esc((string) ($prod['item_nombre'] ?? '')) ?></td>
                        <td class="tar-cell-unit"><?= $esc((string) ($prod['unidad_abrev'] ?? '')) ?></td>
                        <td colspan="2" class="tar-cell-tiers">
                            <table class="tar-tiers-subtable" cellpadding="0" cellspacing="0">
                                <?php foreach ($tramos as $tIdx => $tramo): ?>
                                    <?php
                                    $esUltimoTramo = ($tIdx === $totalTramos - 1);
                                    $precioVal = $tramo['precio_unitario'] ?? null;
                                    ?>
                                    <tr<?= $esUltimoTramo ? ' class="is-last-tier"' : '' ?>>
                                        <td class="tar-range"><?= $esc((string) ($tramo['rango_label'] ?? '—')) ?></td>
                                        <?php if ($precioVal !== null): ?>
                                            <td class="tar-tier-price tar-price">S/ <?= number_format((float) $precioVal, 2) ?></td>
                                        <?php else: ?>
                                            <td class="tar-tier-price tar-muted">—</td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
