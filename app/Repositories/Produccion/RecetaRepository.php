<?php

declare(strict_types=1);

namespace App\Repositories\Produccion;

use App\Repositories\BaseRepository;
use PDO;

class RecetaRepository extends BaseRepository
{
    /**
     * @param array{q?: string, item_id?: int, estado?: string, solo_vigente?: bool} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activas: int, vigentes: int, sin_insumos: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['r.empresa_id = :empresa_id', 'r.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(r.codigo LIKE :q_cod OR r.nombre LIKE :q_nom OR i.sku LIKE :q_sku OR i.nombre LIKE :q_item)';
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_sku'] = $like;
            $params['q_item'] = $like;
        }

        $itemId = (int) ($filtros['item_id'] ?? 0);
        if ($itemId > 0) {
            $where[] = 'r.item_id = :item_id';
            $params['item_id'] = $itemId;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'r.estado = :estado';
            $params['estado'] = $estado;
        }

        if (!empty($filtros['solo_vigente'])) {
            $where[] = 'r.es_vigente = 1';
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM recetas r
             INNER JOIN items i ON i.id = r.item_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    r.id,
                    r.codigo,
                    r.nombre,
                    r.item_id,
                    r.version,
                    r.es_vigente,
                    r.rendimiento_cantidad,
                    r.rendimiento_unidad_id,
                    r.rendimiento_item_unidad_id,
                    r.rendimiento_cantidad_base,
                    r.tiempo_estimado_minutos,
                    r.tiempo_estimado_base,
                    r.receta_origen_id,
                    r.descripcion,
                    r.estado,
                    r.created_at,
                    r.updated_at,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.tipo_item AS item_tipo,
                    u_rend.abreviatura AS rendimiento_unidad_abrev,
                    u_base.abreviatura AS item_unidad_base_abrev,
                    (SELECT COUNT(*) FROM receta_items ri WHERE ri.receta_id = r.id) AS insumos_count,
                    (SELECT COUNT(*) FROM receta_items ri WHERE ri.receta_id = r.id AND ri.es_envase_retornable = 1) AS envases_count,
                    (SELECT COUNT(*) FROM recetas rc WHERE rc.empresa_id = r.empresa_id AND rc.receta_origen_id = r.id AND rc.deleted_at IS NULL) AS clones_count
                FROM recetas r
                INNER JOIN items i ON i.id = r.item_id
                INNER JOIN unidades_medida u_rend ON u_rend.id = r.rendimiento_unidad_id
                INNER JOIN unidades_medida u_base ON u_base.id = i.unidad_base_id
                WHERE {$whereSql}
                ORDER BY COALESCE(r.updated_at, r.created_at) DESC, r.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN r.estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activas,
                SUM(CASE WHEN r.estado = 'ACTIVO' AND r.es_vigente = 1 THEN 1 ELSE 0 END) AS vigentes,
                SUM(CASE WHEN (SELECT COUNT(*) FROM receta_items ri WHERE ri.receta_id = r.id) = 0 THEN 1 ELSE 0 END) AS sin_insumos
             FROM recetas r
             WHERE r.empresa_id = :empresa_id AND r.deleted_at IS NULL"
        );
        $stmtRes->execute(['empresa_id' => $empresaId]);
        $res = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $rows,
            'meta'    => $meta,
            'resumen' => [
                'total'       => (int) ($res['total'] ?? 0),
                'activas'     => (int) ($res['activas'] ?? 0),
                'vigentes'    => (int) ($res['vigentes'] ?? 0),
                'sin_insumos' => (int) ($res['sin_insumos'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT
                    r.*,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.tipo_item AS item_tipo,
                    i.unidad_base_id AS item_unidad_base_id,
                    i.controla_lote AS item_controla_lote,
                    u_rend.nombre AS rendimiento_unidad_nombre,
                    u_rend.abreviatura AS rendimiento_unidad_abrev,
                    u_base.nombre AS item_unidad_base_nombre,
                    u_base.abreviatura AS item_unidad_base_abrev,
                    orig.codigo AS receta_origen_codigo,
                    orig.version AS receta_origen_version
                FROM recetas r
                INNER JOIN items i ON i.id = r.item_id
                INNER JOIN unidades_medida u_rend ON u_rend.id = r.rendimiento_unidad_id
                INNER JOIN unidades_medida u_base ON u_base.id = i.unidad_base_id
                LEFT JOIN recetas orig ON orig.id = r.receta_origen_id AND orig.deleted_at IS NULL
                WHERE r.id = :id
                  AND r.empresa_id = :empresa_id
                  AND r.deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarItems(int $recetaId, int $empresaId): array
    {
        $sql = 'SELECT
                    ri.*,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.tipo_item AS item_tipo,
                    i.unidad_base_id AS item_unidad_base_id,
                    i.controla_stock AS item_controla_stock,
                    i.controla_lote AS item_controla_lote,
                    i.es_envase_retornable AS item_es_envase_retornable,
                    i.costo_referencial AS item_costo_referencial,
                    u.codigo AS unidad_codigo,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    u_base.abreviatura AS unidad_base_abrev,
                    iu.etiqueta AS presentacion_etiqueta
                FROM receta_items ri
                INNER JOIN items i ON i.id = ri.item_id
                INNER JOIN unidades_medida u ON u.id = ri.unidad_id
                INNER JOIN unidades_medida u_base ON u_base.id = i.unidad_base_id
                LEFT JOIN item_unidades iu ON iu.id = ri.item_unidad_id
                WHERE ri.receta_id = :receta_id
                  AND ri.empresa_id = :empresa_id
                ORDER BY ri.orden ASC, ri.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['receta_id' => $recetaId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(int $empresaId, string $q = '', int $limit = 20, bool $soloVigentes = false): array
    {
        $limiteSeguro = max(1, min(50, $limit));
        $where = ["r.empresa_id = :empresa_id", "r.deleted_at IS NULL", "r.estado = 'ACTIVO'"];
        $params = ['empresa_id' => $empresaId];

        if ($soloVigentes) {
            $where[] = 'r.es_vigente = 1';
        }

        $qTrim = trim($q);
        if ($qTrim !== '') {
            $where[] = '(r.codigo LIKE :q1 OR r.nombre LIKE :q2 OR i.sku LIKE :q3 OR i.nombre LIKE :q4)';
            $like = '%' . $qTrim . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT
                    r.id,
                    r.codigo,
                    r.nombre,
                    r.item_id,
                    r.version,
                    r.es_vigente,
                    r.rendimiento_cantidad,
                    r.rendimiento_cantidad_base,
                    r.tiempo_estimado_minutos,
                    r.tiempo_estimado_base,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.controla_lote AS item_controla_lote,
                    u_rend.abreviatura AS rendimiento_unidad_abrev,
                    u_base.abreviatura AS item_unidad_base_abrev,
                    (SELECT COUNT(*) FROM receta_items ri WHERE ri.receta_id = r.id) AS insumos_count
                FROM recetas r
                INNER JOIN items i ON i.id = r.item_id
                INNER JOIN unidades_medida u_rend ON u_rend.id = r.rendimiento_unidad_id
                INNER JOIN unidades_medida u_base ON u_base.id = i.unidad_base_id
                WHERE {$whereSql}
                ORDER BY r.es_vigente DESC, i.nombre ASC, r.version DESC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM recetas WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL';
        $params = ['empresa_id' => $empresaId, 'codigo' => $codigo];
        if ($excluirId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function obtenerSiguienteVersion(int $empresaId, int $itemId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(version), 0) + 1 FROM recetas WHERE empresa_id = :empresa_id AND item_id = :item_id AND deleted_at IS NULL'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'item_id' => $itemId]);

        return max(1, (int) $stmt->fetchColumn());
    }

    /**
     * @return array{clones: int, total: int}
     */
    public function contarReferencias(int $recetaId, int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM recetas WHERE empresa_id = :empresa_id AND receta_origen_id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'id' => $recetaId]);
        $clones = (int) $stmt->fetchColumn();

        $stmtOp = $this->pdo->prepare(
            'SELECT COUNT(*) FROM ordenes_produccion WHERE empresa_id = :empresa_id AND receta_id = :id AND deleted_at IS NULL'
        );
        $stmtOp->execute(['empresa_id' => $empresaId, 'id' => $recetaId]);
        $ordenes = (int) $stmtOp->fetchColumn();

        return [
            'clones'  => $clones,
            'ordenes' => $ordenes,
            'total'   => $clones + $ordenes,
        ];
    }

    public function desmarcarVigentePorItem(int $empresaId, int $itemId, ?int $excluirId = null): void
    {
        $sql = 'UPDATE recetas SET es_vigente = 0 WHERE empresa_id = :empresa_id AND item_id = :item_id AND deleted_at IS NULL';
        $params = ['empresa_id' => $empresaId, 'item_id' => $itemId];
        if ($excluirId !== null) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = 'INSERT INTO recetas (
                    empresa_id, item_id, codigo, nombre, version, es_vigente,
                    rendimiento_cantidad, rendimiento_unidad_id, rendimiento_item_unidad_id,
                    rendimiento_cantidad_base, tiempo_estimado_minutos, tiempo_estimado_base,
                    receta_origen_id, descripcion, estado,
                    created_by, updated_by
                ) VALUES (
                    :empresa_id, :item_id, :codigo, :nombre, :version, :es_vigente,
                    :rendimiento_cantidad, :rendimiento_unidad_id, :rendimiento_item_unidad_id,
                    :rendimiento_cantidad_base, :tiempo_estimado_minutos, :tiempo_estimado_base,
                    :receta_origen_id, :descripcion, :estado,
                    :created_by, :updated_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'                 => $data['empresa_id'],
            'item_id'                    => $data['item_id'],
            'codigo'                     => $data['codigo'],
            'nombre'                     => $data['nombre'],
            'version'                    => $data['version'],
            'es_vigente'                 => !empty($data['es_vigente']) ? 1 : 0,
            'rendimiento_cantidad'       => $data['rendimiento_cantidad'],
            'rendimiento_unidad_id'      => $data['rendimiento_unidad_id'],
            'rendimiento_item_unidad_id' => $data['rendimiento_item_unidad_id'],
            'rendimiento_cantidad_base'  => $data['rendimiento_cantidad_base'],
            'tiempo_estimado_minutos'    => $data['tiempo_estimado_minutos'] ?? null,
            'tiempo_estimado_base'       => $data['tiempo_estimado_base'] ?? 'LOTE',
            'receta_origen_id'           => $data['receta_origen_id'] ?? null,
            'descripcion'                => $data['descripcion'],
            'estado'                     => $data['estado'] ?? 'ACTIVO',
            'created_by'                 => $data['created_by'],
            'updated_by'                 => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE recetas
                SET item_id = :item_id,
                    codigo = :codigo,
                    nombre = :nombre,
                    es_vigente = :es_vigente,
                    rendimiento_cantidad = :rendimiento_cantidad,
                    rendimiento_unidad_id = :rendimiento_unidad_id,
                    rendimiento_item_unidad_id = :rendimiento_item_unidad_id,
                    rendimiento_cantidad_base = :rendimiento_cantidad_base,
                    tiempo_estimado_minutos = :tiempo_estimado_minutos,
                    tiempo_estimado_base = :tiempo_estimado_base,
                    descripcion = :descripcion,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'item_id'                    => $data['item_id'],
            'codigo'                     => $data['codigo'],
            'nombre'                     => $data['nombre'],
            'es_vigente'                 => !empty($data['es_vigente']) ? 1 : 0,
            'rendimiento_cantidad'       => $data['rendimiento_cantidad'],
            'rendimiento_unidad_id'      => $data['rendimiento_unidad_id'],
            'rendimiento_item_unidad_id' => $data['rendimiento_item_unidad_id'],
            'rendimiento_cantidad_base'  => $data['rendimiento_cantidad_base'],
            'tiempo_estimado_minutos'    => $data['tiempo_estimado_minutos'] ?? null,
            'tiempo_estimado_base'       => $data['tiempo_estimado_base'] ?? 'LOTE',
            'descripcion'                => $data['descripcion'],
            'updated_by'                 => $data['updated_by'],
            'id'                         => $id,
            'empresa_id'                 => $empresaId,
        ]);
    }

    /**
     * Reemplaza atómicamente los insumos de la receta (debe ejecutarse dentro de transacción).
     *
     * @param array<int, array<string, mixed>> $lineas
     */
    public function sincronizarItems(int $recetaId, int $empresaId, array $lineas): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM receta_items WHERE receta_id = :receta_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['receta_id' => $recetaId, 'empresa_id' => $empresaId]);

        $stmtIns = $this->pdo->prepare(
            'INSERT INTO receta_items (
                empresa_id, receta_id, item_id, unidad_id, item_unidad_id,
                factor_conversion, cantidad_requerida, cantidad_base,
                porcentaje_merma, es_envase_retornable, orden, notas
             ) VALUES (
                :empresa_id, :receta_id, :item_id, :unidad_id, :item_unidad_id,
                :factor_conversion, :cantidad_requerida, :cantidad_base,
                :porcentaje_merma, :es_envase_retornable, :orden, :notas
             )'
        );

        foreach (array_values($lineas) as $idx => $ln) {
            $stmtIns->execute([
                'empresa_id'           => $empresaId,
                'receta_id'            => $recetaId,
                'item_id'              => $ln['item_id'],
                'unidad_id'            => $ln['unidad_id'],
                'item_unidad_id'       => $ln['item_unidad_id'],
                'factor_conversion'    => number_format((float) $ln['factor_conversion'], 4, '.', ''),
                'cantidad_requerida'   => number_format((float) $ln['cantidad_requerida'], 4, '.', ''),
                'cantidad_base'        => number_format((float) $ln['cantidad_base'], 4, '.', ''),
                'porcentaje_merma'     => number_format((float) $ln['porcentaje_merma'], 2, '.', ''),
                'es_envase_retornable' => !empty($ln['es_envase_retornable']) ? 1 : 0,
                'orden'                => $idx + 1,
                'notas'                => $ln['notas'] !== '' ? $ln['notas'] : null,
            ]);
        }
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, bool $esVigente, int $updatedBy): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE recetas SET estado = :estado, es_vigente = :es_vigente, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'estado'     => $estado,
            'es_vigente' => $esVigente ? 1 : 0,
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $updatedBy): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE recetas
             SET codigo = :codigo_archivado, es_vigente = 0, estado = 'INACTIVO', deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo_archivado' => $codigoArchivado,
            'updated_by'       => $updatedBy,
            'id'               => $id,
            'empresa_id'       => $empresaId,
        ]);
    }

    /**
     * Consulta saldos consolidados de `stock_almacen` en una sola consulta (sin N+1).
     *
     * @param array<int, int> $itemIds
     * @param array<int, int> $almacenesPermitidosIds
     * @return array<int, array{stock: float, valor_total: float}>
     */
    public function obtenerStockBatchParaSimulacion(
        int $empresaId,
        array $itemIds,
        array $almacenesPermitidosIds,
        int $almacenId = 0
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $v): bool => $v > 0)));
        if (empty($ids) || empty($almacenesPermitidosIds)) {
            return [];
        }

        $almacenesIds = $almacenId > 0 && in_array($almacenId, $almacenesPermitidosIds, true)
            ? [$almacenId]
            : $almacenesPermitidosIds;

        $itemPhs = [];
        $params = ['empresa_id' => $empresaId];
        foreach ($ids as $i => $id) {
            $k = 'it_' . $i;
            $itemPhs[] = ':' . $k;
            $params[$k] = $id;
        }

        $almPhs = [];
        foreach (array_values($almacenesIds) as $i => $aid) {
            $k = 'alm_' . $i;
            $almPhs[] = ':' . $k;
            $params[$k] = (int) $aid;
        }

        $sql = sprintf(
            'SELECT
                item_id,
                SUM(stock_actual) AS stock_total,
                SUM(stock_actual * costo_promedio) AS valor_total
             FROM stock_almacen
             WHERE empresa_id = :empresa_id
               AND item_id IN (%s)
               AND almacen_id IN (%s)
             GROUP BY item_id',
            implode(', ', $itemPhs),
            implode(', ', $almPhs)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[(int) $row['item_id']] = [
                'stock'       => (float) $row['stock_total'],
                'valor_total' => (float) $row['valor_total'],
            ];
        }

        return $mapa;
    }

    /**
     * Consulta saldos de envases vacíos disponibles en una sola consulta (sin N+1).
     *
     * @param array<int, int> $itemIds
     * @param array<int, int> $almacenesPermitidosIds
     * @return array<int, array{vacios_disponibles: float, llenos: float, vacios_por_lavar: float}>
     */
    public function obtenerEnvasesBatchParaSimulacion(
        int $empresaId,
        array $itemIds,
        array $almacenesPermitidosIds,
        int $almacenId = 0
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $v): bool => $v > 0)));
        if (empty($ids) || empty($almacenesPermitidosIds)) {
            return [];
        }

        $almacenesIds = $almacenId > 0 && in_array($almacenId, $almacenesPermitidosIds, true)
            ? [$almacenId]
            : $almacenesPermitidosIds;

        $itemPhs = [];
        $params = ['empresa_id' => $empresaId];
        foreach ($ids as $i => $id) {
            $k = 'eit_' . $i;
            $itemPhs[] = ':' . $k;
            $params[$k] = $id;
        }

        $almPhs = [];
        foreach (array_values($almacenesIds) as $i => $aid) {
            $k = 'ealm_' . $i;
            $almPhs[] = ':' . $k;
            $params[$k] = (int) $aid;
        }

        $sql = sprintf(
            'SELECT
                item_id,
                SUM(cantidad_vacios_disponibles) AS vacios_disponibles,
                SUM(cantidad_llenos) AS llenos,
                SUM(cantidad_vacios_por_lavar) AS vacios_por_lavar
             FROM envases_retornables_saldos
             WHERE empresa_id = :empresa_id
               AND item_id IN (%s)
               AND almacen_id IN (%s)
             GROUP BY item_id',
            implode(', ', $itemPhs),
            implode(', ', $almPhs)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[(int) $row['item_id']] = [
                'vacios_disponibles' => (float) $row['vacios_disponibles'],
                'llenos'             => (float) $row['llenos'],
                'vacios_por_lavar'   => (float) $row['vacios_por_lavar'],
            ];
        }

        return $mapa;
    }
}
