<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Services\Terceros\EmpleadoPerfilService;
use Throwable;

class DashboardController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $puedeVerCumpleanos = $this->tienePermiso('directorio.cumpleanos.ver');
        $cumpleanosMes = null;

        if ($puedeVerCumpleanos) {
            try {
                $cumpleanosMes = (new EmpleadoPerfilService())->listarCumpleanosMesActual($empresaId);
            } catch (Throwable) {
                $cumpleanosMes = [
                    'mes_numero' => (int) date('n'),
                    'mes_nombre' => '',
                    'total'      => 0,
                    'hoy_total'  => 0,
                    'items'      => [],
                ];
            }
        }

        View::renderWithLayout('dashboard/index', [
            'pageTitle'          => 'Dashboard',
            'breadcrumbs'        => [
                ['etiqueta' => 'Principal'],
                ['etiqueta' => 'Dashboard'],
            ],
            'puedeVerCumpleanos' => $puedeVerCumpleanos,
            'cumpleanosMes'      => $cumpleanosMes,
        ]);
    }

    private function tienePermiso(string $permiso): bool
    {
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            return in_array($permiso, $_SESSION['user_permissions'], true);
        }

        return strtoupper((string) ($_SESSION['user_cargo_codigo'] ?? '')) === 'ADMIN';
    }
}
