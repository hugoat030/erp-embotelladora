<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var string $formato */
$es80mm = ($formato ?? 'a4') === '80mm';
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orden de Despacho <?= $esc((string) $venta['codigo_venta']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 16px;
            color: #111827;
            background: #f3f4f6;
            font-size: <?= $es80mm ? '11px' : '12px' ?>;
        }
        .toolbar {
            max-width: <?= $es80mm ? '320px' : '820px' ?>;
            margin: 0 auto 12px;
            display: flex;
            gap: 8px;
            justify-content: space-between;
            align-items: center;
        }
        .toolbar a, .toolbar button {
            padding: 6px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #fff;
            color: #0f172a;
            text-decoration: none;
            font-size: 12px;
            cursor: pointer;
        }
        .toolbar .btn-primary {
            background: #0f4c81;
            color: #fff;
            border-color: #0f4c81;
            font-weight: bold;
        }
        .sheet {
            width: <?= $es80mm ? '80mm' : '210mm' ?>;
            max-width: 100%;
            margin: 0 auto;
            background: #fff;
            padding: <?= $es80mm ? '10px' : '20px 24px' ?>;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .hdr { border-bottom: 2px solid #0f4c81; padding-bottom: 8px; margin-bottom: 10px; }
        .hdr h1 { margin: 0 0 2px; font-size: <?= $es80mm ? '13px' : '17px' ?>; color: #0f4c81; }
        .mono { font-family: "Courier New", monospace; }
        .muted { color: #64748b; font-size: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta td { padding: 3px 4px; vertical-align: top; }
        .det { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .det th { background: #0f4c81; color: #fff; padding: 5px 4px; text-align: left; font-size: <?= $es80mm ? '10px' : '11px' ?>; }
        .det td { border-bottom: 1px solid #e2e8f0; padding: 5px 4px; vertical-align: top; }
        .num { text-align: right; }
        .peso-box {
            margin-top: 12px;
            padding: 10px 12px;
            border: 2px solid #0f4c81;
            background: #f0f9ff;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: bold;
            font-size: <?= $es80mm ? '12px' : '15px' ?>;
            color: #0f4c81;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; width: <?= $es80mm ? '76mm' : '100%' ?>; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <a href="?id=<?= (int) $venta['id'] ?>&formato=a4" <?= !$es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Formato A4 / A5</a>
            <a href="?id=<?= (int) $venta['id'] ?>&formato=80mm" <?= $es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Ticket 80mm</a>
        </div>
        <div>
            <button type="button" class="btn-primary" onclick="window.print()">Imprimir Despacho</button>
        </div>
    </div>

    <div class="sheet">
        <div class="hdr">
            <h1>ORDEN DE DESPACHO (CARGA Y GUÍA SUNAT)</h1>
            <div class="mono"><strong><?= $esc((string) $venta['codigo_venta']) ?></strong> · <?= $esc((string) $venta['estado']) ?></div>
            <div class="muted">Fecha: <?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?> · Kardex: <?= $esc((string) ($venta['kardex_codigo'] !== '' ? $venta['kardex_codigo'] : 'Pendiente')) ?></div>
        </div>

        <table class="meta">
            <tr>
                <td><strong>Destinatario:</strong><br><?= $esc((string) $venta['cliente_nombre']) ?> (<?= $esc((string) $venta['cliente_documento']) ?>)</td>
                <?php if (!$es80mm): ?>
                    <td><strong>Almacén Salida:</strong><br><?= $esc($venta['almacen_nombre'] !== '' ? ($venta['almacen_codigo'] . ' — ' . $venta['almacen_nombre']) : 'Sin almacén') ?></td>
                <?php endif; ?>
            </tr>
            <?php if ((string) ($venta['cliente_direccion'] ?? '') !== ''): ?>
                <tr><td colspan="2"><strong>Dirección:</strong> <?= $esc((string) $venta['cliente_direccion']) ?></td></tr>
            <?php endif; ?>
        </table>

        <table class="det">
            <thead>
                <tr>
                    <th>Ítem / Lote</th>
                    <th class="num">Cant. Física</th>
                    <th class="num">Peso (kg)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $d): ?>
                    <?php
                    $cant = (float) $d['cantidad'];
                    $bonif = (float) ($d['cantidad_bonificada'] ?? 0);
                    $fisica = $cant + $bonif;
                    ?>
                    <tr>
                        <td>
                            <strong><?= $esc((string) $d['item_nombre']) ?></strong>
                            <div class="muted mono">
                                <?= $esc((string) $d['sku']) ?> · <?= $esc((string) $d['unidad_abrev']) ?>
                                <?= $d['lote_codigo'] !== '' ? ' · Lote: ' . $esc((string) $d['lote_codigo']) : '' ?>
                            </div>
                            <?php if ($bonif > 0): ?>
                                <div class="muted mono">(<?= number_format($cant, 2) ?> + <?= number_format($bonif, 2) ?> bonif.)</div>
                            <?php endif; ?>
                        </td>
                        <td class="num mono"><strong><?= number_format($fisica, 2) ?></strong></td>
                        <td class="num mono"><?= number_format((float) ($d['peso_subtotal_kg'] ?? 0), 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="peso-box">
            <span>PESO BRUTO TOTAL (KGM)</span>
            <span class="mono"><?= number_format((float) ($venta['peso_total_kg'] ?? 0), 2) ?> kg</span>
        </div>
    </div>
    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
