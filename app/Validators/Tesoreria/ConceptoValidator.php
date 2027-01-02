<?php

declare(strict_types=1);

namespace App\Validators\Tesoreria;

use App\Core\TextNormalizer;

class ConceptoValidator
{
    public const TIPOS_FLUJO = ['INGRESO', 'EGRESO', 'AMBOS'];

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validarGuardar(array $input, bool $esEdicion): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'Identificador de concepto inválido.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        $codigo = (string) preg_replace('/\s+/', '_', $codigo);
        if ($codigo === '') {
            $errors['codigo'] = 'Ingresa el código del concepto.';
        } elseif (mb_strlen($codigo, 'UTF-8') > 40) {
            $errors['codigo'] = 'El código no puede superar 40 caracteres.';
        } elseif (!preg_match('/^[A-Z0-9_-]+$/', $codigo)) {
            $errors['codigo'] = 'Usa solo letras, números, guiones o guiones bajos en el código.';
        }

        $nombre = TextNormalizer::clean($input['nombre'] ?? '');
        if ($nombre === '') {
            $errors['nombre'] = 'Ingresa el nombre del concepto.';
        } elseif (mb_strlen($nombre, 'UTF-8') < 3) {
            $errors['nombre'] = 'El nombre debe tener al menos 3 caracteres.';
        } elseif (mb_strlen($nombre, 'UTF-8') > 120) {
            $errors['nombre'] = 'El nombre no puede superar 120 caracteres.';
        }

        $tipoFlujo = TextNormalizer::upper($input['tipo_flujo'] ?? 'EGRESO');
        if (!in_array($tipoFlujo, self::TIPOS_FLUJO, true)) {
            $errors['tipo_flujo'] = 'Selecciona un tipo de flujo válido.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos del concepto.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        return [
            'ok'     => true,
            'errors' => [],
            'data'   => [
                'id'         => $id,
                'codigo'     => $codigo,
                'nombre'     => $nombre,
                'tipo_flujo' => $tipoFlujo,
            ],
        ];
    }
}
