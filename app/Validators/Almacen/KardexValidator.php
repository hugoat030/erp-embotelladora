<?php

declare(strict_types=1);

namespace App\Validators\Almacen;

class KardexValidator
{
    public const TIPOS_OPERACION_REGISTRO = [
        'ENTRADA',
        'SALIDA',
        'TRANSFERENCIA',
        'AJUSTE_POSITIVO',
        'AJUSTE_NEGATIVO',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateRegistrar(array $input): array
    {
        $errors = [];

        $tipo = strtoupper(trim((string) ($input['tipo_operacion'] ?? '')));
        if (!in_array($tipo, self::TIPOS_OPERACION_REGISTRO, true)) {
            $errors['tipo_operacion'] = 'Selecciona un tipo de movimiento de Kardex válido.';
        }

        $subtipo = strtoupper(trim((string) ($input['subtipo'] ?? '')));
        if ($subtipo !== '' && mb_strlen($subtipo) > 50) {
            $errors['subtipo'] = 'El subtipo no puede superar 50 caracteres.';
        } elseif (in_array($tipo, ['AJUSTE_POSITIVO', 'AJUSTE_NEGATIVO'], true) && $subtipo === '') {
            $errors['subtipo'] = 'En ajustes debes seleccionar el concepto/subtipo (ej. Diferencia de recepción, Conteo físico o Merma / Rotura).';
        }

        $fechaRaw = trim((string) ($input['fecha_movimiento'] ?? ''));
        $fechaMov = date('Y-m-d H:i:s');
        if ($fechaRaw !== '') {
            $norm = str_replace('T', ' ', $fechaRaw);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $norm)) {
                $norm .= ':00';
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $norm)) {
                $errors['fecha_movimiento'] = 'Formato de fecha y hora inválido.';
            } else {
                $fechaMov = $norm;
            }
        }

        $almOrigenId = (int) ($input['almacen_origen_id'] ?? 0);
        $almDestinoId = (int) ($input['almacen_destino_id'] ?? 0);

        if (in_array($tipo, ['ENTRADA', 'AJUSTE_POSITIVO'], true)) {
            if ($almDestinoId <= 0) {
                $errors['almacen_destino_id'] = 'Selecciona el almacén destino de la entrada.';
            }
            $almOrigenId = 0;
        } elseif (in_array($tipo, ['SALIDA', 'AJUSTE_NEGATIVO'], true)) {
            if ($almOrigenId <= 0) {
                $errors['almacen_origen_id'] = 'Selecciona el almacén origen de la salida.';
            }
            $almDestinoId = 0;
        } elseif ($tipo === 'TRANSFERENCIA') {
            if ($almOrigenId <= 0) {
                $errors['almacen_origen_id'] = 'Selecciona el almacén origen.';
            }
            if ($almDestinoId <= 0) {
                $errors['almacen_destino_id'] = 'Selecciona el almacén destino.';
            }
            if ($almOrigenId > 0 && $almDestinoId > 0 && $almOrigenId === $almDestinoId) {
                $errors['almacen_destino_id'] = 'El almacén destino debe ser distinto al almacén origen.';
            }
        }

        $terceroIdRaw = (int) ($input['tercero_id'] ?? 0);
        $terceroId = $terceroIdRaw > 0 ? $terceroIdRaw : null;

        $docRef = trim((string) ($input['documento_referencia'] ?? ''));
        if (mb_strlen($docRef) > 60) {
            $errors['documento_referencia'] = 'El documento de referencia no puede superar 60 caracteres.';
        }

        $motivo = trim((string) ($input['motivo'] ?? ''));
        if (mb_strlen($motivo) < 4) {
            $errors['motivo'] = 'Ingresa un motivo operativo claro (mínimo 4 caracteres).';
        } elseif (mb_strlen($motivo) > 255) {
            $errors['motivo'] = 'El motivo no puede superar 255 caracteres.';
        }

        $observaciones = trim((string) ($input['observaciones'] ?? ''));

        $lineasRaw = is_array($input['lineas'] ?? null) ? $input['lineas'] : [];
        if (empty($lineasRaw)) {
            $errors['lineas'] = 'Agrega al menos un ítem al movimiento de Kardex.';
        }

        $lineas = [];
        foreach ($lineasRaw as $idx => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $nFila = $idx + 1;
            $itemId = (int) ($ln['item_id'] ?? 0);
            $unidadId = (int) ($ln['unidad_id'] ?? 0);
            $cantStr = str_replace(',', '.', trim((string) ($ln['cantidad'] ?? '')));
            $cantBaseRealRaw = str_replace(',', '.', trim((string) ($ln['cantidad_base_real'] ?? '')));
            $costoStr = str_replace(',', '.', trim((string) ($ln['costo_unitario'] ?? '0')));
            $lote = trim((string) ($ln['lote_codigo'] ?? ''));
            $venc = trim((string) ($ln['fecha_vencimiento'] ?? ''));

            if ($itemId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona un ítem válido.', $nFila);
                break;
            }
            if ($unidadId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona una unidad de medida válida.', $nFila);
                break;
            }
            if ($cantStr === '' || !is_numeric($cantStr) || (float) $cantStr <= 0) {
                $errors['lineas'] = sprintf('Línea %d: la cantidad debe ser mayor a 0.', $nFila);
                break;
            }
            $cantBaseReal = null;
            if ($cantBaseRealRaw !== '') {
                if (!is_numeric($cantBaseRealRaw) || (float) $cantBaseRealRaw <= 0 || (float) $cantBaseRealRaw > 99999999.9999) {
                    $errors['lineas'] = sprintf('Línea %d: la cantidad base real debe ser un número mayor a 0.', $nFila);
                    break;
                }
                $cantBaseReal = round((float) $cantBaseRealRaw, 4);
            }
            if ($costoStr === '' || !is_numeric($costoStr) || (float) $costoStr < 0) {
                $errors['lineas'] = sprintf('Línea %d: el costo unitario debe ser mayor o igual a 0.', $nFila);
                break;
            }
            if ($lote !== '' && mb_strlen($lote) > 50) {
                $errors['lineas'] = sprintf('Línea %d: el código de lote no puede superar 50 caracteres.', $nFila);
                break;
            }
            if ($venc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
                $errors['lineas'] = sprintf('Línea %d: fecha de vencimiento inválida.', $nFila);
                break;
            }

            $lineas[] = [
                'item_id'            => $itemId,
                'unidad_id'          => $unidadId,
                'cantidad'           => round((float) $cantStr, 4),
                'cantidad_base_real' => $cantBaseReal,
                'costo_unitario'     => round((float) $costoStr, 4),
                'lote_codigo'        => $lote !== '' ? $lote : null,
                'fecha_vencimiento'  => $venc !== '' ? $venc : null,
            ];
        }

        if (!empty($errors)) {
            return [
                'valid'   => false,
                'message' => reset($errors) ?: 'Revisa los datos del movimiento.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        return [
            'valid'  => true,
            'errors' => [],
            'data'   => [
                'tipo_operacion'       => $tipo,
                'subtipo'              => $subtipo !== '' ? $subtipo : null,
                'fecha_movimiento'     => $fechaMov,
                'almacen_origen_id'    => $almOrigenId > 0 ? $almOrigenId : null,
                'almacen_destino_id'   => $almDestinoId > 0 ? $almDestinoId : null,
                'tercero_id'           => $terceroId,
                'documento_referencia' => $docRef !== '' ? $docRef : null,
                'motivo'               => $motivo,
                'observaciones'        => $observaciones !== '' ? $observaciones : null,
                'lineas'               => $lineas,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int, motivo: string}}
     */
    public function validateAnular(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $motivo = trim((string) ($input['motivo'] ?? ''));
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'Documento de Kardex inválido.';
        }
        if (mb_strlen($motivo) < 5) {
            $errors['motivo'] = 'Debes indicar un motivo de anulación claro (mínimo 5 caracteres).';
        } elseif (mb_strlen($motivo) > 255) {
            $errors['motivo'] = 'El motivo de anulación no puede superar 255 caracteres.';
        }

        if (!empty($errors)) {
            return [
                'valid'   => false,
                'message' => reset($errors) ?: 'Datos de anulación inválidos.',
                'errors'  => $errors,
                'data'    => ['id' => 0, 'motivo' => ''],
            ];
        }

        return [
            'valid'  => true,
            'errors' => [],
            'data'   => ['id' => $id, 'motivo' => $motivo],
        ];
    }
}
