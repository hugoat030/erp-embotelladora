<?php

declare(strict_types=1);

namespace App\Validators\Seguridad;

use App\Core\TextNormalizer;

class LoginValidator
{
    /**
     * Valida y normaliza los datos enviados desde el formulario de login.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{usuario: string, password: string},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validate(array $input): array
    {
        $usuario = TextNormalizer::lower($input['usuario'] ?? '');
        $password = (string) ($input['password'] ?? '');

        $errors = [];

        if ($usuario === '') {
            $errors['usuario'] = 'Ingresa tu usuario o DNI.';
        } else {
            $esUsuarioODni = preg_match('/^[a-z0-9._-]{3,50}$/', $usuario) === 1;
            $esCorreo = strlen($usuario) <= 120 && filter_var($usuario, FILTER_VALIDATE_EMAIL) !== false;

            if (!$esUsuarioODni && !$esCorreo) {
                $errors['usuario'] = 'Ingresa un usuario o DNI válido.';
            }
        }

        if ($password === '') {
            $errors['password'] = 'Ingresa tu contraseña.';
        }

        $message = null;
        if (!empty($errors)) {
            if (isset($errors['usuario'], $errors['password']) && $usuario === '' && $password === '') {
                $message = 'Ingresa tu usuario o DNI y contraseña.';
            } else {
                $message = reset($errors) ?: 'Revisa los datos ingresados.';
            }
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'usuario'  => $usuario,
                'password' => $password,
            ],
            'errors'  => $errors,
            'message' => $message,
        ];
    }
}
