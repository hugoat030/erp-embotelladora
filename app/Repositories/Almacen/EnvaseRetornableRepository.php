<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class EnvaseRetornableRepository extends BaseRepository
{
    /**
     * Lista saldos físicos de envases retornables por almacén e ítem (respetando alcance de almacenes).
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{llenos: float, vacios_disponibles: float, vacios_por_lavar: float, danados: float, en_terceros: float}
     * }
     */
    public function paginarSaldosAlmacen(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);
        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => ['llenos' => 0.0, 'vacios_disponibles' => 0.0, 'vacios_por_lavar' => 0.0, 'danados' => 0.0, 'en_terceros' => 0.0],
            ];
        }

        [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'es_alm_');
        $where = [
            'es.empresa_id = :empresa_id',
            'i.deleted_at IS NULL',
            'a.deleted_at IS NULL',
            "es.almacen_id IN ({$inSql})",
        ];
        $params = array_merge(['empresa_id' => $empresaId], $inParams);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(i.sku LIKE :q_sku OR i.nombre LIKE :q_nom OR a.nombre LIKE :q_alm)';
            $like = '%' . $q . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_alm'] = $like;
        }

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = 'es.almacen_id = :almacen_id';
            $params['almacen_id'] = $almId;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM envases_retornables_saldos es
             INNER JOIN items i ON i.id = es.item_id
             INNER JOIN almacenes a ON a.id = es.almacen_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    es.*,
                    i.sku,
                    i.nombre AS item_nombre,
                    u.abreviatura AS unidad_abrev,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre
                FROM envases_retornables_saldos es
                INNER JOIN items i ON i.id = es.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN almacenes a ON a.id = es.almacen_id
                WHERE {$whereSql}
                ORDER BY a.codigo ASC, i.sku ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Resumen consolidado (incluyendo saldo total en poder de terceros)
        [$inRes, $pRes] = $this->construirIn($almacenesPermitidosIds, 'res_ea_');
        $stmtRes = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(es.cantidad_llenos), 0) AS llenos,
                COALESCE(SUM(es.cantidad_vacios_disponibles), 0) AS vacios_disponibles,
                COALESCE(SUM(es.cantidad_vacios_por_lavar), 0) AS vacios_por_lavar,
                COALESCE(SUM(es.cantidad_danados), 0) AS danados
             FROM envases_retornables_saldos es
             INNER JOIN items i ON i.id = es.item_id
             WHERE es.empresa_id = :emp
               AND i.deleted_at IS NULL
               AND es.almacen_id IN ({$inRes})"
        );
        $stmtRes->execute(array_merge(['emp' => $empresaId], $pRes));
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmtTer = $this->pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_en_poder), 0)
             FROM envases_retornables_terceros et
             INNER JOIN terceros t ON t.id = et.tercero_id
             WHERE et.empresa_id = :emp AND t.deleted_at IS NULL'
        );
        $stmtTer->execute(['emp' => $empresaId]);
        $enTerceros = (float) $stmtTer->fetchColumn();

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'llenos'             => (float) ($r['llenos'] ?? 0),
                'vacios_disponibles' => (float) ($r['vacios_disponibles'] ?? 0),
                'vacios_por_lavar'   => (float) ($r['vacios_por_lavar'] ?? 0),
                'danados'            => (float) ($r['danados'] ?? 0),
                'en_terceros'        => $enTerceros,
            ],
        ];
    }

    /**
     * Lista saldos de envases en poder de clientes / distribuidores (cuenta corriente retornable).
     *
     * @param array{q?: string, solo_pendientes?: bool} $filtros
     * @return array{items: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function paginarSaldosTerceros(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['et.empresa_id = :empresa_id', 't.deleted_at IS NULL', 'i.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        if (!isset($filtros['solo_pendientes']) || $filtros['solo_pendientes']) {
            $where[] = 'et.cantidad_en_poder > 0';
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(t.nombre_completo LIKE :q_ter OR t.numero_documento LIKE :q_doc OR i.sku LIKE :q_sku OR i.nombre LIKE :q_nom)';
            $like = '%' . $q . '%';
            $params['q_ter'] = $like;
            $params['q_doc'] = $like;
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM envases_retornables_terceros et
             INNER JOIN terceros t ON t.id = et.tercero_id
             INNER JOIN items i ON i.id = et.item_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    et.*,
                    t.tipo_documento,
                    t.numero_documento,
                    t.nombre_completo AS tercero_nombre,
                    t.telefono AS tercero_telefono,
                    i.sku,
                    i.nombre AS item_nombre,
                    u.abreviatura AS unidad_abrev
                FROM envases_retornables_terceros et
                INNER JOIN terceros t ON t.id = et.tercero_id
                INNER JOIN items i ON i.id = et.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                WHERE {$whereSql}
                ORDER BY et.cantidad_en_poder DESC, t.nombre_completo ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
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
     * Lista historial de movimientos de envases retornables.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int, tipo_evento?: string} $filtros
     * @return array{items: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function paginarMovimientos(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);
        if (empty($almacenesPermitidosIds)) {
            return ['items' => [], 'meta' => $this->construirMetaPaginacion(1, $pag['per_page'], 0)];
        }

        [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'em_alm_');
        $where = ['em.empresa_id = :empresa_id', "em.almacen_id IN ({$inSql})"];
        $params = array_merge(['empresa_id' => $empresaId], $inParams);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(i.sku LIKE :q_sku OR i.nombre LIKE :q_nom OR em.motivo LIKE :q_mot OR COALESCE(t.nombre_completo, '') LIKE :q_ter)";
            $like = '%' . $q . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_mot'] = $like;
            $params['q_ter'] = $like;
        }

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = 'em.almacen_id = :almacen_id';
            $params['almacen_id'] = $almId;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_evento'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'em.tipo_evento = :tipo_evento';
            $params['tipo_evento'] = $tipo;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM envases_retornables_movimientos em
             INNER JOIN items i ON i.id = em.item_id
             LEFT JOIN terceros t ON t.id = em.tercero_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    em.*,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    i.sku,
                    i.nombre AS item_nombre,
                    u.abreviatura AS unidad_abrev,
                    t.nombre_completo AS tercero_nombre,
                    usr.usuario AS actor_usuario
                FROM envases_retornables_movimientos em
                INNER JOIN almacenes a ON a.id = em.almacen_id
                INNER JOIN items i ON i.id = em.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                LEFT JOIN terceros t ON t.id = em.tercero_id
                LEFT JOIN usuarios usr ON usr.id = em.created_by
                WHERE {$whereSql}
                ORDER BY em.fecha_movimiento DESC, em.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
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
     * Bloquea (o inicializa) la fila de saldos de envase en almacén con `SELECT ... FOR UPDATE`.
     *
     * @return array{id: int, cantidad_llenos: float, cantidad_vacios_disponibles: float, cantidad_vacios_por_lavar: float, cantidad_danados: float}
     */
    public function bloquearOInicializarSaldoAlmacen(int $empresaId, int $almacenId, int $itemId, int $actorId): array
    {
        $stmtIns = $this->pdo->prepare(
            'INSERT IGNORE INTO envases_retornables_saldos (
                empresa_id, almacen_id, item_id, cantidad_llenos, cantidad_vacios_disponibles,
                cantidad_vacios_por_lavar, cantidad_danados, updated_by
            ) VALUES (:empresa_id, :almacen_id, :item_id, 0, 0, 0, 0, :updated_by)'
        );
        $stmtIns->execute([
            'empresa_id' => $empresaId,
            'almacen_id' => $almacenId,
            'item_id'    => $itemId,
            'updated_by' => $actorId,
        ]);

        $stmt = $this->pdo->prepare(
            'SELECT id, cantidad_llenos, cantidad_vacios_disponibles, cantidad_vacios_por_lavar, cantidad_danados
             FROM envases_retornables_saldos
             WHERE empresa_id = :empresa_id AND almacen_id = :almacen_id AND item_id = :item_id
             FOR UPDATE'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'almacen_id' => $almacenId, 'item_id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new \RuntimeException('No se pudo bloquear el saldo de envases retornables.');
        }

        return [
            'id'                          => (int) $row['id'],
            'cantidad_llenos'             => (float) $row['cantidad_llenos'],
            'cantidad_vacios_disponibles' => (float) $row['cantidad_vacios_disponibles'],
            'cantidad_vacios_por_lavar'   => (float) $row['cantidad_vacios_por_lavar'],
            'cantidad_danados'            => (float) $row['cantidad_danados'],
        ];
    }

    /**
     * @param array{cantidad_llenos: float, cantidad_vacios_disponibles: float, cantidad_vacios_por_lavar: float, cantidad_danados: float} $saldos
     */
    public function actualizarSaldoAlmacen(int $id, array $saldos, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE envases_retornables_saldos
             SET cantidad_llenos = :llenos,
                 cantidad_vacios_disponibles = :v_disp,
                 cantidad_vacios_por_lavar = :v_lav,
                 cantidad_danados = :dan,
                 updated_by = :updated_by
             WHERE id = :id'
        );
        $stmt->execute([
            'llenos'     => number_format($saldos['cantidad_llenos'], 4, '.', ''),
            'v_disp'     => number_format($saldos['cantidad_vacios_disponibles'], 4, '.', ''),
            'v_lav'      => number_format($saldos['cantidad_vacios_por_lavar'], 4, '.', ''),
            'dan'        => number_format($saldos['cantidad_danados'], 4, '.', ''),
            'updated_by' => $actorId,
            'id'         => $id,
        ]);
    }

    /**
     * @return array{id: int, cantidad_en_poder: float}
     */
    public function bloquearOInicializarSaldoTercero(int $empresaId, int $terceroId, int $itemId, int $actorId): array
    {
        $stmtIns = $this->pdo->prepare(
            'INSERT IGNORE INTO envases_retornables_terceros (
                empresa_id, tercero_id, item_id, cantidad_en_poder, updated_by
            ) VALUES (:empresa_id, :tercero_id, :item_id, 0, :updated_by)'
        );
        $stmtIns->execute([
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
            'item_id'    => $itemId,
            'updated_by' => $actorId,
        ]);

        $stmt = $this->pdo->prepare(
            'SELECT id, cantidad_en_poder
             FROM envases_retornables_terceros
             WHERE empresa_id = :empresa_id AND tercero_id = :tercero_id AND item_id = :item_id
             FOR UPDATE'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'tercero_id' => $terceroId, 'item_id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new \RuntimeException('No se pudo bloquear el saldo de envases en tercero.');
        }

        return [
            'id'                => (int) $row['id'],
            'cantidad_en_poder' => (float) $row['cantidad_en_poder'],
        ];
    }

    public function actualizarSaldoTercero(int $id, float $nuevaCantidad, string $fecha, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE envases_retornables_terceros
             SET cantidad_en_poder = :cant,
                 ultimo_movimiento_at = :fecha,
                 updated_by = :updated_by
             WHERE id = :id'
        );
        $stmt->execute([
            'cant'       => number_format($nuevaCantidad, 4, '.', ''),
            'fecha'      => $fecha,
            'updated_by' => $actorId,
            'id'         => $id,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function registrarMovimiento(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO envases_retornables_movimientos (
                empresa_id, almacen_id, item_id, tercero_id, tipo_evento,
                estado_origen, estado_destino, cantidad, documento_referencia,
                motivo, kardex_documento_id, fecha_movimiento, created_by
            ) VALUES (
                :empresa_id, :almacen_id, :item_id, :tercero_id, :tipo_evento,
                :estado_origen, :estado_destino, :cantidad, :documento_referencia,
                :motivo, :kardex_documento_id, :fecha_movimiento, :created_by
            )'
        );
        $stmt->execute([
            'empresa_id'           => $data['empresa_id'],
            'almacen_id'           => $data['almacen_id'],
            'item_id'              => $data['item_id'],
            'tercero_id'           => $data['tercero_id'],
            'tipo_evento'          => $data['tipo_evento'],
            'estado_origen'        => $data['estado_origen'],
            'estado_destino'       => $data['estado_destino'],
            'cantidad'             => number_format((float) $data['cantidad'], 4, '.', ''),
            'documento_referencia' => $data['documento_referencia'],
            'motivo'               => $data['motivo'],
            'kardex_documento_id'  => $data['kardex_documento_id'] ?? null,
            'fecha_movimiento'     => $data['fecha_movimiento'],
            'created_by'           => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Lista saldos internos + terceros para exportación PDF/Excel.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @return array{saldos_almacen: array<int, array<string, mixed>>, saldos_terceros: array<int, array<string, mixed>>}
     */
    public function listarParaReporte(int $empresaId, array $almacenesPermitidosIds, int $almacenFiltro = 0): array
    {
        $alm = [];
        if (!empty($almacenesPermitidosIds)) {
            [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'rep_ea_');
            $where = ['es.empresa_id = :emp', 'i.deleted_at IS NULL', 'a.deleted_at IS NULL', "es.almacen_id IN ({$inSql})"];
            $params = array_merge(['emp' => $empresaId], $inParams);
            if ($almacenFiltro > 0 && in_array($almacenFiltro, $almacenesPermitidosIds, true)) {
                $where[] = 'es.almacen_id = :alm_f';
                $params['alm_f'] = $almacenFiltro;
            }
            $stmt = $this->pdo->prepare(
                'SELECT es.*, i.sku, i.nombre AS item_nombre, a.codigo AS almacen_codigo, a.nombre AS almacen_nombre
                 FROM envases_retornables_saldos es
                 INNER JOIN items i ON i.id = es.item_id
                 INNER JOIN almacenes a ON a.id = es.almacen_id
                 WHERE ' . implode(' AND ', $where) . ' ORDER BY a.codigo ASC, i.sku ASC'
            );
            $stmt->execute($params);
            $alm = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $stmtTer = $this->pdo->prepare(
            'SELECT et.*, t.numero_documento, t.nombre_completo AS tercero_nombre, t.telefono AS tercero_telefono,
                    i.sku, i.nombre AS item_nombre
             FROM envases_retornables_terceros et
             INNER JOIN terceros t ON t.id = et.tercero_id
             INNER JOIN items i ON i.id = et.item_id
             WHERE et.empresa_id = :emp AND et.cantidad_en_poder > 0 AND t.deleted_at IS NULL AND i.deleted_at IS NULL
             ORDER BY et.cantidad_en_poder DESC, t.nombre_completo ASC'
        );
        $stmtTer->execute(['emp' => $empresaId]);

        return [
            'saldos_almacen'  => $alm,
            'saldos_terceros' => $stmtTer->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /**
     * @param array<int, int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function construirIn(array $ids, string $prefix): array
    {
        $phs = [];
        $params = [];
        foreach (array_values($ids) as $idx => $id) {
            $k = $prefix . $idx;
            $phs[] = ':' . $k;
            $params[$k] = (int) $id;
        }
        return [implode(', ', $phs), $params];
    }
}
