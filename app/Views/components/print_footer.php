<?php

declare(strict_types=1);

/**
 * Pie de página corporativo compartido para documentos imprimibles (A4/A5 y Ticket 80mm).
 *
 * Variables esperadas:
 * @var array<string, mixed> $empresa
 * @var array<string, mixed> $branding
 * @var string $docAvisoPie
 */

$escFoot = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$nombreComercialFoot = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$telefonoFoot = trim((string) ($empresa['telefono'] ?? ($branding['soporte_telefono'] ?? '')));
?>
<footer class="erp-doc-footer">
    <div><?= $escFoot($docAvisoPie) ?></div>
    <div class="erp-doc-footer-brand">
        <?= $escFoot($nombreComercialFoot) ?><?= $telefonoFoot !== '' ? ' · Pedidos: ' . $escFoot($telefonoFoot) : '' ?>
    </div>
</footer>
