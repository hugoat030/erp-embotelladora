<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Seguridad\CargoRepository;
use App\Repositories\Seguridad\SessionRepository;
use App\Repositories\Seguridad\UsuarioRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

class UsuarioService
{
    private PDO $pdo;
    private UsuarioRepository $usuarioRepository;
    private CargoRepository $cargoRepository;
    private AlmacenRepository $almacenRepository;
    private SessionRepository $sessionRepository;
    private SessionManager $sessionManager;
    private AuditLogger $auditLogger;

    public function __construct(
        ?UsuarioRepository $usuarioRepository = null,
        ?CargoRepository $cargoRepository = null,
        ?SessionRepository $sessionRepository = null,
        ?SessionManager $sessionManager = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?AlmacenRepository $almacenRepository = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository($this->pdo);
        $this->cargoRepository = $cargoRepository ?? new CargoRepository($this->pdo);
        $this->almacenRepository = $almacenRepository ?? new AlmacenRepository($this->pdo);
        $this->sessionRepository = $sessionRepository ?? new SessionRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->sessionManager = $sessionManager ?? new SessionManager($this->sessionRepository, $this->auditLogger);
    }

    /**
     * @param array{q?: string, cargo_id?: int, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(
        int $empresaId,
        array $filtros,
        int $page,
        int $perPage,
        int $timeoutMinutes
    ): array {
        $fechaLimite = (new DateTimeImmutable('now'))
            ->modify(sprintf('-%d minutes', max(1, $timeoutMinutes)))
            ->format('Y-m-d H:i:s');

        $resultado = $this->usuarioRepository->paginar($empresaId, $filtros, $page, $perPage, $fechaLimite);
        $ahora = new DateTimeImmutable('now');

        $items = [];
        foreach ($resultado['items'] as $row) {
            $bloqueado = false;
            if (!empty($row['bloqueado_hasta'])) {
                try {
                    $bloqueado = (new DateTimeImmutable((string) $row['bloqueado_hasta'])) > $ahora;
                } catch (Throwable) {
                    $bloqueado = false;
                }
            }

            $almacenIds = [];
            if (!empty($row['almacen_ids_csv'])) {
                foreach (explode(',', (string) $row['almacen_ids_csv']) as $aid) {
                    $num = (int) trim($aid);
                    if ($num > 0) {
                        $almacenIds[] = $num;
                    }
                }
            }

            $items[] = [
                'id'                     => (int) $row['id'],
                'usuario'                => (string) $row['usuario'],
                'nombres'                => (string) $row['nombres'],
                'apellidos'              => (string) $row['apellidos'],
                'nombre_completo'        => trim((string) $row['nombres'] . ' ' . (string) $row['apellidos']),
                'correo'                 => $row['correo'] !== null ? (string) $row['correo'] : '',
                'celular'                => $row['celular'] !== null ? (string) $row['celular'] : '',
                'cargo_id'               => (int) $row['cargo_id'],
                'cargo_codigo'           => (string) $row['cargo_codigo'],
                'cargo_nombre'           => (string) $row['cargo_nombre'],
                'cargo_es_sistema'       => (bool) $row['cargo_es_sistema'],
                'estado'                 => (string) $row['estado'],
                'acceso_todos_almacenes' => (bool) ($row['acceso_todos_almacenes'] ?? true),
                'almacen_ids'            => $almacenIds,
                'debe_cambiar_clave'     => (bool) $row['debe_cambiar_clave'],
                'bloqueado'              => $bloqueado,
                'sesiones_activas'       => (int) $row['sesiones_activas'],
                'ultimo_acceso_ui'       => !empty($row['ultimo_acceso_at'])
                    ? self::formatearFechaUi((string) $row['ultimo_acceso_at'])
                    : 'Sin ingresos',
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $resultado['meta'],
            'resumen' => $resultado['resumen'],
        ];
    }

    /**
     * Crea un usuario interno con contraseña temporal y asignación de cargo RBAC.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        $errors = [];

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'])) {
            $errors['usuario'] = 'Este nombre de usuario ya está registrado.';
        }

        if (!empty($data['correo']) && $this->usuarioRepository->existeCorreo((string) $data['correo'])) {
            $errors['correo'] = 'Este correo electrónico ya pertenece a otro usuario.';
        }

        $cargo = $this->cargoRepository->buscarPorId((int) $data['cargo_id'], $empresaId);
        if ($cargo === null || ($cargo['estado'] ?? '') !== 'ACTIVO') {
            $errors['cargo_id'] = 'El cargo seleccionado no existe o se encuentra inactivo.';
        }

        $accesoTodos = !empty($data['acceso_todos_almacenes']);
        $almacenIdsValidos = $accesoTodos
            ? []
            : $this->almacenRepository->filtrarIdsValidosEmpresa($empresaId, (array) ($data['almacen_ids'] ?? []));

        if (!$accesoTodos && empty($almacenIdsValidos)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén válido.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $passwordHash = password_hash((string) $data['password_temporal'], PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->usuarioRepository->crear([
                'empresa_id'             => $empresaId,
                'cargo_id'               => (int) $data['cargo_id'],
                'usuario'                => (string) $data['usuario'],
                'password_hash'          => $passwordHash,
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'acceso_todos_almacenes' => $accesoTodos,
                'debe_cambiar_clave'     => (bool) $data['debe_cambiar_clave'],
                'created_by'             => $actorId,
            ]);
            if (!$accesoTodos) {
                $this->almacenRepository->sincronizarAlmacenesUsuario($nuevoId, $almacenIdsValidos, $actorId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_USUARIO',
            'usuarios',
            $nuevoId,
            null,
            [
                'usuario'                => (string) $data['usuario'],
                'nombre_completo'        => trim((string) $data['nombres'] . ' ' . (string) $data['apellidos']),
                'cargo_id'               => (int) $data['cargo_id'],
                'cargo_codigo'           => (string) ($cargo['codigo'] ?? ''),
                'acceso_todos_almacenes' => $accesoTodos,
                'almacen_ids'            => $almacenIdsValidos,
                'debe_cambiar_clave'     => (bool) $data['debe_cambiar_clave'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Usuario "@%s" creado correctamente.', (string) $data['usuario']),
            'errors'  => [],
            'data'    => ['id' => $nuevoId],
        ];
    }

    /**
     * Edita datos de perfil y cargo RBAC de un usuario con protección Anti-Lockout.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, array $data, int $actorId): array
    {
        $usuarioId = (int) $data['id'];
        $actual = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'errors'  => ['id' => 'Usuario no encontrado.'],
                'data'    => [],
            ];
        }

        $errors = [];

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'], $usuarioId)) {
            $errors['usuario'] = 'Este nombre de usuario ya está en uso.';
        }

        if (!empty($data['correo']) && $this->usuarioRepository->existeCorreo((string) $data['correo'], $usuarioId)) {
            $errors['correo'] = 'Este correo electrónico ya está en uso por otro usuario.';
        }

        $nuevoCargo = $this->cargoRepository->buscarPorId((int) $data['cargo_id'], $empresaId);
        if ($nuevoCargo === null || ($nuevoCargo['estado'] ?? '') !== 'ACTIVO') {
            $errors['cargo_id'] = 'El cargo seleccionado no existe o se encuentra inactivo.';
        }

        // Protección Anti-Lockout: impedir quitar el cargo ADMIN al último administrador activo
        $eraSistema = !empty($actual['cargo_es_sistema']);
        $seraSistema = $nuevoCargo !== null && !empty($nuevoCargo['es_sistema']);
        if ($eraSistema && !$seraSistema) {
            $otrosAdmins = $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId);
            if ($otrosAdmins <= 0) {
                $errors['cargo_id'] = 'No puedes cambiar el cargo del último Administrador activo del sistema.';
            }
        }

        $accesoTodos = !empty($data['acceso_todos_almacenes']);
        $almacenIdsValidos = $accesoTodos
            ? []
            : $this->almacenRepository->filtrarIdsValidosEmpresa($empresaId, (array) ($data['almacen_ids'] ?? []));

        if (!$accesoTodos && empty($almacenIdsValidos)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén válido.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $almacenIdsAnteriores = $this->almacenRepository->obtenerIdsAsignadosUsuario($usuarioId);

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->actualizar($usuarioId, $empresaId, [
                'cargo_id'               => (int) $data['cargo_id'],
                'usuario'                => (string) $data['usuario'],
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'acceso_todos_almacenes' => $accesoTodos,
                'updated_by'             => $actorId,
            ]);
            $this->almacenRepository->sincronizarAlmacenesUsuario(
                $usuarioId,
                $accesoTodos ? [] : $almacenIdsValidos,
                $actorId
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Si el usuario se editó a sí mismo, actualizar datos básicos en sesión
        if ($usuarioId === $actorId) {
            $_SESSION['user_usuario'] = (string) $data['usuario'];
            $_SESSION['user_name'] = trim((string) $data['nombres'] . ' ' . (string) $data['apellidos']);
        }

        $this->auditLogger->registrar(
            'EDITAR_USUARIO',
            'usuarios',
            $usuarioId,
            [
                'usuario'                => $actual['usuario'],
                'nombres'                => $actual['nombres'],
                'apellidos'              => $actual['apellidos'],
                'correo'                 => $actual['correo'],
                'celular'                => $actual['celular'],
                'cargo_id'               => (int) $actual['cargo_id'],
                'cargo_codigo'           => (string) $actual['cargo_codigo'],
                'acceso_todos_almacenes' => (bool) ($actual['acceso_todos_almacenes'] ?? true),
                'almacen_ids'            => $almacenIdsAnteriores,
            ],
            [
                'usuario'                => (string) $data['usuario'],
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'cargo_id'               => (int) $data['cargo_id'],
                'cargo_codigo'           => (string) ($nuevoCargo['codigo'] ?? ''),
                'acceso_todos_almacenes' => $accesoTodos,
                'almacen_ids'            => $almacenIdsValidos,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Datos del usuario actualizados correctamente.',
            'errors'  => [],
            'data'    => ['id' => $usuarioId],
        ];
    }

    /**
     * Activa o desactiva un usuario (borrado lógico + Kill Switch instantáneo de sesiones).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $usuarioId, string $nuevoEstado, int $actorId): array
    {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            if ($usuarioId === $actorId) {
                return [
                    'ok'      => false,
                    'message' => 'No puedes desactivar tu propia cuenta mientras tienes sesión abierta.',
                    'data'    => [],
                ];
            }

            if (!empty($usuario['cargo_es_sistema'])) {
                $otrosAdmins = $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId);
                if ($otrosAdmins <= 0) {
                    return [
                        'ok'      => false,
                        'message' => 'No se puede desactivar al último Administrador activo del sistema.',
                        'data'    => [],
                    ];
                }
            }
        }

        $estadoAnterior = (string) $usuario['estado'];
        if ($estadoAnterior === $nuevoEstado) {
            return [
                'ok'      => true,
                'message' => 'El usuario ya se encontraba en ese estado.',
                'data'    => ['id' => $usuarioId, 'estado' => $nuevoEstado],
            ];
        }

        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $sesionesRevocadas = 0;

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->cambiarEstado($usuarioId, $empresaId, $nuevoEstado, $actorId);
            if ($nuevoEstado === 'INACTIVO') {
                $sesionesRevocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, null);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_USUARIO',
            'usuarios',
            $usuarioId,
            ['estado' => $estadoAnterior],
            [
                'estado'             => $nuevoEstado,
                'usuario'            => (string) $usuario['usuario'],
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
            $actorId,
            $empresaId
        );

        $mensaje = $nuevoEstado === 'ACTIVO'
            ? sprintf('Usuario "@%s" activado correctamente.', (string) $usuario['usuario'])
            : sprintf(
                'Usuario "@%s" desactivado%s.',
                (string) $usuario['usuario'],
                $sesionesRevocadas > 0 ? sprintf(' y se cerraron %d sesión(es) activa(s)', $sesionesRevocadas) : ''
            );

        return [
            'ok'      => true,
            'message' => $mensaje,
            'data'    => [
                'id'                 => $usuarioId,
                'estado'             => $nuevoEstado,
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
        ];
    }

    /**
     * Asigna una contraseña temporal, activa cambio obligatorio y cierra todas las sesiones activas del usuario.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function resetearClave(
        int $empresaId,
        int $usuarioId,
        string $passwordTemporal,
        bool $debeCambiarClave,
        int $actorId
    ): array {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        if ($usuarioId === $actorId) {
            return [
                'ok'      => false,
                'message' => 'Para cambiar tu propia contraseña utiliza la sección "Mi Cuenta".',
                'data'    => [],
            ];
        }

        $hash = password_hash($passwordTemporal, PASSWORD_DEFAULT);
        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->actualizarPassword($usuarioId, $hash, $debeCambiarClave, $actorId);
            $sesionesRevocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, null);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'RESETEAR_CLAVE_USUARIO',
            'usuarios',
            $usuarioId,
            ['debe_cambiar_clave' => (bool) $usuario['debe_cambiar_clave']],
            [
                'usuario'            => (string) $usuario['usuario'],
                'debe_cambiar_clave' => $debeCambiarClave,
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Contraseña temporal asignada a "@%s" (%d sesión(es) cerrada(s)).',
                (string) $usuario['usuario'],
                $sesionesRevocadas
            ),
            'data'    => [
                'id'                 => $usuarioId,
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
        ];
    }

    /**
     * Cierra remotamente todas las sesiones activas de un usuario en todos sus dispositivos.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cerrarSesiones(int $empresaId, int $usuarioId, int $actorId): array
    {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $exceptoHash = $usuarioId === $actorId ? $this->sessionManager->obtenerHashTokenActual() : null;
        $revocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, $exceptoHash);

        $this->auditLogger->registrar(
            'REVOCAR_SESIONES_USUARIO',
            'user_sessions',
            $usuarioId,
            null,
            [
                'usuario_objetivo'   => (string) $usuario['usuario'],
                'sesiones_revocadas' => $revocadas,
                'mantuvo_actual'     => $usuarioId === $actorId,
            ],
            $actorId,
            $empresaId
        );

        $mensaje = $revocadas > 0
            ? sprintf('Se cerraron %d sesión(es) activa(s) de "@%s".', $revocadas, (string) $usuario['usuario'])
            : sprintf('"@%s" no tenía otras sesiones activas para cerrar.', (string) $usuario['usuario']);

        return [
            'ok'      => true,
            'message' => $mensaje,
            'data'    => [
                'id'                 => $usuarioId,
                'sesiones_revocadas' => $revocadas,
            ],
        ];
    }

    private static function formatearFechaUi(string $fechaDb): string
    {
        try {
            return (new DateTimeImmutable($fechaDb))->format('d/m/Y H:i');
        } catch (Throwable) {
            return $fechaDb;
        }
    }
}
