<?php

declare(strict_types=1);

use App\Services\Documentos\PdfService;

/** @var array<string, mixed> $orden */
/** @var array<int, array<string, mixed>> $consumos */
/** @var array<string, mixed> $empresa */
/** @var array<string, mixed> $branding */
/** @var bool $modoPdf */
/** @var bool $es80mm */

$es80mm = false;
$modoPdf = !empty($modoPdf);
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$docTipo = 'ORDEN DE PRODUCCIÓN';
$docNumero = (string) $orden['codigo_orden'];
$docEstado = (string) $orden['estado'];

$horarioTxt = trim(implode(' – ', array_filter([
    (string) ($orden['hora_inicio'] ?? ''),
    (string) ($orden['hora_fin'] ?? ''),
])));

$insumosConsumibles = array_values(array_filter($consumos, static fn (array $c): bool => empty($c['es_envase_retornable'])));
$envasesRetornables = array_values(array_filter($consumos, static fn (array $c): bool => !empty($c['es_envase_retornable'])));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Orden de Producción <?= $esc($docNumero) ?></title>
    <?php if ($modoPdf): ?>
        <style><?= PdfService::obtenerCssCorporativo() ?></style>
    <?php else: ?>
        <?php
        $assetUrl = static function (string $rel): string {
            $full = dirname(__DIR__, 3) . '/public' . $rel;
            $v = is_file($full) ? (int) @filemtime($full) : 0;
            return BASE_URL . $rel . ($v > 0 ? '?v=' . $v : '');
        };
        ?>
        <link href="<?= $esc($assetUrl('/assets/css/core/tokens.css')) ?>" rel="stylesheet">
        <link href="<?= $esc($assetUrl('/assets/css/core/print.css')) ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="erp-print-body">
    <?php if (!$modoPdf): ?>
        <div class="erp-print-toolbar">
            <div class="erp-print-toolbar-group">
                <span class="small fw-semibold">Vista de impresión A4</span>
            </div>
            <div class="erp-print-toolbar-group">
                <a class="erp-print-btn" href="?id=<?= (int) $orden['id'] ?>" target="_blank" style="display:none;"></a>
                <button type="button" class="erp-print-btn erp-print-btn-primary" onclick="window.print()">Imprimir</button>
            </div>
        </div>
    <?php endif; ?>

    <div class="erp-print-sheet">
        <div class="erp-print-content">
            <?php require dirname(__DIR__) . '/components/print_header.php'; ?>

            <table class="erp-doc-table" style="margin-top: 10px; margin-bottom: 12px;">
                <tbody>
                    <tr>
                        <td><strong>Producto:</strong> <?= $esc((string) $orden['item_nombre']) ?> (<?= $esc((string) $orden['item_sku']) ?>)</td>
                        <td><strong>Receta:</strong> <?= $esc((string) $orden['receta_codigo']) ?> v<?= (int) $orden['receta_version'] ?></td>
                    </tr>
                    <tr>
                        <td><strong>Fecha prod.:</strong> <?= $esc(date('d/m/Y', strtotime((string) $orden['fecha_produccion']))) ?><?= $horarioTxt !== '' ? ' · ' . $esc($horarioTxt) : '' ?></td>
                        <td><strong>Lotes:</strong> <?= number_format((float) $orden['cantidad_lotes'], 2) ?> · <strong>Lote PT:</strong> <?= $esc($orden['lote_codigo_pt'] !== '' ? (string) $orden['lote_codigo_pt'] : '—') ?></td>
                    </tr>
                    <tr>
                        <td><strong>Almacén origen (def.):</strong> <?= $esc((string) $orden['almacen_origen_nombre']) ?></td>
                        <td><strong>Almacén destino (PT):</strong> <?= $esc((string) $orden['almacen_destino_nombre']) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Cant. planificada:</strong> <?= number_format((float) $orden['cantidad_planificada_base'], 2) ?> <?= $esc((string) $orden['unidad_base_abrev']) ?></td>
                        <td><strong>Cant. producida:</strong> <?= number_format((float) ($orden['cantidad_producida_base'] ?? 0), 2) ?> <?= $esc((string) $orden['unidad_base_abrev']) ?></td>
                    </tr>
                </tbody>
            </table>

            <h3 style="font-size: 9.5pt; margin: 10px 0 4px;">Insumos y empaques consumidos</h3>
            <table class="erp-doc-table">
                <thead>
                    <tr>
                        <th>Material</th>
                        <th>Almacén</th>
                        <th>Lote</th>
                        <th class="num">Cant. real</th>
                        <th class="num">Merma ref.</th>
                        <th class="num">Costo unit.</th>
                        <th class="num">Costo total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($insumosConsumibles as $c): ?>
                        <tr>
                            <td><?= $esc((string) $c['item_nombre']) ?></td>
                            <td><?= $esc((string) $c['almacen_nombre']) ?></td>
                            <td class="erp-mono"><?= $esc($c['lote_codigo'] !== '' ? (string) $c['lote_codigo'] : '—') ?></td>
                            <td class="num erp-mono"><?= number_format((float) $c['cantidad_real_base'], 4) ?> <?= $esc((string) $c['unidad_base_abrev']) ?></td>
                            <td class="num erp-mono"><?= number_format((float) $c['porcentaje_merma_ref'], 2) ?>%</td>
                            <td class="num erp-mono">S/ <?= number_format((float) $c['costo_unitario_base'], 4) ?></td>
                            <td class="num erp-mono">S/ <?= number_format((float) $c['costo_total'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (!empty($envasesRetornables)): ?>
                <h3 style="font-size: 9.5pt; margin: 12px 0 4px;">Envases retornables llenados (no suman al costo PT)</h3>
                <table class="erp-doc-table">
                    <thead>
                        <tr>
                            <th>Envase</th>
                            <th>Almacén</th>
                            <th class="num">Cantidad llenada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($envasesRetornables as $e): ?>
                            <tr>
                                <td><?= $esc((string) $e['item_nombre']) ?></td>
                                <td><?= $esc((string) $e['almacen_nombre']) ?></td>
                                <td class="num erp-mono"><?= number_format((float) $e['cantidad_real_base'], 2) ?> <?= $esc((string) $e['unidad_base_abrev']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <table class="erp-doc-table" style="margin-top: 12px;">
                <tbody>
                    <tr>
                        <td><strong>Costo total insumos:</strong> S/ <?= number_format((float) $orden['costo_total_insumos'], 2) ?></td>
                        <td class="num"><strong>Costo unitario PT:</strong> S/ <?= number_format((float) $orden['costo_unitario_pt'], 4) ?> / <?= $esc((string) $orden['unidad_base_abrev']) ?></td>
                    </tr>
                    <?php if ($orden['observaciones'] !== ''): ?>
                        <tr>
                            <td colspan="2"><strong>Observaciones:</strong> <?= $esc((string) $orden['observaciones']) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ((string) $orden['estado'] === 'ANULADA'): ?>
                        <tr>
                            <td colspan="2"><strong>Motivo anulación:</strong> <?= $esc((string) ($orden['motivo_anulacion'] ?? '')) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php require dirname(__DIR__) . '/components/print_footer.php'; ?>
        </div>
    </div>
</body>
</html>
