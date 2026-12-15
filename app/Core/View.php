<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class View
{
    /**
     * Renderiza una vista PHP dentro de `app/Views/` aislando su ámbito de variables.
     *
     * @param string               $view Ruta relativa dentro de `app/Views/` sin extensión `.php` (ej. 'seguridad/login').
     * @param array<string, mixed> $data Variables a exponer a la vista.
     */
    public static function render(string $view, array $data = []): void
    {
        $cleanView = ltrim(str_replace('\\', '/', $view), '/');
        $filePath = dirname(__DIR__) . '/Views/' . $cleanView . '.php';

        if (!is_file($filePath)) {
            throw new RuntimeException('Vista no encontrada: ' . $cleanView);
        }

        extract($data, EXTR_SKIP);

        require $filePath;
    }
}
