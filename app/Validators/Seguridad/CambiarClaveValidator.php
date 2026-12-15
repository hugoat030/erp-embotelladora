<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

class CambiarClaveValidator
{
    /**
     * Valida la solicitud de cambio de contraseña desde Mi Cuenta.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{clave_actual: string, clave_nueva: string, confirmar_clave: string, cerrar_otras: bool},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validate(array $input): array
    {
        $claveActual = (string) ($input['clave_actual'] ?? '');
        $claveNueva = (string) ($input['clave_nueva'] ?? '');
        $confirmarClave = (string) ($input['confirmar_clave'] ?? '');
        $cerrarOtras = filter_var($input['cerrar_otras'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $errors = [];

        if ($claveActual === '') {
            $errors['clave_actual'] = 'Ingresa tu contraseña actual.';
        }

        if ($claveNueva === '') {
            $errors['clave_nueva'] = 'Ingresa tu nueva contraseña.';
        } elseif (strlen($claveNueva) < 8) {
            $errors['clave_nueva'] = 'La nueva contraseña debe tener al menos 8 caracteres.';
        } elseif (
            !preg_match('/[A-Z]/', $claveNueva)
            || !preg_match('/[a-z]/', $claveNueva)
            || !preg_match('/[0-9]/', $claveNueva)
        ) {
            $errors['clave_nueva'] = 'La nueva contraseña debe incluir al menos una mayúscula, una minúscula y un número.';
        } elseif ($claveActual !== '' && hash_equals($claveActual, $claveNueva)) {
            $errors['clave_nueva'] = 'La nueva contraseña no puede ser igual a la contraseña actual.';
        }

        if ($confirmarClave === '') {
            $errors['confirmar_clave'] = 'Confirma tu nueva contraseña.';
        } elseif ($claveNueva !== '' && !hash_equals($claveNueva, $confirmarClave)) {
            $errors['confirmar_clave'] = 'La confirmación no coincide con la nueva contraseña.';
        }

        $message = empty($errors) ? null : (reset($errors) ?: 'Revisa los datos ingresados.');

        return [
            'valid'   => empty($errors),
            'data'    => [
                'clave_actual'    => $claveActual,
                'clave_nueva'     => $claveNueva,
                'confirmar_clave' => $confirmarClave,
                'cerrar_otras'    => $cerrarOtras,
            ],
            'errors'  => $errors,
            'message' => $message,
        ];
    }
}
