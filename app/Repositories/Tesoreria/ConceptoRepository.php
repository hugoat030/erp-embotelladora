<?php

declare(strict_types=1);

namespace App\Repositories\Tesoreria;

use App\Repositories\BaseRepository;
use PDO;

class ConceptoRepository extends BaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivos(int $empresaId, ?string $tipoFlujo = null): array
    {
        $sql = "SELECT id, codigo, nombre, tipo_flujo, es_sistema
                FROM tesoreria_conceptos
                WHERE empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL";
        $params = [':empresa_id' => $empresaId];

        if ($tipoFlujo !== null && in_array($tipoFlujo, ['INGRESO', 'EGRESO'], true)) {
            $sql .= " AND (tipo_flujo = :flujo OR tipo_flujo = 'AMBOS')";
            $params[':flujo'] = $tipoFlujo;
        }

        $sql .= ' ORDER BY es_sistema DESC, nombre ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Listado paginado con conteo de referencias (movimientos y compras) para CRUD.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['c.empresa_id = :empresa_id', 'c.deleted_at IS NULL'];
        $params = [':empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.codigo LIKE :q OR c.nombre LIKE :q_nom)';
            $params[':q'] = '%' . $q . '%';
            $params[':q_nom'] = '%' . $q . '%';
        }

        $tipoFlujo = strtoupper(trim((string) ($filtros['tipo_flujo'] ?? '')));
        if (in_array($tipoFlujo, ['INGRESO', 'EGRESO', 'AMBOS'], true)) {
            $where[] = 'c.tipo_flujo = :tipo_flujo';
            $params[':tipo_flujo'] = $tipoFlujo;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'c.estado = :estado';
            $params[':estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM tesoreria_conceptos c WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    c.id,
                    c.codigo,
                    c.nombre,
                    c.tipo_flujo,
                    c.es_sistema,
                    c.estado,
                    c.created_at,
                    c.updated_at,
                    COALESCE(mov.cnt, 0) AS movimientos_count,
                    COALESCE(cmp.cnt, 0) AS compras_count
                FROM tesoreria_conceptos c
                LEFT JOIN (
                    SELECT concepto_id, COUNT(*) AS cnt
                    FROM tesoreria_movimientos
                    WHERE empresa_id = :mov_emp AND deleted_at IS NULL
                    GROUP BY concepto_id
                ) mov ON mov.concepto_id = c.id
                LEFT JOIN (
                    SELECT concepto_id, COUNT(*) AS cnt
                    FROM compras
                    WHERE empresa_id = :cmp_emp AND deleted_at IS NULL AND concepto_id IS NOT NULL
                    GROUP BY concepto_id
                ) cmp ON cmp.concepto_id = c.id
                WHERE {$whereSql}
                ORDER BY c.es_sistema DESC, c.tipo_flujo ASC, c.nombre ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':mov_emp', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':cmp_emp', $empresaId, PDO::PARAM_INT);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'meta' => $meta,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId, bool $soloActivos = true, bool $forUpdate = false): ?array
    {
        $estadoSql = $soloActivos ? " AND estado = 'ACTIVO'" : '';
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tesoreria_conceptos
             WHERE id = :id AND empresa_id = :empresa_id{$estadoSql} AND deleted_at IS NULL{$lock}"
        );
        $stmt->execute([':id' => $id, ':empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorCodigo(int $empresaId, string $codigo): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM tesoreria_conceptos
             WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':empresa_id' => $empresaId, ':codigo' => $codigo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function existeCodigo(int $empresaId, string $codigo, int $excluirId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM tesoreria_conceptos
                WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL';
        $params = [':empresa_id' => $empresaId, ':codigo' => $codigo];
        if ($excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params[':excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarReferencias(int $id, int $empresaId): int
    {
        $stmtMov = $this->pdo->prepare(
            'SELECT COUNT(*) FROM tesoreria_movimientos
             WHERE empresa_id = :empresa_id AND concepto_id = :concepto_id AND deleted_at IS NULL'
        );
        $stmtMov->execute([':empresa_id' => $empresaId, ':concepto_id' => $id]);
        $movs = (int) $stmtMov->fetchColumn();

        $stmtCmp = $this->pdo->prepare(
            'SELECT COUNT(*) FROM compras
             WHERE empresa_id = :empresa_id AND concepto_id = :concepto_id AND deleted_at IS NULL'
        );
        $stmtCmp->execute([':empresa_id' => $empresaId, ':concepto_id' => $id]);
        $cmps = (int) $stmtCmp->fetchColumn();

        return $movs + $cmps;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tesoreria_conceptos (
                empresa_id, codigo, nombre, tipo_flujo, es_sistema, estado, created_by, updated_by
             ) VALUES (
                :empresa_id, :codigo, :nombre, :tipo_flujo, 0, 'ACTIVO', :created_by, :updated_by
             )"
        );
        $stmt->execute([
            ':empresa_id' => $data['empresa_id'],
            ':codigo'     => $data['codigo'],
            ':nombre'     => $data['nombre'],
            ':tipo_flujo' => $data['tipo_flujo'],
            ':created_by' => $data['created_by'],
            ':updated_by' => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_conceptos
             SET codigo = :codigo,
                 nombre = :nombre,
                 tipo_flujo = :tipo_flujo,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':codigo'     => $data['codigo'],
            ':nombre'     => $data['nombre'],
            ':tipo_flujo' => $data['tipo_flujo'],
            ':updated_by' => $data['updated_by'],
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_conceptos
             SET estado = :estado, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':estado'     => $estado,
            ':updated_by' => $usuarioId,
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_conceptos
             SET codigo = :codigo_arch,
                 deleted_at = NOW(),
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND es_sistema = 0 AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':codigo_arch' => $codigoArchivado,
            ':updated_by'  => $usuarioId,
            ':id'          => $id,
            ':empresa_id'  => $empresaId,
        ]);
    }
}
