<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Services\Almacen\DashboardAlmacenService;
use App\Services\Terceros\EmpleadoPerfilService;
use Throwable;

class DashboardController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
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

        $almacenKpis = [
            'items_activos'       => 0,
            'alertas_stock'       => 0,
            'alertas_caducidad'   => 0,
            'lotes_vencidos'      => 0,
            'lotes_por_vencer'    => 0,
            'movimientos_hoy'     => 0,
            'envases_total'       => 0.0,
            'envases_en_terceros' => 0.0,
        ];

        try {
            $almacenKpis = (new DashboardAlmacenService())->obtenerKpis($empresaId, $usuarioId);
        } catch (Throwable) {
            // Degradación segura si aún no existen tablas o falla consulta puntual
        }

        View::renderWithLayout('dashboard/index', [
            'pageTitle'          => 'Dashboard',
            'breadcrumbs'        => [
                ['etiqueta' => 'Principal'],
                ['etiqueta' => 'Dashboard'],
            ],
            'puedeVerCumpleanos' => $puedeVerCumpleanos,
            'cumpleanosMes'      => $cumpleanosMes,
            'almacenKpis'        => $almacenKpis,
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
