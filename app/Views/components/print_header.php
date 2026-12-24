<?php

declare(strict_types=1);

/**
 * Encabezado corporativo compartido para documentos imprimibles (A4/A5 y Ticket 80mm).
 *
 * Variables esperadas:
 * @var array<string, mixed> $empresa
 * @var array<string, mixed> $branding
 * @var string $docTipo       Ej. 'NOTA DE VENTA', 'ORDEN DE DESPACHO', 'PROFORMA DE COTIZACIÓN'
 * @var string $docNumero     Ej. 'VTA-2026-00012'
 * @var string $docEstado     Ej. 'CONFIRMADA', 'PROFORMA'
 * @var bool   $es80mm
 */

$escPrint = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$razonSocial = trim((string) ($empresa['razon_social'] ?? ($branding['razon_social'] ?? '')));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$ruc = trim((string) ($empresa['ruc'] ?? ($branding['ruc'] ?? '')));
$direccionFiscal = trim((string) ($empresa['direccion_fiscal'] ?? ($branding['direccion_fiscal'] ?? '')));
$telefono = trim((string) ($empresa['telefono'] ?? ($branding['soporte_telefono'] ?? '')));
$correo = trim((string) ($empresa['correo'] ?? ($branding['soporte_correo'] ?? '')));
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));

$tituloEmpresa = $razonSocial !== '' ? $razonSocial : $nombreComercial;
$mostrarComercial = $nombreComercial !== '' && strtoupper($nombreComercial) !== strtoupper($tituloEmpresa);

$contactoPartes = [];
if ($telefono !== '') {
    $contactoPartes[] = 'Telf.: ' . $telefono;
}
if ($correo !== '') {
    $contactoPartes[] = 'Email: ' . $correo;
}
$contactoLinea = implode(' | ', $contactoPartes);
?>
<?php if (!$es80mm): ?>
    <header class="erp-doc-header">
        <div class="erp-doc-logo-wrap">
            <?php if ($logoUrl !== ''): ?>
                <img src="<?= $escPrint($logoUrl) ?>" alt="<?= $escPrint($nombreComercial) ?>" class="erp-doc-logo">
            <?php else: ?>
                <div class="erp-doc-logo-fallback"><?= $escPrint($nombreComercial) ?></div>
            <?php endif; ?>
        </div>

        <div>
            <p class="erp-doc-company-name"><?= $escPrint($tituloEmpresa) ?></p>
            <?php if ($mostrarComercial): ?>
                <p class="erp-doc-company-sub"><?= $escPrint($nombreComercial) ?></p>
            <?php endif; ?>
            <?php if ($direccionFiscal !== ''): ?>
                <p class="erp-doc-company-line"><?= $escPrint($direccionFiscal) ?></p>
            <?php endif; ?>
            <?php if ($contactoLinea !== ''): ?>
                <p class="erp-doc-company-line"><?= $escPrint($contactoLinea) ?></p>
            <?php endif; ?>
        </div>

        <div class="erp-doc-box">
            <div class="erp-doc-box-ruc">RUC: <?= $escPrint($ruc !== '' ? $ruc : '—') ?></div>
            <div class="erp-doc-box-type"><?= $escPrint($docTipo) ?></div>
            <div class="erp-doc-box-number">N° <?= $escPrint($docNumero) ?></div>
            <?php if (trim((string) ($docEstado ?? '')) !== ''): ?>
                <div class="erp-doc-box-status"><?= $escPrint((string) $docEstado) ?></div>
            <?php endif; ?>
        </div>
    </header>
<?php else: ?>
    <header class="erp-doc-header-80">
        <?php if ($logoUrl !== ''): ?>
            <img src="<?= $escPrint($logoUrl) ?>" alt="<?= $escPrint($nombreComercial) ?>" class="erp-doc-logo">
        <?php endif; ?>
        <p class="erp-doc-company-name"><?= $escPrint($tituloEmpresa) ?></p>
        <?php if ($ruc !== ''): ?>
            <p class="erp-doc-company-line"><strong>RUC:</strong> <?= $escPrint($ruc) ?></p>
        <?php endif; ?>
        <?php if ($direccionFiscal !== ''): ?>
            <p class="erp-doc-company-line"><?= $escPrint($direccionFiscal) ?></p>
        <?php endif; ?>
        <?php if ($telefono !== ''): ?>
            <p class="erp-doc-company-line">Telf.: <?= $escPrint($telefono) ?></p>
        <?php endif; ?>
        <div class="erp-doc-80-title"><?= $escPrint($docTipo) ?></div>
        <div class="erp-doc-80-number">N° <?= $escPrint($docNumero) ?></div>
        <?php if (trim((string) ($docEstado ?? '')) !== ''): ?>
            <div class="erp-muted"><?= $escPrint((string) $docEstado) ?></div>
        <?php endif; ?>
    </header>
<?php endif; ?>
