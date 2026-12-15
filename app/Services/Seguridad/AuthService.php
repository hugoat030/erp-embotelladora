<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Seguridad\UsuarioRepository;
use DateTimeImmutable;

class AuthService
{
    private UsuarioRepository $usuarioRepository;
    private int $maxIntentos;
    private int $minutosBloqueo;

    public function __construct(
        ?UsuarioRepository $usuarioRepository = null,
        int $maxIntentos = 5,
        int $minutosBloqueo = 15
    ) {
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository();
        $this->maxIntentos = $maxIntentos;
        $this->minutosBloqueo = $minutosBloqueo;
    }

    /**
     * Ejecuta las reglas de negocio de autenticación por usuario y contraseña.
     *
     * @return array{ok: bool, message: string, user: ?array<string, mixed>}
     */
    public function autenticar(string $usuario, string $password): array
    {
        $registro = $this->usuarioRepository->buscarPorUsuario($usuario);

        if (
            $registro === null
            || ($registro['estado'] ?? '') !== 'ACTIVO'
            || ($registro['cargo_estado'] ?? '') !== 'ACTIVO'
        ) {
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

        $nombreCompleto = trim((string) $registro['nombres'] . ' ' . (string) $registro['apellidos']);

        return [
            'ok'      => true,
            'message' => 'Sesión iniciada correctamente.',
            'user'    => [
                'id'                 => (int) $registro['id'],
                'empresa_id'         => (int) $registro['empresa_id'],
                'cargo_id'           => (int) $registro['cargo_id'],
                'usuario'            => (string) $registro['usuario'],
                'nombres'            => (string) $registro['nombres'],
                'apellidos'          => (string) $registro['apellidos'],
                'nombre_completo'    => $nombreCompleto,
                'correo'             => $registro['correo'],
                'celular'            => $registro['celular'],
                'cargo_codigo'       => (string) $registro['cargo_codigo'],
                'cargo_nombre'       => (string) $registro['cargo_nombre'],
                'debe_cambiar_clave' => (bool) $registro['debe_cambiar_clave'],
            ],
        ];
    }
}
