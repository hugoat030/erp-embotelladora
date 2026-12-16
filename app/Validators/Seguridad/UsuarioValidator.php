<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

class UsuarioValidator
{
    private const TIPOS_DOCUMENTO = ['DNI', 'CE', 'PASAPORTE'];

    /**
     * Valida datos de creación o edición de usuario (soporta multi-rol y documento opcional).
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
        $nombres = preg_replace('/\s+/', ' ', trim((string) ($input['nombres'] ?? ''))) ?? '';
        $apellidos = preg_replace('/\s+/', ' ', trim((string) ($input['apellidos'] ?? ''))) ?? '';
        $docTipoRaw = strtoupper(trim((string) ($input['documento_tipo'] ?? '')));
        $docNumRaw = strtoupper(preg_replace('/\s+/', '', trim((string) ($input['documento_numero'] ?? ''))) ?? '');
        $docTipo = $docTipoRaw !== '' ? $docTipoRaw : null;
        $docNum = $docNumRaw !== '' ? $docNumRaw : null;
        $correoRaw = strtolower(trim((string) ($input['correo'] ?? '')));
        $correo = $correoRaw !== '' ? $correoRaw : null;
        $celular = $this->normalizarCelular((string) ($input['celular'] ?? ''));

        // Aceptar `cargo_ids[]` (multi-rol) con retrocompatibilidad para `cargo_id`
        $cargoIds = [];
        if (isset($input['cargo_ids']) && is_array($input['cargo_ids'])) {
            foreach ($input['cargo_ids'] as $cid) {
                $num = (int) $cid;
                if ($num > 0) {
                    $cargoIds[$num] = $num;
                }
            }
        }
        $cargoIdSimple = (int) ($input['cargo_id'] ?? 0);
        if (empty($cargoIds) && $cargoIdSimple > 0) {
            $cargoIds[$cargoIdSimple] = $cargoIdSimple;
        }
        $cargoIds = array_values($cargoIds);

        $cargoPrincipalId = (int) ($input['cargo_principal_id'] ?? ($cargoIdSimple > 0 ? $cargoIdSimple : ($cargoIds[0] ?? 0)));
        if (!empty($cargoIds) && !in_array($cargoPrincipalId, $cargoIds, true)) {
            $cargoPrincipalId = $cargoIds[0];
        }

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

        // Validación coherente de documento de identidad (opcional)
        if ($docTipo !== null && $docNum === null) {
            $errors['documento_numero'] = 'Ingresa el número de documento o deja el tipo vacío.';
        } elseif ($docTipo === null && $docNum !== null) {
            $errors['documento_tipo'] = 'Selecciona el tipo de documento (DNI, CE o Pasaporte).';
        } elseif ($docTipo !== null && $docNum !== null) {
            if (!in_array($docTipo, self::TIPOS_DOCUMENTO, true)) {
                $errors['documento_tipo'] = 'Tipo de documento no válido.';
            } elseif ($docTipo === 'DNI' && !preg_match('/^[0-9]{8}$/', $docNum)) {
                $errors['documento_numero'] = 'El DNI debe contener exactamente 8 dígitos numéricos.';
            } elseif ($docTipo === 'CE' && !preg_match('/^[A-Z0-9]{8,12}$/', $docNum)) {
                $errors['documento_numero'] = 'El Carné de Extranjería debe tener entre 8 y 12 caracteres alfanuméricos.';
            } elseif ($docTipo === 'PASAPORTE' && !preg_match('/^[A-Z0-9]{6,20}$/', $docNum)) {
                $errors['documento_numero'] = 'El Pasaporte debe tener entre 6 y 20 caracteres alfanuméricos.';
            }
        }

        if ($correo !== null) {
            if (mb_strlen($correo, 'UTF-8') > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                $errors['correo'] = 'Ingresa un correo electrónico válido.';
            }
        }

        if ($celular !== null && !preg_match('/^\+51[0-9]{9}$/', $celular)) {
            $errors['celular'] = 'Ingresa un celular peruano válido (9 dígitos o formato +51999999999).';
        }

        if (empty($cargoIds)) {
            $errors['cargo_ids'] = 'Selecciona al menos un cargo/rol RBAC para el usuario.';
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
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'correo'                 => $correo,
                'celular'                => $celular,
                'cargo_id'               => $cargoPrincipalId,
                'cargo_principal_id'     => $cargoPrincipalId,
                'cargo_ids'              => $cargoIds,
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
     * Valida el guardado de excepciones individuales (`PERMITIR` / `DENEGAR`) de un usuario.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{
     *         usuario_id: int,
     *         excepciones: array<int, array{permiso_id: int, tipo: string, motivo: ?string}>,
     *         motivo: ?string
     *     },
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateGuardarExcepciones(array $input): array
    {
        $usuarioId = (int) ($input['usuario_id'] ?? 0);
        $motivoRaw = trim((string) ($input['motivo'] ?? ''));
        $motivo = $motivoRaw !== '' ? mb_substr($motivoRaw, 0, 200, 'UTF-8') : null;

        $errors = [];
        if ($usuarioId <= 0) {
            $errors['usuario_id'] = 'El usuario especificado no es válido.';
        }

        $excepciones = [];
        $rawExcepciones = $input['excepciones'] ?? [];
        if (!is_array($rawExcepciones)) {
            $errors['excepciones'] = 'El formato de excepciones no es válido.';
        } else {
            foreach ($rawExcepciones as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $permisoId = (int) ($item['permiso_id'] ?? 0);
                $tipo = strtoupper(trim((string) ($item['tipo'] ?? '')));
                if ($permisoId <= 0 || $tipo === '' || $tipo === 'HEREDADO') {
                    continue;
                }
                if (!in_array($tipo, ['PERMITIR', 'DENEGAR'], true)) {
                    $errors['excepciones'] = 'Tipo de excepción no permitido (use PERMITIR o DENEGAR).';
                    break;
                }
                $motivoItemRaw = trim((string) ($item['motivo'] ?? ''));
                $excepciones[$permisoId] = [
                    'permiso_id' => $permisoId,
                    'tipo'       => $tipo,
                    'motivo'     => $motivoItemRaw !== '' ? mb_substr($motivoItemRaw, 0, 200, 'UTF-8') : null,
                ];
            }
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'usuario_id'  => $usuarioId,
                'excepciones' => array_values($excepciones),
                'motivo'      => $motivo,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa las excepciones ingresadas.'),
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
