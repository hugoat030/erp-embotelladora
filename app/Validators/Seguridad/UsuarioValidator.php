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
        $terceroId = (int) ($input['tercero_id'] ?? 0);
        $usuario = strtolower(trim((string) ($input['usuario'] ?? '')));
        $nombresEnviado = array_key_exists('nombres', $input) && trim((string) $input['nombres']) !== '';
        $apellidosEnviado = array_key_exists('apellidos', $input) && trim((string) $input['apellidos']) !== '';
        $nombres = preg_replace('/\s+/', ' ', trim((string) ($input['nombres'] ?? ''))) ?? '';
        $apellidos = preg_replace('/\s+/', ' ', trim((string) ($input['apellidos'] ?? ''))) ?? '';
        $docTipoRaw = strtoupper(trim((string) ($input['documento_tipo'] ?? '')));
        $docNumRaw = strtoupper(preg_replace('/\s+/', '', trim((string) ($input['documento_numero'] ?? ''))) ?? '');
        $docTipo = $docTipoRaw !== '' ? $docTipoRaw : null;
        $docNum = $docNumRaw !== '' ? $docNumRaw : null;
        $correoRaw = strtolower(trim((string) ($input['correo'] ?? '')));
        $correo = $correoRaw !== '' ? $correoRaw : null;
        $celular = $this->normalizarCelular((string) ($input['celular'] ?? ''));

        // Un único cargo/rol por usuario (con validación estricta si se enviara `cargo_ids[]`)
        $cargoIds = [];
        $cargoIdSimple = (int) ($input['cargo_id'] ?? 0);
        if (isset($input['cargo_ids']) && is_array($input['cargo_ids'])) {
            foreach ($input['cargo_ids'] as $cid) {
                $num = (int) $cid;
                if ($num > 0) {
                    $cargoIds[$num] = $num;
                }
            }
        }
        if ($cargoIdSimple > 0 && empty($cargoIds)) {
            $cargoIds[$cargoIdSimple] = $cargoIdSimple;
        }
        $cargoIds = array_values($cargoIds);
        $cargoPrincipalId = $cargoIdSimple > 0 ? $cargoIdSimple : ($cargoIds[0] ?? 0);

        $vigenciaHoras = (int) ($input['vigencia_horas'] ?? 24);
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

        if ($esEdicion && ($docTipo !== null || $docNum !== null)) {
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
        }

        if ($esEdicion && $correo !== null) {
            if (mb_strlen($correo, 'UTF-8') > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                $errors['correo'] = 'Ingresa un correo electrónico válido.';
            }
        }

        if ($esEdicion && $celular !== null && !preg_match('/^\+51[0-9]{9}$/', $celular)) {
            $errors['celular'] = 'Ingresa un celular peruano válido (9 dígitos o formato +51999999999).';
        }

        if (empty($cargoIds)) {
            $errors['cargo_id'] = 'Selecciona un cargo/rol RBAC para el usuario.';
        } elseif (count($cargoIds) > 1) {
            $errors['cargo_id'] = 'Solo se permite asignar un cargo/rol por usuario.';
        }

        if (!$accesoTodosAlmacenes && empty($almacenIds)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén o activa el acceso a todos los almacenes.';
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
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'correo'                 => $correo,
                'celular'                => $celular,
                'cargo_id'               => $cargoPrincipalId,
                'cargo_principal_id'     => $cargoPrincipalId,
                'cargo_ids'              => $cargoIds,
                'vigencia_horas'         => in_array($vigenciaHoras, [24, 48], true) ? $vigenciaHoras : 24,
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
