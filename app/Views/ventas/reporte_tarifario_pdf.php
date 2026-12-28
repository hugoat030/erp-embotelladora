<?php

declare(strict_types=1);

use App\Services\Documentos\PdfService;

/**
 * Plantilla PDF comercial — Tarifario / Lista de Precios.
 * Cumple DESIGN_SYSTEM.md §6: reutiliza `print_header.php`, `print.css` + `tokens.css` vía `PdfService`,
 * cero colores `#hex` o estilos inline y omite datos internos (SKUs, IDs, usuario impresor, pie de auditoría).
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

$es80mm = false;
$docTipo = 'TARIFARIO COMERCIAL';
$docSinPrefijoNumero = true;
$docNumero = $modo === 'CLIENTE' ? 'TARIFA CLIENTE' : '';
$docEstado = 'MONEDA: SOLES (S/)';

$nEscalas = max(1, min(6, count($columnasEscalas)));
$colProdCls = $modoColumnas === 'MATRIZ' ? 'erp-pdf-col-prod-' . $nEscalas : 'erp-pdf-col-prod-resumen';
$colUnitCls = $modoColumnas === 'MATRIZ' ? ($nEscalas >= 5 ? 'erp-pdf-col-unit-sm' : 'erp-pdf-col-unit') : 'erp-pdf-col-unit-resumen';
$colPriceCls = $modoColumnas === 'MATRIZ' ? 'erp-pdf-col-price-' . $nEscalas : 'erp-pdf-col-price-resumen';

$contactoFooter = [];
$telFooter = trim((string) ($empresa['telefono'] ?? ''));
$mailFooter = trim((string) ($empresa['correo'] ?? ''));
if ($telFooter !== '') {
    $contactoFooter[] = 'Pedidos: ' . $telFooter;
}
if ($mailFooter !== '') {
    $contactoFooter[] = $mailFooter;
}
$contactoFooterTxt = implode(' | ', $contactoFooter);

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
            margin: 12mm 12mm;
        }
        <?= PdfService::obtenerCssCorporativo() ?>
    </style>
</head>
<body class="erp-pdf-report-body">
    <table class="pdf-accent-bar" cellpadding="0" cellspacing="0">
        <tr>
            <td class="pdf-accent-primary"></td>
            <td class="pdf-accent-secondary"></td>
        </tr>
    </table>

    <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

    <table class="erp-pdf-meta-box" cellpadding="0" cellspacing="0">
        <tr>
            <?php if ($modo === 'CLIENTE'): ?>
                <td>
                    <span class="erp-pdf-meta-label">Cliente</span>
                    <span class="erp-pdf-meta-val"><?= $esc($clienteNombre !== '' ? $clienteNombre : '—') ?></span>
                </td>
                <?php if ($clienteDocumento !== ''): ?>
                    <td>
                        <span class="erp-pdf-meta-label">Documento</span>
                        <span class="erp-pdf-meta-val pdf-mono"><?= $esc($clienteDocumento) ?></span>
                    </td>
                <?php endif; ?>
            <?php else: ?>
                <td>
                    <span class="erp-pdf-meta-label">Lista de Precios</span>
                    <span class="erp-pdf-meta-val"><?= $esc($tituloComercial) ?></span>
                </td>
                <?php if ($descripcion !== ''): ?>
                    <td>
                        <span class="erp-pdf-meta-label">Detalle Comercial</span>
                        <span class="erp-pdf-meta-val"><?= $esc($descripcion) ?></span>
                    </td>
                <?php endif; ?>
            <?php endif; ?>
            <td class="erp-pdf-meta-right">
                <span class="erp-pdf-meta-label">Fecha de Emisión</span>
                <span class="erp-pdf-meta-val pdf-mono"><?= $esc($fechaEmision) ?></span>
            </td>
        </tr>
    </table>

    <table class="erp-pdf-table" cellpadding="0" cellspacing="0">
        <thead>
            <tr>
                <th class="<?= $esc($colProdCls) ?>">Producto</th>
                <th class="center <?= $esc($colUnitCls) ?>">Unidad</th>
                <?php if ($modoColumnas === 'MATRIZ'): ?>
                    <?php foreach ($columnasEscalas as $col): ?>
                        <?php
                        $etqCol = trim((string) ($col['etiqueta_pdf'] ?? 'Precio'));
                        if (preg_match('/^(\d+)\+$/', $etqCol, $mEsc)) {
                            $etqCol = 'Desde ' . $mEsc[1];
                        }
                        ?>
                        <th class="num <?= $esc($colPriceCls) ?>"><?= $esc($etqCol) ?></th>
                    <?php endforeach; ?>
                <?php else: ?>
                    <th class="num <?= $esc($colPriceCls) ?>">Precio Base</th>
                    <th class="erp-pdf-col-escalas-resumen">Escalas por Volumen</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($productos)): ?>
                <tr>
                    <td colspan="<?= $totalCols ?>" class="center erp-pdf-price-muted">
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
                        <tr class="erp-pdf-cat-row">
                            <td colspan="<?= $totalCols ?>"><?= $esc($catNombre) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php
                    $altCls = ($rowIndex % 2 === 1) ? 'is-alt' : '';
                    $rowIndex++;
                    ?>
                    <tr class="<?= $altCls ?>">
                        <td class="erp-pdf-prod-name"><?= $esc((string) ($prod['item_nombre'] ?? '')) ?></td>
                        <td class="center"><?= $esc((string) ($prod['unidad_abrev'] ?? '')) ?></td>
                        <?php if ($modoColumnas === 'MATRIZ'): ?>
                            <?php
                            $preciosCols = is_array($prod['precios_columnas'] ?? null) ? $prod['precios_columnas'] : [];
                            ?>
                            <?php foreach ($columnasEscalas as $cIdx => $_col): ?>
                                <?php $val = $preciosCols[$cIdx] ?? null; ?>
                                <?php if ($val !== null): ?>
                                    <td class="num erp-pdf-price-val">S/ <?= number_format((float) $val, 2) ?></td>
                                <?php else: ?>
                                    <td class="num erp-pdf-price-muted">—</td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <td class="num erp-pdf-price-val">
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

    <div class="erp-pdf-commercial-footer">
        <table class="erp-pdf-footer-table" cellpadding="0" cellspacing="0">
            <tr>
                <td>Precios unitarios expresados en Soles (PEN). Tarifas sujetas a vigencia comercial y disponibilidad de despacho.</td>
                <?php if ($contactoFooterTxt !== ''): ?>
                    <td class="erp-pdf-footer-right"><?= $esc($contactoFooterTxt) ?></td>
                <?php endif; ?>
            </tr>
        </table>
    </div>
</body>
</html>
