<?php

declare(strict_types=1);

use App\Core\TextNormalizer;
use App\Services\Documentos\PdfService;

/**
 * Plantilla PDF comercial — Tarifario / Lista de Precios.
 * Estética alineada con la Nota de Venta (`ventas/imprimir.php`), adaptada a tarifario:
 * - Sin recuadro de RUC / número de documento en cabecera.
 * - Barra superior azul, subcabecera compacta en una fila y tabla limpia con márgenes equilibrados.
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
$modoColumnas = (string) ($datos['modo_columnas'] ?? 'MATRIZ');
$columnasEscalas = is_array($datos['columnas_escalas'] ?? null) ? $datos['columnas_escalas'] : [];
$productos = is_array($datos['productos'] ?? null) ? $datos['productos'] : [];
$mostrarCategorias = !empty($datos['mostrar_categorias']);

// Identidad de marca (reutiliza resolución de logo Base64 compatible con Dompdf)
$razonSocial = trim((string) ($empresa['razon_social'] ?? ''));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$direccionFiscal = trim((string) ($empresa['direccion_fiscal'] ?? ''));
$telefono = trim((string) ($empresa['telefono'] ?? ''));
$correo = trim((string) ($empresa['correo'] ?? ''));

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

$contactoPartes = [];
if ($telefono !== '') {
    $contactoPartes[] = 'Tel: ' . $telefono;
}
if ($correo !== '') {
    $contactoPartes[] = $correo;
}
$contactoLinea = implode('  |  ', $contactoPartes);

$contactoFooter = [];
if ($telefono !== '') {
    $contactoFooter[] = 'Pedidos: ' . $telefono;
}
if ($correo !== '') {
    $contactoFooter[] = $correo;
}
$contactoFooterTxt = implode('  |  ', $contactoFooter);

$totalCols = $modoColumnas === 'MATRIZ'
    ? (2 + count($columnasEscalas))
    : 4;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Tarifario — <?= $esc($modo === 'CLIENTE' && $clienteNombre !== '' ? $clienteNombre : $tituloComercial) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 14mm 12mm;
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
        .tar-company-line {
            font-size: 7.8pt;
            color: #475569;
            margin-top: 1px;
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

        /* Subcabecera compacta en una sola fila (sin cajas pesadas) */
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

        /* Tabla limpia tipo lista */
        .tar-table {
            width: 100%;
            margin-bottom: 14px;
        }
        .tar-table thead th {
            background: #eaf3fb;
            color: #0f4c81;
            border-top: 1.5px solid #0f4c81;
            border-bottom: 1.5px solid #0f4c81;
            padding: 6px 7px;
            font-size: 7.6pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: left;
            letter-spacing: 0.2px;
        }
        .tar-table tbody td {
            border-bottom: 1px solid #e2e8f0;
            padding: 5.5px 7px;
            font-size: 8.6pt;
            color: #1e293b;
            vertical-align: middle;
        }
        .tar-table tbody tr.is-alt td {
            background: #f8fafc;
        }
        .tar-table tbody tr:last-child td {
            border-bottom: 1.5px solid #cbd5e1;
        }
        .tar-table tbody tr.tar-cat-row td {
            background: #f1f5f9;
            color: #0f4c81;
            font-size: 7.8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 7px;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
        }
        .tar-num {
            text-align: right !important;
            white-space: nowrap;
        }
        .tar-center {
            text-align: center !important;
        }
        .tar-prod-name {
            font-weight: normal;
            color: #0f172a;
        }
        .tar-unit {
            color: #475569;
            font-size: 8pt;
            white-space: nowrap;
        }
        .tar-price {
            font-family: "DejaVu Sans Mono", "DejaVu Sans", monospace;
            font-weight: bold;
            color: #0f172a;
            font-size: 8.4pt;
            white-space: nowrap;
        }
        .tar-muted {
            color: #94a3b8;
        }
        .tar-empty {
            padding: 18px 8px !important;
            color: #64748b;
            font-size: 8.5pt;
        }

        /* Pie comercial equilibrado sin recorte */
        .tar-footer {
            margin-top: 10px;
            padding-top: 7px;
            border-top: 1px solid #cbd5e1;
        }
        .tar-footer td {
            font-size: 7.4pt;
            color: #64748b;
            padding: 2px 2px;
            vertical-align: top;
        }
        .tar-footer-right {
            text-align: right;
            white-space: nowrap;
            font-weight: bold;
            color: #475569;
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
                <th style="width: <?= $modoColumnas === 'MATRIZ' ? 'auto' : '38%' ?>;">Producto</th>
                <th class="tar-center" style="width: 11%;">Unidad</th>
                <?php if ($modoColumnas === 'MATRIZ'): ?>
                    <?php foreach ($columnasEscalas as $col): ?>
                        <?php
                        $etqCol = trim((string) ($col['etiqueta_pdf'] ?? 'Precio'));
                        if (preg_match('/^(\d+)\+$/', $etqCol, $mEsc)) {
                            $etqCol = 'Desde ' . $mEsc[1];
                        }
                        ?>
                        <th class="tar-num" style="width: 13%;"><?= $esc($etqCol) ?></th>
                    <?php endforeach; ?>
                <?php else: ?>
                    <th class="tar-num" style="width: 15%;">Precio Base</th>
                    <th style="width: 36%;">Escalas por Volumen</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($productos)): ?>
                <tr>
                    <td colspan="<?= $totalCols ?>" class="tar-center tar-empty">
                        No hay productos configurados en este tarifario.
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $categoriaActual = null;
                $rowIndex = 0;
                ?>
                <?php foreach ($productos as $prod): ?>
                    <?php
                    $catNombre = trim((string) ($prod['categoria_nombre'] ?? ''));
                    if ($mostrarCategorias && $catNombre !== '' && $catNombre !== $categoriaActual):
                        $categoriaActual = $catNombre;
                        $rowIndex = 0;
                    ?>
                        <tr class="tar-cat-row">
                            <td colspan="<?= $totalCols ?>"><?= $esc($catNombre) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php
                    $altCls = ($rowIndex % 2 === 1) ? 'is-alt' : '';
                    $rowIndex++;
                    ?>
                    <tr class="<?= $altCls ?>">
                        <td class="tar-prod-name"><?= $esc((string) ($prod['item_nombre'] ?? '')) ?></td>
                        <td class="tar-center tar-unit"><?= $esc((string) ($prod['unidad_abrev'] ?? '')) ?></td>
                        <?php if ($modoColumnas === 'MATRIZ'): ?>
                            <?php
                            $preciosCols = is_array($prod['precios_columnas'] ?? null) ? $prod['precios_columnas'] : [];
                            ?>
                            <?php foreach ($columnasEscalas as $cIdx => $_col): ?>
                                <?php $val = $preciosCols[$cIdx] ?? null; ?>
                                <?php if ($val !== null): ?>
                                    <td class="tar-num tar-price">S/ <?= number_format((float) $val, 2) ?></td>
                                <?php else: ?>
                                    <td class="tar-num tar-muted">—</td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <td class="tar-num tar-price">
                                <?= isset($prod['precio_base']) && $prod['precio_base'] !== null
                                    ? 'S/ ' . number_format((float) $prod['precio_base'], 2)
                                    : '—' ?>
                            </td>
                            <td class="pdf-mono"><?= $esc((string) ($prod['resumen_escalas'] ?? '—')) ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <table class="tar-footer" cellpadding="0" cellspacing="0">
        <tr>
            <td>Precios unitarios expresados en Soles (PEN). Tarifas sujetas a vigencia comercial y disponibilidad de despacho.</td>
            <?php if ($contactoFooterTxt !== ''): ?>
                <td class="tar-footer-right"><?= $esc($contactoFooterTxt) ?></td>
            <?php endif; ?>
        </tr>
    </table>
</body>
</html>
