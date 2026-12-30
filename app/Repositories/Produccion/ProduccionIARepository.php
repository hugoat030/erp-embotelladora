<?php

declare(strict_types=1);

namespace App\Repositories\Produccion;

use App\Core\Database;
use PDO;

/**
 * Consultas de solo lectura acotadas para alimentar el contexto del asistente IA de Producción.
 */
class ProduccionIARepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarRecetasActivas(int $empresaId, int $limit = 300): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                r.id,
                r.codigo,
                r.nombre,
                r.version,
                r.es_vigente,
                r.item_id,
                i.sku AS item_sku,
                i.nombre AS item_nombre,
                r.rendimiento_cantidad,
                u.abreviatura AS unidad_abrev
             FROM recetas r
             INNER JOIN items i ON i.id = r.item_id
             INNER JOIN unidades_medida u ON u.id = r.rendimiento_unidad_id
             WHERE r.empresa_id = :empresa_id
               AND r.estado = 'ACTIVO'
               AND r.deleted_at IS NULL
             ORDER BY r.es_vigente DESC, i.nombre ASC, r.version DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':empresa_id', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarItemsActivos(int $empresaId, int $limit = 300): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                i.id,
                i.sku,
                i.nombre,
                i.tipo_item,
                i.es_envase_retornable,
                i.controla_lote,
                u.abreviatura AS unidad_abrev
             FROM items i
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             WHERE i.empresa_id = :empresa_id
               AND i.estado = 'ACTIVO'
               AND i.deleted_at IS NULL
             ORDER BY i.nombre ASC
             LIMIT :lim"
        );
        $stmt->bindValue(':empresa_id', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Entrega 3C: Obtiene el último costo unitario base de compras confirmadas para los ítems indicados.
     *
     * @param array<int, int> $itemIds
     * @return array<int, array{costo_unitario_base: float, fecha_emision: string}>
     */
    public function obtenerUltimosCostosCompraBatch(int $empresaId, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $v): bool => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $phs = [];
        $params = ['empresa_id' => $empresaId];
        foreach ($ids as $i => $id) {
            $k = 'it_' . $i;
            $phs[] = ':' . $k;
            $params[$k] = $id;
        }

        $sql = sprintf(
            "SELECT cd.item_id, cd.costo_unitario_base, c.fecha_emision
             FROM compra_detalles cd
             INNER JOIN compras c ON c.id = cd.compra_id
             WHERE cd.empresa_id = :empresa_id
               AND c.estado = 'CONFIRMADO'
               AND c.deleted_at IS NULL
               AND cd.item_id IN (%s)
               AND cd.costo_unitario_base > 0
             ORDER BY c.fecha_emision DESC, c.id DESC, cd.id DESC",
            implode(', ', $phs)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $itId = (int) $row['item_id'];
            if (!isset($mapa[$itId])) {
                $mapa[$itId] = [
                    'costo_unitario_base' => (float) $row['costo_unitario_base'],
                    'fecha_emision'       => (string) $row['fecha_emision'],
                ];
            }
        }

        return $mapa;
    }
}
