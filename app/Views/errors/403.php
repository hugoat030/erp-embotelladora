<?php

declare(strict_types=1);

$errorCode = 403;
$errorTitle = 'Acceso denegado';
$errorMessage = (string) ($mensaje ?? 'No cuentas con permisos suficientes para acceder a esta sección. Si crees que es un error, contacta al Administrador.');
$errorIconKey = 'seguridad';
$errorBadgeClass = 'erp-badge-danger';

require __DIR__ . '/partials/_error_layout.php';
