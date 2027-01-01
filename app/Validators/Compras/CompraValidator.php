<?php

declare(strict_types=1);

namespace App\Validators\Compras;

use App\Core\TextNormalizer;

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

    public const TIPOS_COMPRA = [
        'MERCADERIA',
        'GASTO_SERVICIO',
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

        $tipoCompra = TextNormalizer::upper($input['tipo_compra'] ?? 'MERCADERIA');
        if (!in_array($tipoCompra, self::TIPOS_COMPRA, true)) {
            $errors['tipo_compra'] = 'Tipo de compra inválido.';
            $tipoCompra = 'MERCADERIA';
        }
        $esGastoServicio = $tipoCompra === 'GASTO_SERVICIO';

        $conceptoId = (int) ($input['concepto_id'] ?? 0);
        $conceptoId = $conceptoId > 0 ? $conceptoId : null;
        $descripcionGasto = TextNormalizer::clean($input['descripcion_gasto'] ?? '');
        $montoGastoRaw = str_replace(',', '.', trim((string) ($input['monto_gasto'] ?? '')));
        $montoGasto = 0.0;

        if ($esGastoServicio) {
            if ($conceptoId === null) {
                $errors['concepto_id'] = 'Selecciona el concepto del gasto operativo.';
            }
            if ($descripcionGasto === '') {
                $errors['descripcion_gasto'] = 'Describe brevemente el gasto o servicio.';
            } elseif (mb_strlen($descripcionGasto, 'UTF-8') > 255) {
                $errors['descripcion_gasto'] = 'La descripción no puede superar 255 caracteres.';
            }
            if ($montoGastoRaw === '' || !is_numeric($montoGastoRaw) || (float) $montoGastoRaw <= 0 || (float) $montoGastoRaw > 99999999.99) {
                $errors['monto_gasto'] = 'Ingresa un monto de gasto mayor a 0.00.';
            } else {
                $montoGasto = round((float) $montoGastoRaw, 2);
            }
        } else {
            $conceptoId = null;
            $descripcionGasto = '';
        }

        $almacenDestinoRaw = (int) ($input['almacen_destino_id'] ?? 0);
        $almacenDestinoId = (!$esGastoServicio && $almacenDestinoRaw > 0) ? $almacenDestinoRaw : null;

        $hasComprobanteFields = array_key_exists('tipo_comprobante', $input)
            || array_key_exists('serie_comprobante', $input)
            || array_key_exists('numero_comprobante', $input);

        $tipoComp = TextNormalizer::upper($input['tipo_comprobante'] ?? '');
        if ($tipoComp !== '' && !in_array($tipoComp, self::TIPOS_COMPROBANTE, true)) {
            $errors['tipo_comprobante'] = 'Selecciona un tipo de comprobante válido.';
        }

        $serie = TextNormalizer::upper($input['serie_comprobante'] ?? '');
        if ($serie !== '' && mb_strlen($serie, 'UTF-8') > 10) {
            $errors['serie_comprobante'] = 'La serie no puede superar 10 caracteres.';
        }

        $numero = TextNormalizer::upper($input['numero_comprobante'] ?? '');
        if ($numero !== '' && mb_strlen($numero, 'UTF-8') > 20) {
            $errors['numero_comprobante'] = 'El número de comprobante no puede superar 20 caracteres.';
        }

        $nroGuia = $esGastoServicio ? '' : TextNormalizer::upper($input['nro_guia_referencia'] ?? '');
        if ($nroGuia !== '' && mb_strlen($nroGuia, 'UTF-8') > 40) {
            $errors['nro_guia_referencia'] = 'La referencia de guía no puede superar 40 caracteres.';
        }

        $fechaEmision = trim((string) ($input['fecha_emision'] ?? ''));
        if ($fechaEmision === '' || !$this->esFechaValida($fechaEmision)) {
            $errors['fecha_emision'] = 'Ingresa una fecha de emisión válida.';
        }

        $condicion = TextNormalizer::upper($input['condicion_pago'] ?? 'CONTADO');
        if (!in_array($condicion, self::CONDICIONES_PAGO, true)) {
            $errors['condicion_pago'] = 'Selecciona una condición de pago válida.';
        }

        $fechaVenc = trim((string) ($input['fecha_vencimiento'] ?? ''));
        if ($fechaVenc !== '') {
            if (!$this->esFechaValida($fechaVenc)) {
                $errors['fecha_vencimiento'] = 'Formato de fecha de vencimiento inválido.';
            } elseif ($fechaEmision !== '' && $fechaVenc < $fechaEmision) {
                $errors['fecha_vencimiento'] = 'La fecha de vencimiento no puede ser anterior a la emisión.';
            }
        }

        $moneda = TextNormalizer::upper($input['moneda'] ?? 'PEN');
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $errors['moneda'] = 'Moneda inválida (solo PEN o USD).';
        }

        $tcRaw = $input['tipo_cambio_snapshot'] ?? ($moneda === 'PEN' ? 1 : 0);
        $tc = is_numeric($tcRaw) ? (float) $tcRaw : 0.0;
        if ($moneda === 'USD' && $tc <= 0) {
            $errors['tipo_cambio_snapshot'] = 'Ingresa un tipo de cambio válido mayor a 0 para USD.';
        }
        if ($moneda === 'PEN') {
            $tc = 1.0;
        }

        $modoIgv = TextNormalizer::upper($input['modo_igv'] ?? 'INCLUYE_IGV');
        if (!in_array($modoIgv, self::MODOS_IGV, true)) {
            $errors['modo_igv'] = 'Selecciona un modo de IGV válido.';
        }

        $observaciones = trim((string) ($input['observaciones'] ?? ''));
        if (mb_strlen($observaciones) > 1000) {
            $errors['observaciones'] = 'Las observaciones no pueden superar 1,000 caracteres.';
        }

        $esBonificacion = filter_var($input['es_bonificacion'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $motivoBonificacion = trim((string) ($input['motivo_bonificacion'] ?? ''));
        if ($esBonificacion) {
            if (mb_strlen($motivoBonificacion) < 5) {
                $errors['motivo_bonificacion'] = 'Indica el motivo de la bonificación o donación (mínimo 5 caracteres).';
            } elseif (mb_strlen($motivoBonificacion) > 255) {
                $errors['motivo_bonificacion'] = 'El motivo no puede superar 255 caracteres.';
            }
        } else {
            $motivoBonificacion = '';
        }

        $origen = TextNormalizer::upper($input['origen'] ?? 'MANUAL');
        if (!in_array($origen, ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT', 'SISTEMA'], true)) {
            $origen = 'MANUAL';
        }

        $lineas = [];
        if (!$esGastoServicio) {
            $lineasRaw = $input['lineas'] ?? [];
            if (is_string($lineasRaw)) {
                $decoded = json_decode($lineasRaw, true);
                $lineasRaw = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($lineasRaw) || empty($lineasRaw)) {
                $errors['lineas'] = 'Agrega al menos un ítem a la compra.';
            }

            $paresVistos = [];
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
                $lote = TextNormalizer::upper($ln['lote_codigo'] ?? '');
                $venc = trim((string) ($ln['fecha_vencimiento'] ?? ''));

                if ($itemId <= 0) {
                    $errors['lineas'] = sprintf('Línea %d: selecciona un ítem válido.', $nFila);
                    break;
                }
                $parKey = $itemId . '|' . $lote;
                if (isset($paresVistos[$parKey])) {
                    $errors['lineas'] = $lote !== ''
                        ? sprintf('Línea %d: ya existe el mismo ítem con el lote %s; ajusta la cantidad en esa línea.', $nFila, $lote)
                        : sprintf('Línea %d: el ítem ya está incluido en el documento; ajusta la cantidad o indica un lote distinto.', $nFila);
                    break;
                }
                $paresVistos[$parKey] = true;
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
                if ($venc !== '' && !$this->esFechaValida($venc)) {
                    $errors['lineas'] = sprintf('Línea %d: fecha de vencimiento de lote inválida.', $nFila);
                    break;
                }

                $lineas[] = [
                    'item_id'           => $itemId,
                    'unidad_id'         => $unidadId,
                    'item_unidad_id'    => $itemUnidadId,
                    'cantidad'          => round((float) $cantStr, 4),
                    'precio_unitario'   => round((float) $precioStr, 4),
                    'lote_codigo'       => $lote !== '' ? $lote : null,
                    'fecha_vencimiento' => $venc !== '' ? $venc : null,
                ];
            }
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
                'id'                     => $id,
                'tipo_compra'            => $tipoCompra,
                'concepto_id'            => $conceptoId,
                'descripcion_gasto'      => $descripcionGasto !== '' ? $descripcionGasto : null,
                'monto_gasto'            => $montoGasto,
                'tercero_id'             => $terceroId,
                'almacen_destino_id'     => $almacenDestinoId,
                'has_comprobante_fields' => $hasComprobanteFields,
                'tipo_comprobante'       => $tipoComp !== '' ? $tipoComp : null,
                'serie_comprobante'      => $serie !== '' ? $serie : null,
                'numero_comprobante'     => $numero !== '' ? $numero : null,
                'nro_guia_referencia'    => $nroGuia !== '' ? $nroGuia : null,
                'fecha_emision'          => $fechaEmision,
                'condicion_pago'         => $condicion,
                'fecha_vencimiento'      => $fechaVenc !== '' ? $fechaVenc : null,
                'marcar_pagado'          => filter_var($input['marcar_pagado'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'moneda'                 => $moneda,
                'tipo_cambio_snapshot'   => $tc,
                'modo_igv'               => $modoIgv,
                'observaciones'          => $observaciones !== '' ? $observaciones : null,
                'es_bonificacion'        => $esBonificacion,
                'motivo_bonificacion'    => $motivoBonificacion !== '' ? $motivoBonificacion : null,
                'origen'                 => $origen,
                'lineas'                 => $lineas,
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
        $tipoComp = TextNormalizer::upper($input['tipo_comprobante'] ?? '');
        $serie = TextNormalizer::upper($input['serie_comprobante'] ?? '');
        $numero = TextNormalizer::upper($input['numero_comprobante'] ?? '');
        $nroGuia = TextNormalizer::upper($input['nro_guia_referencia'] ?? '');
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

    /**
     * Valida la confirmación de compra (fecha de recepción, asignación/división de almacenes destino y pago inmediato opcional).
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, message: ?string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validateConfirmar(array $input, ?string $fechaEmision = null, array $voucherFile = []): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            $errors['id'] = 'Identificador de compra inválido.';
        }

        $almacenRaw = $input['almacen_destino_id'] ?? null;
        $almacenDestinoId = ($almacenRaw === null || $almacenRaw === '' || (int) $almacenRaw <= 0)
            ? null
            : (int) $almacenRaw;

        $fechaRecepcion = trim((string) ($input['fecha_recepcion'] ?? ''));
        if ($fechaRecepcion === '') {
            $errors['fecha_recepcion'] = 'La fecha de recepción es obligatoria.';
        } elseif (!$this->esFechaValida($fechaRecepcion)) {
            $errors['fecha_recepcion'] = 'La fecha de recepción no es una fecha válida.';
        } elseif (
            $fechaEmision !== null
            && $this->esFechaValida($fechaEmision)
            && $fechaRecepcion < $fechaEmision
        ) {
            $errors['fecha_recepcion'] = 'La fecha de recepción no puede ser anterior a la fecha de emisión del borrador.';
        }

        $lineasAlmacen = [];
        $vistosPar = [];
        $rawLineas = $input['lineas_almacen'] ?? [];
        if (is_string($rawLineas) && trim($rawLineas) !== '') {
            $decoded = json_decode($rawLineas, true);
            $rawLineas = is_array($decoded) ? $decoded : [];
        }
        if (is_array($rawLineas)) {
            foreach ($rawLineas as $k => $v) {
                if (is_array($v)) {
                    $detId = (int) ($v['detalle_id'] ?? $v['id'] ?? 0);
                    $almId = (int) ($v['almacen_id'] ?? 0);
                    $cantRaw = $v['cantidad'] ?? null;
                    $cantidad = ($cantRaw !== null && $cantRaw !== '' && is_numeric($cantRaw))
                        ? round((float) $cantRaw, 4)
                        : null;
                } else {
                    $detId = (int) $k;
                    $almId = (int) $v;
                    $cantidad = null;
                }

                if ($detId <= 0 || $almId <= 0) {
                    continue;
                }
                if ($cantidad !== null && $cantidad <= 0) {
                    $errors['lineas_almacen'] = 'La cantidad asignada a cada almacén debe ser mayor a 0.';
                    break;
                }
                $parKey = $detId . ':' . $almId;
                if (isset($vistosPar[$parKey])) {
                    $errors['lineas_almacen'] = 'No puedes asignar el mismo almacén dos veces para el mismo ítem.';
                    break;
                }
                $vistosPar[$parKey] = true;

                $lineasAlmacen[] = [
                    'detalle_id' => $detId,
                    'almacen_id' => $almId,
                    'cantidad'   => $cantidad,
                ];
            }
        }

        $registrarPago = filter_var($input['registrar_pago'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $cuentaId = null;
        $metodoPago = 'EFECTIVO';
        $numeroOperacion = null;

        if ($registrarPago) {
            $cuentaRaw = (int) ($input['cuenta_id'] ?? 0);
            if ($cuentaRaw <= 0) {
                $errors['cuenta_id'] = 'Selecciona la cuenta origen para registrar el pago.';
            } else {
                $cuentaId = $cuentaRaw;
            }

            $metodoPago = TextNormalizer::upper($input['metodo_pago'] ?? 'EFECTIVO');
            if (!in_array($metodoPago, ['EFECTIVO', 'YAPE_PLIN', 'TRANSFERENCIA', 'DEPOSITO', 'TARJETA', 'CHEQUE'], true)) {
                $errors['metodo_pago'] = 'Método de pago inválido.';
            } elseif ($metodoPago !== 'EFECTIVO') {
                $errUpload = (int) ($voucherFile['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($errUpload === UPLOAD_ERR_NO_FILE) {
                    $errors['voucher'] = 'Debes adjuntar el voucher o comprobante de pago para este método.';
                }
            }

            $numOp = TextNormalizer::upper($input['numero_operacion'] ?? '');
            if (mb_strlen($numOp, 'UTF-8') > 60) {
                $errors['numero_operacion'] = 'El número de operación no puede exceder 60 caracteres.';
            } elseif ($numOp !== '') {
                $numeroOperacion = $numOp;
            }
        }

        return [
            'valid'   => empty($errors),
            'message' => empty($errors) ? null : reset($errors),
            'errors'  => $errors,
            'data'    => [
                'id'                 => $id,
                'almacen_destino_id' => $almacenDestinoId,
                'fecha_recepcion'    => $fechaRecepcion !== '' ? $fechaRecepcion : null,
                'lineas_almacen'     => $lineasAlmacen,
                'pago_inmediato'     => [
                    'registrar_pago'   => $registrarPago,
                    'cuenta_id'        => $cuentaId,
                    'metodo_pago'      => $metodoPago,
                    'numero_operacion' => $numeroOperacion,
                ],
            ],
        ];
    }

    private function esFechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $fecha));
        return checkdate($m, $d, $y);
    }
}
