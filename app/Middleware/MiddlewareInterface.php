<?php

declare(strict_types=1);

namespace App\Middleware;

interface MiddlewareInterface
{
    /**
     * Ejecuta la validación del middleware antes de invocar al controlador.
     *
     * @param array<string, mixed> $options
     */
    public function handle(string $route, string $method, array $options = []): void;
}
