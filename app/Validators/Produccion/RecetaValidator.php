<?php

declare(strict_types=1);

namespace App\Validators\Produccion;

use App\Core\TextNormalizer;

class RecetaValidator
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
            $errors['id'] = 'Identificador de receta inválido.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        if ($codigo !== '' && mb_strlen($codigo) > 40) {
            $errors['codigo'] = 'El código no puede superar 40 caracteres.';
        } elseif ($codigo !== '' && !preg_match('/^[A-Z0-9._-]+$/', $codigo)) {
            $errors['codigo'] = 'El código solo permite letras, números, punto, guión y guión bajo.';
        }

        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        if ($nombre !== '' && mb_strlen($nombre) > 150) {
            $errors['nombre'] = 'El nombre de la receta no puede superar 150 caracteres.';
        }

        $itemId = (int) ($input['item_id'] ?? 0);
        if ($itemId <= 0) {
            $errors['item_id'] = 'Selecciona el producto terminado o semielaborado.';
        }

        $rendimientoCantidad = $this->parseDecimal($input['rendimiento_cantidad'] ?? null);
        if ($rendimientoCantidad === null || $rendimientoCantidad <= 0) {
            $errors['rendimiento_cantidad'] = 'El rendimiento por lote debe ser mayor a 0.';
        }

        $rendimientoUnidadId = (int) ($input['rendimiento_unidad_id'] ?? 0);
        if ($rendimientoUnidadId <= 0) {
            $errors['rendimiento_unidad_id'] = 'Selecciona la unidad de rendimiento.';
        }

        $rendimientoItemUnidadId = isset($input['rendimiento_item_unidad_id']) && (int) $input['rendimiento_item_unidad_id'] > 0
            ? (int) $input['rendimiento_item_unidad_id']
            : null;

        $tiempoRaw = $input['tiempo_estimado_minutos'] ?? null;
        $tiempoEstimadoMin = null;
        if ($tiempoRaw !== null && trim((string) $tiempoRaw) !== '') {
            if (!is_numeric($tiempoRaw) || (int) $tiempoRaw <= 0 || (int) $tiempoRaw > 10080) {
                $errors['tiempo_estimado_minutos'] = 'El tiempo estimado debe estar entre 1 y 10080 minutos.';
            } else {
                $tiempoEstimadoMin = (int) $tiempoRaw;
            }
        }
        $tiempoBaseRaw = strtoupper(trim((string) ($input['tiempo_estimado_base'] ?? 'LOTE')));
        $tiempoEstimadoBase = in_array($tiempoBaseRaw, ['LOTE', 'UNIDAD_BASE'], true) ? $tiempoBaseRaw : 'LOTE';

        $esVigente = !empty($input['es_vigente']);
        $descripcion = trim((string) ($input['descripcion'] ?? ''));
        if (mb_strlen($descripcion) > 1000) {
            $errors['descripcion'] = 'La descripción no puede superar 1000 caracteres.';
        }

        $estado = strtoupper(trim((string) ($input['estado'] ?? 'ACTIVO')));
        if (!in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $estado = 'ACTIVO';
        }

        $rawLineas = $input['lineas'] ?? [];
        if (!is_array($rawLineas)) {
            $rawLineas = [];
        }

        $lineasLimpias = [];
        $itemsVistos = [];
        foreach (array_values($rawLineas) as $idx => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $n = $idx + 1;
            $lnItemId = (int) ($ln['item_id'] ?? 0);
            $lnUnidadId = (int) ($ln['unidad_id'] ?? 0);
            $lnItemUnidadId = isset($ln['item_unidad_id']) && (int) $ln['item_unidad_id'] > 0
                ? (int) $ln['item_unidad_id']
                : null;
            $lnCant = $this->parseDecimal($ln['cantidad_requerida'] ?? null);
            $lnMerma = $this->parseDecimal($ln['porcentaje_merma'] ?? 0) ?? 0.0;
            $lnNotas = trim((string) ($ln['notas'] ?? ''));

            if ($lnItemId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona un insumo o empaque.', $n);
                break;
            }
            if ($itemId > 0 && $lnItemId === $itemId) {
                $errors['lineas'] = sprintf('Línea %d: un producto no puede ser insumo de su propia receta.', $n);
                break;
            }
            if (isset($itemsVistos[$lnItemId])) {
                $errors['lineas'] = sprintf('Línea %d: el insumo está repetido en la receta; ajusta la cantidad en una sola línea.', $n);
                break;
            }
            $itemsVistos[$lnItemId] = true;

            if ($lnUnidadId <= 0) {
                $errors['lineas'] = sprintf('Línea %d: selecciona la unidad de medida.', $n);
                break;
            }
            if ($lnCant === null || $lnCant <= 0) {
                $errors['lineas'] = sprintf('Línea %d: la cantidad requerida debe ser mayor a 0.', $n);
                break;
            }
            if ($lnMerma < 0 || $lnMerma > 100) {
                $errors['lineas'] = sprintf('Línea %d: el porcentaje de merma debe estar entre 0 y 100.', $n);
                break;
            }
            if (mb_strlen($lnNotas) > 255) {
                $lnNotas = mb_substr($lnNotas, 0, 255);
            }

            $lineasLimpias[] = [
                'item_id'            => $lnItemId,
                'unidad_id'          => $lnUnidadId,
                'item_unidad_id'     => $lnItemUnidadId,
                'cantidad_requerida' => $lnCant,
                'porcentaje_merma'   => round($lnMerma, 2),
                'notas'              => $lnNotas,
            ];
        }

        // Regla estricta: no permitir activar ni marcar vigente una receta sin insumos
        if (empty($lineasLimpias) && ($estado === 'ACTIVO' || $esVigente)) {
            $errors['lineas'] = 'Agrega al menos un insumo o empaque para activar o marcar vigente la receta.';
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => [
                'id'                         => $id,
                'codigo'                     => $codigo,
                'nombre'                     => $nombre,
                'item_id'                    => $itemId,
                'rendimiento_cantidad'       => $rendimientoCantidad ?? 0.0,
                'rendimiento_unidad_id'      => $rendimientoUnidadId,
                'rendimiento_item_unidad_id' => $rendimientoItemUnidadId,
                'tiempo_estimado_minutos'    => $tiempoEstimadoMin,
                'tiempo_estimado_base'       => $tiempoEstimadoBase,
                'es_vigente'                 => $esVigente,
                'estado'                     => $estado,
                'descripcion'                => $descripcion !== '' ? $descripcion : null,
                'lineas'                     => $lineasLimpias,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>}
     */
    public function validarClonar(array $input): array
    {
        $errors = [];
        $origenId = (int) ($input['receta_origen_id'] ?? $input['id'] ?? 0);
        if ($origenId <= 0) {
            $errors['id'] = 'Selecciona una receta válida para clonar.';
        }

        $codigo = TextNormalizer::upper($input['codigo'] ?? '');
        if ($codigo !== '' && (mb_strlen($codigo) > 40 || !preg_match('/^[A-Z0-9._-]+$/', $codigo))) {
            $errors['codigo'] = 'El código solo permite letras, números, punto, guión y guión bajo (máx. 40).';
        }

        $nombre = TextNormalizer::upper($input['nombre'] ?? '');
        if (mb_strlen($nombre) > 150) {
            $errors['nombre'] = 'El nombre no puede superar 150 caracteres.';
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => [
                'receta_origen_id' => $origenId,
                'codigo'           => $codigo,
                'nombre'           => $nombre,
                'marcar_vigente'   => !empty($input['marcar_vigente']),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>}
     */
    public function validarSimulacion(array $input): array
    {
        $errors = [];
        $recetaId = (int) ($input['receta_id'] ?? 0);
        if ($recetaId <= 0) {
            $errors['receta_id'] = 'Selecciona una receta para simular.';
        }

        $lotes = $this->parseDecimal($input['cantidad_lotes'] ?? null);
        if ($lotes === null || $lotes <= 0) {
            $errors['cantidad_lotes'] = 'Ingresa una cantidad de lotes mayor a 0.';
        } elseif ($lotes > 100000) {
            $errors['cantidad_lotes'] = 'La cantidad de lotes es demasiado alta para simular.';
        }

        $almacenId = (int) ($input['almacen_id'] ?? 0);

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'data'   => [
                'receta_id'      => $recetaId,
                'cantidad_lotes' => $lotes ?? 0.0,
                'almacen_id'     => max(0, $almacenId),
            ],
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
