<?php

declare(strict_types=1);

namespace App\Validators\Configuracion;

use App\Core\TextNormalizer;

class BrandingValidator
{
    /**
     * Valida y limpia los campos del formulario de Branding y configuración de empresa.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array<string, mixed>,
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validate(array $input): array
    {
        $nombreComercial = TextNormalizer::upper($input['nombre_comercial'] ?? '');
        $razonSocial = TextNormalizer::upper($input['razon_social'] ?? '');
        $ruc = preg_replace('/\s+/', '', trim((string) ($input['ruc'] ?? ''))) ?? '';
        $direccionFiscal = TextNormalizer::upper($input['direccion_fiscal'] ?? '');
        $subtituloLogin = trim((string) ($input['subtitulo_login'] ?? ''));
        $pieLogin = trim((string) ($input['pie_login'] ?? ''));
        $soporteNombre = TextNormalizer::upper($input['soporte_nombre'] ?? '');
        $soporteTelefono = trim((string) ($input['soporte_telefono'] ?? ''));
        $soporteCorreo = TextNormalizer::lower($input['soporte_correo'] ?? '');
        $soporteHorario = trim((string) ($input['soporte_horario'] ?? ''));
        $timeoutRaw = trim((string) ($input['session_timeout_minutes'] ?? '30'));

        $quitarLogo = filter_var($input['quitar_logo'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $quitarFondo = filter_var($input['quitar_fondo'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $quitarFavicon = filter_var($input['quitar_favicon'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $errors = [];

        if ($nombreComercial === '') {
            $errors['nombre_comercial'] = 'El nombre comercial es obligatorio.';
        } elseif (mb_strlen($nombreComercial, 'UTF-8') < 2 || mb_strlen($nombreComercial, 'UTF-8') > 120) {
            $errors['nombre_comercial'] = 'El nombre comercial debe tener entre 2 y 120 caracteres.';
        }

        if ($razonSocial !== '' && mb_strlen($razonSocial, 'UTF-8') > 180) {
            $errors['razon_social'] = 'La razón social no puede superar los 180 caracteres.';
        }

        if ($ruc !== '' && !preg_match('/^(10|15|17|20)\d{9}$/', $ruc)) {
            $errors['ruc'] = 'El RUC debe tener 11 dígitos numéricos válidos (ej. 20123456789).';
        }

        if ($direccionFiscal !== '' && mb_strlen($direccionFiscal, 'UTF-8') > 255) {
            $errors['direccion_fiscal'] = 'La dirección fiscal no puede superar los 255 caracteres.';
        }

        if ($subtituloLogin !== '' && mb_strlen($subtituloLogin, 'UTF-8') > 180) {
            $errors['subtitulo_login'] = 'El subtítulo no puede superar los 180 caracteres.';
        }

        if ($pieLogin !== '' && mb_strlen($pieLogin, 'UTF-8') > 200) {
            $errors['pie_login'] = 'El pie de página no puede superar los 200 caracteres.';
        }

        if ($soporteNombre !== '' && mb_strlen($soporteNombre, 'UTF-8') > 120) {
            $errors['soporte_nombre'] = 'El nombre de soporte no puede superar los 120 caracteres.';
        }

        if ($soporteTelefono !== '') {
            if (mb_strlen($soporteTelefono, 'UTF-8') > 25 || !preg_match('/^[0-9+\s()-]{6,25}$/', $soporteTelefono)) {
                $errors['soporte_telefono'] = 'Ingresa un teléfono válido (ej. +51 987 654 321).';
            }
        }

        if ($soporteCorreo !== '') {
            if (mb_strlen($soporteCorreo, 'UTF-8') > 120 || filter_var($soporteCorreo, FILTER_VALIDATE_EMAIL) === false) {
                $errors['soporte_correo'] = 'Ingresa un correo electrónico de soporte válido.';
            }
        }

        if ($soporteHorario !== '' && mb_strlen($soporteHorario, 'UTF-8') > 120) {
            $errors['soporte_horario'] = 'El horario de atención no puede superar los 120 caracteres.';
        }

        $timeoutMinutes = ctype_digit($timeoutRaw) ? (int) $timeoutRaw : 0;
        if ($timeoutMinutes < 5 || $timeoutMinutes > 240) {
            $errors['session_timeout_minutes'] = 'El tiempo de inactividad debe estar entre 5 y 240 minutos.';
        }

        $message = empty($errors) ? null : (reset($errors) ?: 'Revisa los campos del formulario.');

        return [
            'valid'   => empty($errors),
            'data'    => [
                'nombre_comercial'        => $nombreComercial,
                'razon_social'            => $razonSocial !== '' ? $razonSocial : null,
                'ruc'                     => $ruc !== '' ? $ruc : null,
                'direccion_fiscal'        => $direccionFiscal !== '' ? $direccionFiscal : null,
                'subtitulo_login'         => $subtituloLogin !== '' ? $subtituloLogin : null,
                'pie_login'               => $pieLogin !== '' ? $pieLogin : null,
                'soporte_nombre'          => $soporteNombre !== '' ? $soporteNombre : null,
                'soporte_telefono'        => $soporteTelefono !== '' ? $soporteTelefono : null,
                'soporte_correo'          => $soporteCorreo !== '' ? $soporteCorreo : null,
                'soporte_horario'         => $soporteHorario !== '' ? $soporteHorario : null,
                'session_timeout_minutes' => $timeoutMinutes > 0 ? $timeoutMinutes : 30,
                'quitar_logo'             => $quitarLogo,
                'quitar_fondo'            => $quitarFondo,
                'quitar_favicon'          => $quitarFavicon,
            ],
            'errors'  => $errors,
            'message' => $message,
        ];
    }
}
