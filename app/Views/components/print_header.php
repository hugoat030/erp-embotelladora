<?php

declare(strict_types=1);

/**
 * Encabezado corporativo compartido para documentos PDF (Dompdf — A4 y Ticket 80mm).
 * Utiliza tablas HTML simples (sin grid/flex) para compatibilidad total con Dompdf.
 *
 * Variables esperadas:
 * @var array<string, mixed> $empresa
 * @var array<string, mixed> $branding
 * @var string $docTipo       Ej. 'NOTA DE VENTA', 'ORDEN DE DESPACHO', 'PROFORMA / COTIZACIÓN'
 * @var string $docNumero     Ej. 'VNT-2026-00012'
 * @var string $docEstado     Ej. 'CONFIRMADO', ''
 * @var string $docCopiaBadge Opcional. Ej. 'COPIA 1 — CHOFER'
 * @var bool   $es80mm
 */

$escPrint = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$razonSocial = trim((string) ($empresa['razon_social'] ?? ''));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$ruc = trim((string) ($empresa['ruc'] ?? ''));
$direccionFiscal = trim((string) ($empresa['direccion_fiscal'] ?? ''));
$telefono = trim((string) ($empresa['telefono'] ?? ''));
$correo = trim((string) ($empresa['correo'] ?? ''));
$logoUrl = trim((string) ($branding['logo_url'] ?? ''));
$copiaBadge = trim((string) ($docCopiaBadge ?? ''));

$tituloEmpresa = $razonSocial !== '' ? $razonSocial : $nombreComercial;
$mostrarComercial = $logoUrl === '' && $nombreComercial !== '' && strtoupper($nombreComercial) !== strtoupper($tituloEmpresa);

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
    <table class="pdf-header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td class="pdf-header-logo-cell">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= $escPrint($logoUrl) ?>" alt="<?= $escPrint($nombreComercial) ?>" class="pdf-logo">
                <?php else: ?>
                    <div class="pdf-logo-fallback"><?= $escPrint($nombreComercial) ?></div>
                <?php endif; ?>
            </td>
            <td class="pdf-header-company-cell">
                <div class="pdf-company-name"><?= $escPrint($tituloEmpresa) ?></div>
                <?php if ($mostrarComercial): ?>
                    <div class="pdf-company-sub"><?= $escPrint($nombreComercial) ?></div>
                <?php endif; ?>
                <?php if ($direccionFiscal !== ''): ?>
                    <div class="pdf-company-line"><?= $escPrint($direccionFiscal) ?></div>
                <?php endif; ?>
                <?php if ($contactoLinea !== ''): ?>
                    <div class="pdf-company-line"><?= $escPrint($contactoLinea) ?></div>
                <?php endif; ?>
            </td>
            <td class="pdf-header-box-cell">
                <table class="pdf-doc-box" cellpadding="0" cellspacing="0">
                    <?php if ($copiaBadge !== ''): ?>
                        <tr>
                            <td class="pdf-doc-box-copy"><?= $escPrint($copiaBadge) ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td class="pdf-doc-box-ruc">RUC: <?= $escPrint($ruc !== '' ? $ruc : '—') ?></td>
                    </tr>
                    <tr>
                        <td class="pdf-doc-box-type"><?= $escPrint($docTipo) ?></td>
                    </tr>
                    <tr>
                        <td class="pdf-doc-box-number">N° <?= $escPrint($docNumero) ?></td>
                    </tr>
                    <?php if (trim((string) ($docEstado ?? '')) !== ''): ?>
                        <tr>
                            <td class="pdf-doc-box-status"><?= $escPrint((string) $docEstado) ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </td>
        </tr>
    </table>
<?php else: ?>
    <div class="pdf-header-80">
        <?php if ($logoUrl !== ''): ?>
            <img src="<?= $escPrint($logoUrl) ?>" alt="<?= $escPrint($nombreComercial) ?>" class="pdf-logo-80">
        <?php endif; ?>
        <div class="pdf-company-name-80"><?= $escPrint($tituloEmpresa) ?></div>
        <?php if ($ruc !== ''): ?>
            <div class="pdf-company-line-80"><strong>RUC:</strong> <?= $escPrint($ruc) ?></div>
        <?php endif; ?>
        <?php if ($direccionFiscal !== ''): ?>
            <div class="pdf-company-line-80"><?= $escPrint($direccionFiscal) ?></div>
        <?php endif; ?>
        <?php if ($telefono !== ''): ?>
            <div class="pdf-company-line-80">Telf.: <?= $escPrint($telefono) ?></div>
        <?php endif; ?>
        <div class="pdf-80-divider"></div>
        <div class="pdf-80-title"><?= $escPrint($docTipo) ?></div>
        <div class="pdf-80-number">N° <?= $escPrint($docNumero) ?></div>
        <?php if ($copiaBadge !== ''): ?>
            <div class="pdf-muted-80"><?= $escPrint($copiaBadge) ?></div>
        <?php endif; ?>
        <?php if (trim((string) ($docEstado ?? '')) !== ''): ?>
            <div class="pdf-muted-80"><?= $escPrint((string) $docEstado) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>
