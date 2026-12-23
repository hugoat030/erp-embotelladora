<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

use App\Core\TextNormalizer;

class CargoValidator
{
    /**
     * Valida los campos de creación o edición de un cargo.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{id: int, codigo: string, nombre: string, descripcion: ?string},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        $codigo = preg_replace('/\s+/', '_', $codigo) ?? $codigo;
        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        $descripcionRaw = trim((string) ($input['descripcion'] ?? ''));
        $descripcion = $descripcionRaw !== '' ? $descripcionRaw : null;

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'El identificador del cargo no es válido.';
        }

        if ($codigo === '') {
            $errors['codigo'] = 'El código del cargo es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9_]{2,50}$/', $codigo)) {
            $errors['codigo'] = 'El código debe tener entre 2 y 50 caracteres (solo letras mayúsculas, números y guion bajo).';
        }

        if ($nombre === '') {
            $errors['nombre'] = 'El nombre del cargo es obligatorio.';
        } elseif (mb_strlen($nombre, 'UTF-8') < 3 || mb_strlen($nombre, 'UTF-8') > 80) {
            $errors['nombre'] = 'El nombre del cargo debe tener entre 3 y 80 caracteres.';
        }

        if ($descripcion !== null && mb_strlen($descripcion, 'UTF-8') > 200) {
            $errors['descripcion'] = 'La descripción no puede superar los 200 caracteres.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'          => $id,
                'codigo'      => $codigo,
                'nombre'      => $nombre,
                'descripcion' => $descripcion,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos del cargo.'),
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
            $errors['id'] = 'El cargo especificado no es válido.';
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
     * Valida la solicitud de borrado lógico de un cargo sin usuarios asignados.
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int}, errors: array<string, string>, message: ?string}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El cargo especificado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }

    /**
     * Valida el guardado de la matriz de permisos de un cargo.
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{cargo_id: int, permiso_ids: array<int, int>}, errors: array<string, string>, message: ?string}
     */
    public function validatePermisos(array $input): array
    {
        $cargoId = (int) ($input['cargo_id'] ?? 0);
        $rawIds = $input['permiso_ids'] ?? [];
        $errors = [];

        if ($cargoId <= 0) {
            $errors['cargo_id'] = 'El cargo seleccionado no es válido.';
        }

        $permisoIds = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $val) {
                $num = (int) $val;
                if ($num > 0) {
                    $permisoIds[$num] = $num;
                }
            }
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'cargo_id'    => $cargoId,
                'permiso_ids' => array_values($permisoIds),
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }
}
