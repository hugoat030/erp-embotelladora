<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Seguridad\UsuarioRepository;
use DateTimeImmutable;

class AuthService
{
    private UsuarioRepository $usuarioRepository;
    private PermisoResolverService $permisoResolver;
    private AuditLogger $auditLogger;
    private int $maxIntentos;
    private int $minutosBloqueo;

    public function __construct(
        ?UsuarioRepository $usuarioRepository = null,
        int $maxIntentos = 5,
        int $minutosBloqueo = 15,
        ?AuditLogger $auditLogger = null,
        ?PermisoResolverService $permisoResolver = null
    ) {
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->permisoResolver = $permisoResolver ?? new PermisoResolverService();
        $this->maxIntentos = $maxIntentos;
        $this->minutosBloqueo = $minutosBloqueo;
    }

    /**
     * Ejecuta las reglas de negocio de autenticación por identificador (usuario, DNI o correo) y contraseña,
     * registrando huella forense en `audit_logs`.
     *
     * @return array{ok: bool, message: string, user: ?array<string, mixed>}
     */
    public function autenticar(string $usuario, string $password): array
    {
        $registro = $this->usuarioRepository->buscarPorIdentificadorAcceso($usuario);
        $contextoRoles = $registro !== null
            ? $this->permisoResolver->resolverContextoUsuario((int) $registro['id'])
            : null;
        $tieneRolesActivos = $contextoRoles !== null && !empty($contextoRoles['cargos']);

        if (
            $registro === null
            || ($registro['estado'] ?? '') !== 'ACTIVO'
            || !$tieneRolesActivos
        ) {
            $motivo = 'usuario_no_encontrado';
            if ($registro !== null) {
                $motivo = ($registro['estado'] ?? '') !== 'ACTIVO' ? 'usuario_inactivo' : 'sin_roles_activos';
            }

            $this->auditLogger->registrar(
                'LOGIN_FALLIDO',
                'usuarios',
                $registro !== null ? (int) $registro['id'] : null,
                null,
                [
                    'usuario_intentado' => $usuario,
                    'motivo'            => $motivo,
                ],
                $registro !== null ? (int) $registro['id'] : null,
                $registro !== null ? (int) $registro['empresa_id'] : 1
            );

            return [
                'ok'      => false,
                'message' => 'Credenciales incorrectas o usuario inactivo.',
                'user'    => null,
            ];
        }

        $ahora = new DateTimeImmutable('now');
        $intentosBase = (int) ($registro['intentos_fallidos'] ?? 0);

        if (!empty($registro['bloqueado_hasta'])) {
            $bloqueadoHasta = new DateTimeImmutable((string) $registro['bloqueado_hasta']);
            if ($bloqueadoHasta > $ahora) {
                $segundosRestantes = $bloqueadoHasta->getTimestamp() - $ahora->getTimestamp();
                $minutosRestantes = max(1, (int) ceil($segundosRestantes / 60));

                $this->auditLogger->registrar(
                    'LOGIN_BLOQUEADO',
                    'usuarios',
                    (int) $registro['id'],
                    null,
                    ['usuario' => (string) $registro['usuario'], 'minutos_restantes' => $minutosRestantes],
                    (int) $registro['id'],
                    (int) $registro['empresa_id']
                );

                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Cuenta bloqueada temporalmente por múltiples intentos fallidos. Intenta nuevamente en %d min o contacta al Administrador.',
                        $minutosRestantes
                    ),
                    'user'    => null,
                ];
            }

            // El bloqueo previo ya expiró; reiniciamos la cuenta base para este ciclo.
            $intentosBase = 0;
        }

        if (!password_verify($password, (string) $registro['password_hash'])) {
            $nuevosIntentos = $intentosBase + 1;

            if ($nuevosIntentos >= $this->maxIntentos) {
                $bloqueadoHasta = $ahora
                    ->modify(sprintf('+%d minutes', $this->minutosBloqueo))
                    ->format('Y-m-d H:i:s');

                $this->usuarioRepository->registrarIntentoFallido(
                    (int) $registro['id'],
                    $nuevosIntentos,
                    $bloqueadoHasta
                );

                $this->auditLogger->registrar(
                    'CUENTA_BLOQUEADA',
                    'usuarios',
                    (int) $registro['id'],
                    ['intentos_fallidos' => $intentosBase],
                    ['intentos_fallidos' => $nuevosIntentos, 'bloqueado_hasta' => $bloqueadoHasta],
                    (int) $registro['id'],
                    (int) $registro['empresa_id']
                );

                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Has superado el límite de %d intentos fallidos. Tu cuenta quedó bloqueada por %d minutos.',
                        $this->maxIntentos,
                        $this->minutosBloqueo
                    ),
                    'user'    => null,
                ];
            }

            $this->usuarioRepository->registrarIntentoFallido(
                (int) $registro['id'],
                $nuevosIntentos,
                null
            );

            $this->auditLogger->registrar(
                'LOGIN_FALLIDO',
                'usuarios',
                (int) $registro['id'],
                ['intentos_fallidos' => $intentosBase],
                ['usuario' => (string) $registro['usuario'], 'intentos_fallidos' => $nuevosIntentos, 'motivo' => 'clave_incorrecta'],
                (int) $registro['id'],
                (int) $registro['empresa_id']
            );

            return [
                'ok'      => false,
                'message' => 'Credenciales incorrectas o usuario inactivo.',
                'user'    => null,
            ];
        }

        $this->usuarioRepository->registrarAccesoExitoso(
            (int) $registro['id'],
            $ahora->format('Y-m-d H:i:s')
        );

        $principal = $contextoRoles['cargo_principal'] ?? null;

        $this->auditLogger->registrar(
            'LOGIN_EXITOSO',
            'usuarios',
            (int) $registro['id'],
            null,
            [
                'usuario' => (string) $registro['usuario'],
                'cargos'  => $contextoRoles['cargo_codigos'],
            ],
            (int) $registro['id'],
            (int) $registro['empresa_id']
        );

        $nombreCompleto = trim((string) $registro['nombres'] . ' ' . (string) $registro['apellidos']);

        return [
            'ok'      => true,
            'message' => 'Sesión iniciada correctamente.',
            'user'    => [
                'id'                 => (int) $registro['id'],
                'empresa_id'         => (int) $registro['empresa_id'],
                'cargo_id'           => $principal !== null ? (int) $principal['id'] : (int) $registro['cargo_id'],
                'cargo_ids'          => $contextoRoles['cargo_ids'],
                'cargo_codigos'      => $contextoRoles['cargo_codigos'],
                'usuario'            => (string) $registro['usuario'],
                'nombres'            => (string) $registro['nombres'],
                'apellidos'          => (string) $registro['apellidos'],
                'nombre_completo'    => $nombreCompleto,
                'correo'             => $registro['correo'],
                'celular'            => $registro['celular'],
                'cargo_codigo'       => $principal !== null ? (string) $principal['codigo'] : (string) ($registro['cargo_codigo'] ?? ''),
                'cargo_nombre'       => $contextoRoles['roles_resumen'],
                'roles_detalle'          => $contextoRoles['roles_detalle'],
                'acceso_todos_almacenes' => (bool) ($registro['acceso_todos_almacenes'] ?? true),
                'permisos_version'       => (int) ($registro['permisos_version'] ?? 1),
                'debe_cambiar_clave'     => (bool) $registro['debe_cambiar_clave'],
            ],
        ];
    }
}
