<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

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
        $usuario = strtolower(trim((string) ($input['usuario'] ?? '')));
        $nombres = trim((string) ($input['nombres'] ?? ''));
        $apellidos = trim((string) ($input['apellidos'] ?? ''));
        $correoRaw = strtolower(trim((string) ($input['correo'] ?? '')));
        $correo = $correoRaw !== '' ? $correoRaw : null;
        $celular = $this->normalizarCelular((string) ($input['celular'] ?? ''));
        $cargoId = (int) ($input['cargo_id'] ?? 0);
        $password = (string) ($input['password_temporal'] ?? '');
        $debeCambiarClave = array_key_exists('debe_cambiar_clave', $input)
            ? filter_var($input['debe_cambiar_clave'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $accesoTodosAlmacenes = array_key_exists('acceso_todos_almacenes', $input)
            ? filter_var($input['acceso_todos_almacenes'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $almacenIds = [];
        if (isset($input['almacen_ids']) && is_array($input['almacen_ids'])) {
            foreach ($input['almacen_ids'] as $aid) {
                $num = (int) $aid;
                if ($num > 0) {
                    $almacenIds[$num] = $num;
                }
            }
        }
        $almacenIds = array_values($almacenIds);

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'El identificador del usuario no es válido.';
        }

        if ($usuario === '') {
            $errors['usuario'] = 'El nombre de usuario es obligatorio.';
        } elseif (!preg_match('/^[a-z0-9._-]{3,50}$/', $usuario)) {
            $errors['usuario'] = 'Usa entre 3 y 50 caracteres (minúsculas, números, punto, guion o guion bajo).';
        }

        if ($nombres === '') {
            $errors['nombres'] = 'Los nombres son obligatorios.';
        } elseif (mb_strlen($nombres, 'UTF-8') < 2 || mb_strlen($nombres, 'UTF-8') > 100) {
            $errors['nombres'] = 'Los nombres deben tener entre 2 y 100 caracteres.';
        }

        if ($apellidos === '') {
            $errors['apellidos'] = 'Los apellidos son obligatorios.';
        } elseif (mb_strlen($apellidos, 'UTF-8') < 2 || mb_strlen($apellidos, 'UTF-8') > 100) {
            $errors['apellidos'] = 'Los apellidos deben tener entre 2 y 100 caracteres.';
        }

        if ($correo !== null) {
            if (mb_strlen($correo, 'UTF-8') > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                $errors['correo'] = 'Ingresa un correo electrónico válido.';
            }
        }

        if ($celular !== null && !preg_match('/^\+51[0-9]{9}$/', $celular)) {
            $errors['celular'] = 'Ingresa un celular peruano válido (9 dígitos o formato +51999999999).';
        }

        if ($cargoId <= 0) {
            $errors['cargo_id'] = 'Selecciona el cargo/rol asignado al usuario.';
        }

        if (!$accesoTodosAlmacenes && empty($almacenIds)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén o activa el acceso a todos los almacenes.';
        }

        if (!$esEdicion) {
            $errPass = $this->validarPoliticaClave($password);
            if ($errPass !== null) {
                $errors['password_temporal'] = $errPass;
            }
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'                     => $id,
                'usuario'                => $usuario,
                'nombres'                => $nombres,
                'apellidos'              => $apellidos,
                'correo'                 => $correo,
                'celular'                => $celular,
                'cargo_id'               => $cargoId,
                'password_temporal'      => $password,
                'debe_cambiar_clave'     => $debeCambiarClave,
                'acceso_todos_almacenes' => $accesoTodosAlmacenes,
                'almacen_ids'            => $almacenIds,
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
        $estado = strtoupper(trim((string) ($input['estado'] ?? '')));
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
     * Valida el restablecimiento administrativo de contraseña temporal.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{id: int, password_temporal: string, debe_cambiar_clave: bool},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateResetClave(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $password = (string) ($input['password_temporal'] ?? '');
        $confirmar = (string) ($input['confirmar_password'] ?? '');
        $debeCambiarClave = array_key_exists('debe_cambiar_clave', $input)
            ? filter_var($input['debe_cambiar_clave'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El usuario especificado no es válido.';
        }

        $errPass = $this->validarPoliticaClave($password);
        if ($errPass !== null) {
            $errors['password_temporal'] = $errPass;
        }

        if ($confirmar === '') {
            $errors['confirmar_password'] = 'Confirma la contraseña temporal.';
        } elseif ($password !== '' && !hash_equals($password, $confirmar)) {
            $errors['confirmar_password'] = 'La confirmación no coincide con la contraseña temporal.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'                 => $id,
                'password_temporal'  => $password,
                'debe_cambiar_clave' => $debeCambiarClave,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa la contraseña temporal.'),
        ];
    }

    private function validarPoliticaClave(string $password): ?string
    {
        if ($password === '') {
            return 'Ingresa una contraseña temporal.';
        }
        if (strlen($password) < 8) {
            return 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'La contraseña debe incluir al menos una mayúscula, una minúscula y un número.';
        }

        return null;
    }

    private function normalizarCelular(string $raw): ?string
    {
        $limpio = preg_replace('/[\s\-().]+/', '', trim($raw)) ?? '';
        if ($limpio === '') {
            return null;
        }

        if (preg_match('/^[0-9]{9}$/', $limpio)) {
            return '+51' . $limpio;
        }

        if (preg_match('/^51[0-9]{9}$/', $limpio)) {
            return '+' . $limpio;
        }

        return $limpio;
    }
}
