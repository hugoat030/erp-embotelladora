<?php

declare(strict_types=1);

namespace App\Repositories\Ventas;

use App\Repositories\BaseRepository;
use PDO;

class ListaPrecioRepository extends BaseRepository
{
    /**
     * @param array{q?: string, estado?: string} $filtros
     * @return array{items: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['lp.empresa_id = :empresa_id', 'lp.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(lp.codigo LIKE :q_cod OR lp.nombre LIKE :q_nom OR COALESCE(lp.descripcion, '') LIKE :q_desc)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_desc'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'lp.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);
        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM listas_precios lp WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    lp.*,
                    COALESCE(lpi.items_count, 0) AS items_count,
                    COALESCE(ter.terceros_count, 0) AS terceros_count
                FROM listas_precios lp
                LEFT JOIN (
                    SELECT lista_precio_id, COUNT(DISTINCT item_id) AS items_count
                    FROM lista_precio_items
                    WHERE empresa_id = :emp_lpi
                    GROUP BY lista_precio_id
                ) lpi ON lpi.lista_precio_id = lp.id
                LEFT JOIN (
                    SELECT lista_precio_id, COUNT(*) AS terceros_count
                    FROM terceros
                    WHERE empresa_id = :emp_ter AND deleted_at IS NULL AND lista_precio_id IS NOT NULL
                    GROUP BY lista_precio_id
                ) ter ON ter.lista_precio_id = lp.id
                WHERE {$whereSql}
                ORDER BY COALESCE(lp.updated_at, lp.created_at) DESC, lp.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':emp_lpi', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_ter', $empresaId, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'meta'  => $meta,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, codigo, nombre, es_default
             FROM listas_precios
             WHERE empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL
             ORDER BY es_default DESC, nombre ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function desmarcarDefaultEmpresa(int $empresaId, ?int $excluirId = null): void
    {
        $sql = 'UPDATE listas_precios SET es_default = 0 WHERE empresa_id = :empresa_id AND es_default = 1';
        $params = ['empresa_id' => $empresaId];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT lp.*,
                    (SELECT COUNT(*) FROM terceros t WHERE t.lista_precio_id = lp.id AND t.deleted_at IS NULL) AS terceros_count
             FROM listas_precios lp
             WHERE lp.id = :id AND lp.empresa_id = :empresa_id AND lp.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM listas_precios WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL";
        $params = ['empresa_id' => $empresaId, 'codigo' => $codigo];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= " AND id <> :excluir_id";
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarReferencias(int $listaId, int $empresaId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM terceros WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND deleted_at IS NULL"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO listas_precios (empresa_id, codigo, nombre, descripcion, es_default, estado, created_by, updated_by)
             VALUES (:empresa_id, :codigo, :nombre, :descripcion, :es_default, 'ACTIVO', :created_by, :updated_by)"
        );
        $stmt->execute([
            'empresa_id'  => $data['empresa_id'],
            'codigo'      => $data['codigo'],
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'],
            'es_default'  => !empty($data['es_default']) ? 1 : 0,
            'created_by'  => $data['created_by'],
            'updated_by'  => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios
             SET codigo = :codigo,
                 nombre = :nombre,
                 descripcion = :descripcion,
                 es_default = :es_default,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo'      => $data['codigo'],
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'],
            'es_default'  => !empty($data['es_default']) ? 1 : 0,
            'updated_by'  => $data['updated_by'],
            'id'          => $id,
            'empresa_id'  => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios SET estado = :estado, updated_by = :updated_by WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute(['estado' => $estado, 'updated_by' => $actorId, 'id' => $id, 'empresa_id' => $empresaId]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios
             SET codigo = :codigo, estado = 'INACTIVO', deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo'     => $codigoArchivado,
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarItems(int $listaId, int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                lpi.id,
                lpi.lista_precio_id,
                lpi.item_id,
                lpi.cantidad_minima,
                lpi.precio_unitario,
                i.sku,
                i.nombre AS item_nombre,
                i.precio_referencial,
                i.costo_referencial,
                u.abreviatura AS unidad_abrev
             FROM lista_precio_items lpi
             INNER JOIN items i ON i.id = lpi.item_id AND i.deleted_at IS NULL
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             WHERE lpi.empresa_id = :empresa_id AND lpi.lista_precio_id = :lista_id
             ORDER BY i.nombre ASC, lpi.cantidad_minima ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarItemPrecio(
        int $empresaId,
        int $listaId,
        int $itemId,
        string $precio,
        int $actorId,
        string $cantidadMinima = '1.0000'
    ): void {
        $stmtPrev = $this->pdo->prepare(
            'SELECT precio_unitario FROM lista_precio_items
             WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND item_id = :item_id AND cantidad_minima = :cant_min
             LIMIT 1'
        );
        $stmtPrev->execute([
            'empresa_id' => $empresaId,
            'lista_id'   => $listaId,
            'item_id'    => $itemId,
            'cant_min'   => $cantidadMinima,
        ]);
        $prevRaw = $stmtPrev->fetchColumn();
        $precioAnterior = $prevRaw !== false ? (float) $prevRaw : null;
        $precioNuevoFloat = (float) $precio;

        $stmt = $this->pdo->prepare(
            "INSERT INTO lista_precio_items (empresa_id, lista_precio_id, item_id, cantidad_minima, precio_unitario, created_by, updated_by)
             VALUES (:empresa_id, :lista_id, :item_id, :cant_min, :precio, :created_by, :updated_by)
             ON DUPLICATE KEY UPDATE
                precio_unitario = VALUES(precio_unitario),
                updated_by = VALUES(updated_by)"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'lista_id'   => $listaId,
            'item_id'    => $itemId,
            'cant_min'   => $cantidadMinima,
            'precio'     => $precio,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        if ($precioAnterior === null || abs($precioAnterior - $precioNuevoFloat) > 0.00001) {
            $this->registrarHistorial(
                $empresaId,
                'LISTA',
                $listaId,
                null,
                $itemId,
                $cantidadMinima,
                $precioAnterior !== null ? number_format($precioAnterior, 4, '.', '') : null,
                $precio,
                $actorId
            );
        }
    }

    public function eliminarItemPrecio(int $empresaId, int $listaId, int $itemId, ?int $tramoId = null, ?string $cantidadMinima = null): void
    {
        if ($tramoId !== null && $tramoId > 0) {
            $stmt = $this->pdo->prepare(
                'DELETE FROM lista_precio_items WHERE id = :id AND empresa_id = :empresa_id AND lista_precio_id = :lista_id'
            );
            $stmt->execute(['id' => $tramoId, 'empresa_id' => $empresaId, 'lista_id' => $listaId]);
            return;
        }
        if ($cantidadMinima !== null) {
            $stmt = $this->pdo->prepare(
                'DELETE FROM lista_precio_items
                 WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND item_id = :item_id AND cantidad_minima = :cant_min'
            );
            $stmt->execute([
                'empresa_id' => $empresaId,
                'lista_id'   => $listaId,
                'item_id'    => $itemId,
                'cant_min'   => $cantidadMinima,
            ]);
            return;
        }
        $stmt = $this->pdo->prepare(
            "DELETE FROM lista_precio_items
             WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND item_id = :item_id"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId, 'item_id' => $itemId]);
    }

    public function registrarHistorial(
        int $empresaId,
        string $origen,
        ?int $listaPrecioId,
        ?int $terceroId,
        int $itemId,
        string $cantidadMinima,
        ?string $precioAnterior,
        string $precioNuevo,
        ?int $actorId
    ): void {
        $stmt = $this->pdo->prepare(
            "INSERT INTO precios_historial (
                empresa_id, origen, lista_precio_id, tercero_id, item_id,
                cantidad_minima, precio_anterior, precio_nuevo, created_by
             ) VALUES (
                :empresa_id, :origen, :lista_precio_id, :tercero_id, :item_id,
                :cantidad_minima, :precio_anterior, :precio_nuevo, :created_by
             )"
        );
        $stmt->execute([
            'empresa_id'      => $empresaId,
            'origen'          => $origen,
            'lista_precio_id' => $listaPrecioId,
            'tercero_id'      => $terceroId,
            'item_id'         => $itemId,
            'cantidad_minima' => $cantidadMinima,
            'precio_anterior' => $precioAnterior,
            'precio_nuevo'    => $precioNuevo,
            'created_by'      => $actorId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarHistorial(
        int $empresaId,
        string $origen,
        int $itemId,
        ?int $listaPrecioId = null,
        ?int $terceroId = null,
        int $limit = 50
    ): array {
        $where = [
            'ph.empresa_id = :empresa_id',
            'ph.origen = :origen',
            'ph.item_id = :item_id',
        ];
        $params = [
            'empresa_id' => $empresaId,
            'origen'     => $origen === 'CLIENTE' ? 'CLIENTE' : 'LISTA',
            'item_id'    => $itemId,
        ];
        if ($origen === 'LISTA' && $listaPrecioId !== null && $listaPrecioId > 0) {
            $where[] = 'ph.lista_precio_id = :lista_id';
            $params['lista_id'] = $listaPrecioId;
        } elseif ($origen === 'CLIENTE' && $terceroId !== null && $terceroId > 0) {
            $where[] = 'ph.tercero_id = :tercero_id';
            $params['tercero_id'] = $terceroId;
        }

        $sql = sprintf(
            "SELECT
                ph.id,
                ph.origen,
                ph.cantidad_minima,
                ph.precio_anterior,
                ph.precio_nuevo,
                ph.created_at,
                COALESCE(u.usuario, 'Sistema') AS usuario_nombre
             FROM precios_historial ph
             LEFT JOIN usuarios u ON u.id = ph.created_by
             WHERE %s
             ORDER BY ph.created_at DESC, ph.id DESC
             LIMIT :limit",
            implode(' AND ', $where)
        );

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene la lista por defecto activa de la empresa y sus tramos por volumen.
     *
     * @return array{lista_id: ?int, lista_nombre: ?string, precios: array<int, float>, tramos: array<int, array<int, array{cantidad_minima: float, precio_unitario: float}>>}
     */
    public function obtenerListaDefault(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, nombre
             FROM listas_precios
             WHERE empresa_id = :empresa_id AND es_default = 1 AND estado = 'ACTIVO' AND deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['empresa_id' => $empresaId]);
        $lista = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lista) {
            return ['lista_id' => null, 'lista_nombre' => null, 'precios' => [], 'tramos' => []];
        }

        $data = $this->cargarTramosDeLista($empresaId, (int) $lista['id']);
        return [
            'lista_id'     => (int) $lista['id'],
            'lista_nombre' => (string) $lista['nombre'],
            'precios'      => $data['precios'],
            'tramos'       => $data['tramos'],
        ];
    }

    /**
     * @return array{lista_id: ?int, lista_nombre: ?string, es_default: bool, precios: array<int, float>, tramos: array<int, array<int, array{cantidad_minima: float, precio_unitario: float}>>}
     */
    public function obtenerPreciosListaDeTercero(int $empresaId, int $terceroId): array
    {
        if ($terceroId <= 0) {
            return ['lista_id' => null, 'lista_nombre' => null, 'es_default' => false, 'precios' => [], 'tramos' => []];
        }

        $stmt = $this->pdo->prepare(
            "SELECT lp.id, lp.nombre, lp.es_default
             FROM terceros t
             INNER JOIN listas_precios lp ON lp.id = t.lista_precio_id AND lp.estado = 'ACTIVO' AND lp.deleted_at IS NULL
             WHERE t.id = :tercero_id AND t.empresa_id = :empresa_id AND t.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['tercero_id' => $terceroId, 'empresa_id' => $empresaId]);
        $lista = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lista) {
            return ['lista_id' => null, 'lista_nombre' => null, 'es_default' => false, 'precios' => [], 'tramos' => []];
        }

        $listaId = (int) $lista['id'];
        $data = $this->cargarTramosDeLista($empresaId, $listaId);

        return [
            'lista_id'     => $listaId,
            'lista_nombre' => (string) $lista['nombre'],
            'es_default'   => (bool) ($lista['es_default'] ?? false),
            'precios'      => $data['precios'],
            'tramos'       => $data['tramos'],
        ];
    }

    public function resolverPrecioPorCantidad(int $empresaId, int $listaId, int $itemId, float $cantidad): ?float
    {
        $stmt = $this->pdo->prepare(
            'SELECT precio_unitario
             FROM lista_precio_items
             WHERE empresa_id = :empresa_id
               AND lista_precio_id = :lista_id
               AND item_id = :item_id
               AND cantidad_minima <= :cantidad
             ORDER BY cantidad_minima DESC
             LIMIT 1'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'lista_id'   => $listaId,
            'item_id'    => $itemId,
            'cantidad'   => number_format(max(0.0001, $cantidad), 4, '.', ''),
        ]);
        $val = $stmt->fetchColumn();

        return $val !== false ? (float) $val : null;
    }

    /**
     * Obtiene ítems vendibles activos y sus tramos para el reporte comercial de Tarifario (sin N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarItemsParaTarifario(int $listaId, int $empresaId): array
    {
        if ($listaId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                lpi.item_id,
                lpi.cantidad_minima,
                lpi.precio_unitario,
                i.nombre AS item_nombre,
                u.abreviatura AS unidad_abrev,
                u.nombre AS unidad_nombre,
                COALESCE(c.nombre, '') AS categoria_nombre
             FROM lista_precio_items lpi
             INNER JOIN items i ON i.id = lpi.item_id AND i.deleted_at IS NULL AND i.estado = 'ACTIVO'
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
             WHERE lpi.empresa_id = :empresa_id AND lpi.lista_precio_id = :lista_id
             ORDER BY i.nombre ASC, lpi.cantidad_minima ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene las excepciones de precio pactado de un cliente sobre ítems activos para el Tarifario (sin N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarExcepcionesClienteParaTarifario(int $empresaId, int $terceroId): array
    {
        if ($terceroId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                tip.item_id,
                tip.precio_pactado,
                i.nombre AS item_nombre,
                u.abreviatura AS unidad_abrev,
                u.nombre AS unidad_nombre,
                COALESCE(c.nombre, '') AS categoria_nombre
             FROM tercero_item_precios tip
             INNER JOIN items i ON i.id = tip.item_id AND i.deleted_at IS NULL AND i.estado = 'ACTIVO'
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
             WHERE tip.empresa_id = :empresa_id AND tip.tercero_id = :tercero_id
             ORDER BY i.nombre ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'tercero_id' => $terceroId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene los datos comerciales básicos de un cliente y su lista asignada para el Tarifario.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerClienteConLista(int $empresaId, int $terceroId): ?array
    {
        if ($terceroId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                t.id,
                t.nombre_completo,
                t.tipo_documento,
                t.numero_documento,
                COALESCE(t.requiere_regularizacion_fiscal, 0) AS sin_documento,
                t.lista_precio_id,
                lp.nombre AS lista_asignada_nombre,
                lp.estado AS lista_asignada_estado
             FROM terceros t
             LEFT JOIN listas_precios lp ON lp.id = t.lista_precio_id AND lp.deleted_at IS NULL
             WHERE t.id = :tercero_id AND t.empresa_id = :empresa_id AND t.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['tercero_id' => $terceroId, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return array{precios: array<int, float>, tramos: array<int, array<int, array{cantidad_minima: float, precio_unitario: float}>>}
     */
    private function cargarTramosDeLista(int $empresaId, int $listaId): array
    {
        $stmtItems = $this->pdo->prepare(
            'SELECT item_id, cantidad_minima, precio_unitario
             FROM lista_precio_items
             WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id
             ORDER BY item_id ASC, cantidad_minima ASC'
        );
        $stmtItems->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        $precios = [];
        $tramos = [];
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $itemId = (int) $r['item_id'];
            $precio = (float) $r['precio_unitario'];
            $cantMin = (float) $r['cantidad_minima'];
            if (!isset($precios[$itemId])) {
                $precios[$itemId] = $precio;
            }
            $tramos[$itemId][] = [
                'cantidad_minima' => $cantMin,
                'precio_unitario' => $precio,
            ];
        }

        return ['precios' => $precios, 'tramos' => $tramos];
    }
}
