<?php

declare(strict_types=1);

namespace App\Validators\Tesoreria;

use App\Core\TextNormalizer;

class MovimientoValidator
{
    private const METODOS = ['EFECTIVO', 'TRANSFERENCIA', 'YAPE_PLIN', 'DEPOSITO', 'TARJETA', 'CHEQUE'];

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $voucherFile
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validarManual(array $input, array $voucherFile = []): array
    {
        $errors = [];

        $tipo = TextNormalizer::upper($input['tipo_movimiento'] ?? '');
        if (!in_array($tipo, ['INGRESO', 'EGRESO', 'TRANSFERENCIA_INTERNA'], true)) {
            $errors['tipo_movimiento'] = 'Tipo de movimiento inválido.';
        }

        $cuentaId = (int) ($input['cuenta_id'] ?? 0);
        if ($cuentaId <= 0) {
            $errors['cuenta_id'] = 'Debes seleccionar la cuenta de origen.';
        }

        $cuentaDestinoId = (int) ($input['cuenta_destino_id'] ?? 0);
        if ($tipo === 'TRANSFERENCIA_INTERNA') {
            if ($cuentaDestinoId <= 0) {
                $errors['cuenta_destino_id'] = 'Debes seleccionar la cuenta destino.';
            } elseif ($cuentaDestinoId === $cuentaId) {
                $errors['cuenta_destino_id'] = 'La cuenta destino debe ser distinta a la de origen.';
            }
        } else {
            $cuentaDestinoId = 0;
        }

        $conceptoId = (int) ($input['concepto_id'] ?? 0);
        if ($tipo !== 'TRANSFERENCIA_INTERNA' && $conceptoId <= 0) {
            $errors['concepto_id'] = 'Debes seleccionar un concepto.';
        }

        $metodo = TextNormalizer::upper($input['metodo_pago'] ?? 'EFECTIVO');
        if (!in_array($metodo, self::METODOS, true)) {
            $errors['metodo_pago'] = 'Método de pago inválido.';
        } elseif ($metodo !== 'EFECTIVO') {
            $errUpload = (int) ($voucherFile['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errUpload === UPLOAD_ERR_NO_FILE) {
                $errors['voucher'] = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            }
        }

        $monto = round((float) ($input['monto'] ?? 0), 2);
        if ($monto <= 0) {
            $errors['monto'] = 'El monto debe ser mayor a 0.00.';
        }

        $fecha = trim((string) ($input['fecha_movimiento'] ?? ''));
        if ($fecha === '') {
            $fecha = date('Y-m-d H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha .= ' ' . date('H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $fecha)) {
            $fecha = str_replace('T', ' ', $fecha) . ':00';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $fecha)) {
            $errors['fecha_movimiento'] = 'Formato de fecha y hora inválido.';
        } elseif (strlen($fecha) === 16) {
            $fecha .= ':00';
        }

        $terceroRaw = $input['tercero_id'] ?? null;
        $terceroId = ($terceroRaw === null || $terceroRaw === '' || $terceroRaw === '0') ? null : (int) $terceroRaw;

        $numOp = TextNormalizer::upper($input['numero_operacion'] ?? '');
        if (mb_strlen($numOp) > 60) {
            $errors['numero_operacion'] = 'El número de operación no puede exceder 60 caracteres.';
        }

        $obs = trim((string) ($input['observaciones'] ?? ''));

        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '' && (mb_strlen($idempotencyKey) > 64 || !preg_match('/^[A-Za-z0-9\-_]+$/', $idempotencyKey))) {
            $errors['idempotency_key'] = 'Clave de idempotencia inválida.';
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'tipo_movimiento'   => $tipo,
                'cuenta_id'         => $cuentaId,
                'cuenta_destino_id' => $cuentaDestinoId > 0 ? $cuentaDestinoId : null,
                'concepto_id'       => $conceptoId,
                'tercero_id'        => $terceroId,
                'metodo_pago'       => $metodo,
                'monto'             => $monto,
                'fecha_movimiento'  => $fecha,
                'numero_operacion'  => $numOp !== '' ? $numOp : null,
                'observaciones'     => $obs !== '' ? $obs : null,
                'idempotency_key'   => $idempotencyKey !== '' ? $idempotencyKey : null,
            ],
        ];
    }

    /**
     * Valida el registro de cobro (CxC Ventas) o pago (CxP Compras) sobre uno o varios documentos.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $voucherFile
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validarAplicacionDocumentos(array $input, array $voucherFile = []): array
    {
        $errors = [];

        $cuentaId = (int) ($input['cuenta_id'] ?? 0);
        if ($cuentaId <= 0) {
            $errors['cuenta_id'] = 'Debes seleccionar la caja o cuenta bancaria.';
        }

        $metodo = TextNormalizer::upper($input['metodo_pago'] ?? 'EFECTIVO');
        if (!in_array($metodo, self::METODOS, true)) {
            $errors['metodo_pago'] = 'Método de pago inválido.';
        } elseif ($metodo !== 'EFECTIVO') {
            $errUpload = (int) ($voucherFile['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errUpload === UPLOAD_ERR_NO_FILE) {
                $errors['voucher'] = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            }
        }

        $fecha = trim((string) ($input['fecha_movimiento'] ?? ''));
        if ($fecha === '') {
            $fecha = date('Y-m-d H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha .= ' ' . date('H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $fecha)) {
            $fecha = str_replace('T', ' ', $fecha) . ':00';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $fecha)) {
            $errors['fecha_movimiento'] = 'Formato de fecha y hora inválido.';
        } elseif (strlen($fecha) === 16) {
            $fecha .= ':00';
        }

        $numOp = TextNormalizer::upper($input['numero_operacion'] ?? '');
        if (mb_strlen($numOp) > 60) {
            $errors['numero_operacion'] = 'El número de operación no puede exceder 60 caracteres.';
        }

        $itemsRaw = $input['aplicaciones'] ?? [];
        if (is_string($itemsRaw)) {
            $decoded = json_decode($itemsRaw, true);
            $itemsRaw = is_array($decoded) ? $decoded : [];
        }

        $aplicaciones = [];
        $docIdsVistos = [];
        if (!is_array($itemsRaw) || empty($itemsRaw)) {
            $errors['aplicaciones'] = 'Debes incluir al menos un documento con monto a aplicar.';
        } else {
            foreach ($itemsRaw as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $docId = (int) ($item['documento_id'] ?? 0);
                $monto = round((float) ($item['monto'] ?? 0), 2);
                if ($docId <= 0 || $monto <= 0) {
                    $errors['aplicaciones'] = 'Todos los documentos seleccionados deben tener un monto mayor a 0.00.';
                    break;
                }
                if (isset($docIdsVistos[$docId])) {
                    $errors['aplicaciones'] = 'No se permite incluir el mismo documento más de una vez en el mismo cobro o pago.';
                    break;
                }
                $docIdsVistos[$docId] = true;
                $aplicaciones[] = [
                    'documento_id' => $docId,
                    'monto'        => $monto,
                ];
            }
            if (empty($aplicaciones)) {
                $errors['aplicaciones'] = 'Debes incluir al menos un documento válido.';
            }
        }

        $obs = trim((string) ($input['observaciones'] ?? ''));

        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '' && (mb_strlen($idempotencyKey) > 64 || !preg_match('/^[A-Za-z0-9\-_]+$/', $idempotencyKey))) {
            $errors['idempotency_key'] = 'Clave de idempotencia inválida.';
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'cuenta_id'        => $cuentaId,
                'metodo_pago'      => $metodo,
                'fecha_movimiento' => $fecha,
                'numero_operacion' => $numOp !== '' ? $numOp : null,
                'observaciones'    => $obs !== '' ? $obs : null,
                'aplicaciones'     => $aplicaciones,
                'idempotency_key'  => $idempotencyKey !== '' ? $idempotencyKey : null,
            ],
        ];
    }

    /**
     * Valida el registro de un voucher único por tercero y moneda con aplicación FIFO automática.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $voucherFile
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validarVoucherFifo(array $input, array $voucherFile = []): array
    {
        $errors = [];

        $terceroId = (int) ($input['tercero_id'] ?? 0);
        if ($terceroId <= 0) {
            $errors['tercero_id'] = 'Debes seleccionar el tercero.';
        }

        $cuentaId = (int) ($input['cuenta_id'] ?? 0);
        if ($cuentaId <= 0) {
            $errors['cuenta_id'] = 'Debes seleccionar la caja o cuenta bancaria.';
        }

        $moneda = TextNormalizer::upper($input['moneda'] ?? '');
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $errors['moneda'] = 'Debes seleccionar una moneda válida (PEN o USD).';
        }

        $monto = round((float) ($input['monto'] ?? 0), 2);
        if ($monto <= 0) {
            $errors['monto'] = 'El monto del voucher debe ser mayor a 0.00.';
        }

        $metodo = TextNormalizer::upper($input['metodo_pago'] ?? 'EFECTIVO');
        if (!in_array($metodo, self::METODOS, true)) {
            $errors['metodo_pago'] = 'Método de pago inválido.';
        } elseif ($metodo !== 'EFECTIVO') {
            $errUpload = (int) ($voucherFile['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errUpload === UPLOAD_ERR_NO_FILE) {
                $errors['voucher'] = 'Debes adjuntar el voucher o comprobante de pago para este método.';
            }
        }

        $fecha = trim((string) ($input['fecha_movimiento'] ?? ''));
        if ($fecha === '') {
            $fecha = date('Y-m-d H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha .= ' ' . date('H:i:s');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $fecha)) {
            $fecha = str_replace('T', ' ', $fecha) . ':00';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $fecha)) {
            $errors['fecha_movimiento'] = 'Formato de fecha y hora inválido.';
        } elseif (strlen($fecha) === 16) {
            $fecha .= ':00';
        }

        $numOp = TextNormalizer::upper($input['numero_operacion'] ?? '');
        if (mb_strlen($numOp) > 60) {
            $errors['numero_operacion'] = 'El número de operación no puede exceder 60 caracteres.';
        }

        $obs = trim((string) ($input['observaciones'] ?? ''));

        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '' && (mb_strlen($idempotencyKey) > 64 || !preg_match('/^[A-Za-z0-9\-_]+$/', $idempotencyKey))) {
            $errors['idempotency_key'] = 'Clave de idempotencia inválida.';
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'tercero_id'       => $terceroId,
                'cuenta_id'        => $cuentaId,
                'moneda'           => $moneda,
                'monto'            => $monto,
                'metodo_pago'      => $metodo,
                'fecha_movimiento' => $fecha,
                'numero_operacion' => $numOp !== '' ? $numOp : null,
                'observaciones'    => $obs !== '' ? $obs : null,
                'idempotency_key'  => $idempotencyKey !== '' ? $idempotencyKey : null,
            ],
        ];
    }

    public function validarAnulacion(array $input): array
    {
        $errors = [];
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            $errors['id'] = 'Identificador de movimiento inválido.';
        }

        $motivo = trim((string) ($input['motivo'] ?? ''));
        if ($motivo === '') {
            $errors['motivo'] = 'El motivo de anulación es obligatorio.';
        } elseif (mb_strlen($motivo) < 5) {
            $errors['motivo'] = 'El motivo debe tener al menos 5 caracteres.';
        } elseif (mb_strlen($motivo) > 255) {
            $errors['motivo'] = 'El motivo no puede exceder 255 caracteres.';
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'     => $id,
                'motivo' => $motivo,
            ],
        ];
    }
}
