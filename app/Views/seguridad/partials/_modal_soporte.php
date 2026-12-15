<?php

declare(strict_types=1);

/**
 * Partial: Modal de soporte y recuperación de acceso.
 * Variables esperadas desde `login.php`: $branding, $icons.
 */
/** @var array<string, string> $branding */
$branding = isset($branding) && is_array($branding) ? $branding : [];
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';

$soporteNombre = (string) ($branding['soporte_nombre'] ?? 'Administración de Sistemas');
$soporteTelefono = (string) ($branding['soporte_telefono'] ?? '+51 999 999 999');
$soporteCorreo = (string) ($branding['soporte_correo'] ?? 'soporte@embotelladora.local');
$soporteHorario = (string) ($branding['soporte_horario'] ?? 'Lunes a Sábado, 08:00 – 18:00');
$telHref = preg_replace('/[^0-9+]/', '', $soporteTelefono) ?? '';
?>
<div class="modal fade" id="modalSoporteAcceso" tabindex="-1" aria-labelledby="modalSoporteAccesoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-semibold d-flex align-items-center gap-2" id="modalSoporteAccesoLabel">
                    <i class="<?= htmlspecialchars($icons['seguridad'], ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    ¿Problemas para ingresar?
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    Por seguridad interna, el restablecimiento de contraseñas y el desbloqueo de usuarios son gestionados por
                    <strong><?= htmlspecialchars($soporteNombre, ENT_QUOTES, 'UTF-8') ?></strong>.
                    Solicita una <strong>clave temporal</strong> por cualquiera de estos canales:
                </p>

                <div class="d-flex flex-column gap-2">
                    <div class="erp-support-item">
                        <div class="erp-support-icon">
                            <i class="<?= htmlspecialchars($icons['telefono'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </div>
                        <div>
                            <div class="small text-muted">Teléfono / WhatsApp</div>
                            <a href="tel:<?= htmlspecialchars($telHref, ENT_QUOTES, 'UTF-8') ?>" class="fw-semibold text-decoration-none erp-mono erp-support-link">
                                <?= htmlspecialchars($soporteTelefono, ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        </div>
                    </div>

                    <div class="erp-support-item">
                        <div class="erp-support-icon">
                            <i class="<?= htmlspecialchars($icons['correo'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </div>
                        <div>
                            <div class="small text-muted">Correo de soporte</div>
                            <a href="mailto:<?= htmlspecialchars($soporteCorreo, ENT_QUOTES, 'UTF-8') ?>" class="fw-semibold text-decoration-none erp-support-link">
                                <?= htmlspecialchars($soporteCorreo, ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        </div>
                    </div>

                    <div class="erp-support-item">
                        <div class="erp-support-icon">
                            <i class="<?= htmlspecialchars($icons['reloj'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </div>
                        <div>
                            <div class="small text-muted">Horario de atención</div>
                            <div class="fw-medium small">
                                <?= htmlspecialchars($soporteHorario, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>
