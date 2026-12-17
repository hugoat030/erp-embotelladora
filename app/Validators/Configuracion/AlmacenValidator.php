<?php

declare(strict_types=1);

namespace App\Validators\Configuracion;

class AlmacenValidator
{
    public const TIPOS_INDUSTRIALES = [
        'MATERIA_PRIMA',
        'SEMIELABORADO',
        'PRODUCTO_TERMINADO',
        'ENVASE_RETORNABLE',
        'INSUMOS_GENERALES',
        'MERMA_CUARENTENA',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>, message: ?string}
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $sucursalId = (int) ($input['sucursal_id'] ?? 0);
        $codigo = strtoupper(trim((string) ($input['codigo'] ?? '')));
        $codigo = preg_replace('/\s+/', '-', $codigo) ?? $codigo;
        $nombre = trim((string) ($input['nombre'] ?? ''));
        $tipo = strtoupper(trim((string) ($input['tipo_industrial'] ?? 'PRODUCTO_TERMINADO')));
        $respRaw = trim((string) ($input['responsable'] ?? ''));
        $responsable = $respRaw !== '' ? $respRaw : null;
        $ubiRaw = trim((string) ($input['ubicacion'] ?? ''));
        $ubicacion = $ubiRaw !== '' ? $ubiRaw : null;
        $permiteDespacho = filter_var($input['permite_despacho'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'El almacén seleccionado no es válido.';
        }

        if ($sucursalId <= 0) {
            $errors['sucursal_id'] = 'Selecciona la sucursal o planta a la que pertenece el almacén.';
        }

        if ($codigo === '') {
            $errors['codigo'] = 'El código de almacén es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9_-]{2,30}$/', $codigo)) {
            $errors['codigo'] = 'Usa entre 2 y 30 caracteres (mayúsculas, números, guion o guion bajo).';
        }

        if ($nombre === '') {
            $errors['nombre'] = 'El nombre del almacén es obligatorio.';
        } elseif (mb_strlen($nombre, 'UTF-8') < 3 || mb_strlen($nombre, 'UTF-8') > 120) {
            $errors['nombre'] = 'El nombre debe tener entre 3 y 120 caracteres.';
        }

        if (!in_array($tipo, self::TIPOS_INDUSTRIALES, true)) {
            $errors['tipo_industrial'] = 'Selecciona una clasificación industrial válida.';
        }

        if ($responsable !== null && mb_strlen($responsable, 'UTF-8') > 100) {
            $errors['responsable'] = 'El responsable no puede superar los 100 caracteres.';
        }

        if ($ubicacion !== null && mb_strlen($ubicacion, 'UTF-8') > 180) {
            $errors['ubicacion'] = 'La ubicación no puede superar los 180 caracteres.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'               => $id,
                'sucursal_id'      => $sucursalId,
                'codigo'           => $codigo,
                'nombre'           => $nombre,
                'tipo_industrial'  => $tipo,
                'responsable'      => $responsable,
                'ubicacion'        => $ubicacion,
                'permite_despacho' => $permiteDespacho,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos del almacén.'),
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
            $errors['id'] = 'El almacén especificado no es válido.';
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
            $errors['id'] = 'El almacén especificado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }
}
