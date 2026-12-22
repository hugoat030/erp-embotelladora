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
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tesoreria_conceptos
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL"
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
}
