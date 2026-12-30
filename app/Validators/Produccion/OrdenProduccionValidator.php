<?php

declare(strict_types=1);

namespace App\Validators\Produccion;

use App\Core\TextNormalizer;

class OrdenProduccionValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>}
     */
    public function validarGuardar(array $input, bool $esEdicion = false): array
    {
        $errors = [];

        $id = (int) ($input['id'] ?? 0);
        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'Identificador de orden inválido.';
        }

        $recetaId = (int) ($input['receta_id'] ?? 0);
        if ($recetaId <= 0) {
            $errors['receta_id'] = 'Selecciona una receta BOM activa.';
        }

        $almOrigenId = (int) ($input['almacen_origen_id'] ?? 0);
        if ($almOrigenId <= 0) {
            $errors['almacen_origen_id'] = 'Selecciona el almacén origen por defecto.';
        }

        $almDestinoId = (int) ($input['almacen_destino_id'] ?? 0);
        if ($almDestinoId <= 0) {
            $errors['almacen_destino_id'] = 'Selecciona el almacén destino para el producto terminado.';
        }

        $fechaProd = trim((string) ($input['fecha_produccion'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaProd)) {
            $errors['fecha_produccion'] = 'Ingresa una fecha de producción válida (YYYY-MM-DD).';
        }

        $horaInicio = trim((string) ($input['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($input['hora_fin'] ?? ''));
        if ($horaInicio !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $horaInicio)) {
            $errors['hora_inicio'] = 'Formato de hora de inicio inválido (HH:MM).';
        }
        if ($horaFin !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $horaFin)) {
            $errors['hora_fin'] = 'Formato de hora de fin inválido (HH:MM).';
        }
        if ($horaInicio !== '' && $horaFin !== '' && substr($horaFin, 0, 5) <= substr($horaInicio, 0, 5)) {
            $errors['hora_fin'] = 'La hora de fin debe ser posterior a la hora de inicio.';
        }

        $cantidadLotes = $this->parseDecimal($input['cantidad_lotes'] ?? null);
        if ($cantidadLotes === null || $cantidadLotes <= 0) {
            $errors['cantidad_lotes'] = 'La cantidad de lotes debe ser mayor a 0.';
        }

        $lotePt = TextNormalizer::upperNullable($input['lote_codigo_pt'] ?? null);
        if ($lotePt !== null && mb_strlen($lotePt) > 60) {
            $errors['lote_codigo_pt'] = 'El código de lote no puede superar 60 caracteres.';
        }

        $fechaVencPt = trim((string) ($input['fecha_vencimiento_pt'] ?? ''));
        if ($fechaVencPt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVencPt)) {
            $errors['fecha_vencimiento_pt'] = 'Fecha de vencimiento inválida (YYYY-MM-DD).';
        }

        $observaciones = trim((string) ($input['observaciones'] ?? ''));
        if (mb_strlen($observaciones) > 1000) {
            $errors['observaciones'] = 'Las observaciones no pueden superar 1000 caracteres.';
        }

        $origenRaw = strtoupper(trim((string) ($input['origen'] ?? 'MANUAL')));
        $origen = in_array($origenRaw, ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT'], true) ? $origenRaw : 'MANUAL';

        $rawLineas = $input['lineas'] ?? [];
        if (!is_array($rawLineas)) {
            $rawLineas = [];
        }

        $lineasLimpias = [];
        foreach (array_values($rawLineas) as $idx => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $n = $idx + 1;
            $itemId = (int) ($ln['item_id'] ?? 0);
            $almacenId = (int) ($ln['almacen_id'] ?? $almOrigenId);
            $unidadId = (int) ($ln['unidad_id'] ?? 0);
            $itemUnidadId = isset($ln['item_unidad_id']) && (int) $ln['item_unidad_id'] > 0 ? (int) $ln['item_unidad_id'] : null;
            $cantReal = $this->parseDecimal($ln['cantidad_real_ingresada'] ?? $ln['cantidad'] ?? null);
            $loteCodigo = TextNormalizer::upperNullable($ln['lote_codigo'] ?? null);
            $fVenc = trim((string) ($ln['fecha_vencimiento'] ?? ''));

            if ($itemId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona un insumo o envase.', $n);
                break;
            }
            if ($almacenId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona el almacén.', $n);
                break;
            }
            if ($unidadId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona la unidad.', $n);
                break;
            }
            if ($cantReal === null || $cantReal <= 0) {
                $errors['lineas'] = sprintf('Línea %d: la cantidad real debe ser mayor a 0.', $n);
                break;
            }

            $lineasLimpias[] = [
                'receta_item_id'          => isset($ln['receta_item_id']) && (int) $ln['receta_item_id'] > 0 ? (int) $ln['receta_item_id'] : null,
                'item_id'                 => $itemId,
                'almacen_id'              => $almacenId,
                'unidad_id'               => $unidadId,
                'item_unidad_id'          => $itemUnidadId,
                'cantidad_real_ingresada' => $cantReal,
                'cantidad_teorica_base'   => $this->parseDecimal($ln['cantidad_teorica_base'] ?? 0) ?? 0.0,
                'porcentaje_merma_ref'    => $this->parseDecimal($ln['porcentaje_merma_ref'] ?? 0) ?? 0.0,
                'lote_codigo'             => $loteCodigo,
                'fecha_vencimiento'       => $fVenc !== '' ? $fVenc : null,
                'notas'                   => mb_substr(trim((string) ($ln['notas'] ?? '')), 0, 255),
            ];
        }

        if (empty($lineasLimpias) && !isset($errors['lineas'])) {
            $errors['lineas'] = 'La orden debe contener al menos una línea de consumo.';
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'                   => $id,
                'receta_id'            => $recetaId,
                'almacen_origen_id'    => $almOrigenId,
                'almacen_destino_id'   => $almDestinoId,
                'fecha_produccion'     => $fechaProd,
                'hora_inicio'          => $horaInicio !== '' ? substr($horaInicio, 0, 5) . ':00' : null,
                'hora_fin'             => $horaFin !== '' ? substr($horaFin, 0, 5) . ':00' : null,
                'cantidad_lotes'       => $cantidadLotes ?? 0.0,
                'lote_codigo_pt'       => $lotePt,
                'fecha_vencimiento_pt' => $fechaVencPt !== '' ? $fechaVencPt : null,
                'observaciones'        => $observaciones !== '' ? $observaciones : null,
                'origen'               => $origen,
                'lineas'               => $lineasLimpias,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>}
     */
    public function validarConfirmar(array $input): array
    {
        $errors = [];
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            $errors['id'] = 'Identificador de orden inválido.';
        }

        $cantProd = $this->parseDecimal($input['cantidad_producida_base'] ?? null);
        if ($cantProd === null || $cantProd <= 0) {
            $errors['cantidad_producida_base'] = 'La cantidad real producida debe ser mayor a 0.';
        }

        $almDestId = (int) ($input['almacen_destino_id'] ?? 0);
        if ($almDestId <= 0) {
            $errors['almacen_destino_id'] = 'Selecciona el almacén destino para el producto terminado.';
        }

        $lotePt = TextNormalizer::upperNullable($input['lote_codigo_pt'] ?? null);
        $fechaVencPt = trim((string) ($input['fecha_vencimiento_pt'] ?? ''));
        if ($fechaVencPt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVencPt)) {
            $errors['fecha_vencimiento_pt'] = 'Fecha de vencimiento inválida (YYYY-MM-DD).';
        }

        $lineas = is_array($input['lineas'] ?? null) ? $input['lineas'] : [];

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'                      => $id,
                'almacen_destino_id'      => $almDestId,
                'cantidad_producida_base' => $cantProd ?? 0.0,
                'lote_codigo_pt'          => $lotePt,
                'fecha_vencimiento_pt'    => $fechaVencPt !== '' ? $fechaVencPt : null,
                'lineas'                  => $lineas,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>}
     */
    public function validarAnular(array $input): array
    {
        $errors = [];
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            $errors['id'] = 'Identificador de orden inválido.';
        }
        $motivo = trim((string) ($input['motivo'] ?? ''));
        if (mb_strlen($motivo) < 5) {
            $errors['motivo'] = 'Indica un motivo de anulación claro (mínimo 5 caracteres).';
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => ['id' => $id, 'motivo' => mb_substr($motivo, 0, 255)],
        ];
    }

    private function parseDecimal(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        $norm = str_replace(',', '.', trim((string) $raw));
        if (!is_numeric($norm)) {
            return null;
        }

        return (float) $norm;
    }
}
