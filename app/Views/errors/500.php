<?php

declare(strict_types=1);

$errorCode = 500;
$errorTitle = 'Error interno del sistema';
$errorMessage = (string) ($mensaje ?? 'Ocurrió un inconveniente inesperado al procesar tu solicitud. El incidente ha sido registrado; intenta nuevamente en unos momentos.');
$errorIconKey = 'error';
$errorBadgeClass = 'erp-badge-danger';

require __DIR__ . '/partials/_error_layout.php';
