<?php

declare(strict_types=1);

/** @var array<string, mixed> $compra */
/** @var array<int, array<string, mixed>> $detalles */
/** @var string $formato */
$es80mm = ($formato ?? 'a4') === '80mm';
$comp = trim(implode('-', array_filter([
    (string) ($compra['serie_comprobante'] ?? ''),
    (string) ($compra['numero_comprobante'] ?? ''),
])));
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compra <?= $esc((string) $compra['codigo_compra']) ?></title>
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
        .totales { width: <?= $es80mm ? '100%' : '260px' ?>; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
        .totales td { padding: 3px 4px; }
        .totales tr.grand td { border-top: 2px solid #0f4c81; font-weight: bold; font-size: <?= $es80mm ? '12px' : '14px' ?>; color: #0f4c81; }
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
            <a href="?id=<?= (int) $compra['id'] ?>&formato=a4" <?= !$es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Formato A4 / A5</a>
            <a href="?id=<?= (int) $compra['id'] ?>&formato=80mm" <?= $es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Ticket 80mm</a>
        </div>
        <div>
            <button type="button" class="btn-primary" onclick="window.print()">Imprimir</button>
        </div>
    </div>

    <div class="sheet">
        <div class="hdr">
            <h1>COMPROBANTE DE COMPRA</h1>
            <div class="mono"><strong><?= $esc((string) $compra['codigo_compra']) ?></strong> · <?= $esc((string) $compra['estado']) ?></div>
            <div class="muted">Emitido: <?= $esc(date('d/m/Y', strtotime((string) $compra['fecha_emision']))) ?> · Doc.: <?= $esc((string) ($compra['estado_documental'] ?? 'COMPLETO')) ?></div>
        </div>

        <table class="meta">
            <tr>
                <td><strong>Proveedor:</strong><br><?= $esc((string) $compra['proveedor_nombre']) ?> (<?= $esc((string) $compra['proveedor_documento']) ?>)</td>
                <?php if (!$es80mm): ?>
                    <td><strong>Comprobante:</strong><br><?= $esc((string) $compra['tipo_etiqueta']) ?><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?></td>
                <?php endif; ?>
            </tr>
            <?php if ($es80mm): ?>
                <tr><td><strong>Comprobante:</strong> <?= $esc((string) $compra['tipo_etiqueta']) ?><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?></td></tr>
            <?php endif; ?>
            <tr>
                <td><strong>Guía Ref.:</strong> <?= $esc((string) (($compra['nro_guia_referencia'] ?? '') !== '' ? $compra['nro_guia_referencia'] : '—')) ?></td>
                <?php if (!$es80mm): ?>
                    <td><strong>Almacén:</strong> <?= $esc($compra['almacen_nombre'] !== '' ? ($compra['almacen_codigo'] . ' — ' . $compra['almacen_nombre']) : 'Solo servicios') ?></td>
                <?php endif; ?>
            </tr>
            <tr>
                <td><strong>Pago:</strong> <?= $esc((string) $compra['condicion_pago']) ?> (<?= $esc((string) ($compra['estado_pago'] ?? 'PENDIENTE')) ?>)</td>
                <?php if (!$es80mm): ?>
                    <td><strong>IGV:</strong> <?= $esc((string) $compra['modo_igv_etiqueta']) ?></td>
                <?php endif; ?>
            </tr>
        </table>

        <table class="det">
            <thead>
                <tr>
                    <th>Ítem</th>
                    <th class="num">Cant.</th>
                    <?php if (!$es80mm): ?><th class="num">Costo Base</th><?php endif; ?>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $d): ?>
                    <tr>
                        <td>
                            <strong><?= $esc((string) $d['item_nombre']) ?></strong>
                            <div class="muted mono"><?= $esc((string) $d['sku']) ?> · <?= $esc((string) $d['unidad_abrev']) ?></div>
                        </td>
                        <td class="num mono"><?= number_format((float) $d['cantidad'], 2) ?></td>
                        <?php if (!$es80mm): ?>
                            <td class="num mono">S/ <?= number_format((float) $d['costo_unitario_base'], 4) ?></td>
                        <?php endif; ?>
                        <td class="num mono">S/ <?= number_format((float) $d['total_linea'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="totales">
            <tr><td>Subtotal Neto</td><td class="num mono">S/ <?= number_format((float) $compra['subtotal_neto'], 2) ?></td></tr>
            <tr><td>IGV (18%)</td><td class="num mono">S/ <?= number_format((float) $compra['igv_monto'], 2) ?></td></tr>
            <tr class="grand"><td>TOTAL PEN</td><td class="num mono">S/ <?= number_format((float) $compra['total'], 2) ?></td></tr>
        </table>
    </div>
    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
