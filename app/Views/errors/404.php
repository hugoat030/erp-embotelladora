<?php

declare(strict_types=1);

$errorCode = 404;
$errorTitle = 'Página no encontrada';
$errorMessage = (string) ($mensaje ?? 'La ruta que intentas abrir no existe, fue movida o aún no se encuentra habilitada.');
$errorIconKey = 'advertencia';
$errorBadgeClass = 'erp-badge-warning';

require __DIR__ . '/partials/_error_layout.php';
