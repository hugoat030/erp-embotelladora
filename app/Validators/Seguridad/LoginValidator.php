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
            $errors['usuario'] = 'Ingresa tu nombre de usuario.';
        } elseif (strlen($usuario) < 3 || strlen($usuario) > 50 || !preg_match('/^[a-z0-9._-]+$/', $usuario)) {
            $errors['usuario'] = 'El usuario solo puede contener letras minúsculas, números, punto, guion o guion bajo (3 a 50 caracteres).';
        }

        if ($password === '') {
            $errors['password'] = 'Ingresa tu contraseña.';
        }

        $message = null;
        if (!empty($errors)) {
            if (isset($errors['usuario'], $errors['password']) && $usuario === '' && $password === '') {
                $message = 'Ingresa tu usuario y contraseña.';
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
