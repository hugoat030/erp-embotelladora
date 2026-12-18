<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Seguridad\SessionRepository;
use App\Repositories\Seguridad\UsuarioRepository;
use App\Repositories\Terceros\EmpleadoPerfilRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

class CuentaService
{
    private UsuarioRepository $usuarioRepository;
    private SessionRepository $sessionRepository;
    private SessionManager $sessionManager;
    private PermisoResolverService $permisoResolver;
    private AuditLogger $auditLogger;
    private PDO $pdo;

    public function __construct(
        ?UsuarioRepository $usuarioRepository = null,
        ?SessionRepository $sessionRepository = null,
        ?SessionManager $sessionManager = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?PermisoResolverService $permisoResolver = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository($this->pdo);
        $this->sessionRepository = $sessionRepository ?? new SessionRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->permisoResolver = $permisoResolver ?? new PermisoResolverService(null, null, $this->pdo);
        $this->sessionManager = $sessionManager ?? new SessionManager($this->sessionRepository, $this->auditLogger, $this->permisoResolver);
    }

    /**
     * Obtiene los datos del usuario autenticado y sus sesiones activas en otros dispositivos.
     *
     * @return array{usuario: ?array<string, mixed>, sesiones: array<int, array<string, mixed>>}
     */
    public function obtenerDatosCuenta(int $usuarioId, int $timeoutMinutes): array
    {
        $usuario = $this->usuarioRepository->buscarPorId($usuarioId);
        if ($usuario === null) {
            return ['usuario' => null, 'sesiones' => []];
        }

        $fechaLimite = (new DateTimeImmutable('now'))
            ->modify(sprintf('-%d minutes', max(1, $timeoutMinutes)))
            ->format('Y-m-d H:i:s');

        $tokenActualHash = $this->sessionManager->obtenerHashTokenActual();
        $sesionesRaw = $this->sessionRepository->listarActivasDeUsuario($usuarioId, $fechaLimite);

        $sesiones = [];
        foreach ($sesionesRaw as $row) {
            $esActual = $tokenActualHash !== null && hash_equals($tokenActualHash, (string) $row['session_token']);
            $sesiones[] = [
                'id'               => (int) $row['id'],
                'ip_address'       => (string) ($row['ip_address'] ?? 'Desconocida'),
                'dispositivo'      => self::resumirUserAgent((string) ($row['user_agent'] ?? '')),
                'ultima_actividad' => self::formatearFechaUi((string) $row['ultima_actividad']),
                'iniciada_at'      => self::formatearFechaUi((string) $row['created_at']),
                'es_actual'        => $esActual,
            ];
        }

        $contextoRoles = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        $terceroId = $usuario['tercero_id'] !== null ? (int) $usuario['tercero_id'] : null;
        $fichaEmergencia = $terceroId !== null
            ? (new EmpleadoPerfilRepository($this->pdo))->obtenerResumenEmergenciaPropio($terceroId, (int) $usuario['empresa_id'])
            : null;

        return [
            'usuario'  => [
                'id'                 => (int) $usuario['id'],
                'tercero_id'         => $terceroId,
                'ficha_emergencia'   => $fichaEmergencia,
                'usuario'            => (string) $usuario['usuario'],
                'nombres'            => (string) $usuario['nombres'],
                'apellidos'          => (string) $usuario['apellidos'],
                'nombre_completo'    => trim((string) $usuario['nombres'] . ' ' . (string) $usuario['apellidos']),
                'documento_tipo'     => $usuario['documento_tipo'] ?? null,
                'documento_numero'   => $usuario['documento_numero'] ?? null,
                'correo'             => $usuario['correo'],
                'celular'            => $usuario['celular'],
                'cargo_nombre'       => $contextoRoles['roles_resumen'] !== ''
                    ? $contextoRoles['roles_resumen']
                    : (string) ($usuario['cargo_nombre'] ?? ''),
                'cargo_codigo'       => (string) ($usuario['cargo_codigo'] ?? ''),
                'roles'              => $contextoRoles['cargos'],
                'roles_detalle'      => $contextoRoles['roles_detalle'],
                'estado'             => (string) $usuario['estado'],
                'debe_cambiar_clave' => (bool) $usuario['debe_cambiar_clave'],
                'ultimo_acceso_ui'   => !empty($usuario['ultimo_acceso_at'])
                    ? self::formatearFechaUi((string) $usuario['ultimo_acceso_at'])
                    : 'Primer ingreso',
            ],
            'sesiones' => $sesiones,
        ];
    }

    /**
     * Cambia la contraseña actual del usuario dentro de una transacción ACID.
     *
     * @return array{ok: bool, message: string, sesiones_cerradas: int}
     */
    public function cambiarClave(
        int $usuarioId,
        string $claveActual,
        string $claveNueva,
        bool $cerrarOtrasSesiones
    ): array {
        $usuario = $this->usuarioRepository->buscarPorId($usuarioId);
        if ($usuario === null || ($usuario['estado'] ?? '') !== 'ACTIVO') {
            return [
                'ok'                => false,
                'message'           => 'Tu cuenta no se encuentra activa.',
                'sesiones_cerradas' => 0,
            ];
        }

        if (!password_verify($claveActual, (string) $usuario['password_hash'])) {
            return [
                'ok'                => false,
                'message'           => 'La contraseña actual ingresada es incorrecta.',
                'sesiones_cerradas' => 0,
            ];
        }

        $nuevoHash = password_hash($claveNueva, PASSWORD_DEFAULT);
        $sesionesCerradas = 0;

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->actualizarPassword($usuarioId, $nuevoHash, false, $usuarioId);

            if ($cerrarOtrasSesiones) {
                $sesionesCerradas = $this->sessionManager->cerrarTodasLasSesiones($usuarioId, true);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $_SESSION['debe_cambiar_clave'] = false;

        $this->auditLogger->registrar(
            'CAMBIO_CLAVE',
            'usuarios',
            $usuarioId,
            ['debe_cambiar_clave' => (bool) $usuario['debe_cambiar_clave']],
            [
                'debe_cambiar_clave'    => false,
                'cerro_otras_sesiones'  => $cerrarOtrasSesiones,
                'sesiones_cerradas'     => $sesionesCerradas,
            ],
            $usuarioId,
            (int) $usuario['empresa_id']
        );

        $mensaje = 'Tu contraseña se actualizó correctamente.';
        if ($sesionesCerradas > 0) {
            $mensaje .= sprintf(' Se cerraron %d sesiones en otros dispositivos.', $sesionesCerradas);
        }

        return [
            'ok'                => true,
            'message'           => $mensaje,
            'sesiones_cerradas' => $sesionesCerradas,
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

    private static function resumirUserAgent(string $ua): string
    {
        $navegador = 'Navegador web';
        if (str_contains($ua, 'Edg/')) {
            $navegador = 'Microsoft Edge';
        } elseif (str_contains($ua, 'Chrome/') && !str_contains($ua, 'Chromium')) {
            $navegador = 'Google Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $navegador = 'Mozilla Firefox';
        } elseif (str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome')) {
            $navegador = 'Safari';
        }

        $sistema = 'Equipo';
        if (str_contains($ua, 'Android')) {
            $sistema = 'Android';
        } elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) {
            $sistema = 'iOS';
        } elseif (str_contains($ua, 'Windows')) {
            $sistema = 'Windows';
        } elseif (str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS')) {
            $sistema = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $sistema = 'Linux';
        }

        return $navegador . ' en ' . $sistema;
    }
}
