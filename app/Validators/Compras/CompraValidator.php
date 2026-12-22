<?php

declare(strict_types=1);

namespace App\Validators\Compras;

class CompraValidator
{
    public const TIPOS_COMPROBANTE = [
        'FACTURA',
        'BOLETA',
        'GUIA_REMISION',
        'NOTA_COMPRA',
    ];

    public const CONDICIONES_PAGO = [
        'CONTADO',
        'CREDITO',
    ];

    public const MODOS_IGV = [
        'INCLUYE_IGV',
        'MAS_IGV',
        'EXONERADO',
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateGuardar(array $input, bool $esEdicion): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'Identificador de compra inválido.';
        }

        $terceroId = (int) ($input['tercero_id'] ?? 0);
        if ($terceroId <= 0) {
            $errors['tercero_id'] = 'Selecciona el proveedor de la compra.';
        }

        $almacenDestinoRaw = (int) ($input['almacen_destino_id'] ?? 0);
        $almacenDestinoId = $almacenDestinoRaw > 0 ? $almacenDestinoRaw : null;

        $tipoComp = strtoupper(trim((string) ($input['tipo_comprobante'] ?? '')));
        if ($tipoComp !== '' && !in_array($tipoComp, self::TIPOS_COMPROBANTE, true)) {
            $errors['tipo_comprobante'] = 'Selecciona un tipo de comprobante válido.';
        }

        $serie = strtoupper(trim((string) ($input['serie_comprobante'] ?? '')));
        if ($serie !== '' && mb_strlen($serie) > 10) {
            $errors['serie_comprobante'] = 'La serie no puede superar 10 caracteres.';
        }

        $numero = strtoupper(trim((string) ($input['numero_comprobante'] ?? '')));
        if ($numero !== '' && mb_strlen($numero) > 20) {
            $errors['numero_comprobante'] = 'El número de comprobante no puede superar 20 caracteres.';
        }

        $nroGuia = strtoupper(trim((string) ($input['nro_guia_referencia'] ?? '')));
        if ($nroGuia !== '' && mb_strlen($nroGuia) > 40) {
            $errors['nro_guia_referencia'] = 'La referencia de guía no puede superar 40 caracteres.';
        }

        $fechaEmision = trim((string) ($input['fecha_emision'] ?? ''));
        if ($fechaEmision === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $errors['fecha_emision'] = 'Ingresa una fecha de emisión válida.';
        }

        $condicion = strtoupper(trim((string) ($input['condicion_pago'] ?? 'CONTADO')));
        if (!in_array($condicion, self::CONDICIONES_PAGO, true)) {
            $errors['condicion_pago'] = 'Selecciona una condición de pago válida.';
        }

        $fechaVenc = trim((string) ($input['fecha_vencimiento'] ?? ''));
        if ($fechaVenc !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVenc)) {
                $errors['fecha_vencimiento'] = 'Formato de fecha de vencimiento inválido.';
            } elseif ($fechaEmision !== '' && $fechaVenc < $fechaEmision) {
                $errors['fecha_vencimiento'] = 'La fecha de vencimiento no puede ser anterior a la emisión.';
            }
        }

        $modoIgv = strtoupper(trim((string) ($input['modo_igv'] ?? 'INCLUYE_IGV')));
        if (!in_array($modoIgv, self::MODOS_IGV, true)) {
            $errors['modo_igv'] = 'Selecciona un modo de IGV válido.';
        }

        $observaciones = trim((string) ($input['observaciones'] ?? ''));
        if (mb_strlen($observaciones) > 1000) {
            $errors['observaciones'] = 'Las observaciones no pueden superar 1,000 caracteres.';
        }

        $lineasRaw = is_array($input['lineas'] ?? null) ? $input['lineas'] : [];
        if (empty($lineasRaw)) {
            $errors['lineas'] = 'Agrega al menos un ítem a la compra.';
        }

        $lineas = [];
        foreach ($lineasRaw as $idx => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $nFila = $idx + 1;
            $itemId = (int) ($ln['item_id'] ?? 0);
            $unidadId = (int) ($ln['unidad_id'] ?? 0);
            $itemUnidadRaw = (int) ($ln['item_unidad_id'] ?? 0);
            $itemUnidadId = $itemUnidadRaw > 0 ? $itemUnidadRaw : null;
            $cantStr = str_replace(',', '.', trim((string) ($ln['cantidad'] ?? '')));
            $precioStr = str_replace(',', '.', trim((string) ($ln['precio_unitario'] ?? '0')));
            $lote = trim((string) ($ln['lote_codigo'] ?? ''));
            $venc = trim((string) ($ln['fecha_vencimiento'] ?? ''));

            if ($itemId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona un ítem válido.', $nFila);
                break;
            }
            if ($unidadId <= 0 && $itemUnidadId === null) {
                $errors['lineas'] = sprintf('Línea %d: selecciona una unidad de medida.', $nFila);
                break;
            }
            if ($cantStr === '' || !is_numeric($cantStr) || (float) $cantStr <= 0 || (float) $cantStr > 99999999.9999) {
                $errors['lineas'] = sprintf('Línea %d: la cantidad debe ser mayor a 0.', $nFila);
                break;
            }
            if ($precioStr === '' || !is_numeric($precioStr) || (float) $precioStr < 0 || (float) $precioStr > 99999999.9999) {
                $errors['lineas'] = sprintf('Línea %d: el costo unitario base debe ser mayor o igual a 0.', $nFila);
                break;
            }
            if ($lote !== '' && mb_strlen($lote) > 50) {
                $errors['lineas'] = sprintf('Línea %d: el código de lote no puede superar 50 caracteres.', $nFila);
                break;
            }
            if ($venc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
                $errors['lineas'] = sprintf('Línea %d: fecha de vencimiento de lote inválida.', $nFila);
                break;
            }

            $lineas[] = [
                'item_id'           => $itemId,
                'unidad_id'         => $unidadId,
                'item_unidad_id'    => $itemUnidadId,
                'cantidad'          => round((float) $cantStr, 4),
                'precio_unitario'   => round((float) $precioStr, 4),
                'lote_codigo'       => $lote !== '' ? strtoupper($lote) : null,
                'fecha_vencimiento' => $venc !== '' ? $venc : null,
            ];
        }

        if (!empty($errors)) {
            return [
                'valid'   => false,
                'message' => reset($errors) ?: 'Revisa los datos de la compra.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        return [
            'valid'  => true,
            'errors' => [],
            'data'   => [
                'id'                 => $id,
                'tercero_id'         => $terceroId,
                'almacen_destino_id' => $almacenDestinoId,
                'tipo_comprobante'    => $tipoComp !== '' ? $tipoComp : null,
                'serie_comprobante'   => $serie !== '' ? $serie : null,
                'numero_comprobante'  => $numero !== '' ? $numero : null,
                'nro_guia_referencia' => $nroGuia !== '' ? $nroGuia : null,
                'fecha_emision'       => $fechaEmision,
                'condicion_pago'     => $condicion,
                'fecha_vencimiento'  => $fechaVenc !== '' ? $fechaVenc : null,
                'marcar_pagado'      => filter_var($input['marcar_pagado'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'modo_igv'           => $modoIgv,
                'observaciones'      => $observaciones !== '' ? $observaciones : null,
                'lineas'             => $lineas,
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
            return [
                'valid'   => false,
                'message' => 'Identificador de compra inválido.',
                'errors'  => ['id' => 'Registro inválido.'],
                'data'    => ['id' => 0],
            ];
        }

        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id]];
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
            $errors['id'] = 'Compra inválida.';
        }
        if (mb_strlen($motivo) < 5) {
            $errors['motivo'] = 'Ingresa un motivo de anulación claro (mínimo 5 caracteres).';
        } elseif (mb_strlen($motivo) > 255) {
            $errors['motivo'] = 'El motivo no puede superar 255 caracteres.';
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

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateCompletarComprobante(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $tipoComp = strtoupper(trim((string) ($input['tipo_comprobante'] ?? '')));
        $serie = strtoupper(trim((string) ($input['serie_comprobante'] ?? '')));
        $numero = strtoupper(trim((string) ($input['numero_comprobante'] ?? '')));
        $nroGuia = strtoupper(trim((string) ($input['nro_guia_referencia'] ?? '')));
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'Compra inválida.';
        }
        if ($tipoComp !== '' && !in_array($tipoComp, self::TIPOS_COMPROBANTE, true)) {
            $errors['tipo_comprobante'] = 'Selecciona un tipo de comprobante válido.';
        }
        if ($serie !== '' && mb_strlen($serie) > 10) {
            $errors['serie_comprobante'] = 'La serie no puede superar 10 caracteres.';
        }
        if ($numero !== '' && mb_strlen($numero) > 20) {
            $errors['numero_comprobante'] = 'El número no puede superar 20 caracteres.';
        }
        if ($nroGuia !== '' && mb_strlen($nroGuia) > 40) {
            $errors['nro_guia_referencia'] = 'La guía de referencia no puede superar 40 caracteres.';
        }
        if ($tipoComp === '' && ($serie !== '' || $numero !== '')) {
            $errors['tipo_comprobante'] = 'Selecciona el tipo de comprobante para registrar serie/número.';
        }

        if (!empty($errors)) {
            return [
                'valid'   => false,
                'message' => reset($errors) ?: 'Revisa los datos del comprobante.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        return [
            'valid'  => true,
            'errors' => [],
            'data'   => [
                'id'                  => $id,
                'tipo_comprobante'    => $tipoComp !== '' ? $tipoComp : null,
                'serie_comprobante'   => $serie !== '' ? $serie : null,
                'numero_comprobante'  => $numero !== '' ? $numero : null,
                'nro_guia_referencia' => $nroGuia !== '' ? $nroGuia : null,
            ],
        ];
    }
}
