<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Seguridad\ActivationTokenRepository;
use App\Repositories\Seguridad\SessionRepository;
use App\Repositories\Seguridad\UsuarioRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

class ActivacionService
{
    public const VIGENCIAS_PERMITIDAS = [24, 48];
    public const VIGENCIA_DEFECTO = 24;

    private PDO $pdo;
    private ActivationTokenRepository $tokenRepository;
    private UsuarioRepository $usuarioRepository;
    private SessionRepository $sessionRepository;
    private PermisoResolverService $permisoResolver;
    private AuditLogger $auditLogger;

    public function __construct(
        ?ActivationTokenRepository $tokenRepository = null,
        ?UsuarioRepository $usuarioRepository = null,
        ?SessionRepository $sessionRepository = null,
        ?PermisoResolverService $permisoResolver = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->tokenRepository = $tokenRepository ?? new ActivationTokenRepository($this->pdo);
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository($this->pdo);
        $this->sessionRepository = $sessionRepository ?? new SessionRepository($this->pdo);
        $this->permisoResolver = $permisoResolver ?? new PermisoResolverService(null, null, $this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * Genera un enlace criptográfico de un solo uso (guardando solo el hash SHA-256 en BD)
     * y revoca cualquier enlace pendiente anterior del mismo usuario.
     *
     * @return array{
     *     token_id: int,
     *     url_activacion: string,
     *     url_login: string,
     *     tipo: string,
     *     vigencia_horas: int,
     *     expira_at_db: string,
     *     expira_at_ui: string
     * }
     */
    public function emitirEnlace(
        int $empresaId,
        int $usuarioId,
        string $tipo,
        int $vigenciaHoras,
        ?int $actorId
    ): array {
        $tipoNormalizado = strtoupper($tipo) === 'RECUPERACION' ? 'RECUPERACION' : 'ALTA';
        $horas = in_array($vigenciaHoras, self::VIGENCIAS_PERMITIDAS, true)
            ? $vigenciaHoras
            : self::VIGENCIA_DEFECTO;

        $ahora = new DateTimeImmutable('now');
        $expiraAt = $ahora->modify(sprintf('+%d hours', $horas));

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $iniciarTx = !$this->pdo->inTransaction();
        if ($iniciarTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->tokenRepository->revocarPendientesDeUsuario($usuarioId, $ahora->format('Y-m-d H:i:s'));
            $tokenId = $this->tokenRepository->crear([
                'empresa_id'     => $empresaId,
                'usuario_id'     => $usuarioId,
                'token_hash'     => $tokenHash,
                'tipo'           => $tipoNormalizado,
                'vigencia_horas' => $horas,
                'expira_at'      => $expiraAt->format('Y-m-d H:i:s'),
                'created_by'     => $actorId,
            ]);

            if ($iniciarTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($iniciarTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'token_id'       => $tokenId,
            'url_activacion' => self::construirUrlAbsoluta('/activar-cuenta?token=' . $rawToken),
            'url_login'      => self::construirUrlAbsoluta('/login'),
            'tipo'           => $tipoNormalizado,
            'vigencia_horas' => $horas,
            'expira_at_db'   => $expiraAt->format('Y-m-d H:i:s'),
            'expira_at_ui'   => $expiraAt->format('d/m/Y H:i'),
        ];
    }

    /**
     * Inspecciona un token sin consumirlo para renderizar la pantalla pública `/activar-cuenta`.
     *
     * @return array{
     *     estado: string,
     *     mensaje: string,
     *     empresa_id: int,
     *     token: ?array<string, mixed>,
     *     usuario: ?array<string, mixed>,
     *     roles: array<int, array<string, mixed>>
     * }
     */
    public function inspeccionarToken(string $rawToken): array
    {
        $limpio = trim($rawToken);
        if (!preg_match('/^[a-f0-9]{64}$/i', $limpio)) {
            return [
                'estado'     => 'INVALIDO',
                'mensaje'    => 'El enlace de activación no es válido o está incompleto.',
                'empresa_id' => 1,
                'token'      => null,
                'usuario'    => null,
                'roles'      => [],
            ];
        }

        $row = $this->tokenRepository->buscarPorTokenHash(hash('sha256', $limpio), false);
        if ($row === null) {
            return [
                'estado'     => 'INVALIDO',
                'mensaje'    => 'El enlace de activación no existe o ya no está disponible.',
                'empresa_id' => 1,
                'token'      => null,
                'usuario'    => null,
                'roles'      => [],
            ];
        }

        $empresaId = (int) ($row['empresa_id'] ?? 1);
        $usuarioId = (int) $row['usuario_id'];
        $expiraUi = self::formatearFechaUi((string) $row['expira_at']);
        $nombreCompleto = trim((string) $row['nombres'] . ' ' . (string) $row['apellidos']);

        $usuarioData = [
            'id'              => $usuarioId,
            'usuario'         => (string) $row['usuario'],
            'nombre_completo' => $nombreCompleto,
            'correo'          => $row['correo'] !== null ? (string) $row['correo'] : '',
        ];
        $tokenData = [
            'id'             => (int) $row['id'],
            'tipo'           => (string) $row['tipo'],
            'vigencia_horas' => (int) $row['vigencia_horas'],
            'expira_at_ui'   => $expiraUi,
        ];

        if (!empty($row['usado_at'])) {
            return [
                'estado'     => 'USADO',
                'mensaje'    => 'Este enlace ya fue utilizado para configurar tu contraseña. Inicia sesión con tu usuario y clave personal.',
                'empresa_id' => $empresaId,
                'token'      => $tokenData,
                'usuario'    => $usuarioData,
                'roles'      => [],
            ];
        }

        if (!empty($row['revocado_at'])) {
            return [
                'estado'     => 'REVOCADO',
                'mensaje'    => 'Este enlace fue reemplazado por uno más reciente o cancelado por el Administrador.',
                'empresa_id' => $empresaId,
                'token'      => $tokenData,
                'usuario'    => $usuarioData,
                'roles'      => [],
            ];
        }

        if (($row['usuario_estado'] ?? '') !== 'ACTIVO' || !empty($row['usuario_deleted_at'])) {
            return [
                'estado'     => 'USUARIO_INACTIVO',
                'mensaje'    => 'Esta cuenta se encuentra inactiva. Contacta al Administrador para más información.',
                'empresa_id' => $empresaId,
                'token'      => $tokenData,
                'usuario'    => $usuarioData,
                'roles'      => [],
            ];
        }

        $ahora = new DateTimeImmutable('now');
        $expiraAt = new DateTimeImmutable((string) $row['expira_at']);
        if ($expiraAt <= $ahora) {
            return [
                'estado'     => 'VENCIDO',
                'mensaje'    => sprintf(
                    'Este enlace de activación venció el %s. Por seguridad, solicita un nuevo enlace al Administrador.',
                    $expiraUi
                ),
                'empresa_id' => $empresaId,
                'token'      => $tokenData,
                'usuario'    => $usuarioData,
                'roles'      => [],
            ];
        }

        $contexto = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        if (empty($contexto['cargos'])) {
            return [
                'estado'     => 'USUARIO_INACTIVO',
                'mensaje'    => 'Tu cuenta aún no tiene un rol activo asignado. Contacta al Administrador.',
                'empresa_id' => $empresaId,
                'token'      => $tokenData,
                'usuario'    => $usuarioData,
                'roles'      => [],
            ];
        }

        return [
            'estado'     => 'VALIDO',
            'mensaje'    => 'Enlace vigente.',
            'empresa_id' => $empresaId,
            'token'      => $tokenData,
            'usuario'    => $usuarioData,
            'roles'      => $contexto['cargos'],
        ];
    }

    /**
     * Consume el enlace de un solo uso con bloqueo pesimista (`FOR UPDATE`), establece la contraseña personal
     * del usuario y deja huella forense sin almacenar el token ni la contraseña.
     *
     * @return array{ok: bool, estado: string, message: string, usuario: ?string}
     */
    public function activarCuenta(string $rawToken, string $passwordNueva): array
    {
        $limpio = trim($rawToken);
        if (!preg_match('/^[a-f0-9]{64}$/i', $limpio)) {
            $this->auditLogger->registrar(
                'ENLACE_ACTIVACION_RECHAZADO',
                'user_activation_tokens',
                null,
                null,
                ['motivo' => 'formato_invalido'],
                null,
                1
            );

            return [
                'ok'      => false,
                'estado'  => 'INVALIDO',
                'message' => 'El enlace de activación no es válido.',
                'usuario' => null,
            ];
        }

        $tokenHash = hash('sha256', $limpio);
        $ahora = new DateTimeImmutable('now');
        $ahoraDb = $ahora->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $row = $this->tokenRepository->buscarPorTokenHash($tokenHash, true);
            if ($row === null) {
                $this->pdo->rollBack();
                $this->auditLogger->registrar(
                    'ENLACE_ACTIVACION_RECHAZADO',
                    'user_activation_tokens',
                    null,
                    null,
                    ['motivo' => 'token_no_encontrado'],
                    null,
                    1
                );

                return [
                    'ok'      => false,
                    'estado'  => 'INVALIDO',
                    'message' => 'El enlace de activación no existe o ya no está disponible.',
                    'usuario' => null,
                ];
            }

            $tokenId = (int) $row['id'];
            $usuarioId = (int) $row['usuario_id'];
            $empresaId = (int) ($row['empresa_id'] ?? 1);
            $loginUsuario = (string) $row['usuario'];
            $expiraAt = new DateTimeImmutable((string) $row['expira_at']);

            $motivoRechazo = null;
            $estadoRechazo = 'INVALIDO';
            $mensajeRechazo = 'El enlace ya no es válido.';

            if (!empty($row['usado_at'])) {
                $motivoRechazo = 'ya_usado';
                $estadoRechazo = 'USADO';
                $mensajeRechazo = 'Este enlace ya fue utilizado. Inicia sesión con tu contraseña personal.';
            } elseif (!empty($row['revocado_at'])) {
                $motivoRechazo = 'revocado';
                $estadoRechazo = 'REVOCADO';
                $mensajeRechazo = 'Este enlace fue reemplazado por uno más reciente. Solicita el enlace vigente al Administrador.';
            } elseif (($row['usuario_estado'] ?? '') !== 'ACTIVO' || !empty($row['usuario_deleted_at'])) {
                $motivoRechazo = 'usuario_inactivo';
                $estadoRechazo = 'USUARIO_INACTIVO';
                $mensajeRechazo = 'Tu cuenta se encuentra inactiva. Contacta al Administrador.';
            } elseif ($expiraAt <= $ahora) {
                $motivoRechazo = 'vencido';
                $estadoRechazo = 'VENCIDO';
                $mensajeRechazo = sprintf(
                    'Este enlace venció el %s. Solicita un nuevo enlace de activación al Administrador.',
                    $expiraAt->format('d/m/Y H:i')
                );
            } else {
                $contexto = $this->permisoResolver->resolverContextoUsuario($usuarioId);
                if (empty($contexto['cargos'])) {
                    $motivoRechazo = 'sin_roles_activos';
                    $estadoRechazo = 'USUARIO_INACTIVO';
                    $mensajeRechazo = 'Tu cuenta no tiene roles activos asignados. Contacta al Administrador.';
                }
            }

            if ($motivoRechazo !== null) {
                $this->pdo->rollBack();
                $this->auditLogger->registrar(
                    'ENLACE_ACTIVACION_RECHAZADO',
                    'user_activation_tokens',
                    $tokenId,
                    null,
                    [
                        'usuario' => $loginUsuario,
                        'motivo'  => $motivoRechazo,
                        'tipo'    => (string) $row['tipo'],
                    ],
                    $usuarioId,
                    $empresaId
                );

                return [
                    'ok'      => false,
                    'estado'  => $estadoRechazo,
                    'message' => $mensajeRechazo,
                    'usuario' => $loginUsuario,
                ];
            }

            $passwordHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
            $this->usuarioRepository->actualizarPassword($usuarioId, $passwordHash, false, $usuarioId);
            $this->tokenRepository->marcarUsado(
                $tokenId,
                $ahoraDb,
                AuditLogger::obtenerIpCliente(),
                AuditLogger::obtenerUserAgent()
            );
            $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahoraDb, null);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ACTIVAR_CUENTA_ENLACE',
            'usuarios',
            $usuarioId,
            ['debe_cambiar_clave' => true],
            [
                'usuario'            => $loginUsuario,
                'tipo_enlace'        => (string) $row['tipo'],
                'token_id'           => $tokenId,
                'debe_cambiar_clave' => false,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'estado'  => 'ACTIVADA',
            'message' => 'Tu contraseña personal se configuró correctamente. Ya puedes iniciar sesión.',
            'usuario' => $loginUsuario,
        ];
    }

    /**
     * Construye una URL absoluta respetando `APP_URL` (.env) o el host/BASE_URL activo en el servidor.
     */
    public static function construirUrlAbsoluta(string $rutaRelativa): string
    {
        $ruta = '/' . ltrim($rutaRelativa, '/');
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $appUrl = rtrim(trim((string) ($appConfig['url'] ?? '')), '/');

        if ($appUrl !== '' && preg_match('#^https?://#i', $appUrl)) {
            return $appUrl . $ruta;
        }

        $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $scheme = $esHttps ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

        return sprintf('%s://%s%s%s', $scheme, $host, $base, $ruta);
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
