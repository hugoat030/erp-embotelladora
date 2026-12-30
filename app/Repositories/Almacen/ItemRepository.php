<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class ItemRepository extends BaseRepository
{
    /**
     * Lista ítems paginados con categoría, unidad base, stock consolidado y conteo de referencias (sin N+1).
     *
     * @param array{q?: string, tipo_item?: string, categoria_id?: int, comportamiento?: string, estado?: string, solo_retornables?: bool} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, retornables: int, materia_prima: int, producto_terminado: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['i.empresa_id = :empresa_id', 'i.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(i.sku LIKE :q_sku
                OR i.nombre LIKE :q_nom
                OR COALESCE(i.codigo_barras, '') LIKE :q_bar
                OR COALESCE(c.nombre, '') LIKE :q_cat)";
            $like = '%' . $q . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_bar'] = $like;
            $params['q_cat'] = $like;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_item'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'i.tipo_item = :tipo_item';
            $params['tipo_item'] = $tipo;
        }

        $catId = (int) ($filtros['categoria_id'] ?? 0);
        if ($catId > 0) {
            $where[] = 'i.categoria_id = :categoria_id';
            $params['categoria_id'] = $catId;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'i.estado = :estado';
            $params['estado'] = $estado;
        }

        if (!empty($filtros['solo_retornables'])) {
            $where[] = 'i.es_envase_retornable = 1';
        }

        $comportamiento = strtoupper(trim((string) ($filtros['comportamiento'] ?? '')));
        $colComportamiento = match ($comportamiento) {
            'VENDIBLE'       => 'i.es_vendible',
            'COMPRABLE'      => 'i.es_comprable',
            'PRODUCIDO'      => 'i.es_producido',
            'CONTROLA_STOCK' => 'i.controla_stock',
            'RETORNABLE'     => 'i.es_envase_retornable',
            default          => null,
        };
        if ($colComportamiento !== null) {
            $where[] = $colComportamiento . ' = 1';
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM items i
             LEFT JOIN item_categorias c ON c.id = i.categoria_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    i.*,
                    u.codigo AS unidad_codigo,
                    u.abreviatura AS unidad_abrev,
                    u.nombre AS unidad_nombre,
                    c.codigo AS categoria_codigo,
                    c.nombre AS categoria_nombre,
                    COALESCE(st.stock_total, 0) AS stock_total,
                    COALESCE(conv.total_conv, 0) AS conversiones_count,
                    COALESCE(conv_p.total_conv_prov, 0) AS conversiones_proveedor_count,
                    COALESCE(km.total_movs, 0) AS movimientos_count,
                    COALESCE(env_m.total_env_movs, 0) AS envases_movs_count,
                    COALESCE(cmp_d.total_cmp_det, 0) AS compras_det_count
                FROM items i
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
                LEFT JOIN (
                    SELECT item_id, SUM(stock_actual) AS stock_total
                    FROM stock_almacen
                    WHERE empresa_id = :emp_st
                    GROUP BY item_id
                ) st ON st.item_id = i.id
                LEFT JOIN (
                    SELECT item_id, COUNT(*) AS total_conv
                    FROM item_unidades
                    WHERE empresa_id = :emp_conv AND estado = 'ACTIVO'
                    GROUP BY item_id
                ) conv ON conv.item_id = i.id
                LEFT JOIN (
                    SELECT item_id, COUNT(*) AS total_conv_prov
                    FROM item_proveedor_unidades
                    WHERE empresa_id = :emp_conv_p AND estado = 'ACTIVO'
                    GROUP BY item_id
                ) conv_p ON conv_p.item_id = i.id
                LEFT JOIN (
                    SELECT item_id, COUNT(*) AS total_movs
                    FROM kardex_movimientos
                    WHERE empresa_id = :emp_km
                    GROUP BY item_id
                ) km ON km.item_id = i.id
                LEFT JOIN (
                    SELECT item_id, COUNT(*) AS total_env_movs
                    FROM envases_retornables_movimientos
                    WHERE empresa_id = :emp_env
                    GROUP BY item_id
                ) env_m ON env_m.item_id = i.id
                LEFT JOIN (
                    SELECT cd.item_id, COUNT(*) AS total_cmp_det
                    FROM compra_detalles cd
                    INNER JOIN compras cmp ON cmp.id = cd.compra_id AND cmp.deleted_at IS NULL
                    WHERE cd.empresa_id = :emp_cmp
                    GROUP BY cd.item_id
                ) cmp_d ON cmp_d.item_id = i.id
                WHERE {$whereSql}
                ORDER BY COALESCE(i.updated_at, i.created_at) DESC, i.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':emp_st', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_conv', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_conv_p', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_km', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_env', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_cmp', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'ACTIVO' AND es_envase_retornable = 1 THEN 1 ELSE 0 END) AS retornables,
                SUM(CASE WHEN estado = 'ACTIVO' AND tipo_item = 'MATERIA_PRIMA' THEN 1 ELSE 0 END) AS materia_prima,
                SUM(CASE WHEN estado = 'ACTIVO' AND tipo_item = 'PRODUCTO_TERMINADO' THEN 1 ELSE 0 END) AS producto_terminado
             FROM items
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL"
        );
        $stmtRes->execute(['empresa_id' => $empresaId]);
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total'              => (int) ($r['total'] ?? 0),
                'activos'            => (int) ($r['activos'] ?? 0),
                'retornables'        => (int) ($r['retornables'] ?? 0),
                'materia_prima'      => (int) ($r['materia_prima'] ?? 0),
                'producto_terminado' => (int) ($r['producto_terminado'] ?? 0),
            ],
        ];
    }

    /**
     * Búsqueda acotada (LIMIT 20) para `createRemoteSelect` (Tom Select remoto) en Kardex, Stock y Envases.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(
        int $empresaId,
        string $q = '',
        int $limit = 20,
        bool $soloControlaStock = false,
        bool $soloRetornables = false,
        bool $soloComprables = false,
        bool $soloVendibles = false
    ): array {
        $limiteSeguro = max(1, min(50, $limit));
        $where = [
            'i.empresa_id = :empresa_id',
            "i.estado = 'ACTIVO'",
            'i.deleted_at IS NULL',
        ];
        $params = ['empresa_id' => $empresaId];

        if ($soloControlaStock) {
            $where[] = 'i.controla_stock = 1';
        }
        if ($soloRetornables) {
            $where[] = 'i.es_envase_retornable = 1';
        }
        if ($soloComprables) {
            $where[] = 'i.es_comprable = 1';
        }
        if ($soloVendibles) {
            $where[] = 'i.es_vendible = 1';
        }

        $busq = trim($q);
        if ($busq !== '') {
            $where[] = "(i.sku LIKE :q_sku OR i.nombre LIKE :q_nom OR COALESCE(i.codigo_barras, '') LIKE :q_bar)";
            $like = '%' . $busq . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_bar'] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT
                    i.id,
                    i.sku,
                    i.nombre,
                    i.tipo_item,
                    i.unidad_base_id,
                    i.controla_lote,
                    i.controla_stock,
                    i.es_envase_retornable,
                    i.costo_referencial,
                    i.precio_referencial,
                    i.peso_unitario_kg,
                    u.codigo AS unidad_codigo,
                    u.abreviatura AS unidad_abrev,
                    u.nombre AS unidad_nombre,
                    u.permite_decimales,
                    COALESCE(st.stock_total, 0) AS stock_total
                FROM items i
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                LEFT JOIN (
                    SELECT item_id, SUM(stock_actual) AS stock_total
                    FROM stock_almacen
                    WHERE empresa_id = :st_empresa_id
                    GROUP BY item_id
                ) st ON st.item_id = i.id
                WHERE {$whereSql}
                ORDER BY i.sku ASC, i.nombre ASC
                LIMIT :limit";

        $params['st_empresa_id'] = $empresaId;
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT
                    i.*,
                    u.codigo AS unidad_codigo,
                    u.abreviatura AS unidad_abrev,
                    u.nombre AS unidad_nombre,
                    u.permite_decimales,
                    c.nombre AS categoria_nombre
                FROM items i
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
                WHERE i.id = :id
                  AND i.empresa_id = :empresa_id
                  AND i.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Obtiene las conversiones de unidades configuradas para un ítem.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarConversiones(int $itemId, int $empresaId): array
    {
        $sql = "SELECT
                    iu.id,
                    iu.unidad_id,
                    iu.etiqueta,
                    iu.factor_conversion,
                    iu.es_factor_variable,
                    iu.codigo_barras,
                    iu.es_compra,
                    iu.es_venta,
                    iu.estado,
                    u.codigo AS unidad_codigo,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    u.permite_decimales
                FROM item_unidades iu
                INNER JOIN unidades_medida u ON u.id = iu.unidad_id
                WHERE iu.item_id = :item_id
                  AND iu.empresa_id = :empresa_id
                  AND u.deleted_at IS NULL
                ORDER BY u.nombre ASC, iu.factor_conversion ASC, iu.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['item_id' => $itemId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca una conversión activa específica por su ID en `item_unidades`.
     *
     * @return array<string, mixed>|null
     */
    public function buscarConversionPorId(int $itemUnidadId, int $itemId, int $empresaId): ?array
    {
        $sql = "SELECT
                    iu.id,
                    iu.unidad_id,
                    iu.etiqueta,
                    iu.factor_conversion,
                    iu.estado
                FROM item_unidades iu
                INNER JOIN unidades_medida u ON u.id = iu.unidad_id
                WHERE iu.id = :id
                  AND iu.item_id = :item_id
                  AND iu.empresa_id = :empresa_id
                  AND iu.estado = 'ACTIVO'
                  AND u.estado = 'ACTIVO'
                  AND u.deleted_at IS NULL
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id'         => $itemUnidadId,
            'item_id'    => $itemId,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Obtiene conversiones activas para múltiples ítems en una sola consulta (evita N+1).
     *
     * @param array<int, int> $itemIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function listarConversionesBatch(array $itemIds, int $empresaId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $phs = [];
        $params = ['empresa_id' => $empresaId];
        foreach ($ids as $idx => $id) {
            $k = 'it_' . $idx;
            $phs[] = ':' . $k;
            $params[$k] = $id;
        }

        $sql = sprintf(
            "SELECT
                iu.id,
                iu.item_id,
                iu.unidad_id,
                iu.etiqueta,
                iu.factor_conversion,
                iu.es_factor_variable,
                u.codigo AS unidad_codigo,
                u.nombre AS unidad_nombre,
                u.abreviatura AS unidad_abrev
             FROM item_unidades iu
             INNER JOIN unidades_medida u ON u.id = iu.unidad_id
             WHERE iu.empresa_id = :empresa_id
               AND iu.estado = 'ACTIVO'
               AND u.estado = 'ACTIVO'
               AND u.deleted_at IS NULL
               AND iu.item_id IN (%s)
             ORDER BY u.nombre ASC, iu.factor_conversion ASC, iu.id ASC",
            implode(', ', $phs)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $agrupado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $agrupado[(int) $row['item_id']][] = $row;
        }

        return $agrupado;
    }

    /**
     * Obtiene las conversiones específicas por proveedor configuradas para un ítem.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarConversionesProveedor(int $itemId, int $empresaId): array
    {
        $sql = "SELECT
                    ipu.id,
                    ipu.tercero_id,
                    ipu.unidad_id,
                    ipu.factor_conversion,
                    ipu.es_factor_variable,
                    ipu.costo_referencial,
                    ipu.codigo_proveedor,
                    ipu.observaciones,
                    ipu.estado,
                    t.nombre_completo AS tercero_nombre,
                    t.tipo_documento AS tercero_tipo_doc,
                    t.numero_documento AS tercero_documento,
                    u.codigo AS unidad_codigo,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    u.permite_decimales
                FROM item_proveedor_unidades ipu
                INNER JOIN terceros t ON t.id = ipu.tercero_id
                INNER JOIN unidades_medida u ON u.id = ipu.unidad_id
                WHERE ipu.item_id = :item_id
                  AND ipu.empresa_id = :empresa_id
                  AND t.deleted_at IS NULL
                  AND u.deleted_at IS NULL
                ORDER BY t.nombre_completo ASC, ipu.factor_conversion ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['item_id' => $itemId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene conversiones activas por proveedor para múltiples ítems en una sola consulta (evita N+1).
     *
     * @param array<int, int> $itemIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function listarConversionesProveedorBatch(array $itemIds, int $empresaId, ?int $terceroId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $phs = [];
        $params = ['empresa_id' => $empresaId];
        foreach ($ids as $idx => $id) {
            $k = 'itp_' . $idx;
            $phs[] = ':' . $k;
            $params[$k] = $id;
        }

        $terceroFilter = '';
        if ($terceroId !== null && $terceroId > 0) {
            $terceroFilter = ' AND ipu.tercero_id = :tercero_id';
            $params['tercero_id'] = $terceroId;
        }

        $sql = sprintf(
            "SELECT
                ipu.item_id,
                ipu.tercero_id,
                ipu.unidad_id,
                ipu.factor_conversion,
                ipu.es_factor_variable,
                ipu.costo_referencial,
                ipu.codigo_proveedor,
                t.nombre_completo AS tercero_nombre,
                u.codigo AS unidad_codigo,
                u.nombre AS unidad_nombre,
                u.abreviatura AS unidad_abrev
             FROM item_proveedor_unidades ipu
             INNER JOIN terceros t ON t.id = ipu.tercero_id
             INNER JOIN unidades_medida u ON u.id = ipu.unidad_id
             WHERE ipu.empresa_id = :empresa_id
               AND ipu.estado = 'ACTIVO'
               AND t.estado = 'ACTIVO'
               AND t.deleted_at IS NULL
               AND u.estado = 'ACTIVO'
               AND u.deleted_at IS NULL
               AND ipu.item_id IN (%s)%s
             ORDER BY ipu.factor_conversion ASC, u.nombre ASC",
            implode(', ', $phs),
            $terceroFilter
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $agrupado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $agrupado[(int) $row['item_id']][] = $row;
        }

        return $agrupado;
    }

    /**
     * Busca una conversión activa específica de proveedor para un ítem y unidad.
     *
     * @return array<string, mixed>|null
     */
    public function buscarConversionProveedorActiva(int $itemId, int $terceroId, int $unidadId, int $empresaId): ?array
    {
        $sql = "SELECT ipu.id, ipu.factor_conversion, ipu.es_factor_variable, ipu.costo_referencial
                FROM item_proveedor_unidades ipu
                INNER JOIN terceros t ON t.id = ipu.tercero_id
                INNER JOIN unidades_medida u ON u.id = ipu.unidad_id
                WHERE ipu.empresa_id = :empresa_id
                  AND ipu.item_id = :item_id
                  AND ipu.tercero_id = :tercero_id
                  AND ipu.unidad_id = :unidad_id
                  AND ipu.estado = 'ACTIVO'
                  AND t.deleted_at IS NULL
                  AND u.deleted_at IS NULL
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id' => $empresaId,
            'item_id'    => $itemId,
            'tercero_id' => $terceroId,
            'unidad_id'  => $unidadId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Reemplaza atómicamente las conversiones de un ítem dentro de la transacción activa.
     *
     * @param array<int, array{unidad_id: int, factor_conversion: string, es_factor_variable: bool, codigo_barras: ?string, es_compra: bool, es_venta: bool}> $conversiones
     */
    public function sincronizarConversiones(int $itemId, int $empresaId, array $conversiones, int $actorId): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM item_unidades WHERE item_id = :item_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['item_id' => $itemId, 'empresa_id' => $empresaId]);

        if (empty($conversiones)) {
            return;
        }

        $stmtIns = $this->pdo->prepare(
            "INSERT INTO item_unidades (
                empresa_id, item_id, unidad_id, etiqueta, factor_conversion, es_factor_variable, codigo_barras, es_compra, es_venta,
                estado, created_by, updated_by
            ) VALUES (
                :empresa_id, :item_id, :unidad_id, :etiqueta, :factor_conversion, :es_factor_variable, :codigo_barras, :es_compra, :es_venta,
                'ACTIVO', :created_by, :updated_by
            )"
        );

        foreach ($conversiones as $conv) {
            $stmtIns->execute([
                'empresa_id'         => $empresaId,
                'item_id'            => $itemId,
                'unidad_id'          => $conv['unidad_id'],
                'etiqueta'           => $conv['etiqueta'] ?? null,
                'factor_conversion'  => $conv['factor_conversion'],
                'es_factor_variable' => !empty($conv['es_factor_variable']) ? 1 : 0,
                'codigo_barras'      => $conv['codigo_barras'],
                'es_compra'          => $conv['es_compra'] ? 1 : 0,
                'es_venta'           => $conv['es_venta'] ? 1 : 0,
                'created_by'         => $actorId,
                'updated_by'         => $actorId,
            ]);
        }
    }

    /**
     * Reemplaza atómicamente las conversiones específicas por proveedor dentro de la transacción activa.
     *
     * @param array<int, array{tercero_id: int, unidad_id: int, factor_conversion: string, es_factor_variable: bool, costo_referencial: ?string, codigo_proveedor: ?string, observaciones: ?string}> $conversionesProveedor
     */
    public function sincronizarConversionesProveedor(int $itemId, int $empresaId, array $conversionesProveedor, int $actorId): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM item_proveedor_unidades WHERE item_id = :item_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['item_id' => $itemId, 'empresa_id' => $empresaId]);

        if (empty($conversionesProveedor)) {
            return;
        }

        $stmtIns = $this->pdo->prepare(
            "INSERT INTO item_proveedor_unidades (
                empresa_id, item_id, tercero_id, unidad_id, factor_conversion, es_factor_variable,
                costo_referencial, codigo_proveedor, observaciones, estado, created_by, updated_by
            ) VALUES (
                :empresa_id, :item_id, :tercero_id, :unidad_id, :factor_conversion, :es_factor_variable,
                :costo_referencial, :codigo_proveedor, :observaciones, 'ACTIVO', :created_by, :updated_by
            )"
        );

        foreach ($conversionesProveedor as $cp) {
            $stmtIns->execute([
                'empresa_id'         => $empresaId,
                'item_id'            => $itemId,
                'tercero_id'         => $cp['tercero_id'],
                'unidad_id'          => $cp['unidad_id'],
                'factor_conversion'  => $cp['factor_conversion'],
                'es_factor_variable' => !empty($cp['es_factor_variable']) ? 1 : 0,
                'costo_referencial'  => $cp['costo_referencial'],
                'codigo_proveedor'   => $cp['codigo_proveedor'],
                'observaciones'      => $cp['observaciones'],
                'created_by'         => $actorId,
                'updated_by'         => $actorId,
            ]);
        }
    }

    public function existeSku(int $empresaId, string $sku, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM items WHERE empresa_id = :empresa_id AND sku = :sku AND deleted_at IS NULL';
        $params = ['empresa_id' => $empresaId, 'sku' => $sku];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Cuenta referencias operativas (stock, Kardex y envases retornables) para proteger SKU y borrado lógico.
     *
     * @return array{stock: int, kardex: int, envases: int, total: int}
     */
    public function contarReferenciasTotales(int $itemId, int $empresaId): array
    {
        $stmtSt = $this->pdo->prepare('SELECT COUNT(*) FROM stock_almacen WHERE empresa_id = :e AND item_id = :id');
        $stmtSt->execute(['e' => $empresaId, 'id' => $itemId]);
        $stock = (int) $stmtSt->fetchColumn();

        $stmtKm = $this->pdo->prepare('SELECT COUNT(*) FROM kardex_movimientos WHERE empresa_id = :e AND item_id = :id');
        $stmtKm->execute(['e' => $empresaId, 'id' => $itemId]);
        $kardex = (int) $stmtKm->fetchColumn();

        $stmtEnv = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM envases_retornables_saldos WHERE empresa_id = :e1 AND item_id = :id1)
                + (SELECT COUNT(*) FROM envases_retornables_terceros WHERE empresa_id = :e2 AND item_id = :id2)
                + (SELECT COUNT(*) FROM envases_retornables_movimientos WHERE empresa_id = :e3 AND item_id = :id3)
            )'
        );
        $stmtEnv->execute([
            'e1' => $empresaId, 'id1' => $itemId,
            'e2' => $empresaId, 'id2' => $itemId,
            'e3' => $empresaId, 'id3' => $itemId,
        ]);
        $envases = (int) $stmtEnv->fetchColumn();

        $stmtCmp = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM compra_detalles cd
             INNER JOIN compras c ON c.id = cd.compra_id
             WHERE cd.empresa_id = :e AND cd.item_id = :id AND c.deleted_at IS NULL'
        );
        $stmtCmp->execute(['e' => $empresaId, 'id' => $itemId]);
        $compras = (int) $stmtCmp->fetchColumn();

        $stmtRec = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM recetas WHERE empresa_id = :e1 AND item_id = :id1 AND deleted_at IS NULL)
                + (SELECT COUNT(*) FROM receta_items ri INNER JOIN recetas r ON r.id = ri.receta_id
                   WHERE ri.empresa_id = :e2 AND ri.item_id = :id2 AND r.deleted_at IS NULL)
            )'
        );
        $stmtRec->execute([
            'e1'  => $empresaId,
            'id1' => $itemId,
            'e2'  => $empresaId,
            'id2' => $itemId,
        ]);
        $recetas = (int) $stmtRec->fetchColumn();

        return [
            'stock'   => $stock,
            'kardex'  => $kardex,
            'envases' => $envases,
            'compras' => $compras,
            'recetas' => $recetas,
            'total'   => $stock + $kardex + $envases + $compras + $recetas,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO items (
                    empresa_id, categoria_id, sku, codigo_barras, nombre, descripcion,
                    tipo_item, unidad_base_id, controla_stock, controla_lote, es_envase_retornable,
                    es_producido, es_comprable, es_vendible, stock_minimo, stock_maximo,
                    costo_referencial, precio_referencial, peso_unitario_kg, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :categoria_id, :sku, :codigo_barras, :nombre, :descripcion,
                    :tipo_item, :unidad_base_id, :controla_stock, :controla_lote, :es_envase_retornable,
                    :es_producido, :es_comprable, :es_vendible, :stock_minimo, :stock_maximo,
                    :costo_referencial, :precio_referencial, :peso_unitario_kg, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'           => $data['empresa_id'],
            'categoria_id'         => $data['categoria_id'],
            'sku'                  => $data['sku'],
            'codigo_barras'        => $data['codigo_barras'],
            'nombre'               => $data['nombre'],
            'descripcion'          => $data['descripcion'],
            'tipo_item'            => $data['tipo_item'],
            'unidad_base_id'       => $data['unidad_base_id'],
            'controla_stock'       => $data['controla_stock'] ? 1 : 0,
            'controla_lote'        => $data['controla_lote'] ? 1 : 0,
            'es_envase_retornable' => $data['es_envase_retornable'] ? 1 : 0,
            'es_producido'         => $data['es_producido'] ? 1 : 0,
            'es_comprable'         => $data['es_comprable'] ? 1 : 0,
            'es_vendible'          => $data['es_vendible'] ? 1 : 0,
            'stock_minimo'         => $data['stock_minimo'],
            'stock_maximo'         => $data['stock_maximo'],
            'costo_referencial'    => $data['costo_referencial'],
            'precio_referencial'   => $data['precio_referencial'],
            'peso_unitario_kg'     => $data['peso_unitario_kg'] ?? null,
            'created_by'           => $data['created_by'],
            'updated_by'           => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE items
                SET categoria_id = :categoria_id,
                    sku = :sku,
                    codigo_barras = :codigo_barras,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    tipo_item = :tipo_item,
                    unidad_base_id = :unidad_base_id,
                    controla_stock = :controla_stock,
                    controla_lote = :controla_lote,
                    es_envase_retornable = :es_envase_retornable,
                    es_producido = :es_producido,
                    es_comprable = :es_comprable,
                    es_vendible = :es_vendible,
                    stock_minimo = :stock_minimo,
                    stock_maximo = :stock_maximo,
                    costo_referencial = :costo_referencial,
                    precio_referencial = :precio_referencial,
                    peso_unitario_kg = :peso_unitario_kg,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'categoria_id'         => $data['categoria_id'],
            'sku'                  => $data['sku'],
            'codigo_barras'        => $data['codigo_barras'],
            'nombre'               => $data['nombre'],
            'descripcion'          => $data['descripcion'],
            'tipo_item'            => $data['tipo_item'],
            'unidad_base_id'       => $data['unidad_base_id'],
            'controla_stock'       => $data['controla_stock'] ? 1 : 0,
            'controla_lote'        => $data['controla_lote'] ? 1 : 0,
            'es_envase_retornable' => $data['es_envase_retornable'] ? 1 : 0,
            'es_producido'         => $data['es_producido'] ? 1 : 0,
            'es_comprable'         => $data['es_comprable'] ? 1 : 0,
            'es_vendible'          => $data['es_vendible'] ? 1 : 0,
            'stock_minimo'         => $data['stock_minimo'],
            'stock_maximo'         => $data['stock_maximo'],
            'costo_referencial'    => $data['costo_referencial'],
            'precio_referencial'   => $data['precio_referencial'],
            'peso_unitario_kg'     => $data['peso_unitario_kg'] ?? null,
            'updated_by'           => $data['updated_by'],
            'id'                   => $id,
            'empresa_id'           => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE items SET estado = :estado, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'estado'     => $estado,
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $skuArchivado, int $updatedBy): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE items
             SET sku = :sku_archivado, estado = 'INACTIVO', deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'sku_archivado' => $skuArchivado,
            'updated_by'    => $updatedBy,
            'id'            => $id,
            'empresa_id'    => $empresaId,
        ]);
    }
}
