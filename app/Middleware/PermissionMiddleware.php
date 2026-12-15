<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Core\View;

class PermissionMiddleware implements MiddlewareInterface
{
    public function handle(string $route, string $method, array $options = []): void
    {
        $requiredPermission = isset($options['permission']) ? (string) $options['permission'] : '';
        $allowedCargos = isset($options['cargos']) && is_array($options['cargos']) ? $options['cargos'] : [];

        if ($requiredPermission === '' && empty($allowedCargos)) {
            return;
        }

        $cargoCodigo = strtoupper((string) ($_SESSION['user_cargo_codigo'] ?? ''));

        // Cuando exista la matriz RBAC en sesión, validamos el código exacto de permiso
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions']) && $requiredPermission !== '') {
            if (in_array($requiredPermission, $_SESSION['user_permissions'], true)) {
                return;
            }
        } elseif (!empty($allowedCargos) && in_array($cargoCodigo, $allowedCargos, true)) {
            return;
        } elseif (empty($allowedCargos) && $cargoCodigo === 'ADMIN') {
            return;
        }

        if (Response::isJsonRequest()) {
            Response::json(
                false,
                'No cuentas con permisos para realizar esta operación.',
                [],
                ['permission' => $requiredPermission],
                null,
                403
            );
        }

        View::renderError(403);
        exit;
    }
}
