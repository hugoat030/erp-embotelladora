<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Seguridad\SessionRepository;
use DateTimeImmutable;

class SessionManager
{
    private SessionRepository $sessionRepository;
    private PermisoResolverService $permisoResolver;
    private AlmacenRepository $almacenRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?SessionRepository $sessionRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PermisoResolverService $permisoResolver = null,
        ?AlmacenRepository $almacenRepository = null
    ) {
        $this->sessionRepository = $sessionRepository ?? new SessionRepository();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->permisoResolver = $permisoResolver ?? new PermisoResolverService();
        $this->almacenRepository = $almacenRepository ?? new AlmacenRepository();
    }

    /**
     * Inicia sesión en PHP, carga roles múltiples + excepciones efectivas y registra el token en `user_sessions`.
     *
     * @param array<string, mixed> $user
     */
    public function iniciarSesion(array $user): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $usuarioId = (int) $user['id'];

        $sessionId = $this->sessionRepository->crear(
            (int) ($user['empresa_id'] ?? 1),
            $usuarioId,
            $tokenHash,
            AuditLogger::obtenerIpCliente(),
            AuditLogger::obtenerUserAgent(),
            $ahora
        );

        session_regenerate_id(true);
        $_SESSION['user_id']                = $usuarioId;
        $_SESSION['empresa_id']             = (int) ($user['empresa_id'] ?? 1);
        $_SESSION['user_usuario']           = (string) $user['usuario'];
        $_SESSION['user_name']              = (string) $user['nombre_completo'];
        $_SESSION['debe_cambiar_clave']     = (bool) ($user['debe_cambiar_clave'] ?? false);
        $_SESSION['session_db_id']          = $sessionId;
        $_SESSION['session_token']          = $rawToken;
        $_SESSION['last_activity']          = time();
        $_SESSION['csrf_token']             = bin2hex(random_bytes(32));

        $permisosVersion = (int) ($user['permisos_version'] ?? 1);
        $accesoTodosAlmacenes = (bool) ($user['acceso_todos_almacenes'] ?? true);
        $this->refrescarContextoPermisosEnSesion($usuarioId, $permisosVersion, $accesoTodosAlmacenes);
    }

    /**
     * Recalcula y sincroniza en `$_SESSION` los cargos activos, permisos efectivos,
     * próxima caducidad temporal y alcance de almacenes físicos del usuario.
     *
     * @return array<string, mixed>
     */
    public function refrescarContextoPermisosEnSesion(
        int $usuarioId,
        int $permisosVersion,
        ?bool $accesoTodosAlmacenes = null
    ): array {
        $contexto = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        $principal = $contexto['cargo_principal'];

        if ($accesoTodosAlmacenes === null) {
            $accesoTodosAlmacenes = (bool) ($_SESSION['user_acceso_todos_almacenes'] ?? true);
        }

        $almacenIds = $accesoTodosAlmacenes
            ? []
            : $this->almacenRepository->obtenerIdsAsignadosUsuario($usuarioId);

        $_SESSION['cargo_id']                    = $principal !== null ? (int) $principal['id'] : 0;
        $_SESSION['user_cargo_ids']              = $contexto['cargo_ids'];
        $_SESSION['user_cargo_codigos']          = $contexto['cargo_codigos'];
        $_SESSION['user_cargo_codigo']           = $principal !== null ? (string) $principal['codigo'] : '';
        $_SESSION['user_role']                   = $contexto['roles_resumen'];
        $_SESSION['user_roles_detalle']          = $contexto['roles_detalle'];
        $_SESSION['user_es_admin']               = $contexto['es_admin'];
        $_SESSION['user_permissions']            = $contexto['permisos'];
        $_SESSION['user_permisos_version']       = max(1, $permisosVersion);
        $_SESSION['user_permisos_next_expiry']   = $contexto['proxima_expiracion_ts'];
        $_SESSION['user_acceso_todos_almacenes'] = $accesoTodosAlmacenes;
        $_SESSION['user_almacen_ids']            = $almacenIds;

        return $contexto;
    }

    /**
     * Valida en servidor que la sesión siga activa en `user_sessions`, que el usuario siga ACTIVO
     * con al menos un rol activo (Kill Switch), que no haya vencido la inactividad y sincroniza
     * permisos efectivos en vivo si cambió `usuarios.permisos_version`.
     *
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     session_id: ?int,
     *     remaining_seconds: int,
     *     permisos_version: int,
     *     permisos_cambiaron: bool
     * }
     */
    public function validarSesionActiva(int $timeoutMinutes): array
    {
        if (empty($_SESSION['user_id']) || empty($_SESSION['session_token'])) {
            return [
                'valid'              => false,
                'reason'             => 'no_autenticado',
                'session_id'         => null,
                'remaining_seconds'  => 0,
                'permisos_version'   => 0,
                'permisos_cambiaron' => false,
            ];
        }

        $tokenHash = $this->obtenerHashTokenActual();
        if ($tokenHash === null) {
            return [
                'valid'              => false,
                'reason'             => 'no_autenticado',
                'session_id'         => null,
                'remaining_seconds'  => 0,
                'permisos_version'   => 0,
                'permisos_cambiaron' => false,
            ];
        }

        $registro = $this->sessionRepository->buscarActivaPorToken($tokenHash);

        // Kill Switch: sesión revocada, usuario inactivo/eliminado o sin ningún rol activo
        $motivoRevocacion = null;
        if ($registro === null) {
            $motivoRevocacion = 'sesion_revocada_o_inexistente';
        } elseif (($registro['usuario_estado'] ?? '') !== 'ACTIVO') {
            $motivoRevocacion = 'usuario_inactivo';
        } elseif (!empty($registro['usuario_deleted_at'])) {
            $motivoRevocacion = 'usuario_eliminado';
        } elseif ((int) ($registro['cargos_activos_count'] ?? 0) <= 0) {
            $motivoRevocacion = 'sin_roles_activos';
        }

        if ($motivoRevocacion !== null) {
            $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            if ($registro !== null) {
                $this->sessionRepository->revocarPorToken($tokenHash, $ahora);
                $this->auditLogger->registrar(
                    'SESION_REVOCADA_EN_VIVO',
                    'user_sessions',
                    (int) $registro['id'],
                    null,
                    [
                        'motivo'  => $motivoRevocacion,
                        'usuario' => (string) $registro['usuario'],
                        'ruta'    => (string) ($_SERVER['REQUEST_URI'] ?? ''),
                    ],
                    (int) $registro['usuario_id'],
                    (int) $registro['empresa_id']
                );
            }
            $this->destruirSesionLocal();

            return [
                'valid'              => false,
                'reason'             => 'revocada',
                'session_id'         => null,
                'remaining_seconds'  => 0,
                'permisos_version'   => 0,
                'permisos_cambiaron' => false,
            ];
        }

        $ahora = new DateTimeImmutable('now');
        $ultimaActividad = new DateTimeImmutable((string) $registro['ultima_actividad']);
        $timeoutSeconds = max(60, $timeoutMinutes * 60);
        $transcurridos = max(0, $ahora->getTimestamp() - $ultimaActividad->getTimestamp());

        if ($transcurridos >= $timeoutSeconds) {
            $this->sessionRepository->revocarPorToken($tokenHash, $ahora->format('Y-m-d H:i:s'));
            $this->auditLogger->registrar(
                'SESION_EXPIRADA',
                'user_sessions',
                (int) $registro['id'],
                null,
                ['motivo' => 'inactividad', 'usuario' => (string) $registro['usuario']],
                (int) $registro['usuario_id'],
                (int) $registro['empresa_id']
            );
            $this->destruirSesionLocal();

            return [
                'valid'              => false,
                'reason'             => 'expirada',
                'session_id'         => null,
                'remaining_seconds'  => 0,
                'permisos_version'   => 0,
                'permisos_cambiaron' => false,
            ];
        }

        // Sincronizar matriz RBAC efectiva (multi-rol + excepciones + almacenes) en O(1)
        // si cambió `usuarios.permisos_version` o venció alguna excepción temporal (`expira_at`)
        $usuarioId = (int) $registro['usuario_id'];
        $versionDb = max(1, (int) ($registro['usuario_permisos_version'] ?? 1));
        $versionSesion = (int) ($_SESSION['user_permisos_version'] ?? 0);
        $versionCambio = $versionSesion !== $versionDb;
        $nextExpiry = isset($_SESSION['user_permisos_next_expiry']) ? (int) $_SESSION['user_permisos_next_expiry'] : 0;
        $excepcionVencio = $nextExpiry > 0 && time() >= $nextExpiry;
        $accesoTodosAlmacenes = (bool) ($registro['acceso_todos_almacenes'] ?? true);

        $sesionIncompleta = !isset($_SESSION['user_permissions'])
            || !is_array($_SESSION['user_permissions'])
            || !isset($_SESSION['user_cargo_ids'])
            || !is_array($_SESSION['user_cargo_ids'])
            || !isset($_SESSION['user_almacen_ids'])
            || !is_array($_SESSION['user_almacen_ids']);

        if ($versionCambio || $excepcionVencio || $sesionIncompleta) {
            $permisosAntes = is_array($_SESSION['user_permissions'] ?? null) ? $_SESSION['user_permissions'] : [];
            $nuevoContexto = $this->refrescarContextoPermisosEnSesion($usuarioId, $versionDb, $accesoTodosAlmacenes);
            if ($excepcionVencio) {
                $this->auditLogger->registrar(
                    'EXCEPCION_PERMISO_EXPIRADA',
                    'usuarios',
                    $usuarioId,
                    ['permisos' => $permisosAntes],
                    [
                        'usuario'  => (string) $registro['usuario'],
                        'permisos' => $nuevoContexto['permisos'],
                    ],
                    $usuarioId,
                    (int) $registro['empresa_id']
                );
            }
        }

        $_SESSION['debe_cambiar_clave'] = (bool) ($registro['debe_cambiar_clave'] ?? false);
        $_SESSION['user_usuario']       = (string) $registro['usuario'];
        $_SESSION['user_name']          = trim((string) $registro['nombres'] . ' ' . (string) $registro['apellidos']);
        $_SESSION['session_db_id']      = (int) $registro['id'];

        return [
            'valid'              => true,
            'reason'             => null,
            'session_id'         => (int) $registro['id'],
            'remaining_seconds'  => max(0, $timeoutSeconds - $transcurridos),
            'permisos_version'   => $versionDb,
            'permisos_cambiaron' => $versionCambio || $excepcionVencio,
        ];
    }

    /**
     * Actualiza la última actividad de la sesión actual en BD y PHP.
     */
    public function renovarActividad(?int $sessionId = null): void
    {
        $id = $sessionId ?? (isset($_SESSION['session_db_id']) ? (int) $_SESSION['session_db_id'] : 0);
        if ($id > 0) {
            $this->sessionRepository->actualizarActividad($id, (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'));
        }
        $_SESSION['last_activity'] = time();
    }

    /**
     * Cierra y revoca la sesión actual en servidor y navegador.
     */
    public function cerrarSesionActual(bool $porExpiracion = false): void
    {
        $usuarioId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $empresaId = isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1;
        $sessionDbId = isset($_SESSION['session_db_id']) ? (int) $_SESSION['session_db_id'] : null;
        $usuario = (string) ($_SESSION['user_usuario'] ?? '');
        $tokenHash = $this->obtenerHashTokenActual();

        if ($tokenHash !== null) {
            $this->sessionRepository->revocarPorToken($tokenHash, (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'));
        }

        if ($usuarioId !== null && $usuarioId > 0) {
            $this->auditLogger->registrar(
                $porExpiracion ? 'SESION_EXPIRADA' : 'LOGOUT',
                'user_sessions',
                $sessionDbId,
                null,
                ['usuario' => $usuario],
                $usuarioId,
                $empresaId
            );
        }

        $this->destruirSesionLocal();
    }

    /**
     * Revoca todas las sesiones activas de un usuario (todos los dispositivos).
     */
    public function cerrarTodasLasSesiones(int $usuarioId, bool $mantenerActual = false): int
    {
        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $exceptoHash = $mantenerActual ? $this->obtenerHashTokenActual() : null;
        $revocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, $exceptoHash);

        $this->auditLogger->registrar(
            'LOGOUT_GLOBAL',
            'user_sessions',
            null,
            null,
            [
                'sesiones_revocadas' => $revocadas,
                'mantuvo_actual'     => $mantenerActual,
            ],
            $usuarioId,
            isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1
        );

        if (!$mantenerActual) {
            $this->destruirSesionLocal();
        }

        return $revocadas;
    }

    public function obtenerHashTokenActual(): ?string
    {
        $rawToken = (string) ($_SESSION['session_token'] ?? '');
        if ($rawToken === '') {
            return null;
        }

        return hash('sha256', $rawToken);
    }

    public function destruirSesionLocal(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
