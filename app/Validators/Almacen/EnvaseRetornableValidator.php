<?php

declare(strict_types=1);

namespace App\Validators\Almacen;

use App\Core\TextNormalizer;

class EnvaseRetornableValidator
{
    public const EVENTOS_VALIDOS = [
        'INGRESO_NUEVOS',
        'LLENADO',
        'ENTREGA_TERCERO',
        'DEVOLUCION_TERCERO',
        'LAVADO',
        'MARCAR_DANADO',
        'BAJA_DANADOS',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateEvento(array $input): array
    {
        $errors = [];

        $tipoEvento = TextNormalizer::upper($input['tipo_evento'] ?? '');
        if (!in_array($tipoEvento, self::EVENTOS_VALIDOS, true)) {
            $errors['tipo_evento'] = 'Selecciona una operación de envase retornable válida.';
        }

        $almacenId = (int) ($input['almacen_id'] ?? 0);
        if ($almacenId <= 0) {
            $errors['almacen_id'] = 'Selecciona el almacén de operación.';
        }

        $itemId = (int) ($input['item_id'] ?? 0);
        if ($itemId <= 0) {
            $errors['item_id'] = 'Selecciona el ítem de envase retornable.';
        }

        $terceroIdRaw = (int) ($input['tercero_id'] ?? 0);
        $terceroId = $terceroIdRaw > 0 ? $terceroIdRaw : null;
        if (in_array($tipoEvento, ['ENTREGA_TERCERO', 'DEVOLUCION_TERCERO'], true) && $terceroId === null) {
            $errors['tercero_id'] = 'Selecciona el cliente o distribuidor para esta operación.';
        }

        $estadoOrigenDanado = TextNormalizer::upper($input['estado_origen'] ?? '');
        if ($tipoEvento === 'MARCAR_DANADO' && !in_array($estadoOrigenDanado, ['LLENO', 'VACIO_DISPONIBLE', 'VACIO_POR_LAVAR'], true)) {
            $errors['estado_origen'] = 'Indica desde qué estado se marcarán los envases como dañados.';
        }

        $cantStr = str_replace(',', '.', trim((string) ($input['cantidad'] ?? '')));
        if ($cantStr === '' || !is_numeric($cantStr) || (float) $cantStr <= 0) {
            $errors['cantidad'] = 'La cantidad debe ser mayor a 0.';
        }

        $docRef = TextNormalizer::upper($input['documento_referencia'] ?? '');
        if (mb_strlen($docRef) > 60) {
            $errors['documento_referencia'] = 'La referencia no puede superar 60 caracteres.';
        }

        $motivo = trim((string) ($input['motivo'] ?? ''));
        if (mb_strlen($motivo) < 4) {
            $errors['motivo'] = 'Ingresa un motivo operativo claro (mínimo 4 caracteres).';
        } elseif (mb_strlen($motivo) > 255) {
            $errors['motivo'] = 'El motivo no puede superar 255 caracteres.';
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
                'tipo_evento'          => $tipoEvento,
                'almacen_id'           => $almacenId,
                'item_id'              => $itemId,
                'tercero_id'           => $terceroId,
                'estado_origen_manual' => $estadoOrigenDanado,
                'cantidad'             => round((float) $cantStr, 4),
                'documento_referencia' => $docRef !== '' ? $docRef : null,
                'motivo'               => $motivo,
            ],
        ];
    }
}
