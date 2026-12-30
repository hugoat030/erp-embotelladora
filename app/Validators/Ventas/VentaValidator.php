<?php

declare(strict_types=1);

namespace App\Validators\Ventas;

use App\Core\TextNormalizer;

class VentaValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validarGuardado(array $input, bool $esEdicion): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'Identificador de venta inválido.';
        }

        $esProspecto = filter_var($input['es_prospecto'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $terceroIdRaw = (int) ($input['tercero_id'] ?? 0);
        $terceroId = ($esProspecto || $terceroIdRaw <= 0) ? null : $terceroIdRaw;

        $prospectoTipoDoc = TextNormalizer::upper($input['prospecto_tipo_doc'] ?? '');
        $prospectoDocumento = TextNormalizer::upper(preg_replace('/\s+/', '', (string) ($input['prospecto_documento'] ?? '')) ?? '');
        $prospectoNombre = TextNormalizer::upper($input['prospecto_nombre'] ?? '');
        $prospectoDatosJson = null;

        if ($esProspecto) {
            if ($prospectoNombre === '') {
                $errors['prospecto_nombre'] = 'Ingresa el nombre o razón social del prospecto.';
            } elseif (mb_strlen($prospectoNombre, 'UTF-8') > 200) {
                $errors['prospecto_nombre'] = 'El nombre del prospecto no puede exceder 200 caracteres.';
            }
            if ($prospectoTipoDoc !== '' && !in_array($prospectoTipoDoc, ['DNI', 'RUC', 'CE', 'PASAPORTE', 'SIN_DOC'], true)) {
                $errors['prospecto_tipo_doc'] = 'Tipo de documento inválido.';
            }
            if ($prospectoTipoDoc === 'SIN_DOC') {
                $prospectoDocumento = '';
            } elseif (mb_strlen($prospectoDocumento, 'UTF-8') > 20) {
                $errors['prospecto_documento'] = 'El documento no puede exceder 20 caracteres.';
            }

            $datosArray = [];
            $rawDatos = $input['prospecto_datos_json'] ?? null;
            if (is_array($rawDatos) && !empty($rawDatos)) {
                $datosArray = $rawDatos;
            } elseif (is_string($rawDatos) && trim($rawDatos) !== '') {
                $decoded = json_decode($rawDatos, true);
                if (is_array($decoded) && !empty($decoded)) {
                    $datosArray = $decoded;
                }
            }

            $prospTel = trim((string) ($input['prospecto_telefono'] ?? ''));
            $prospDir = TextNormalizer::upper($input['prospecto_direccion'] ?? '');
            if ($prospTel !== '') {
                $datosArray['telefono'] = mb_substr($prospTel, 0, 25, 'UTF-8');
            }
            if ($prospDir !== '') {
                $datosArray['direccion'] = mb_substr($prospDir, 0, 255, 'UTF-8');
            }

            if (!empty($datosArray)) {
                $encoded = json_encode($datosArray, JSON_UNESCAPED_UNICODE);
                if (is_string($encoded) && strlen($encoded) <= 8000) {
                    $prospectoDatosJson = $encoded;
                }
            }
        } else {
            if ($terceroId === null) {
                $errors['tercero_id'] = 'Debes seleccionar un cliente o activar el modo prospecto.';
            }
            $prospectoTipoDoc = '';
            $prospectoDocumento = '';
            $prospectoNombre = '';
        }

        $almacenOrigenRaw = $input['almacen_origen_id'] ?? null;
        $almacenOrigenId = ($almacenOrigenRaw === null || $almacenOrigenRaw === '' || $almacenOrigenRaw === '0')
            ? null
            : (int) $almacenOrigenRaw;
        if ($almacenOrigenId !== null && $almacenOrigenId <= 0) {
            $errors['almacen_origen_id'] = 'Almacén origen inválido.';
        }

        $tipoComprobante = TextNormalizer::upper($input['tipo_comprobante'] ?? 'NOTA_VENTA');
        if (!in_array($tipoComprobante, ['FACTURA', 'BOLETA', 'GUIA_REMISION', 'NOTA_VENTA'], true)) {
            $errors['tipo_comprobante'] = 'Tipo de comprobante inválido.';
        }

        $serie = TextNormalizer::upper($input['serie_comprobante'] ?? '');
        if (mb_strlen($serie, 'UTF-8') > 10) {
            $errors['serie_comprobante'] = 'La serie no puede exceder 10 caracteres.';
        }

        $numero = TextNormalizer::upper($input['numero_comprobante'] ?? '');
        if (mb_strlen($numero, 'UTF-8') > 20) {
            $errors['numero_comprobante'] = 'El número no puede exceder 20 caracteres.';
        }

        $fechaEmision = trim((string) ($input['fecha_emision'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $errors['fecha_emision'] = 'La fecha de emisión es obligatoria (YYYY-MM-DD).';
        }

        $estadoObj = 'BORRADOR';

        $fechaVenc = trim((string) ($input['fecha_vencimiento'] ?? ''));
        if ($fechaVenc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVenc)) {
            $errors['fecha_vencimiento'] = 'Fecha de vencimiento inválida.';
        } elseif ($fechaVenc !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision) && $fechaVenc < $fechaEmision) {
            $errors['fecha_vencimiento'] = 'La fecha de vencimiento no puede ser anterior a la emisión.';
        }

        $condicionPago = TextNormalizer::upper($input['condicion_pago'] ?? 'CONTADO');
        if (!in_array($condicionPago, ['CONTADO', 'CREDITO'], true)) {
            $errors['condicion_pago'] = 'Condición de pago inválida.';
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
        if (!in_array($modoIgv, ['INCLUYE_IGV', 'MAS_IGV', 'EXONERADO'], true)) {
            $errors['modo_igv'] = 'Modo de IGV inválido.';
        }

        $observaciones = trim((string) ($input['observaciones'] ?? ''));
        if (mb_strlen($observaciones, 'UTF-8') > 1000) {
            $errors['observaciones'] = 'Las observaciones no pueden exceder 1000 caracteres.';
        }

        $esBonificacion = filter_var($input['es_bonificacion'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $motivoBonificacion = trim((string) ($input['motivo_bonificacion'] ?? ''));
        if ($esBonificacion) {
            if (mb_strlen($motivoBonificacion, 'UTF-8') < 5) {
                $errors['motivo_bonificacion'] = 'Indica el motivo de la bonificación o donación (mínimo 5 caracteres).';
            } elseif (mb_strlen($motivoBonificacion, 'UTF-8') > 255) {
                $errors['motivo_bonificacion'] = 'El motivo no puede exceder 255 caracteres.';
            }
        } else {
            $motivoBonificacion = '';
        }

        $origen = TextNormalizer::upper($input['origen'] ?? 'MANUAL');
        if (!in_array($origen, ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT', 'SISTEMA'], true)) {
            $origen = 'MANUAL';
        }

        $lineasInput = $input['lineas'] ?? [];
        if (is_string($lineasInput)) {
            $decoded = json_decode($lineasInput, true);
            $lineasInput = is_array($decoded) ? $decoded : [];
        }

        $lineas = [];
        $itemsVistos = [];
        if (!is_array($lineasInput) || empty($lineasInput)) {
            $errors['lineas'] = 'Agrega al menos un ítem al detalle de la venta.';
        } else {
            foreach ($lineasInput as $i => $ln) {
                if (!is_array($ln)) {
                    $errors['lineas'] = 'Formato de detalle inválido.';
                    break;
                }
                $itemId = (int) ($ln['item_id'] ?? 0);
                $tipoLinea = TextNormalizer::upper($ln['tipo_linea'] ?? 'REGULAR');
                if (!in_array($tipoLinea, ['REGULAR', 'PROMO_BONIFICACION'], true)) {
                    $tipoLinea = 'REGULAR';
                }
                $motivoBonifLinea = trim((string) ($ln['motivo_bonificacion'] ?? ''));
                if (mb_strlen($motivoBonifLinea, 'UTF-8') > 255) {
                    $errors['lineas'] = sprintf('Línea %d: el motivo de bonificación no puede exceder 255 caracteres.', $i + 1);
                    break;
                }
                $dupKey = $itemId . '|' . $tipoLinea;
                if ($itemId > 0 && isset($itemsVistos[$dupKey])) {
                    $errors['lineas'] = $tipoLinea === 'PROMO_BONIFICACION'
                        ? sprintf('Línea %d: ya existe una línea de bonificación para este ítem; ajusta la cantidad en la línea existente.', $i + 1)
                        : sprintf('Línea %d: el ítem ya está incluido en el documento; ajusta su cantidad en la línea existente.', $i + 1);
                    break;
                }
                $itemsVistos[$dupKey] = true;
                $unidadId = (int) ($ln['unidad_id'] ?? 0);
                $itemUnidadIdRaw = $ln['item_unidad_id'] ?? null;
                $itemUnidadId = ($itemUnidadIdRaw === null || $itemUnidadIdRaw === '' || $itemUnidadIdRaw === '0')
                    ? null
                    : (int) $itemUnidadIdRaw;

                $cantidad = is_numeric($ln['cantidad'] ?? null) ? (float) $ln['cantidad'] : 0.0;
                $cantBonif = is_numeric($ln['cantidad_bonificada'] ?? 0) ? (float) $ln['cantidad_bonificada'] : 0.0;
                $precioUnit = is_numeric($ln['precio_unitario'] ?? null) ? (float) $ln['precio_unitario'] : -1.0;

                if ($itemId <= 0) {
                    $errors['lineas'] = sprintf('Línea %d: selecciona un ítem válido.', $i + 1);
                    break;
                }
                if ($unidadId <= 0 && $itemUnidadId === null) {
                    $errors['lineas'] = sprintf('Línea %d: selecciona una unidad de medida.', $i + 1);
                    break;
                }
                if ($cantidad <= 0) {
                    $errors['lineas'] = sprintf('Línea %d: la cantidad debe ser mayor a 0.', $i + 1);
                    break;
                }
                if ($cantBonif < 0) {
                    $errors['lineas'] = sprintf('Línea %d: la cantidad bonificada no puede ser negativa.', $i + 1);
                    break;
                }
                if ($precioUnit < 0) {
                    $errors['lineas'] = sprintf('Línea %d: el precio unitario no puede ser negativo.', $i + 1);
                    break;
                }

                $lote = TextNormalizer::upper($ln['lote_codigo'] ?? '');
                if (mb_strlen($lote) > 50) {
                    $errors['lineas'] = sprintf('Línea %d: el código de lote no puede exceder 50 caracteres.', $i + 1);
                    break;
                }
                if ($tipoLinea === 'PROMO_BONIFICACION') {
                    $precioUnit = 0.0;
                    $cantBonif = 0.0;
                }

                $lineas[] = [
                    'item_id'                   => $itemId,
                    'unidad_id'                 => $unidadId,
                    'item_unidad_id'            => $itemUnidadId,
                    'cantidad'                  => round($cantidad, 4),
                    'cantidad_bonificada'       => round($cantBonif, 4),
                    'tipo_linea'                => $tipoLinea,
                    'motivo_bonificacion'       => $motivoBonifLinea !== '' ? $motivoBonifLinea : null,
                    'precio_unitario'           => round($precioUnit, 4),
                    'lote_codigo'               => $lote !== '' ? $lote : null,
                    'actualizar_precio_cliente' => $tipoLinea === 'PROMO_BONIFICACION'
                        ? false
                        : filter_var($ln['actualizar_precio_cliente'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'                   => $id,
                'tercero_id'           => $terceroId,
                'es_prospecto'         => $esProspecto,
                'prospecto_tipo_doc'   => $prospectoTipoDoc !== '' ? $prospectoTipoDoc : null,
                'prospecto_documento'  => $prospectoDocumento !== '' ? $prospectoDocumento : null,
                'prospecto_nombre'     => $prospectoNombre !== '' ? $prospectoNombre : null,
                'prospecto_datos_json' => $prospectoDatosJson,
                'almacen_origen_id'    => $almacenOrigenId,
                'tipo_comprobante'     => $tipoComprobante,
                'serie_comprobante'    => $serie !== '' ? $serie : null,
                'numero_comprobante'   => $numero !== '' ? $numero : null,
                'fecha_emision'        => $fechaEmision,
                'fecha_vencimiento'    => $fechaVenc !== '' ? $fechaVenc : null,
                'condicion_pago'       => $condicionPago,
                'marcar_pagado'        => filter_var($input['marcar_pagado'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'estado_objetivo'      => $estadoObj,
                'moneda'               => $moneda,
                'tipo_cambio_snapshot' => $tc,
                'modo_igv'             => $modoIgv,
                'observaciones'        => $observaciones !== '' ? $observaciones : null,
                'es_bonificacion'      => $esBonificacion,
                'motivo_bonificacion'  => $motivoBonificacion !== '' ? $motivoBonificacion : null,
                'origen'               => $origen,
                'lineas'               => $lineas,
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
                'message' => 'Identificador de venta inválido.',
                'errors'  => ['id' => 'Identificador inválido.'],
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
            $errors['id'] = 'Identificador de venta inválido.';
        }
        if (mb_strlen($motivo) < 5) {
            $errors['motivo'] = 'Indica un motivo de anulación (mínimo 5 caracteres).';
        } elseif (mb_strlen($motivo) > 500) {
            $errors['motivo'] = 'El motivo no puede exceder 500 caracteres.';
        }

        return [
            'valid'   => empty($errors),
            'message' => empty($errors) ? null : ($errors['motivo'] ?? $errors['id']),
            'errors'  => $errors,
            'data'    => ['id' => $id, 'motivo' => $motivo],
        ];
    }

    /**
     * Valida el payload de confirmación de venta (fecha de despacho obligatoria y asignaciones de almacén por línea,
     * soportando dividir una misma línea entre varios almacenes).
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     message: ?string,
     *     errors: array<string, string>,
     *     data: array{
     *         id: int,
     *         almacen_origen_id: ?int,
     *         tercero_id: ?int,
     *         modo_precio: string,
     *         fecha_despacho: ?string,
     *         lineas_almacen: array<int, array{detalle_id: int, almacen_id: int, cantidad: ?float}>
     *     }
     * }
     */
    public function validateConfirmar(array $input, ?string $fechaEmision = null, array $voucherFile = []): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            $errors['id'] = 'Identificador de venta inválido.';
        }

        $almacenRaw = $input['almacen_origen_id'] ?? null;
        $almacenOrigenId = ($almacenRaw === null || $almacenRaw === '' || (int) $almacenRaw <= 0)
            ? null
            : (int) $almacenRaw;

        $terceroRaw = $input['tercero_id'] ?? null;
        $terceroIdOverride = ($terceroRaw === null || $terceroRaw === '' || (int) $terceroRaw <= 0)
            ? null
            : (int) $terceroRaw;

        $modoPrecio = strtoupper(trim((string) ($input['modo_precio'] ?? 'MANTENER')));
        if (!in_array($modoPrecio, ['MANTENER', 'ACTUALIZAR'], true)) {
            $modoPrecio = 'MANTENER';
        }

        $fechaDespacho = trim((string) ($input['fecha_despacho'] ?? ''));
        if ($fechaDespacho === '') {
            $errors['fecha_despacho'] = 'La fecha de despacho es obligatoria.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDespacho)) {
            $errors['fecha_despacho'] = 'La fecha de despacho debe tener formato YYYY-MM-DD.';
        } else {
            [$y, $m, $d] = array_map('intval', explode('-', $fechaDespacho));
            if (!checkdate($m, $d, $y)) {
                $errors['fecha_despacho'] = 'La fecha de despacho no es una fecha válida.';
            } elseif (
                $fechaEmision !== null
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)
                && $fechaDespacho < $fechaEmision
            ) {
                $errors['fecha_despacho'] = 'La fecha de despacho no puede ser anterior a la fecha de emisión del borrador.';
            }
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

        $registrarCobro = filter_var($input['registrar_cobro'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $cuentaId = null;
        $metodoPago = 'EFECTIVO';
        $numeroOperacion = null;

        if ($registrarCobro) {
            $cuentaRaw = (int) ($input['cuenta_id'] ?? 0);
            if ($cuentaRaw <= 0) {
                $errors['cuenta_id'] = 'Selecciona la cuenta destino para registrar el cobro.';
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
                'id'                => $id,
                'almacen_origen_id' => $almacenOrigenId,
                'tercero_id'        => $terceroIdOverride,
                'modo_precio'       => $modoPrecio,
                'fecha_despacho'    => $fechaDespacho !== '' ? $fechaDespacho : null,
                'lineas_almacen'    => $lineasAlmacen,
                'cobro_inmediato'   => [
                    'registrar_cobro'  => $registrarCobro,
                    'cuenta_id'        => $cuentaId,
                    'metodo_pago'      => $metodoPago,
                    'numero_operacion' => $numeroOperacion,
                ],
            ],
        ];
    }
}