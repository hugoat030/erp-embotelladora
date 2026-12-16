<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\SidebarService;
use RuntimeException;

class View
{
    /**
     * Renderiza una vista PHP dentro de `app/Views/` aislando su ámbito de variables.
     *
     * @param string               $view Ruta relativa dentro de `app/Views/` sin extensión `.php` (ej. 'seguridad/login').
     * @param array<string, mixed> $data Variables a exponer a la vista.
     */
    public static function render(string $view, array $data = []): void
    {
        $filePath = self::resolveViewPath($view);
        extract($data, EXTR_SKIP);

        require $filePath;
    }

    /**
     * Renderiza una vista interna dentro del layout autenticado del ERP (Sidebar + Topbar).
     *
     * @param string               $view   Vista interna (ej. 'dashboard/index').
     * @param array<string, mixed> $data   Datos específicos de la vista y metadatos del layout.
     * @param string               $layout Layout dentro de `app/Views/layouts/` (por defecto 'app').
     */
    public static function renderWithLayout(string $view, array $data = [], string $layout = 'app'): void
    {
        $rootDir = dirname(__DIR__, 2);
        $appConfig = require $rootDir . '/config/app.php';
        $icons = require $rootDir . '/config/ui_icons.php';

        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
        $sessionConfig = is_array($appConfig['session'] ?? null) ? $appConfig['session'] : [];
        $sessionConfig['lifetime_minutes'] = (int) ($branding['session_timeout_minutes'] ?? ($sessionConfig['lifetime_minutes'] ?? 30));

        $rutaActual = self::resolveCurrentRoute();
        $cargoCodigo = (string) ($_SESSION['user_cargo_codigo'] ?? 'ADMIN');
        $permisos = isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])
            ? $_SESSION['user_permissions']
            : null;

        $sidebarService = new SidebarService();
        $sidebarMenu = $sidebarService->obtenerMenu($cargoCodigo, $rutaActual, $permisos);

        $permisosLista = $permisos ?? [];
        $permisosOrdenados = $permisosLista;
        sort($permisosOrdenados);
        $permisosHash = hash('sha256', implode('|', $permisosOrdenados));
        $permisosVersion = max(1, (int) ($_SESSION['user_permisos_version'] ?? 1));

        $tienePermiso = static function (string $codigo) use ($permisos, $cargoCodigo): bool {
            if ($permisos !== null) {
                return in_array($codigo, $permisos, true);
            }
            return strtoupper($cargoCodigo) === 'ADMIN';
        };

        $shared = [
            'branding'        => $branding,
            'sessionConfig'   => $sessionConfig,
            'icons'           => $icons,
            'sidebarMenu'     => $sidebarMenu,
            'rutaActual'      => $rutaActual,
            'csrfToken'       => (string) ($_SESSION['csrf_token'] ?? ''),
            'permisosUsuario' => $permisosLista,
            'permisosVersion' => $permisosVersion,
            'permisosHash'    => $permisosHash,
            'tienePermiso'    => $tienePermiso,
            'usuarioActual'   => [
                'id'            => (int) ($_SESSION['user_id'] ?? 0),
                'usuario'       => (string) ($_SESSION['user_usuario'] ?? ''),
                'nombre'        => (string) ($_SESSION['user_name'] ?? 'Usuario'),
                'cargo_nombre'  => (string) ($_SESSION['user_role'] ?? ''),
                'roles_detalle' => (string) ($_SESSION['user_roles_detalle'] ?? ($_SESSION['user_role'] ?? '')),
                'cargo_codigo'  => $cargoCodigo,
            ],
        ];

        $viewData = array_merge($shared, $data);

        $viewFile = self::resolveViewPath($view);
        ob_start();
        (static function (string $__viewFile, array $__viewData): void {
            extract($__viewData, EXTR_SKIP);
            require $__viewFile;
        })($viewFile, $viewData);
        $content = (string) ob_get_clean();

        $layoutData = array_merge($viewData, ['content' => $content]);
        $layoutFile = self::resolveViewPath('layouts/' . ltrim($layout, '/'));

        (static function (string $__layoutFile, array $__layoutData): void {
            extract($__layoutData, EXTR_SKIP);
            require $__layoutFile;
        })($layoutFile, $layoutData);
    }

    private static function resolveViewPath(string $view): string
    {
        $cleanView = ltrim(str_replace('\\', '/', $view), '/');
        $filePath = dirname(__DIR__) . '/Views/' . $cleanView . '.php';

        if (!is_file($filePath)) {
            throw new RuntimeException('Vista no encontrada: ' . $cleanView);
        }

        return $filePath;
    }

    /**
     * Renderiza una vista de error HTTP estándar (403, 404, 500).
     */
    public static function renderError(int $statusCode, ?string $mensaje = null): void
    {
        $allowedCodes = [403, 404, 500];
        $code = in_array($statusCode, $allowedCodes, true) ? $statusCode : 500;

        http_response_code($code);

        $rootDir = dirname(__DIR__, 2);
        $icons = require $rootDir . '/config/ui_icons.php';
        $empresaId = isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1;
        $branding = (new BrandingService())->obtenerConfiguracion($empresaId);

        self::render('errors/' . $code, [
            'branding' => $branding,
            'icons'    => $icons,
            'mensaje'  => $mensaje,
        ]);
    }

    private static function resolveCurrentRoute(): string
    {
        $requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        $basePath = defined('BASE_URL') ? (string) BASE_URL : '';

        if ($basePath !== '' && stripos($requestUri, $basePath) === 0) {
            $routePath = substr($requestUri, strlen($basePath));
        } else {
            $routePath = $requestUri;
        }

        $route = '/' . ltrim($routePath, '/');
        if ($route !== '/' && str_ends_with($route, '/')) {
            $route = rtrim($route, '/');
        }

        return $route;
    }
}
