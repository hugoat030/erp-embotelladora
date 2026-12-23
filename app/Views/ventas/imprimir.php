<?php

declare(strict_types=1);

/** @var array<string, mixed> $venta */
/** @var array<int, array<string, mixed>> $detalles */
/** @var string $formato */
$es80mm = ($formato ?? 'a4') === '80mm';
$esProforma = ((string) ($venta['estado'] ?? '')) === 'PROFORMA';
$simbolo = ((string) ($venta['moneda'] ?? 'PEN')) === 'USD' ? '$ ' : 'S/ ';
$comp = trim(implode('-', array_filter([
    (string) ($venta['serie_comprobante'] ?? ''),
    (string) ($venta['numero_comprobante'] ?? ''),
])));
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esProforma ? 'Proforma' : 'Nota de Venta' ?> <?= $esc((string) $venta['codigo_venta']) ?></title>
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
        .vigencia {
            margin-top: 6px;
            padding: 5px 8px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e3a8a;
            font-weight: bold;
            font-size: 11px;
        }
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
            <a href="?id=<?= (int) $venta['id'] ?>&formato=a4" <?= !$es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Formato A4 / A5</a>
            <a href="?id=<?= (int) $venta['id'] ?>&formato=80mm" <?= $es80mm ? 'style="font-weight:bold;border-color:#0f4c81;"' : '' ?>>Ticket 80mm</a>
        </div>
        <div>
            <button type="button" class="btn-primary" onclick="window.print()">Imprimir</button>
        </div>
    </div>

    <div class="sheet">
        <div class="hdr">
            <h1><?= $esProforma ? 'PROFORMA DE COTIZACIÓN — No válido como comprobante' : 'NOTA DE VENTA' ?></h1>
            <div class="mono"><strong><?= $esc((string) $venta['codigo_venta']) ?></strong><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?> · <?= $esc((string) $venta['estado']) ?></div>
            <div class="muted">Fecha de emisión/actualización: <?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_emision']))) ?></div>
            <?php if ($esProforma && (string) ($venta['fecha_vencimiento'] ?? '') !== ''): ?>
                <div class="vigencia">
                    Válido hasta: <?= $esc(date('d/m/Y', strtotime((string) $venta['fecha_vencimiento']))) ?>
                    <?= !empty($venta['proforma_vencida']) ? ' (VENCIDA)' : '' ?>
                </div>
            <?php endif; ?>
        </div>

        <table class="meta">
            <tr>
                <td><strong>Cliente:</strong><br><?= $esc((string) $venta['cliente_nombre']) ?> (<?= $esc((string) $venta['cliente_documento']) ?>)</td>
                <?php if (!$es80mm): ?>
                    <td><strong>Comprobante:</strong><br><?= $esc((string) $venta['tipo_etiqueta']) ?><?= $comp !== '' ? ' · ' . $esc($comp) : '' ?></td>
                <?php endif; ?>
            </tr>
            <tr>
                <td><strong>Condición:</strong> <?= $esc((string) $venta['condicion_pago']) ?> (<?= $esc((string) ($venta['estado_pago'] ?? 'PENDIENTE')) ?>)</td>
                <?php if (!$es80mm): ?>
                    <td><strong>Moneda:</strong> <?= $esc((string) $venta['moneda']) ?> · <?= $esc((string) $venta['modo_igv_etiqueta']) ?></td>
                <?php endif; ?>
            </tr>
        </table>

        <table class="det">
            <thead>
                <tr>
                    <th>Ítem</th>
                    <th class="num">Cant.</th>
                    <?php if (!$es80mm): ?><th class="num">P. Unit.</th><?php endif; ?>
                    <th class="num">Importe</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $d): ?>
                    <tr>
                        <td>
                            <strong><?= $esc((string) $d['item_nombre']) ?></strong>
                            <div class="muted mono"><?= $esc((string) $d['sku']) ?> · <?= $esc((string) $d['unidad_abrev']) ?></div>
                        </td>
                        <!-- En la Nota de Venta al cliente se muestra únicamente la cantidad cobrada (sin bonificación). -->
                        <td class="num mono"><?= number_format((float) $d['cantidad'], 2) ?></td>
                        <?php if (!$es80mm): ?>
                            <td class="num mono"><?= $simbolo . number_format((float) $d['precio_unitario_ingresado'], 2) ?></td>
                        <?php endif; ?>
                        <td class="num mono"><?= $simbolo . number_format((float) $d['total_linea'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="totales">
            <tr><td>Subtotal Neto</td><td class="num mono"><?= $simbolo . number_format((float) $venta['subtotal_neto'], 2) ?></td></tr>
            <tr><td>IGV (18%)</td><td class="num mono"><?= $simbolo . number_format((float) $venta['igv_monto'], 2) ?></td></tr>
            <tr class="grand"><td>TOTAL (<?= $esc((string) $venta['moneda']) ?>)</td><td class="num mono"><?= $simbolo . number_format((float) $venta['total'], 2) ?></td></tr>
        </table>
        <div class="muted" style="margin-top: 12px; border-top: 1px dashed #cbd5e1; padding-top: 6px; text-align: center;">
            <?= $esProforma
                ? 'PROFORMA DE COTIZACIÓN — No válido como comprobante de pago ni salida de almacén.'
                : 'NOTA DE VENTA — Documento de control interno y despacho.' ?>
        </div>
    </div>
    <script>window.addEventListener('load', () => { setTimeout(() => window.print(), 250); });</script>
</body>
</html>
