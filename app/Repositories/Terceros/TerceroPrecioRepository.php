<?php

declare(strict_types=1);

namespace App\Repositories\Terceros;

use App\Core\Database;
use PDO;

class TerceroPrecioRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarPorTercero(int $empresaId, int $terceroId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                tip.id,
                tip.tercero_id,
                tip.item_id,
                tip.precio_pactado,
                tip.updated_at,
                i.sku,
                i.nombre AS item_nombre,
                i.precio_referencial,
                i.costo_referencial,
                u.abreviatura AS unidad_abrev
             FROM tercero_item_precios tip
             INNER JOIN items i ON i.id = tip.item_id AND i.deleted_at IS NULL
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             WHERE tip.empresa_id = :empresa_id
               AND tip.tercero_id = :tercero_id
             ORDER BY i.nombre ASC"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista excepciones de precios especiales en toda la empresa (opcionalmente filtradas por cliente).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarPorEmpresa(int $empresaId, int $terceroId = 0): array
    {
        $where = ['tip.empresa_id = :empresa_id'];
        $params = ['empresa_id' => $empresaId];

        if ($terceroId > 0) {
            $where[] = 'tip.tercero_id = :tercero_id';
            $params['tercero_id'] = $terceroId;
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->pdo->prepare(
            "SELECT
                tip.id,
                tip.tercero_id,
                tip.item_id,
                tip.precio_pactado,
                tip.updated_at,
                t.nombre_completo AS cliente_nombre,
                t.numero_documento AS cliente_documento,
                i.sku,
                i.nombre AS item_nombre,
                i.precio_referencial,
                i.costo_referencial,
                u.abreviatura AS unidad_abrev
             FROM tercero_item_precios tip
             INNER JOIN terceros t ON t.id = tip.tercero_id AND t.deleted_at IS NULL
             INNER JOIN items i ON i.id = tip.item_id AND i.deleted_at IS NULL
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             WHERE {$whereSql}
             ORDER BY t.nombre_completo ASC, i.nombre ASC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int, int> $itemIds
     * @return array<int, float> Mapa item_id => precio_pactado
     */
    public function obtenerMapaPorItems(int $empresaId, int $terceroId, array $itemIds): array
    {
        if ($terceroId <= 0 || empty($itemIds)) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', $itemIds)));
        $phs = [];
        $params = ['empresa_id' => $empresaId, 'tercero_id' => $terceroId];
        foreach ($ids as $idx => $id) {
            $k = 'it_' . $idx;
            $phs[] = ':' . $k;
            $params[$k] = $id;
        }

        $stmt = $this->pdo->prepare(
            sprintf(
                "SELECT item_id, precio_pactado
                 FROM tercero_item_precios
                 WHERE empresa_id = :empresa_id
                   AND tercero_id = :tercero_id
                   AND item_id IN (%s)",
                implode(', ', $phs)
            )
        );
        $stmt->execute($params);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['item_id']] = (float) $r['precio_pactado'];
        }

        return $map;
    }

    public function guardarUpsert(
        int $empresaId,
        int $terceroId,
        int $itemId,
        string $precioPactado,
        int $usuarioId
    ): void {
        $stmtPrev = $this->pdo->prepare(
            'SELECT precio_pactado FROM tercero_item_precios
             WHERE empresa_id = :empresa_id AND tercero_id = :tercero_id AND item_id = :item_id
             LIMIT 1'
        );
        $stmtPrev->execute([
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
            'item_id'    => $itemId,
        ]);
        $prevRaw = $stmtPrev->fetchColumn();
        $precioAnterior = $prevRaw !== false ? (float) $prevRaw : null;
        $precioNuevoFloat = (float) $precioPactado;

        $sql = "INSERT INTO tercero_item_precios (
                    empresa_id, tercero_id, item_id, precio_pactado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :tercero_id, :item_id, :precio_pactado, :created_by, :updated_by
                ) ON DUPLICATE KEY UPDATE
                    precio_pactado = VALUES(precio_pactado),
                    updated_by = VALUES(updated_by)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'     => $empresaId,
            'tercero_id'     => $terceroId,
            'item_id'        => $itemId,
            'precio_pactado' => $precioPactado,
            'created_by'     => $usuarioId,
            'updated_by'     => $usuarioId,
        ]);

        if ($precioAnterior === null || abs($precioAnterior - $precioNuevoFloat) > 0.00001) {
            $stmtHist = $this->pdo->prepare(
                "INSERT INTO precios_historial (
                    empresa_id, origen, lista_precio_id, tercero_id, item_id,
                    cantidad_minima, precio_anterior, precio_nuevo, created_by
                 ) VALUES (
                    :empresa_id, 'CLIENTE', NULL, :tercero_id, :item_id,
                    1.0000, :precio_anterior, :precio_nuevo, :created_by
                 )"
            );
            $stmtHist->execute([
                'empresa_id'      => $empresaId,
                'tercero_id'      => $terceroId,
                'item_id'         => $itemId,
                'precio_anterior' => $precioAnterior !== null ? number_format($precioAnterior, 4, '.', '') : null,
                'precio_nuevo'    => $precioPactado,
                'created_by'      => $usuarioId,
            ]);
        }
    }

    public function eliminar(int $empresaId, int $terceroId, int $itemId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM tercero_item_precios
             WHERE empresa_id = :empresa_id
               AND tercero_id = :tercero_id
               AND item_id = :item_id"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
            'item_id'    => $itemId,
        ]);
    }
}
