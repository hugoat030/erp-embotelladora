<?php

declare(strict_types=1);

use App\Core\TextNormalizer;

/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var string $almacen_etiqueta */
/** @var bool $es_todos_almacenes */
/** @var string $tipo_etiqueta */
/** @var string $categoria_etiqueta */
/** @var bool $incluir_cero */
/** @var string $fecha_hora */
/** @var string $usuario_nombre */
/** @var array<string, array<int, array<string, mixed>>> $grupos */
/** @var int $total_items */
/** @var array<string, mixed> $filtros_raw */

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$assetUrl = static function (string $relativePath): string {
    $fullPath = dirname(__DIR__, 3) . '/public' . $relativePath;
    $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
    return BASE_URL . $relativePath . ($version > 0 ? '?v=' . $version : '');
};

$empresa = is_array($empresa ?? null) ? $empresa : [];
$branding = is_array($branding ?? null) ? $branding : [];
$grupos = is_array($grupos ?? null) ? $grupos : [];
$filtrosRaw = is_array($filtros_raw ?? null) ? $filtros_raw : [];

$razonSocial = trim((string) ($empresa['razon_social'] ?? ''));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$tituloEmpresa = TextNormalizer::abreviarRazonSocial($razonSocial !== '' ? $razonSocial : $nombreComercial);
$ruc = trim((string) ($empresa['ruc'] ?? ''));
$direccionFiscal = trim((string) ($empresa['direccion_fiscal'] ?? ''));
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));

$qsParams = [];
if (!empty($filtrosRaw['almacen_id'])) {
    $qsParams['almacen_id'] = (int) $filtrosRaw['almacen_id'];
}
if (!empty($filtrosRaw['tipo_item'])) {
    $qsParams['tipo_item'] = (string) $filtrosRaw['tipo_item'];
}
if (!empty($filtrosRaw['categoria_id'])) {
    $qsParams['categoria_id'] = (int) $filtrosRaw['categoria_id'];
}
if (!empty($filtrosRaw['incluir_cero'])) {
    $qsParams['incluir_cero'] = '1';
}
$excelUrl = BASE_URL . '/almacen/reportes/toma-fisica/excel' . (!empty($qsParams) ? '?' . http_build_query($qsParams) : '');

$formatStock = static function (mixed $val): string {
    $num = (float) $val;
    if (abs($num - round($num)) < 0.0001) {
        return number_format($num, 0, '.', ',');
    }
    return rtrim(rtrim(number_format($num, 4, '.', ','), '0'), '.');
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Toma Física de Inventario — <?= $esc($fecha_hora) ?></title>
    <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
    <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
    <style>
        .tf-body {
            padding: 18px 22px 24px;
        }
        .tf-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid var(--erp-primary);
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .tf-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .tf-logo {
            max-height: 44px;
            max-width: 110px;
            object-fit: contain;
        }
        .tf-empresa {
            font-size: 13px;
            font-weight: 700;
            color: var(--erp-primary);
            margin: 0 0 2px;
        }
        .tf-empresa-sub {
            font-size: 10px;
            color: var(--erp-text-secondary);
            margin: 0;
        }
        .tf-doc-box {
            text-align: right;
            white-space: nowrap;
        }
        .tf-doc-title {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.03em;
            color: var(--erp-text-primary);
            margin: 0 0 3px;
        }
        .tf-doc-meta {
            font-size: 10px;
            color: var(--erp-text-secondary);
            font-family: var(--erp-font-mono);
        }
        .tf-meta-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px 12px;
            background: var(--erp-bg-subtle);
            border: 1px solid var(--erp-border-color);
            border-radius: var(--erp-radius-sm);
            padding: 8px 10px;
            margin-bottom: 14px;
            font-size: 10.5px;
        }
        .tf-meta-lbl {
            display: block;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--erp-text-secondary);
            letter-spacing: 0.04em;
        }
        .tf-meta-val {
            font-weight: 600;
            color: var(--erp-text-primary);
        }
        .tf-group {
            margin-bottom: 14px;
        }
        .tf-group-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--erp-primary-soft);
            color: var(--erp-primary);
            border-left: 3px solid var(--erp-primary);
            padding: 4px 8px;
            font-size: 11px;
            font-weight: 700;
            margin: 0;
            page-break-after: avoid;
            break-after: avoid;
        }
        .tf-group-count {
            font-size: 9.5px;
            font-weight: 600;
            font-family: var(--erp-font-mono);
        }
        .tf-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
        }
        .tf-table thead th {
            background: var(--erp-bg-subtle);
            color: var(--erp-text-primary);
            font-weight: 700;
            text-transform: uppercase;
            font-size: 8.5px;
            letter-spacing: 0.03em;
            padding: 5px 6px;
            border: 1px solid var(--erp-border-strong);
            text-align: left;
        }
        .tf-table tbody td {
            padding: 6px 6px;
            border: 1px solid var(--erp-border-color);
            vertical-align: middle;
        }
        .tf-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .tf-write-cell {
            height: 22px;
            background: #ffffff;
        }
        .tf-num {
            text-align: right;
            font-family: var(--erp-font-mono);
            white-space: nowrap;
        }
        .tf-center {
            text-align: center;
        }
        .tf-mono {
            font-family: var(--erp-font-mono);
        }
        .tf-empty {
            text-align: center;
            padding: 28px 14px;
            border: 1px dashed var(--erp-border-strong);
            border-radius: var(--erp-radius-sm);
            color: var(--erp-text-secondary);
            font-size: 11px;
            margin: 10px 0 18px;
        }
        .tf-notes {
            margin-top: 16px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .tf-notes-title {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--erp-text-secondary);
            margin-bottom: 6px;
        }
        .tf-note-line {
            border-bottom: 1px solid var(--erp-border-strong);
            height: 20px;
        }
        .tf-signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 48px;
            margin-top: 38px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .tf-sig-box {
            text-align: center;
            font-size: 10px;
        }
        .tf-sig-line {
            border-top: 1px solid var(--erp-text-primary);
            padding-top: 5px;
            font-weight: 700;
        }
        .tf-sig-sub {
            font-size: 9px;
            color: var(--erp-text-secondary);
            margin-top: 2px;
        }
        .tf-disclaimer {
            margin-top: 14px;
            font-size: 8.5px;
            color: var(--erp-text-secondary);
            text-align: center;
        }
        @page {
            size: A4 portrait;
            margin: 10mm 10mm 12mm 10mm;
        }
        @media print {
            .erp-print-toolbar {
                display: none !important;
            }
            body.erp-print-body {
                padding: 0 !important;
                background: #ffffff !important;
            }
            .erp-print-sheet {
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                overflow: visible !important;
            }
            .tf-body {
                padding: 0 !important;
            }
        }
        @media (max-width: 640px) {
            .tf-meta-grid {
                grid-template-columns: 1fr 1fr;
            }
            .tf-header {
                flex-direction: column;
            }
            .tf-doc-box {
                text-align: left;
            }
        }
    </style>
</head>
<body class="erp-print-body">
    <div class="erp-print-toolbar">
        <div class="erp-print-toolbar-group">
            <a class="erp-print-btn" href="<?= $esc($excelUrl) ?>">Descargar Excel (.xlsx)</a>
        </div>
        <div class="erp-print-toolbar-group">
            <button type="button" class="erp-print-btn" onclick="window.close()">Cerrar</button>
            <button type="button" class="erp-print-btn erp-print-btn-primary" onclick="window.print()">Imprimir hoja</button>
        </div>
    </div>

    <div class="erp-print-sheet">
        <div class="erp-print-accent-bar">
            <span class="erp-print-accent-primary"></span>
            <span class="erp-print-accent-secondary"></span>
        </div>

        <div class="tf-body">
            <div class="tf-header">
                <div class="tf-brand">
                    <?php if ($logoUrl !== ''): ?>
                        <img src="<?= $esc($logoUrl) ?>" alt="Logo" class="tf-logo">
                    <?php endif; ?>
                    <div>
                        <p class="tf-empresa"><?= $esc($tituloEmpresa) ?></p>
                        <?php if ($ruc !== ''): ?>
                            <p class="tf-empresa-sub tf-mono">RUC: <?= $esc($ruc) ?></p>
                        <?php endif; ?>
                        <?php if ($direccionFiscal !== ''): ?>
                            <p class="tf-empresa-sub"><?= $esc($direccionFiscal) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="tf-doc-box">
                    <h1 class="tf-doc-title">TOMA FÍSICA DE INVENTARIO</h1>
                    <div class="tf-doc-meta">Corte: <?= $esc($fecha_hora) ?></div>
                    <div class="tf-doc-meta">Total ítems: <?= (int) $total_items ?></div>
                </div>
            </div>

            <div class="tf-meta-grid">
                <div>
                    <span class="tf-meta-lbl">Almacén</span>
                    <span class="tf-meta-val"><?= $esc($almacen_etiqueta) ?></span>
                </div>
                <div>
                    <span class="tf-meta-lbl">Tipo de ítem</span>
                    <span class="tf-meta-val"><?= $esc($tipo_etiqueta) ?></span>
                </div>
                <div>
                    <span class="tf-meta-lbl">Categoría</span>
                    <span class="tf-meta-val"><?= $esc($categoria_etiqueta) ?></span>
                </div>
                <div>
                    <span class="tf-meta-lbl">Stock en cero</span>
                    <span class="tf-meta-val"><?= $incluir_cero ? 'Incluido' : 'Omitido' ?></span>
                </div>
            </div>

            <?php if (empty($grupos)): ?>
                <div class="tf-empty">
                    No se encontraron ítems para los filtros seleccionados.
                </div>
            <?php else: ?>
                <?php $n = 0; ?>
                <?php foreach ($grupos as $grupoNombre => $items): ?>
                    <section class="tf-group">
                        <h2 class="tf-group-title">
                            <span><?= $esc($grupoNombre) ?></span>
                            <span class="tf-group-count"><?= count($items) ?> <?= count($items) === 1 ? 'ítem' : 'ítems' ?></span>
                        </h2>
                        <table class="tf-table">
                            <thead>
                                <tr>
                                    <th class="tf-center" style="width: 30px;">#</th>
                                    <?php if ($es_todos_almacenes): ?>
                                        <th style="width: 72px;">Almacén</th>
                                    <?php endif; ?>
                                    <th style="width: 92px;">SKU</th>
                                    <th>Ítem</th>
                                    <th class="tf-center" style="width: 48px;">Und.</th>
                                    <th class="tf-num" style="width: 82px;">Stock sistema</th>
                                    <th class="tf-center" style="width: 98px;">Conteo físico</th>
                                    <th class="tf-center" style="width: 88px;">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <?php $n++; ?>
                                    <tr>
                                        <td class="tf-center tf-mono"><?= $n ?></td>
                                        <?php if ($es_todos_almacenes): ?>
                                            <td class="tf-mono"><?= $esc((string) $it['almacen_codigo']) ?></td>
                                        <?php endif; ?>
                                        <td class="tf-mono"><?= $esc((string) $it['sku']) ?></td>
                                        <td><?= $esc((string) $it['item_nombre']) ?></td>
                                        <td class="tf-center tf-mono"><?= $esc((string) $it['unidad_abrev']) ?></td>
                                        <td class="tf-num"><?= $esc($formatStock($it['stock_actual'])) ?></td>
                                        <td class="tf-write-cell"></td>
                                        <td class="tf-write-cell"></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>

            <div class="tf-notes">
                <div class="tf-notes-title">Observaciones / Hallazgos</div>
                <div class="tf-note-line"></div>
                <div class="tf-note-line"></div>
            </div>

            <div class="tf-signatures">
                <div class="tf-sig-box">
                    <div class="tf-sig-line">Responsable de Conteo</div>
                    <div class="tf-sig-sub">Nombre, DNI y firma · Fecha: ___/___/______</div>
                </div>
                <div class="tf-sig-box">
                    <div class="tf-sig-line">V°B° Jefe de Almacén / Auditoría</div>
                    <div class="tf-sig-sub">Emitido por: <?= $esc($usuario_nombre) ?> · Fecha: <?= $esc($fecha_hora) ?></div>
                </div>
            </div>

            <div class="tf-disclaimer">
                Documento de solo lectura para auditoría y cruce físico contra sistema. No genera ajustes automáticos en Kardex.
            </div>
        </div>
    </div>
</body>
</html>
