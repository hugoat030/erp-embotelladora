<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Seguridad\PermisoRepository;
use App\Repositories\Seguridad\SessionRepository;
use DateTimeImmutable;

class SessionManager
{
    private SessionRepository $sessionRepository;
    private PermisoRepository $permisoRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?SessionRepository $sessionRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PermisoRepository $permisoRepository = null
    ) {
        $this->sessionRepository = $sessionRepository ?? new SessionRepository();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->permisoRepository = $permisoRepository ?? new PermisoRepository();
    }

    /**
     * Inicia sesión en PHP y registra el token seguro en `user_sessions`.
     *
     * @param array<string, mixed> $user
     */
    public function iniciarSesion(array $user): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

        $sessionId = $this->sessionRepository->crear(
            (int) ($user['empresa_id'] ?? 1),
            (int) $user['id'],
            $tokenHash,
            AuditLogger::obtenerIpCliente(),
            AuditLogger::obtenerUserAgent(),
            $ahora
        );

        $cargoId = (int) $user['cargo_id'];
        $permisosUsuario = $this->permisoRepository->obtenerCodigosPorCargo($cargoId);

        session_regenerate_id(true);
        $_SESSION['user_id']                = (int) $user['id'];
        $_SESSION['empresa_id']             = (int) ($user['empresa_id'] ?? 1);
        $_SESSION['cargo_id']               = $cargoId;
        $_SESSION['cargo_permisos_version'] = (int) ($user['cargo_permisos_version'] ?? 1);
        $_SESSION['user_permissions']       = $permisosUsuario;
        $_SESSION['user_usuario']           = (string) $user['usuario'];
        $_SESSION['user_name']              = (string) $user['nombre_completo'];
        $_SESSION['user_role']              = (string) $user['cargo_nombre'];
        $_SESSION['user_cargo_codigo']      = (string) $user['cargo_codigo'];
        $_SESSION['debe_cambiar_clave']     = (bool) ($user['debe_cambiar_clave'] ?? false);
        $_SESSION['session_db_id']          = $sessionId;
        $_SESSION['session_token']          = $rawToken;
        $_SESSION['last_activity']          = time();
        $_SESSION['csrf_token']             = bin2hex(random_bytes(32));
    }

    /**
     * Valida en servidor que la sesión siga activa en `user_sessions`, que el usuario/cargo
     * sigan ACTIVOS (Kill Switch) y que no haya vencido la inactividad.
     *
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     session_id: ?int,
     *     remaining_seconds: int
     * }
     */
    public function validarSesionActiva(int $timeoutMinutes): array
    {
        if (empty($_SESSION['user_id']) || empty($_SESSION['session_token'])) {
            return [
                'valid'             => false,
                'reason'            => 'no_autenticado',
                'session_id'        => null,
                'remaining_seconds' => 0,
            ];
        }

        $tokenHash = $this->obtenerHashTokenActual();
        if ($tokenHash === null) {
            return [
                'valid'             => false,
                'reason'            => 'no_autenticado',
                'session_id'        => null,
                'remaining_seconds' => 0,
            ];
        }

        $registro = $this->sessionRepository->buscarActivaPorToken($tokenHash);

        // Kill Switch: sesión revocada, usuario inactivo/eliminado o cargo inactivo/eliminado
        if (
            $registro === null
            || ($registro['usuario_estado'] ?? '') !== 'ACTIVO'
            || !empty($registro['usuario_deleted_at'])
            || ($registro['cargo_estado'] ?? '') !== 'ACTIVO'
            || !empty($registro['cargo_deleted_at'])
        ) {
            if ($registro !== null) {
                $this->sessionRepository->revocarPorToken($tokenHash, (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'));
            }
            $this->destruirSesionLocal();

            return [
                'valid'             => false,
                'reason'            => 'revocada',
                'session_id'        => null,
                'remaining_seconds' => 0,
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
                'valid'             => false,
                'reason'            => 'expirada',
                'session_id'        => null,
                'remaining_seconds' => 0,
            ];
        }

        // Sincronizar flags dinámicos y matriz RBAC en vivo desde BD si cambió el cargo o su versión de permisos
        $cargoIdActual = (int) ($registro['cargo_id'] ?? 0);
        $permisosVersionActual = (int) ($registro['cargo_permisos_version'] ?? 1);
        $cargoCambio = (int) ($_SESSION['cargo_id'] ?? 0) !== $cargoIdActual;
        $versionCambio = (int) ($_SESSION['cargo_permisos_version'] ?? 0) !== $permisosVersionActual;

        if ($cargoCambio || $versionCambio || !isset($_SESSION['user_permissions']) || !is_array($_SESSION['user_permissions'])) {
            $_SESSION['user_permissions'] = $this->permisoRepository->obtenerCodigosPorCargo($cargoIdActual);
            $_SESSION['cargo_id'] = $cargoIdActual;
            $_SESSION['cargo_permisos_version'] = $permisosVersionActual;
        }

        $_SESSION['debe_cambiar_clave'] = (bool) ($registro['debe_cambiar_clave'] ?? false);
        $_SESSION['user_role']          = (string) $registro['cargo_nombre'];
        $_SESSION['user_cargo_codigo']  = (string) $registro['cargo_codigo'];
        $_SESSION['user_name']          = trim((string) $registro['nombres'] . ' ' . (string) $registro['apellidos']);
        $_SESSION['session_db_id']      = (int) $registro['id'];

        return [
            'valid'             => true,
            'reason'            => null,
            'session_id'        => (int) $registro['id'],
            'remaining_seconds' => max(0, $timeoutSeconds - $transcurridos),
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
