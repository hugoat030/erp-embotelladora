<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Seguridad\CargoRepository;
use App\Repositories\Seguridad\PermisoRepository;
use App\Repositories\Seguridad\UsuarioRolPermisoRepository;
use PDO;
use Throwable;

class CargoService
{
    /**
     * Permisos críticos que nunca pueden retirarse del cargo de sistema (ADMIN) — protección Anti-Lockout.
     */
    private const PERMISOS_PROTEGIDOS_ADMIN = PermisoResolverService::PERMISOS_PROTEGIDOS_ADMIN;

    private PDO $pdo;
    private CargoRepository $cargoRepository;
    private PermisoRepository $permisoRepository;
    private UsuarioRolPermisoRepository $rolPermisoRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?CargoRepository $cargoRepository = null,
        ?PermisoRepository $permisoRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?UsuarioRolPermisoRepository $rolPermisoRepository = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->cargoRepository = $cargoRepository ?? new CargoRepository($this->pdo);
        $this->permisoRepository = $permisoRepository ?? new PermisoRepository($this->pdo);
        $this->rolPermisoRepository = $rolPermisoRepository ?? new UsuarioRolPermisoRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $resultado = $this->cargoRepository->paginar($empresaId, $filtros, $page, $perPage);
        $totalCatalogo = count($this->permisoRepository->listarTodos());

        $items = [];
        foreach ($resultado['items'] as $row) {
            $items[] = [
                'id'               => (int) $row['id'],
                'codigo'           => (string) $row['codigo'],
                'nombre'           => (string) $row['nombre'],
                'descripcion'      => $row['descripcion'] !== null ? (string) $row['descripcion'] : '',
                'es_sistema'       => (bool) $row['es_sistema'],
                'permisos_version' => (int) $row['permisos_version'],
                'estado'           => (string) $row['estado'],
                'usuarios_total'   => (int) $row['usuarios_total'],
                'usuarios_activos' => (int) $row['usuarios_activos'],
                'permisos_total'   => (int) $row['permisos_total'],
                'catalogo_total'   => $totalCatalogo,
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $resultado['meta'],
            'resumen' => $resultado['resumen'],
        ];
    }

    /**
     * Obtiene la matriz completa de permisos agrupada por módulo y recurso, junto con los asignados al cargo.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerMatrizCargo(int $cargoId, int $empresaId): array
    {
        $cargo = $this->cargoRepository->buscarPorId($cargoId, $empresaId);
        if ($cargo === null) {
            return [
                'ok'      => false,
                'message' => 'El cargo solicitado no existe.',
                'data'    => [],
            ];
        }

        $todos = $this->permisoRepository->listarTodos();
        $asignados = $this->permisoRepository->obtenerIdsPorCargo($cargoId);
        $esSistema = (bool) $cargo['es_sistema'];

        $bloqueados = [];
        $modulos = [];

        foreach ($todos as $p) {
            $permisoId = (int) $p['id'];
            $codigo = (string) $p['codigo'];
            $modulo = (string) $p['modulo'];
            $recurso = (string) $p['recurso'];

            $estaBloqueado = $esSistema && in_array($codigo, self::PERMISOS_PROTEGIDOS_ADMIN, true);
            if ($estaBloqueado) {
                $bloqueados[] = $permisoId;
            }

            if (!isset($modulos[$modulo])) {
                $modulos[$modulo] = [
                    'codigo'   => $modulo,
                    'nombre'   => (string) $p['modulo_nombre'],
                    'recursos' => [],
                ];
            }

            if (!isset($modulos[$modulo]['recursos'][$recurso])) {
                $modulos[$modulo]['recursos'][$recurso] = [
                    'codigo'   => $recurso,
                    'nombre'   => (string) $p['recurso_nombre'],
                    'permisos' => [],
                ];
            }

            $modulos[$modulo]['recursos'][$recurso]['permisos'][] = [
                'id'            => $permisoId,
                'accion'        => (string) $p['accion'],
                'accion_nombre' => (string) $p['accion_nombre'],
                'codigo'        => $codigo,
                'descripcion'   => $p['descripcion'] !== null ? (string) $p['descripcion'] : '',
                'asignado'      => in_array($permisoId, $asignados, true) || $estaBloqueado,
                'bloqueado'     => $estaBloqueado,
            ];
        }

        // Reindexar arreglos para JSON limpio
        $modulosLista = [];
        foreach ($modulos as $mod) {
            $mod['recursos'] = array_values($mod['recursos']);
            $modulosLista[] = $mod;
        }

        return [
            'ok'      => true,
            'message' => 'Matriz de permisos cargada correctamente.',
            'data'    => [
                'cargo' => [
                    'id'               => (int) $cargo['id'],
                    'codigo'           => (string) $cargo['codigo'],
                    'nombre'           => (string) $cargo['nombre'],
                    'descripcion'      => $cargo['descripcion'] !== null ? (string) $cargo['descripcion'] : '',
                    'es_sistema'       => $esSistema,
                    'estado'           => (string) $cargo['estado'],
                    'permisos_version' => (int) $cargo['permisos_version'],
                ],
                'modulos'             => $modulosLista,
                'permisos_asignados'  => array_values(array_unique(array_merge($asignados, $bloqueados))),
                'permisos_bloqueados' => $bloqueados,
                'total_permisos'      => count($todos),
            ],
        ];
    }

    /**
     * Crea un nuevo cargo personalizado.
     *
     * @param array{codigo: string, nombre: string, descripcion: ?string} $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        if ($this->cargoRepository->existeCodigo($empresaId, $data['codigo'])) {
            return [
                'ok'      => false,
                'message' => 'Ya existe un cargo con ese código.',
                'errors'  => ['codigo' => 'Este código de cargo ya está registrado.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->cargoRepository->crear([
                'empresa_id'  => $empresaId,
                'codigo'      => $data['codigo'],
                'nombre'      => $data['nombre'],
                'descripcion' => $data['descripcion'],
                'created_by'  => $actorId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_CARGO',
            'cargos',
            $nuevoId,
            null,
            [
                'codigo'      => $data['codigo'],
                'nombre'      => $data['nombre'],
                'descripcion' => $data['descripcion'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Cargo creado correctamente. Ahora puedes asignar sus permisos.',
            'errors'  => [],
            'data'    => ['id' => $nuevoId],
        ];
    }

    /**
     * Actualiza datos descriptivos de un cargo existente.
     *
     * @param array{id: int, codigo: string, nombre: string, descripcion: ?string} $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, array $data, int $actorId): array
    {
        $actual = $this->cargoRepository->buscarPorId($data['id'], $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El cargo solicitado no existe.',
                'errors'  => ['id' => 'Cargo no encontrado.'],
                'data'    => [],
            ];
        }

        // Inmutabilidad condicional de código: solo editable si no es de sistema y tiene 0 usuarios asignados
        $usuariosTotales = $this->cargoRepository->contarUsuariosTotales((int) $actual['id']);
        $codigoBloqueado = !empty($actual['es_sistema']) || $usuariosTotales > 0;
        $codigoActual = (string) $actual['codigo'];

        if ($codigoBloqueado && $data['codigo'] !== $codigoActual) {
            $motivo = !empty($actual['es_sistema'])
                ? 'El código del cargo principal del sistema no puede modificarse.'
                : sprintf(
                    'No puedes modificar el código porque este cargo ya tiene %d usuario(s) asignado(s).',
                    $usuariosTotales
                );

            return [
                'ok'      => false,
                'message' => $motivo,
                'errors'  => ['codigo' => $motivo],
                'data'    => [],
            ];
        }

        $codigoFinal = $codigoBloqueado ? $codigoActual : $data['codigo'];

        if ($this->cargoRepository->existeCodigo($empresaId, $codigoFinal, (int) $actual['id'])) {
            return [
                'ok'      => false,
                'message' => 'Ya existe otro cargo con ese código.',
                'errors'  => ['codigo' => 'Este código ya está en uso por otro cargo.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->cargoRepository->actualizar((int) $actual['id'], $empresaId, [
                'codigo'      => $codigoFinal,
                'nombre'      => $data['nombre'],
                'descripcion' => $data['descripcion'],
                'updated_by'  => $actorId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_CARGO',
            'cargos',
            (int) $actual['id'],
            [
                'codigo'      => $actual['codigo'],
                'nombre'      => $actual['nombre'],
                'descripcion' => $actual['descripcion'],
            ],
            [
                'codigo'      => $codigoFinal,
                'nombre'      => $data['nombre'],
                'descripcion' => $data['descripcion'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Cargo actualizado correctamente.',
            'errors'  => [],
            'data'    => ['id' => (int) $actual['id']],
        ];
    }

    /**
     * Actualiza la matriz de permisos de un cargo con garantías de integridad y propagación en vivo.
     *
     * @param array<int, int> $permisoIdsSolicitados
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function guardarPermisos(int $empresaId, int $cargoId, array $permisoIdsSolicitados, int $actorId): array
    {
        $cargo = $this->cargoRepository->buscarPorId($cargoId, $empresaId);
        if ($cargo === null) {
            return [
                'ok'      => false,
                'message' => 'El cargo solicitado no existe.',
                'data'    => [],
            ];
        }

        $catalogo = $this->permisoRepository->listarTodos();
        $porId = [];
        $verPorRecurso = [];
        $idPorCodigo = [];

        foreach ($catalogo as $p) {
            $id = (int) $p['id'];
            $claveRecurso = (string) $p['modulo'] . '.' . (string) $p['recurso'];
            $porId[$id] = $p;
            $idPorCodigo[(string) $p['codigo']] = $id;
            if ((string) $p['accion'] === 'ver') {
                $verPorRecurso[$claveRecurso] = $id;
            }
        }

        // Filtrar solo IDs válidos y aplicar dependencia automática: cualquier acción exige permiso `ver`
        $finalIds = [];
        foreach ($permisoIdsSolicitados as $pid) {
            if (!isset($porId[$pid])) {
                continue;
            }
            $finalIds[$pid] = $pid;
            $claveRecurso = (string) $porId[$pid]['modulo'] . '.' . (string) $porId[$pid]['recurso'];
            if (isset($verPorRecurso[$claveRecurso])) {
                $verId = $verPorRecurso[$claveRecurso];
                $finalIds[$verId] = $verId;
            }
        }

        // Protección Anti-Lockout en cargo de sistema (ADMIN)
        if (!empty($cargo['es_sistema'])) {
            foreach (self::PERMISOS_PROTEGIDOS_ADMIN as $codigoProtegido) {
                if (isset($idPorCodigo[$codigoProtegido])) {
                    $pid = $idPorCodigo[$codigoProtegido];
                    $finalIds[$pid] = $pid;
                }
            }
        }

        $listaFinalIds = array_values($finalIds);
        sort($listaFinalIds);

        $codigosAnteriores = $this->permisoRepository->obtenerCodigosPorCargo($cargoId);

        $this->pdo->beginTransaction();
        try {
            $this->permisoRepository->sincronizarPermisosCargo($cargoId, $listaFinalIds, $actorId);
            $nuevaVersion = $this->cargoRepository->incrementarVersionPermisos($cargoId, $empresaId, $actorId);
            $usuariosAfectados = $this->rolPermisoRepository->incrementarVersionPermisosPorCargo($cargoId, $empresaId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $codigosNuevos = $this->permisoRepository->obtenerCodigosPorCargo($cargoId);

        // Si el administrador tiene asignado este cargo (principal o secundario), refrescar su sesión de inmediato
        $actorCargoIds = is_array($_SESSION['user_cargo_ids'] ?? null)
            ? array_map('intval', $_SESSION['user_cargo_ids'])
            : [(int) ($_SESSION['cargo_id'] ?? 0)];
        if (in_array($cargoId, $actorCargoIds, true) && !empty($_SESSION['user_id'])) {
            $sessionManager = new SessionManager(null, $this->auditLogger);
            $nuevaVerActor = (int) ($_SESSION['user_permisos_version'] ?? 1) + 1;
            $sessionManager->refrescarContextoPermisosEnSesion((int) $_SESSION['user_id'], $nuevaVerActor);
        }

        $this->auditLogger->registrar(
            'ACTUALIZAR_PERMISOS_CARGO',
            'cargos',
            $cargoId,
            ['permisos' => $codigosAnteriores, 'total' => count($codigosAnteriores)],
            [
                'permisos'           => $codigosNuevos,
                'total'              => count($codigosNuevos),
                'permisos_version'   => $nuevaVersion,
                'usuarios_afectados' => $usuariosAfectados,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Permisos de "%s" actualizados (%d activos). Los cambios aplican de inmediato.',
                (string) $cargo['nombre'],
                count($codigosNuevos)
            ),
            'data'    => [
                'cargo_id'         => $cargoId,
                'total_asignados'  => count($codigosNuevos),
                'permisos_version' => $nuevaVersion,
            ],
        ];
    }

    /**
     * Activa o desactiva un cargo (borrado lógico) con validaciones anti-lockout.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $cargoId, string $nuevoEstado, int $actorId): array
    {
        $cargo = $this->cargoRepository->buscarPorId($cargoId, $empresaId);
        if ($cargo === null) {
            return [
                'ok'      => false,
                'message' => 'El cargo solicitado no existe.',
                'data'    => [],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            if (!empty($cargo['es_sistema'])) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede desactivar el cargo principal del sistema (Administrador).',
                    'data'    => [],
                ];
            }

            $usuariosActivos = $this->cargoRepository->contarUsuariosActivos($cargoId);
            if ($usuariosActivos > 0) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'No se puede desactivar este cargo porque tiene %d usuario(s) activo(s) asignado(s). Reasígnalos primero.',
                        $usuariosActivos
                    ),
                    'data'    => [],
                ];
            }
        }

        $estadoAnterior = (string) $cargo['estado'];
        if ($estadoAnterior === $nuevoEstado) {
            return [
                'ok'      => true,
                'message' => 'El cargo ya se encontraba en ese estado.',
                'data'    => ['cargo_id' => $cargoId, 'estado' => $nuevoEstado],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->cargoRepository->cambiarEstado($cargoId, $empresaId, $nuevoEstado, $actorId);
            $this->rolPermisoRepository->incrementarVersionPermisosPorCargo($cargoId, $empresaId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_CARGO',
            'cargos',
            $cargoId,
            ['estado' => $estadoAnterior],
            ['estado' => $nuevoEstado, 'codigo' => (string) $cargo['codigo']],
            $actorId,
            $empresaId
        );

        $accionTxt = $nuevoEstado === 'ACTIVO' ? 'activado' : 'desactivado';

        return [
            'ok'      => true,
            'message' => sprintf('Cargo "%s" %s correctamente.', (string) $cargo['nombre'], $accionTxt),
            'data'    => ['cargo_id' => $cargoId, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * Elimina lógicamente (`deleted_at`) un cargo personalizado que NO tenga ningún usuario asignado,
     * liberando su código único para reutilización y dejando rastro en Auditoría Forense.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $cargoId, int $actorId): array
    {
        $cargo = $this->cargoRepository->buscarPorId($cargoId, $empresaId);
        if ($cargo === null) {
            return [
                'ok'      => false,
                'message' => 'El cargo solicitado no existe o ya fue eliminado.',
                'data'    => [],
            ];
        }

        if (!empty($cargo['es_sistema'])) {
            return [
                'ok'      => false,
                'message' => 'No se puede eliminar el cargo principal del sistema (Administrador).',
                'data'    => [],
            ];
        }

        $usuariosTotales = $this->cargoRepository->contarUsuariosTotales($cargoId);
        if ($usuariosTotales > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar este cargo porque tiene %d usuario(s) asignado(s). Desactívalo o reasigna sus usuarios primero.',
                    $usuariosTotales
                ),
                'data'    => [],
            ];
        }

        $codigoOriginal = (string) $cargo['codigo'];
        $sufijo = '__DEL_' . $cargoId;
        $codigoArchivado = substr($codigoOriginal, 0, max(1, 50 - strlen($sufijo))) . $sufijo;
        $permisosAnteriores = $this->permisoRepository->obtenerCodigosPorCargo($cargoId);

        $this->pdo->beginTransaction();
        try {
            $this->cargoRepository->eliminarLogico($cargoId, $empresaId, $codigoArchivado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_CARGO',
            'cargos',
            $cargoId,
            [
                'codigo'      => $codigoOriginal,
                'nombre'      => (string) $cargo['nombre'],
                'descripcion' => $cargo['descripcion'],
                'estado'      => (string) $cargo['estado'],
                'permisos'    => $permisosAnteriores,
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
            'message' => sprintf('Cargo "%s" (%s) eliminado correctamente.', (string) $cargo['nombre'], $codigoOriginal),
            'data'    => ['cargo_id' => $cargoId],
        ];
    }
}
