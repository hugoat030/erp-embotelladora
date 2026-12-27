<?php

declare(strict_types=1);

namespace App\Validators\Configuracion;

use App\Core\TextNormalizer;

class EmpresaValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>, message: ?string}
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $ruc = preg_replace('/\D+/', '', trim((string) ($input['ruc'] ?? ''))) ?? '';
        $razonSocial = TextNormalizer::upper($input['razon_social'] ?? '');
        $nombreComercial = TextNormalizer::upper($input['nombre_comercial'] ?? '');
        $direccion = TextNormalizer::upperNullable($input['direccion_fiscal'] ?? null);
        $telefonoRaw = trim((string) ($input['telefono'] ?? ''));
        $telefono = $telefonoRaw !== '' ? $telefonoRaw : null;
        $correo = TextNormalizer::lowerNullable($input['correo'] ?? null);
        $moneda = TextNormalizer::upper($input['moneda_base'] ?? 'PEN');
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $moneda = 'PEN';
        }
        $quitarLogo = filter_var($input['quitar_logo'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'La empresa seleccionada no es válida.';
        }

        if ($ruc === '') {
            $errors['ruc'] = 'El RUC es obligatorio.';
        } elseif (!preg_match('/^(10|15|17|20)[0-9]{9}$/', $ruc)) {
            $errors['ruc'] = 'Ingresa un RUC peruano válido de 11 dígitos (ej. 20600000001).';
        }

        if ($razonSocial === '') {
            $errors['razon_social'] = 'La razón social es obligatoria.';
        } elseif (mb_strlen($razonSocial, 'UTF-8') < 3 || mb_strlen($razonSocial, 'UTF-8') > 150) {
            $errors['razon_social'] = 'La razón social debe tener entre 3 y 150 caracteres.';
        }

        if ($nombreComercial === '') {
            $errors['nombre_comercial'] = 'El nombre comercial es obligatorio.';
        } elseif (mb_strlen($nombreComercial, 'UTF-8') < 2 || mb_strlen($nombreComercial, 'UTF-8') > 120) {
            $errors['nombre_comercial'] = 'El nombre comercial debe tener entre 2 y 120 caracteres.';
        }

        if ($direccion !== null && mb_strlen($direccion, 'UTF-8') > 255) {
            $errors['direccion_fiscal'] = 'La dirección fiscal no puede superar los 255 caracteres.';
        }

        if ($telefono !== null && mb_strlen($telefono, 'UTF-8') > 25) {
            $errors['telefono'] = 'El teléfono no puede superar los 25 caracteres.';
        }

        if ($correo !== null && (mb_strlen($correo, 'UTF-8') > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) {
            $errors['correo'] = 'Ingresa un correo electrónico válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'               => $id,
                'ruc'              => $ruc,
                'razon_social'     => $razonSocial,
                'nombre_comercial' => $nombreComercial,
                'direccion_fiscal' => $direccion,
                'telefono'         => $telefono,
                'correo'           => $correo,
                'moneda_base'      => $moneda,
                'quitar_logo'      => $quitarLogo,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos de la empresa.'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int, estado: string}, errors: array<string, string>, message: ?string}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = TextNormalizer::upper($input['estado'] ?? '');
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'La empresa especificada no es válida.';
        }
        if (!in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $errors['estado'] = 'El estado solicitado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id, 'estado' => $estado],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int}, errors: array<string, string>, message: ?string}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'La empresa especificada no es válida.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }
}
