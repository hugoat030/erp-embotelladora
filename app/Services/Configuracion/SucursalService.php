<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Core\Database;
use App\Repositories\Configuracion\SucursalRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class SucursalService
{
    public const TIPO_ETIQUETAS = [
        'PLANTA'              => 'Planta Industrial',
        'CENTRO_DISTRIBUCION' => 'Centro de Distribución',
        'PUNTO_VENTA'         => 'Punto de Venta',
        'SEDE_ADMINISTRATIVA' => 'Sede Administrativa',
    ];

    private PDO $pdo;
    private SucursalRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?SucursalRepository $repository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new SucursalRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, tipo?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo'];
            $items[] = [
                'id'                => (int) $row['id'],
                'codigo'            => (string) $row['codigo'],
                'nombre'            => (string) $row['nombre'],
                'tipo'              => $tipo,
                'tipo_etiqueta'     => self::TIPO_ETIQUETAS[$tipo] ?? $tipo,
                'direccion'         => (string) ($row['direccion'] ?? ''),
                'telefono'          => (string) ($row['telefono'] ?? ''),
                'es_principal'      => (bool) $row['es_principal'],
                'estado'            => (string) $row['estado'],
                'almacenes_total'   => (int) $row['almacenes_total'],
                'almacenes_activos' => (int) $row['almacenes_activos'],
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $res['meta'],
            'resumen' => $res['resumen'],
        ];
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
                'message' => 'Ya existe una sucursal con ese código.',
                'errors'  => ['codigo' => 'Este código ya está registrado en la empresa.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->repository->crear(array_merge($data, [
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
            'CREAR_SUCURSAL',
            'sucursales',
            $nuevoId,
            null,
            [
                'codigo' => $data['codigo'],
                'nombre' => $data['nombre'],
                'tipo'   => $data['tipo'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Sucursal "%s" creada correctamente.', (string) $data['nombre']),
            'errors'  => [],
            'data'    => ['id' => $nuevoId],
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
            return [
                'ok'      => false,
                'message' => 'La sucursal solicitada no existe.',
                'errors'  => ['id' => 'Sucursal no encontrada.'],
                'data'    => [],
            ];
        }

        // Inmutabilidad condicional de código: solo editable si no es principal y tiene 0 almacenes vinculados
        $almacenesTotales = $this->repository->contarAlmacenesTotales($id);
        $codigoBloqueado = !empty($actual['es_principal']) || $almacenesTotales > 0;
        $codigoActual = (string) $actual['codigo'];

        if ($codigoBloqueado && (string) $data['codigo'] !== $codigoActual) {
            $motivo = !empty($actual['es_principal'])
                ? 'El código de la sucursal/planta principal no puede modificarse.'
                : sprintf(
                    'No puedes modificar el código porque esta sucursal ya tiene %d almacén(es) vinculado(s).',
                    $almacenesTotales
                );

            return [
                'ok'      => false,
                'message' => $motivo,
                'errors'  => ['codigo' => $motivo],
                'data'    => [],
            ];
        }

        $data['codigo'] = $codigoBloqueado ? $codigoActual : (string) $data['codigo'];

        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'], $id)) {
            return [
                'ok'      => false,
                'message' => 'Ya existe otra sucursal con ese código.',
                'errors'  => ['codigo' => 'Este código ya está en uso.'],
                'data'    => [],
            ];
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
            'EDITAR_SUCURSAL',
            'sucursales',
            $id,
            [
                'codigo'    => $actual['codigo'],
                'nombre'    => $actual['nombre'],
                'tipo'      => $actual['tipo'],
                'direccion' => $actual['direccion'],
            ],
            [
                'codigo'    => $data['codigo'],
                'nombre'    => $data['nombre'],
                'tipo'      => $data['tipo'],
                'direccion' => $data['direccion'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Sucursal actualizada correctamente.',
            'errors'  => [],
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $id, string $nuevoEstado, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'La sucursal solicitada no existe.',
                'data'    => [],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            if (!empty($actual['es_principal'])) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede desactivar la sucursal/planta principal.',
                    'data'    => [],
                ];
            }

            $almacenesActivos = $this->repository->contarAlmacenesActivos($id);
            if ($almacenesActivos > 0) {
                return [
                    'ok'      => false,
                    'message' => sprintf('Esta sucursal tiene %d almacén(es) activo(s). Desactívalos o reubícalos primero.', $almacenesActivos),
                    'data'    => [],
                ];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->cambiarEstado($id, $empresaId, $nuevoEstado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_SUCURSAL',
            'sucursales',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $nuevoEstado, 'codigo' => $actual['codigo']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Sucursal "%s" %s correctamente.', (string) $actual['nombre'], $nuevoEstado === 'ACTIVO' ? 'activada' : 'desactivada'),
            'data'    => ['id' => $id, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * Elimina lógicamente (`deleted_at`) una sucursal no principal con 0 almacenes vinculados,
     * liberando su código único para reutilización y dejando rastro en Auditoría Forense.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $id, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'La sucursal solicitada no existe o ya fue eliminada.',
                'data'    => [],
            ];
        }

        if (!empty($actual['es_principal'])) {
            return [
                'ok'      => false,
                'message' => 'No se puede eliminar la sucursal/planta principal.',
                'data'    => [],
            ];
        }

        $almacenesTotales = $this->repository->contarAlmacenesTotales($id);
        if ($almacenesTotales > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar esta sucursal porque tiene %d almacén(es) vinculado(s). Reubícalos o desactívala primero.',
                    $almacenesTotales
                ),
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
            'ELIMINAR_SUCURSAL',
            'sucursales',
            $id,
            [
                'codigo'    => $codigoOriginal,
                'nombre'    => (string) $actual['nombre'],
                'tipo'      => (string) $actual['tipo'],
                'direccion' => $actual['direccion'],
                'estado'    => (string) $actual['estado'],
            ],
            [
                'eliminado_logico' => true,
                'codigo_archivado' => $codigoArchivado,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Sucursal "%s" (%s) eliminada correctamente.', (string) $actual['nombre'], $codigoOriginal),
            'data'    => ['id' => $id],
        ];
    }
}
