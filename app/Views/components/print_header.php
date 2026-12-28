<?php

declare(strict_types=1);

use App\Core\TextNormalizer;
use App\Services\Documentos\PdfService;

/**
 * Encabezado corporativo compartido para documentos PDF (Dompdf — A4 y Ticket 80mm) e impresión HTML.
 * Utiliza una tabla HTML de 3 columnas fijas para evitar superposición de texto.
 * Convierte el logo desde su ruta física en disco a Base64 Data URI para compatibilidad total en local y cPanel.
 *
 * Variables esperadas:
 * @var array<string, mixed> $empresa
 * @var array<string, mixed> $branding
 * @var string $docTipo       Ej. 'NOTA DE VENTA', 'ORDEN DE DESPACHO', 'PROFORMA / COTIZACIÓN', 'TARIFARIO COMERCIAL'
 * @var string $docNumero     Ej. 'VNT-2026-00012' o título corto comercial
 * @var string $docEstado     Ej. 'CONFIRMADO', ''
 * @var string $docCopiaBadge Opcional. Ej. 'COPIA 1 — CHOFER'
 * @var bool   $docSinPrefijoNumero Opcional. Si es true, omite el prefijo "N° " antes de $docNumero.
 * @var bool   $es80mm
 */

$escPrint = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$razonSocial = trim((string) ($empresa['razon_social'] ?? ''));
$nombreComercial = trim((string) ($empresa['nombre_comercial'] ?? ($branding['nombre_comercial'] ?? 'ERP Embotelladora')));
$ruc = trim((string) ($empresa['ruc'] ?? ''));
$direccionFiscal = trim((string) ($empresa['direccion_fiscal'] ?? ''));
$telefono = trim((string) ($empresa['telefono'] ?? ''));
$correo = trim((string) ($empresa['correo'] ?? ''));
$copiaBadge = trim((string) ($docCopiaBadge ?? ''));
$sinPrefijoNumero = !empty($docSinPrefijoNumero);
$numeroLimpio = trim((string) ($docNumero ?? ''));
$prefijoNumero = $sinPrefijoNumero ? '' : 'N° ';

// Resolver logo en Base64 directamente desde disco (empresa del documento -> branding -> principal)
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
    if (str_starts_with($logoCandidate, 'data:image/')) {
        $logoSrc = $logoCandidate;
    } else {
        $logoSrc = PdfService::logoToBase64($logoCandidate);
    }
}

$tituloEmpresa = TextNormalizer::abreviarRazonSocial($razonSocial !== '' ? $razonSocial : $nombreComercial);
$mostrarComercial = $logoSrc === '' && $nombreComercial !== '' && strtoupper($nombreComercial) !== strtoupper($razonSocial !== '' ? $razonSocial : $nombreComercial);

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
    <table class="pdf-header-table" cellpadding="0" cellspacing="0" style="width: 100%; table-layout: fixed; border-collapse: collapse;">
        <tr>
            <td class="pdf-header-logo-cell" style="width: 26%; vertical-align: middle; padding-right: 10px;">
                <?php if ($logoSrc !== ''): ?>
                    <img src="<?= $escPrint($logoSrc) ?>" alt="" class="pdf-logo" style="max-width: 155px; max-height: 70px; width: auto; height: auto; object-fit: contain; display: block;">
                <?php else: ?>
                    <div class="pdf-logo-fallback"><?= $escPrint($nombreComercial) ?></div>
                <?php endif; ?>
            </td>
            <td class="pdf-header-company-cell" style="width: 46%; vertical-align: middle; padding-right: 10px; word-wrap: break-word;">
                <div class="pdf-company-name" style="font-size: 11pt; line-height: 1.2;"><?= $escPrint($tituloEmpresa) ?></div>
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
            <td class="pdf-header-box-cell" style="width: 28%; vertical-align: middle;">
                <table class="pdf-doc-box" cellpadding="0" cellspacing="0" style="width: 100%; border-collapse: collapse;">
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
                    <?php if ($numeroLimpio !== ''): ?>
                        <tr>
                            <td class="pdf-doc-box-number"><?= $escPrint($prefijoNumero . $numeroLimpio) ?></td>
                        </tr>
                    <?php endif; ?>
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
        <?php if ($logoSrc !== ''): ?>
            <img src="<?= $escPrint($logoSrc) ?>" alt="" class="pdf-logo-80" style="max-width: 110px; max-height: 45px; width: auto; height: auto;">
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
        <?php if ($numeroLimpio !== ''): ?>
            <div class="pdf-80-number"><?= $escPrint($prefijoNumero . $numeroLimpio) ?></div>
        <?php endif; ?>
        <?php if ($copiaBadge !== ''): ?>
            <div class="pdf-muted-80"><?= $escPrint($copiaBadge) ?></div>
        <?php endif; ?>
        <?php if (trim((string) ($docEstado ?? '')) !== ''): ?>
            <div class="pdf-muted-80"><?= $escPrint((string) $docEstado) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>
