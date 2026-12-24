<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

use App\Core\TextNormalizer;

class UsuarioValidator
{
    /**
     * Valida datos de creación o edición de usuario.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array<string, mixed>,
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $terceroId = (int) ($input['tercero_id'] ?? 0);
        $usuario = TextNormalizer::lower($input['usuario'] ?? '');
        $nombresEnviado = array_key_exists('nombres', $input) && trim((string) $input['nombres']) !== '';
        $apellidosEnviado = array_key_exists('apellidos', $input) && trim((string) $input['apellidos']) !== '';
        $nombres = TextNormalizer::upper(preg_replace('/\s+/', ' ', trim((string) ($input['nombres'] ?? ''))) ?? '');
        $apellidos = TextNormalizer::upper(preg_replace('/\s+/', ' ', trim((string) ($input['apellidos'] ?? ''))) ?? '');
        $cargoId = (int) ($input['cargo_id'] ?? 0);
        $vigenciaHoras = (int) ($input['vigencia_horas'] ?? 24);

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'El identificador del usuario no es válido.';
        }

        if (!$esEdicion && $terceroId <= 0) {
            $errors['tercero_id'] = 'Selecciona un colaborador (Tercero) para crear la cuenta de acceso.';
        }

        if ($usuario === '') {
            $errors['usuario'] = 'El nombre de usuario es obligatorio.';
        } elseif (!preg_match('/^[a-z0-9._-]{3,50}$/', $usuario)) {
            $errors['usuario'] = 'Usa entre 3 y 50 caracteres (minúsculas, números, punto, guion o guion bajo).';
        }

        // En edición de cuentas técnicas heredadas sin tercero vinculado (ej. admin) se valida solo si se envían
        if ($esEdicion && $nombresEnviado) {
            if (mb_strlen($nombres, 'UTF-8') < 2 || mb_strlen($nombres, 'UTF-8') > 100) {
                $errors['nombres'] = 'Los nombres deben tener entre 2 y 100 caracteres.';
            }
        }

        if ($esEdicion && $apellidosEnviado) {
            if (mb_strlen($apellidos, 'UTF-8') < 2 || mb_strlen($apellidos, 'UTF-8') > 100) {
                $errors['apellidos'] = 'Los apellidos deben tener entre 2 y 100 caracteres.';
            }
        }

        if ($cargoId <= 0) {
            $errors['cargo_id'] = 'Selecciona un cargo/rol RBAC para el usuario.';
        }

        if (!$esEdicion && !in_array($vigenciaHoras, [24, 48], true)) {
            $errors['vigencia_horas'] = 'La vigencia del enlace debe ser de 24 o 48 horas.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'                     => $id,
                'tercero_id'             => $terceroId > 0 ? $terceroId : null,
                'usuario'                => $usuario,
                'nombres'                => $nombresEnviado ? $nombres : null,
                'apellidos'              => $apellidosEnviado ? $apellidos : null,
                'cargo_id'               => $cargoId,
                'vigencia_horas'         => in_array($vigenciaHoras, [24, 48], true) ? $vigenciaHoras : 24,
                'acceso_todos_almacenes' => true,
                'almacen_ids'            => [],
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos del usuario.'),
        ];
    }

    /**
     * Valida cambio de estado ACTIVO / INACTIVO.
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int, estado: string}, errors: array<string, string>, message: ?string}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = TextNormalizer::upper($input['estado'] ?? '');
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El usuario especificado no es válido.';
        }
        if (!in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $errors['estado'] = 'El estado solicitado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id, 'estado' => $estado],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }

    /**
     * Valida la generación de un enlace de recuperación de acceso (24h o 48h).
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{id: int, vigencia_horas: int},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateResetClave(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $vigenciaHoras = (int) ($input['vigencia_horas'] ?? 24);
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El usuario especificado no es válido.';
        }

        if (!in_array($vigenciaHoras, [24, 48], true)) {
            $errors['vigencia_horas'] = 'La vigencia del enlace debe ser de 24 o 48 horas.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'             => $id,
                'vigencia_horas' => in_array($vigenciaHoras, [24, 48], true) ? $vigenciaHoras : 24,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos ingresados.'),
        ];
    }

    /**
     * Valida la configuración de contraseña personal al abrir un enlace de activación.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{token: string, clave_nueva: string},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateActivarCuenta(array $input): array
    {
        $token = trim((string) ($input['token'] ?? ''));
        $claveNueva = (string) ($input['clave_nueva'] ?? '');
        $confirmar = (string) ($input['confirmar_clave'] ?? '');
        $errors = [];

        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            $errors['token'] = 'El enlace de activación no es válido.';
        }

        $errPass = $this->validarPoliticaClave($claveNueva);
        if ($errPass !== null) {
            $errors['clave_nueva'] = $errPass;
        }

        if ($confirmar === '') {
            $errors['confirmar_clave'] = 'Confirma tu nueva contraseña.';
        } elseif ($claveNueva !== '' && !hash_equals($claveNueva, $confirmar)) {
            $errors['confirmar_clave'] = 'La confirmación no coincide con la nueva contraseña.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'token'       => $token,
                'clave_nueva' => $claveNueva,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa la contraseña ingresada.'),
        ];
    }

    private function validarPoliticaClave(string $password): ?string
    {
        if ($password === '') {
            return 'Ingresa una contraseña.';
        }
        if (strlen($password) < 8) {
            return 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'La contraseña debe incluir al menos una mayúscula, una minúscula y un número.';
        }

        return null;
    }
}
