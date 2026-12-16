<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Core\View;
use App\Services\Seguridad\AuditLogger;

class PermissionMiddleware implements MiddlewareInterface
{
    public function handle(string $route, string $method, array $options = []): void
    {
        $requiredPermission = isset($options['permission']) ? (string) $options['permission'] : '';
        $allowedCargos = isset($options['cargos']) && is_array($options['cargos']) ? $options['cargos'] : [];

        if ($requiredPermission === '' && empty($allowedCargos)) {
            return;
        }

        $cargoCodigos = [];
        if (isset($_SESSION['user_cargo_codigos']) && is_array($_SESSION['user_cargo_codigos'])) {
            $cargoCodigos = array_map(static fn ($c): string => strtoupper((string) $c), $_SESSION['user_cargo_codigos']);
        } elseif (!empty($_SESSION['user_cargo_codigo'])) {
            $cargoCodigos = [strtoupper((string) $_SESSION['user_cargo_codigo'])];
        }

        // Cuando exista la matriz RBAC efectiva en sesión, validamos el código exacto de permiso
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions']) && $requiredPermission !== '') {
            if (in_array($requiredPermission, $_SESSION['user_permissions'], true)) {
                return;
            }
        } elseif (!empty($allowedCargos) && !empty(array_intersect($cargoCodigos, $allowedCargos))) {
            return;
        } elseif (empty($allowedCargos) && in_array('ADMIN', $cargoCodigos, true)) {
            return;
        }

        // Registrar intento no autorizado en Auditoría Forense (incluso cuando proviene de formularios abiertos)
        $usuarioId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $empresaId = isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1;
        $auditLogger = new AuditLogger();
        $auditLogger->registrar(
            'ACCESO_DENEGADO',
            'seguridad',
            $usuarioId,
            null,
            [
                'usuario'           => (string) ($_SESSION['user_usuario'] ?? ''),
                'metodo'            => $method,
                'ruta'              => $route,
                'permiso_requerido' => $requiredPermission !== '' ? $requiredPermission : implode(',', $allowedCargos),
                'cargos_vigentes'   => $cargoCodigos,
                'permisos_version'  => (int) ($_SESSION['user_permisos_version'] ?? 1),
                'es_json'           => Response::isJsonRequest(),
            ],
            $usuarioId,
            $empresaId
        );

        if (Response::isJsonRequest()) {
            $base = defined('BASE_URL') ? (string) BASE_URL : '';
            Response::json(
                false,
                'Tus permisos fueron actualizados o no cuentas con autorización para realizar esta operación.',
                [
                    'reason'           => 'permiso_revocado',
                    'reload_required'  => true,
                    'redirect'         => $base . '/dashboard',
                    'permisos_version' => (int) ($_SESSION['user_permisos_version'] ?? 1),
                ],
                ['permission' => $requiredPermission],
                null,
                403
            );
        }

        View::renderError(403);
        exit;
    }
}
