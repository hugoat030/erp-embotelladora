<?php

declare(strict_types=1);

namespace App\Validators\Tesoreria;

use App\Core\TextNormalizer;
use App\Services\Tesoreria\CuentaService;

class CuentaValidator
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
            $errors['id'] = 'Identificador de cuenta inválido.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        if ($codigo === '') {
            $errors['codigo'] = 'El código es obligatorio.';
        } elseif (mb_strlen($codigo, 'UTF-8') > 30) {
            $errors['codigo'] = 'El código no puede exceder 30 caracteres.';
        } elseif (!preg_match('/^[A-Z0-9\-_]+$/', $codigo)) {
            $errors['codigo'] = 'El código solo puede contener letras, números, guiones y guion bajo.';
        }

        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        if ($nombre === '') {
            $errors['nombre'] = 'El nombre de la caja o cuenta es obligatorio.';
        } elseif (mb_strlen($nombre, 'UTF-8') > 120) {
            $errors['nombre'] = 'El nombre no puede exceder 120 caracteres.';
        }

        $tipo = TextNormalizer::upper($input['tipo'] ?? 'CAJA_EFECTIVO');
        if (!in_array($tipo, ['CAJA_EFECTIVO', 'CUENTA_BANCARIA', 'BILLETERA_DIGITAL', 'POS_TARJETA'], true)) {
            $errors['tipo'] = 'Tipo de cuenta inválido.';
        }

        $moneda = TextNormalizer::upper($input['moneda'] ?? 'PEN');
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $errors['moneda'] = 'Moneda inválida (solo PEN o USD).';
        }

        $sucursalRaw = $input['sucursal_id'] ?? null;
        $sucursalId = ($sucursalRaw === null || $sucursalRaw === '' || $sucursalRaw === '0')
            ? null
            : (int) $sucursalRaw;
        if ($sucursalId !== null && $sucursalId <= 0) {
            $errors['sucursal_id'] = 'Sucursal inválida.';
        }

        $bancoNombre = TextNormalizer::upper($input['banco_nombre'] ?? '');
        $numeroCuenta = TextNormalizer::upper($input['numero_cuenta'] ?? '');
        $cci = TextNormalizer::upper($input['cci'] ?? '');

        if ($tipo === 'CUENTA_BANCARIA' && $bancoNombre === '') {
            $errors['banco_nombre'] = 'Indica el nombre del banco.';
        }
        if (mb_strlen($bancoNombre) > 80) {
            $errors['banco_nombre'] = 'El nombre del banco no puede exceder 80 caracteres.';
        }
        if (mb_strlen($numeroCuenta) > 50) {
            $errors['numero_cuenta'] = 'El número de cuenta no puede exceder 50 caracteres.';
        }
        if (mb_strlen($cci) > 30) {
            $errors['cci'] = 'El CCI no puede exceder 30 caracteres.';
        }

        $saldoInicial = (float) ($input['saldo_inicial'] ?? 0);
        if (!$esEdicion && $saldoInicial < 0) {
            $errors['saldo_inicial'] = 'El saldo inicial no puede ser negativo.';
        }

        $rawMetodos = $input['metodos_pago_permitidos'] ?? [];
        if (is_string($rawMetodos)) {
            $trimmed = trim($rawMetodos);
            if ($trimmed === '') {
                $rawMetodos = [];
            } else {
                $decoded = json_decode($trimmed, true);
                $rawMetodos = is_array($decoded) ? $decoded : [$trimmed];
            }
        }

        $validos = array_keys(CuentaService::METODOS_PAGO_META);
        $metodosSeleccionados = [];
        if (is_array($rawMetodos)) {
            foreach ($rawMetodos as $m) {
                $cod = TextNormalizer::upper($m);
                if (in_array($cod, $validos, true) && !in_array($cod, $metodosSeleccionados, true)) {
                    $metodosSeleccionados[] = $cod;
                }
            }
        }

        if (empty($metodosSeleccionados)) {
            $errors['metodos_pago_permitidos'] = 'Selecciona al menos un método de pago permitido.';
        } else {
            $metodosSeleccionados = CuentaService::resolverMetodosPermitidos($tipo, $metodosSeleccionados);
        }

        return [
            'ok'     => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'                      => $id,
                'codigo'                  => $codigo,
                'nombre'                  => $nombre,
                'tipo'                    => $tipo,
                'moneda'                  => $moneda,
                'sucursal_id'             => $sucursalId,
                'banco_nombre'            => $bancoNombre !== '' ? $bancoNombre : null,
                'numero_cuenta'           => $numeroCuenta !== '' ? $numeroCuenta : null,
                'cci'                     => $cci !== '' ? $cci : null,
                'metodos_pago_permitidos' => $metodosSeleccionados,
                'saldo_actual'            => number_format(max(0, $saldoInicial), 2, '.', ''),
                'es_principal'            => !empty($input['es_principal']) && (string) $input['es_principal'] !== '0',
            ],
        ];
    }
}
