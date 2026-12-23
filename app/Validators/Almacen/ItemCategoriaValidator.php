<?php

declare(strict_types=1);

namespace App\Validators\Almacen;

use App\Core\TextNormalizer;

class ItemCategoriaValidator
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
            $errors['id'] = 'Identificador de categoría inválido.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        if ($codigo === '') {
            $errors['codigo'] = 'El código de categoría es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9_-]{2,30}$/', $codigo)) {
            $errors['codigo'] = 'El código debe tener entre 2 y 30 caracteres alfanuméricos.';
        }

        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        if ($nombre === '') {
            $errors['nombre'] = 'El nombre de la categoría es obligatorio.';
        } elseif (mb_strlen($nombre) > 100) {
            $errors['nombre'] = 'El nombre no puede superar 100 caracteres.';
        }

        $descripcion = trim((string) ($input['descripcion'] ?? ''));
        if (mb_strlen($descripcion) > 255) {
            $errors['descripcion'] = 'La descripción no puede superar 255 caracteres.';
        }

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
                'id'          => $id,
                'codigo'      => $codigo,
                'nombre'      => $nombre,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int}}
     */
    public function validateId(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            return ['valid' => false, 'message' => 'Identificador inválido.', 'errors' => ['id' => 'Inválido'], 'data' => ['id' => 0]];
        }
        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id]];
    }
}
