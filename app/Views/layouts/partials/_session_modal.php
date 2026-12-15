<?php

declare(strict_types=1);

/**
 * Partial: Modal interactivo de aviso de inactividad ("¿Sigues ahí?").
 */
/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
$csrfToken = (string) ($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
?>
<div
    class="modal fade"
    id="modalSesionInactividad"
    tabindex="-1"
    aria-labelledby="modalSesionInactividadLabel"
    aria-hidden="true"
    data-bs-backdrop="static"
    data-bs-keyboard="false"
>
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center p-4">
                <div class="erp-error-icon erp-badge-warning mb-3" aria-hidden="true">
                    <i class="<?= htmlspecialchars($icons['reloj'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                </div>

                <h5 class="fw-bold mb-1" id="modalSesionInactividadLabel">¿Sigues ahí?</h5>
                <p class="small text-secondary mb-3">
                    Tu sesión se cerrará automáticamente por inactividad en:
                </p>

                <div class="h2 fw-bold erp-mono text-warning mb-4" id="erpSessionCountdown">02:00</div>

                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-primary fw-semibold" id="btnSessionExtend">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                        Seguir trabajando
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSessionLogoutNow">
                        Cerrar sesión ahora
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<form id="erpSessionTimeoutLogoutForm" method="POST" action="<?= htmlspecialchars(BASE_URL . '/logout', ENT_QUOTES, 'UTF-8') ?>" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="motivo" value="inactividad">
</form>
