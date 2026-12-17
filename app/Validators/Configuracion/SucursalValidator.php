<?php

declare(strict_types=1);

namespace App\Validators\Configuracion;

class SucursalValidator
{
    public const TIPOS_PERMITIDOS = [
        'PLANTA',
        'CENTRO_DISTRIBUCION',
        'PUNTO_VENTA',
        'SEDE_ADMINISTRATIVA',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>, message: ?string}
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $codigo = strtoupper(trim((string) ($input['codigo'] ?? '')));
        $codigo = preg_replace('/\s+/', '_', $codigo) ?? $codigo;
        $nombre = trim((string) ($input['nombre'] ?? ''));
        $tipo = strtoupper(trim((string) ($input['tipo'] ?? 'PLANTA')));
        $direccionRaw = trim((string) ($input['direccion'] ?? ''));
        $direccion = $direccionRaw !== '' ? $direccionRaw : null;
        $telefonoRaw = trim((string) ($input['telefono'] ?? ''));
        $telefono = $telefonoRaw !== '' ? $telefonoRaw : null;

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'La sucursal seleccionada no es válida.';
        }

        if ($codigo === '') {
            $errors['codigo'] = 'El código de sucursal es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9_-]{2,30}$/', $codigo)) {
            $errors['codigo'] = 'Usa entre 2 y 30 caracteres (mayúsculas, números, guion o guion bajo).';
        }

        if ($nombre === '') {
            $errors['nombre'] = 'El nombre de la sucursal es obligatorio.';
        } elseif (mb_strlen($nombre, 'UTF-8') < 3 || mb_strlen($nombre, 'UTF-8') > 120) {
            $errors['nombre'] = 'El nombre debe tener entre 3 y 120 caracteres.';
        }

        if (!in_array($tipo, self::TIPOS_PERMITIDOS, true)) {
            $errors['tipo'] = 'Selecciona un tipo de sucursal válido.';
        }

        if ($direccion !== null && mb_strlen($direccion, 'UTF-8') > 255) {
            $errors['direccion'] = 'La dirección no puede superar los 255 caracteres.';
        }

        if ($telefono !== null && mb_strlen($telefono, 'UTF-8') > 25) {
            $errors['telefono'] = 'El teléfono no puede superar los 25 caracteres.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'        => $id,
                'codigo'    => $codigo,
                'nombre'    => $nombre,
                'tipo'      => $tipo,
                'direccion' => $direccion,
                'telefono'  => $telefono,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos de la sucursal.'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int, estado: string}, errors: array<string, string>, message: ?string}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = strtoupper(trim((string) ($input['estado'] ?? '')));
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'La sucursal especificada no es válida.';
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
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int}, errors: array<string, string>, message: ?string}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'La sucursal especificada no es válida.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }
}
