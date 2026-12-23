<?php

declare(strict_types=1);

namespace App\Validators\Almacen;

use App\Core\TextNormalizer;

class UnidadMedidaValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateGuardar(array $input, bool $esEdicion): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'Identificador de unidad inválido.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        if ($codigo === '') {
            $errors['codigo'] = 'El código interno es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9_-]{2,20}$/', $codigo)) {
            $errors['codigo'] = 'El código debe tener entre 2 y 20 caracteres alfanuméricos (sin espacios).';
        }

        $codigoSunat = TextNormalizer::upper($input['codigo_sunat'] ?? '');
        if ($codigoSunat === '') {
            $errors['codigo_sunat'] = 'El código SUNAT es obligatorio (ej. NIU, KGM, LTR, BX, ZZ).';
        } elseif (!preg_match('/^[A-Z0-9]{2,10}$/', $codigoSunat)) {
            $errors['codigo_sunat'] = 'El código SUNAT debe tener entre 2 y 10 caracteres alfanuméricos.';
        }

        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        if ($nombre === '') {
            $errors['nombre'] = 'El nombre de la unidad es obligatorio.';
        } elseif (mb_strlen($nombre, 'UTF-8') > 80) {
            $errors['nombre'] = 'El nombre no puede superar 80 caracteres.';
        }

        $abreviatura = TextNormalizer::upper($input['abreviatura'] ?? '');
        if ($abreviatura === '') {
            $errors['abreviatura'] = 'La abreviatura es obligatoria.';
        } elseif (mb_strlen($abreviatura, 'UTF-8') > 15) {
            $errors['abreviatura'] = 'La abreviatura no puede superar 15 caracteres.';
        }

        $permiteDecimales = filter_var($input['permite_decimales'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (!empty($errors)) {
            return [
                'valid'   => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        return [
            'valid'  => true,
            'errors' => [],
            'data'   => [
                'id'                => $id,
                'codigo'            => $codigo,
                'codigo_sunat'      => $codigoSunat,
                'nombre'            => $nombre,
                'abreviatura'       => $abreviatura,
                'permite_decimales' => $permiteDecimales,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int, estado: string}}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = TextNormalizer::upper($input['estado'] ?? '');

        if ($id <= 0 || !in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            return [
                'valid'   => false,
                'message' => 'Parámetros de estado inválidos.',
                'errors'  => ['estado' => 'Estado no válido.'],
                'data'    => ['id' => 0, 'estado' => ''],
            ];
        }

        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id, 'estado' => $estado]];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int}}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            return [
                'valid'   => false,
                'message' => 'Identificador de unidad inválido.',
                'errors'  => ['id' => 'Registro inválido.'],
                'data'    => ['id' => 0],
            ];
        }

        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id]];
    }
}
