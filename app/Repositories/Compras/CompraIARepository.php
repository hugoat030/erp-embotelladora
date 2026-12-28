<?php

declare(strict_types=1);

namespace App\Repositories\Compras;

use App\Repositories\BaseRepository;
use PDO;

/**
 * Consultas estrictamente de solo lectura para cruzar sugerencias de IA
 * contra proveedores activos e ítems comprables de la empresa.
 */
class CompraIARepository extends BaseRepository
{
    /**
     * @return array<int, array{
     *     id: int,
     *     numero_documento: string,
     *     nombre_completo: string,
     *     nombre_comercial: string
     * }>
     */
    public function listarProveedoresActivos(int $empresaId, int $limit = 300): array
    {
        $limiteSeguro = max(1, min(500, $limit));
        $sql = "SELECT
                    t.id,
                    COALESCE(t.numero_documento, '') AS numero_documento,
                    t.nombre_completo,
                    COALESCE(t.nombre_comercial, '') AS nombre_comercial
                FROM terceros t
                INNER JOIN tercero_roles tr
                    ON tr.tercero_id = t.id
                   AND tr.empresa_id = :empresa_id_rol
                   AND tr.rol = 'PROVEEDOR'
                   AND tr.estado = 'ACTIVO'
                WHERE t.empresa_id = :empresa_id
                  AND t.estado = 'ACTIVO'
                  AND t.deleted_at IS NULL
                ORDER BY t.nombre_completo ASC, t.id ASC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':empresa_id_rol', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':empresa_id', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'id'               => (int) $r['id'],
                'numero_documento' => (string) $r['numero_documento'],
                'nombre_completo'  => (string) $r['nombre_completo'],
                'nombre_comercial' => (string) $r['nombre_comercial'],
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     sku: string,
     *     nombre: string,
     *     unidad_base_id: int,
     *     unidad_abrev: string,
     *     unidad_nombre: string,
     *     controla_lote: bool,
     *     costo_referencial: float
     * }>
     */
    public function listarItemsComprablesActivos(int $empresaId, int $limit = 300): array
    {
        $limiteSeguro = max(1, min(500, $limit));
        $sql = "SELECT
                    i.id,
                    i.sku,
                    i.nombre,
                    i.unidad_base_id,
                    i.controla_lote,
                    COALESCE(i.costo_referencial, 0) AS costo_referencial,
                    u.abreviatura AS unidad_abrev,
                    u.nombre AS unidad_nombre
                FROM items i
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                WHERE i.empresa_id = :empresa_id
                  AND i.estado = 'ACTIVO'
                  AND i.es_comprable = 1
                  AND i.deleted_at IS NULL
                ORDER BY i.sku ASC, i.nombre ASC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':empresa_id', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'id'                => (int) $r['id'],
                'sku'               => (string) $r['sku'],
                'nombre'            => (string) $r['nombre'],
                'unidad_base_id'    => (int) $r['unidad_base_id'],
                'unidad_abrev'      => (string) $r['unidad_abrev'],
                'unidad_nombre'     => (string) $r['unidad_nombre'],
                'controla_lote'     => (bool) $r['controla_lote'],
                'costo_referencial' => (float) $r['costo_referencial'],
            ];
        }

        return $result;
    }
}
