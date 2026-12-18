<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\StockLoteRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use PDO;

class DashboardAlmacenService
{
    private PDO $pdo;
    private AlmacenRepository $almacenRepo;
    private StockLoteRepository $stockLoteRepo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->almacenRepo = new AlmacenRepository($this->pdo);
        $this->stockLoteRepo = new StockLoteRepository($this->pdo);
    }

    /**
     * Obtiene los KPIs reales de Almacén para el Dashboard (desacoplando reposición de caducidad por lote),
     * respetando el alcance físico de almacenes asignados al usuario actual.
     *
     * @return array{
     *     items_activos: int,
     *     alertas_stock: int,
     *     alertas_caducidad: int,
     *     lotes_vencidos: int,
     *     lotes_por_vencer: int,
     *     movimientos_hoy: int,
     *     envases_total: float,
     *     envases_en_terceros: float
     * }
     */
    public function obtenerKpis(int $empresaId, int $usuarioId): array
    {
        $stmtItems = $this->pdo->prepare(
            "SELECT COUNT(*) FROM items WHERE empresa_id = :emp AND estado = 'ACTIVO' AND deleted_at IS NULL"
        );
        $stmtItems->execute(['emp' => $empresaId]);
        $itemsActivos = (int) $stmtItems->fetchColumn();

        $permitidos = $this->almacenRepo->obtenerAlmacenesPermitidosUsuario($usuarioId, $empresaId);
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);

        $alertasStock = 0;
        $lotesVencidos = 0;
        $lotesPorVencer = 0;
        $movimientosHoy = 0;
        $envasesPlanta = 0.0;

        if (!empty($ids)) {
            $phs = [];
            $pIds = [];
            foreach ($ids as $idx => $aid) {
                $k = 'a_' . $idx;
                $phs[] = ':' . $k;
                $pIds[$k] = $aid;
            }
            $inSql = implode(', ', $phs);

            // Solo ítems con umbral de reposición activo (> 0) fuera de almacenes MERMA_CUARENTENA
            $stmtAlert = $this->pdo->prepare(
                "SELECT COUNT(*)
                 FROM stock_almacen sa
                 INNER JOIN items i ON i.id = sa.item_id
                 INNER JOIN almacenes a ON a.id = sa.almacen_id
                 WHERE sa.empresa_id = :emp
                   AND i.deleted_at IS NULL
                   AND a.deleted_at IS NULL
                   AND a.tipo_industrial <> 'MERMA_CUARENTENA'
                   AND sa.almacen_id IN ({$inSql})
                   AND COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0
                   AND sa.stock_actual <= COALESCE(sa.stock_minimo_almacen, i.stock_minimo)"
            );
            $stmtAlert->execute(array_merge(['emp' => $empresaId], $pIds));
            $alertasStock = (int) $stmtAlert->fetchColumn();

            $cad = $this->stockLoteRepo->contarAlertasCaducidad($empresaId, $ids);
            $lotesVencidos = $cad['vencidos'];
            $lotesPorVencer = $cad['por_vencer'];

            $inicioHoy = date('Y-m-d') . ' 00:00:00';
            $stmtHoy = $this->pdo->prepare(
                "SELECT COUNT(*)
                 FROM kardex_movimientos
                 WHERE empresa_id = :emp
                   AND fecha_movimiento >= :hoy
                   AND almacen_id IN ({$inSql})"
            );
            $stmtHoy->execute(array_merge(['emp' => $empresaId, 'hoy' => $inicioHoy], $pIds));
            $movimientosHoy = (int) $stmtHoy->fetchColumn();

            $stmtEnv = $this->pdo->prepare(
                "SELECT COALESCE(SUM(cantidad_llenos + cantidad_vacios_disponibles + cantidad_vacios_por_lavar + cantidad_danados), 0)
                 FROM envases_retornables_saldos
                 WHERE empresa_id = :emp
                   AND almacen_id IN ({$inSql})"
            );
            $stmtEnv->execute(array_merge(['emp' => $empresaId], $pIds));
            $envasesPlanta = (float) $stmtEnv->fetchColumn();
        }

        $stmtEnvTer = $this->pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_en_poder), 0)
             FROM envases_retornables_terceros
             WHERE empresa_id = :emp'
        );
        $stmtEnvTer->execute(['emp' => $empresaId]);
        $envasesTerceros = (float) $stmtEnvTer->fetchColumn();

        return [
            'items_activos'       => $itemsActivos,
            'alertas_stock'       => $alertasStock,
            'alertas_caducidad'   => $lotesVencidos + $lotesPorVencer,
            'lotes_vencidos'      => $lotesVencidos,
            'lotes_por_vencer'    => $lotesPorVencer,
            'movimientos_hoy'     => $movimientosHoy,
            'envases_total'       => $envasesPlanta + $envasesTerceros,
            'envases_en_terceros' => $envasesTerceros,
        ];
    }
}
