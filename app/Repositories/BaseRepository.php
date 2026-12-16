<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

abstract class BaseRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Normaliza parámetros de paginación del servidor respetando los tamaños oficiales (10, 25, 50, 100).
     *
     * @return array{page: int, per_page: int, offset: int}
     */
    protected function normalizarPaginacion(int $page, int $perPage): array
    {
        $permitidos = [10, 25, 50, 100];
        $perPageValido = in_array($perPage, $permitidos, true) ? $perPage : 25;
        $pageValido = max(1, $page);

        return [
            'page'     => $pageValido,
            'per_page' => $perPageValido,
            'offset'   => ($pageValido - 1) * $perPageValido,
        ];
    }

    /**
     * Construye el bloque `meta` estandarizado para respuestas JSON paginadas.
     *
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    protected function construirMetaPaginacion(int $page, int $perPage, int $total): array
    {
        $totalNormalizado = max(0, $total);
        $lastPage = max(1, (int) ceil($totalNormalizado / max(1, $perPage)));
        $paginaFinal = min(max(1, $page), $lastPage);

        return [
            'page'      => $paginaFinal,
            'per_page'  => $perPage,
            'total'     => $totalNormalizado,
            'last_page' => $lastPage,
        ];
    }
}
