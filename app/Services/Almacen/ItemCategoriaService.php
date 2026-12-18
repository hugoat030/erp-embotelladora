<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\ItemCategoriaRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class ItemCategoriaService
{
    private PDO $pdo;
    private ItemCategoriaRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?ItemCategoriaRepository $repository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new ItemCategoriaRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarTodas(int $empresaId): array
    {
        $filas = $this->repository->listarTodas($empresaId);
        return array_map(static fn (array $r): array => [
            'id'          => (int) $r['id'],
            'codigo'      => (string) $r['codigo'],
            'nombre'      => (string) $r['nombre'],
            'descripcion' => (string) ($r['descripcion'] ?? ''),
            'estado'      => (string) $r['estado'],
            'items_count' => (int) ($r['items_count'] ?? 0),
        ], $filas);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'])) {
            return [
                'ok'      => false,
                'message' => 'Este código de categoría ya está registrado.',
                'errors'  => ['codigo' => 'Código duplicado.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->repository->crear(array_merge($data, [
                'empresa_id' => $empresaId,
                'created_by' => $actorId,
            ]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_CATEGORIA_ITEM',
            'item_categorias',
            $id,
            null,
            ['codigo' => $data['codigo'], 'nombre' => $data['nombre']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Categoría "%s" creada correctamente.', (string) $data['nombre']),
            'errors'  => [],
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, array $data, int $actorId): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La categoría no existe.', 'errors' => ['id' => 'No encontrada.'], 'data' => []];
        }

        $usos = $this->repository->contarItemsVinculados($id, $empresaId);
        $codigoActual = (string) $actual['codigo'];
        if ($usos > 0 && (string) $data['codigo'] !== $codigoActual) {
            return [
                'ok'      => false,
                'message' => sprintf('No puedes cambiar el código porque tiene %d ítem(s) vinculado(s).', $usos),
                'errors'  => ['codigo' => 'Código bloqueado por uso.'],
                'data'    => [],
            ];
        }

        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'], $id)) {
            return ['ok' => false, 'message' => 'Este código ya está en uso.', 'errors' => ['codigo' => 'Duplicado.'], 'data' => []];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, $empresaId, array_merge($data, ['updated_by' => $actorId]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_CATEGORIA_ITEM',
            'item_categorias',
            $id,
            ['codigo' => $actual['codigo'], 'nombre' => $actual['nombre']],
            ['codigo' => $data['codigo'], 'nombre' => $data['nombre']],
            $actorId,
            $empresaId
        );

        return ['ok' => true, 'message' => 'Categoría actualizada correctamente.', 'errors' => [], 'data' => ['id' => $id]];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $id, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La categoría no existe.', 'data' => []];
        }

        $usos = $this->repository->contarItemsVinculados($id, $empresaId);
        if ($usos > 0) {
            return [
                'ok'      => false,
                'message' => sprintf('No se puede eliminar la categoría porque tiene %d ítem(s) asociado(s).', $usos),
                'data'    => [],
            ];
        }

        $codigoOriginal = (string) $actual['codigo'];
        $sufijo = '__D' . $id;
        $codigoArchivado = substr($codigoOriginal, 0, max(1, 30 - strlen($sufijo))) . $sufijo;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($id, $empresaId, $codigoArchivado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_CATEGORIA_ITEM',
            'item_categorias',
            $id,
            ['codigo' => $codigoOriginal, 'nombre' => $actual['nombre']],
            ['eliminado_logico' => true, 'codigo_archivado' => $codigoArchivado],
            $actorId,
            $empresaId
        );

        return ['ok' => true, 'message' => sprintf('Categoría "%s" eliminada correctamente.', (string) $actual['nombre']), 'data' => ['id' => $id]];
    }
}
