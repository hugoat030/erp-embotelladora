<?php

declare(strict_types=1);

namespace App\Validators\Almacen;

class ItemValidator
{
    public const TIPOS_VALIDOS = [
        'MATERIA_PRIMA',
        'SEMIELABORADO',
        'PRODUCTO_TERMINADO',
        'ENVASE_RETORNABLE',
        'INSUMO_GENERAL',
        'MERCADERIA',
        'SERVICIO',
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
            $errors['id'] = 'Identificador de ítem inválido.';
        }

        $sku = strtoupper(trim((string) ($input['sku'] ?? '')));
        if ($sku === '') {
            $errors['sku'] = 'El código SKU es obligatorio.';
        } elseif (!preg_match('/^[A-Z0-9._-]{2,40}$/', $sku)) {
            $errors['sku'] = 'El SKU debe tener entre 2 y 40 caracteres (A-Z, 0-9, guion, punto o guion bajo).';
        }

        $codigoBarras = trim((string) ($input['codigo_barras'] ?? ''));
        if ($codigoBarras !== '' && mb_strlen($codigoBarras) > 60) {
            $errors['codigo_barras'] = 'El código de barras no puede superar 60 caracteres.';
        }

        $nombre = trim((string) ($input['nombre'] ?? ''));
        if ($nombre === '') {
            $errors['nombre'] = 'El nombre del ítem es obligatorio.';
        } elseif (mb_strlen($nombre) > 160) {
            $errors['nombre'] = 'El nombre no puede superar 160 caracteres.';
        }

        $descripcion = trim((string) ($input['descripcion'] ?? ''));

        $tipoItem = strtoupper(trim((string) ($input['tipo_item'] ?? '')));
        if (!in_array($tipoItem, self::TIPOS_VALIDOS, true)) {
            $errors['tipo_item'] = 'Selecciona un tipo de ítem válido.';
        }

        $unidadBaseId = (int) ($input['unidad_base_id'] ?? 0);
        if ($unidadBaseId <= 0) {
            $errors['unidad_base_id'] = 'Selecciona la unidad de medida base.';
        }

        $categoriaIdRaw = (int) ($input['categoria_id'] ?? 0);
        $categoriaId = $categoriaIdRaw > 0 ? $categoriaIdRaw : null;

        $controlaStock = filter_var($input['controla_stock'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $controlaLote = filter_var($input['controla_lote'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $esRetornable = filter_var($input['es_envase_retornable'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $esProducido = filter_var($input['es_producido'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $esComprable = filter_var($input['es_comprable'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $esVendible = filter_var($input['es_vendible'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($tipoItem === 'SERVICIO') {
            $controlaStock = false;
            $controlaLote = false;
            $esRetornable = false;
        }
        if ($tipoItem === 'ENVASE_RETORNABLE') {
            $esRetornable = true;
            $controlaStock = true;
        }

        $stockMin = $this->parseDecimal($input['stock_minimo'] ?? '0', 4, false);
        if ($stockMin === null) {
            $errors['stock_minimo'] = 'El stock mínimo debe ser un número mayor o igual a 0.';
        }

        $stockMaxRaw = trim((string) ($input['stock_maximo'] ?? ''));
        $stockMax = null;
        if ($stockMaxRaw !== '') {
            $stockMax = $this->parseDecimal($stockMaxRaw, 4, false);
            if ($stockMax === null) {
                $errors['stock_maximo'] = 'El stock máximo debe ser un número válido mayor o igual a 0.';
            } elseif ($stockMin !== null && (float) $stockMax > 0 && (float) $stockMax < (float) $stockMin) {
                $errors['stock_maximo'] = 'El stock máximo no puede ser menor al stock mínimo.';
            }
        }

        $costoRef = $this->parseDecimal($input['costo_referencial'] ?? '0', 4, false);
        if ($costoRef === null) {
            $errors['costo_referencial'] = 'El costo referencial debe ser un número mayor o igual a 0.';
        }

        $precioRef = $this->parseDecimal($input['precio_referencial'] ?? '0', 2, false);
        if ($precioRef === null) {
            $errors['precio_referencial'] = 'El precio referencial debe ser un número mayor o igual a 0.';
        }

        $pesoRaw = trim((string) ($input['peso_unitario_kg'] ?? ''));
        $pesoUnitKg = null;
        if ($pesoRaw !== '') {
            $pesoUnitKg = $this->parseDecimal($pesoRaw, 4, false);
            if ($pesoUnitKg === null) {
                $errors['peso_unitario_kg'] = 'El peso unitario (kg) debe ser un número mayor o igual a 0 (hasta 4 decimales).';
            }
        }

        // Conversiones de unidad opcionales
        $conversionesLimp = [];
        $unidadesUsadas = [$unidadBaseId => true];
        $convInput = is_array($input['conversiones'] ?? null) ? $input['conversiones'] : [];

        foreach ($convInput as $idx => $conv) {
            if (!is_array($conv)) {
                continue;
            }
            $uId = (int) ($conv['unidad_id'] ?? 0);
            $factorStr = $this->parseDecimal($conv['factor_conversion'] ?? '', 4, true);

            if ($uId <= 0) {
                $errors['conversiones'] = sprintf('Fila %d de conversiones: selecciona una unidad válida.', $idx + 1);
                break;
            }
            if (isset($unidadesUsadas[$uId])) {
                $errors['conversiones'] = 'No puedes repetir una unidad de conversión ni duplicar la unidad base.';
                break;
            }
            if ($factorStr === null || (float) $factorStr <= 0) {
                $errors['conversiones'] = sprintf('Fila %d de conversiones: el factor debe ser mayor a 0.', $idx + 1);
                break;
            }

            $unidadesUsadas[$uId] = true;
            $cbConv = trim((string) ($conv['codigo_barras'] ?? ''));

            $conversionesLimp[] = [
                'unidad_id'          => $uId,
                'factor_conversion'  => $factorStr,
                'es_factor_variable' => filter_var($conv['es_factor_variable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'codigo_barras'      => $cbConv !== '' ? mb_substr($cbConv, 0, 60) : null,
                'es_compra'          => filter_var($conv['es_compra'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'es_venta'           => filter_var($conv['es_venta'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        // Conversiones específicas por proveedor opcionales
        $convProvLimp = [];
        $paresProvUsados = [];
        $convProvInput = is_array($input['conversiones_proveedor'] ?? null) ? $input['conversiones_proveedor'] : [];

        foreach ($convProvInput as $idx => $cp) {
            if (!is_array($cp)) {
                continue;
            }
            $nFila = $idx + 1;
            $terceroId = (int) ($cp['tercero_id'] ?? 0);
            $uId = (int) ($cp['unidad_id'] ?? 0);
            $factorStr = $this->parseDecimal($cp['factor_conversion'] ?? '', 4, true);

            if ($terceroId <= 0) {
                $errors['conversiones_proveedor'] = sprintf('Fila %d de conversiones por proveedor: selecciona un proveedor válido.', $nFila);
                break;
            }
            if ($uId <= 0) {
                $errors['conversiones_proveedor'] = sprintf('Fila %d de conversiones por proveedor: selecciona una unidad válida.', $nFila);
                break;
            }
            if ($uId === $unidadBaseId) {
                $errors['conversiones_proveedor'] = sprintf('Fila %d de conversiones por proveedor: la unidad alterna no puede ser igual a la unidad base.', $nFila);
                break;
            }
            $clavePar = $terceroId . ':' . $uId;
            if (isset($paresProvUsados[$clavePar])) {
                $errors['conversiones_proveedor'] = 'No puedes repetir el mismo proveedor y unidad en las conversiones por proveedor.';
                break;
            }
            if ($factorStr === null || (float) $factorStr <= 0) {
                $errors['conversiones_proveedor'] = sprintf('Fila %d de conversiones por proveedor: el factor debe ser mayor a 0.', $nFila);
                break;
            }

            $costoProvRaw = trim((string) ($cp['costo_referencial'] ?? ''));
            $costoProv = null;
            if ($costoProvRaw !== '') {
                $costoProv = $this->parseDecimal($costoProvRaw, 4, false);
                if ($costoProv === null) {
                    $errors['conversiones_proveedor'] = sprintf('Fila %d de conversiones por proveedor: el costo referencial debe ser mayor o igual a 0.', $nFila);
                    break;
                }
            }

            $codProv = trim((string) ($cp['codigo_proveedor'] ?? ''));
            $obsProv = trim((string) ($cp['observaciones'] ?? ''));

            $paresProvUsados[$clavePar] = true;
            $convProvLimp[] = [
                'tercero_id'         => $terceroId,
                'unidad_id'          => $uId,
                'factor_conversion'  => $factorStr,
                'es_factor_variable' => filter_var($cp['es_factor_variable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'costo_referencial'  => $costoProv,
                'codigo_proveedor'   => $codProv !== '' ? mb_substr($codProv, 0, 60) : null,
                'observaciones'      => $obsProv !== '' ? mb_substr($obsProv, 0, 160) : null,
            ];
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
                'id'                   => $id,
                'categoria_id'         => $categoriaId,
                'sku'                  => $sku,
                'codigo_barras'        => $codigoBarras !== '' ? $codigoBarras : null,
                'nombre'               => $nombre,
                'descripcion'          => $descripcion !== '' ? $descripcion : null,
                'tipo_item'            => $tipoItem,
                'unidad_base_id'       => $unidadBaseId,
                'controla_stock'       => $controlaStock,
                'controla_lote'        => $controlaLote,
                'es_envase_retornable' => $esRetornable,
                'es_producido'         => $esProducido,
                'es_comprable'         => $esComprable,
                'es_vendible'          => $esVendible,
                'stock_minimo'         => $stockMin ?? '0.0000',
                'stock_maximo'         => $stockMax,
                'costo_referencial'      => $costoRef ?? '0.0000',
                'precio_referencial'     => $precioRef ?? '0.00',
                'peso_unitario_kg'       => $pesoUnitKg,
                'conversiones'           => $conversionesLimp,
                'conversiones_proveedor' => $convProvLimp,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int, estado: string}}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = strtoupper(trim((string) ($input['estado'] ?? '')));

        if ($id <= 0 || !in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            return [
                'valid'   => false,
                'message' => 'Parámetros de estado inválidos.',
                'errors'  => ['estado' => 'Estado inválido.'],
                'data'    => ['id' => 0, 'estado' => ''],
            ];
        }

        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id, 'estado' => $estado]];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, message?: string, errors: array<string, string>, data: array{id: int}}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            return [
                'valid'   => false,
                'message' => 'Identificador de ítem inválido.',
                'errors'  => ['id' => 'Registro inválido.'],
                'data'    => ['id' => 0],
            ];
        }

        return ['valid' => true, 'errors' => [], 'data' => ['id' => $id]];
    }

    private function parseDecimal(mixed $raw, int $scale, bool $strictlyPositive): ?string
    {
        $str = str_replace(',', '.', trim((string) $raw));
        if ($str === '' || !is_numeric($str)) {
            return null;
        }
        $num = (float) $str;
        if ($strictlyPositive ? $num <= 0 : $num < 0) {
            return null;
        }
        if ($num > 99999999.9999) {
            return null;
        }
        return number_format($num, $scale, '.', '');
    }
}
