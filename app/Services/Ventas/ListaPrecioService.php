<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Core\Database;
use App\Core\TextNormalizer;
use App\Repositories\Ventas\ListaPrecioRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;

class ListaPrecioService
{
    private PDO $pdo;
    private ListaPrecioRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?PDO $pdo = null,
        ?ListaPrecioRepository $repository = null,
        ?AuditLogger $auditLogger = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new ListaPrecioRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        return $this->repository->paginar($empresaId, $filtros, $page, $perPage);
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerDetalle(int $id, int $empresaId): array
    {
        $lista = $this->repository->buscarPorId($id, $empresaId);
        if ($lista === null) {
            return ['ok' => false, 'message' => 'La lista de precios no existe.', 'data' => []];
        }

        return [
            'ok'      => true,
            'message' => 'Detalle obtenido.',
            'data'    => [
                'lista' => $lista,
                'items' => $this->repository->listarItems($id, $empresaId),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardar(int $empresaId, int $usuarioId, array $data, bool $esEdicion): array
    {
        $id = (int) ($data['id'] ?? 0);
        $codigo = TextNormalizer::upper($data['codigo'] ?? '');
        $nombre = TextNormalizer::upper($data['nombre'] ?? '');
        $desc = trim((string) ($data['descripcion'] ?? ''));
        $esDefault = !empty($data['es_default']);
        $errors = [];

        if ($codigo === '' || mb_strlen($codigo) > 30) {
            $errors['codigo'] = 'El código es obligatorio (máx. 30 caracteres).';
        }
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            $errors['nombre'] = 'El nombre es obligatorio (máx. 120 caracteres).';
        }
        if (mb_strlen($desc) > 255) {
            $errors['descripcion'] = 'La descripción no puede superar 255 caracteres.';
        }
        if ($codigo !== '' && $this->repository->existeCodigo($empresaId, $codigo, $esEdicion ? $id : null)) {
            $errors['codigo'] = 'Ya existe una lista de precios con ese código.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'message' => reset($errors), 'errors' => $errors, 'data' => []];
        }

        if ($esEdicion) {
            $actual = $this->repository->buscarPorId($id, $empresaId);
            if ($actual === null) {
                return ['ok' => false, 'message' => 'La lista de precios no existe.', 'errors' => [], 'data' => []];
            }
            if ((int) ($actual['terceros_count'] ?? 0) > 0 && $codigo !== (string) $actual['codigo']) {
                return [
                    'ok'      => false,
                    'message' => 'El código no puede modificarse porque la lista tiene clientes asignados.',
                    'errors'  => ['codigo' => 'Código bloqueado por uso operativo.'],
                    'data'    => [],
                ];
            }
            $this->pdo->beginTransaction();
            try {
                if ($esDefault) {
                    $this->repository->desmarcarDefaultEmpresa($empresaId, $id);
                }
                $this->repository->actualizar($id, $empresaId, [
                    'codigo'      => $codigo,
                    'nombre'      => $nombre,
                    'descripcion' => $desc !== '' ? $desc : null,
                    'es_default'  => $esDefault,
                    'updated_by'  => $usuarioId,
                ]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
            $this->auditLogger->registrar('EDITAR_LISTA_PRECIO', 'listas_precios', $id, $actual, ['codigo' => $codigo, 'nombre' => $nombre, 'es_default' => $esDefault], $usuarioId, $empresaId);

            return ['ok' => true, 'message' => 'Lista de precios actualizada correctamente.', 'errors' => [], 'data' => ['id' => $id]];
        }

        $this->pdo->beginTransaction();
        try {
            if ($esDefault) {
                $this->repository->desmarcarDefaultEmpresa($empresaId);
            }
            $nuevoId = $this->repository->crear([
                'empresa_id'  => $empresaId,
                'codigo'      => $codigo,
                'nombre'      => $nombre,
                'descripcion' => $desc !== '' ? $desc : null,
                'es_default'  => $esDefault,
                'created_by'  => $usuarioId,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        $this->auditLogger->registrar('CREAR_LISTA_PRECIO', 'listas_precios', $nuevoId, null, ['codigo' => $codigo, 'nombre' => $nombre, 'es_default' => $esDefault], $usuarioId, $empresaId);

        return ['ok' => true, 'message' => 'Lista de precios creada correctamente.', 'errors' => [], 'data' => ['id' => $nuevoId]];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $id, int $empresaId, string $estado, int $usuarioId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La lista de precios no existe.', 'data' => []];
        }
        $est = TextNormalizer::upper($estado) === 'INACTIVO' ? 'INACTIVO' : 'ACTIVO';
        $this->repository->cambiarEstado($id, $empresaId, $est, $usuarioId);
        $this->auditLogger->registrar('CAMBIAR_ESTADO_LISTA_PRECIO', 'listas_precios', $id, ['estado' => $actual['estado']], ['estado' => $est], $usuarioId, $empresaId);

        return ['ok' => true, 'message' => sprintf('Lista de precios %s.', $est === 'ACTIVO' ? 'activada' : 'desactivada'), 'data' => []];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $id, int $empresaId, int $usuarioId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La lista de precios no existe.', 'data' => []];
        }
        if ($this->repository->contarReferencias($id, $empresaId) > 0) {
            return ['ok' => false, 'message' => 'No puedes eliminar esta lista porque tiene clientes asignados. Desactívala en su lugar.', 'data' => []];
        }

        $sufijo = '__D' . $id;
        $base = mb_substr((string) $actual['codigo'], 0, max(1, 30 - mb_strlen($sufijo)));
        $this->repository->eliminarLogico($id, $empresaId, $base . $sufijo, $usuarioId);
        $this->auditLogger->registrar('ELIMINAR_LISTA_PRECIO', 'listas_precios', $id, $actual, null, $usuarioId, $empresaId);

        return ['ok' => true, 'message' => 'Lista de precios eliminada correctamente.', 'data' => []];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function guardarItem(
        int $empresaId,
        int $listaId,
        int $itemId,
        float $precio,
        int $usuarioId,
        float $cantidadMinima = 1.0
    ): array {
        if ($listaId <= 0 || $itemId <= 0 || $precio <= 0 || $cantidadMinima < 0.0001) {
            return ['ok' => false, 'message' => 'Selecciona un ítem vendible, una cantidad mínima válida (> 0) y un precio mayor a 0.', 'data' => []];
        }
        $lista = $this->repository->buscarPorId($listaId, $empresaId);
        if ($lista === null) {
            return ['ok' => false, 'message' => 'La lista de precios no existe.', 'data' => []];
        }

        // Regla de coherencia de precios por volumen: a mayor volumen el precio no debe ser más caro.
        $tramosExistentes = $this->repository->listarItems($listaId, $empresaId);
        foreach ($tramosExistentes as $tramo) {
            if ((int) ($tramo['item_id'] ?? 0) !== $itemId) {
                continue;
            }
            $cantOtra = (float) ($tramo['cantidad_minima'] ?? 1);
            $precioOtro = (float) ($tramo['precio_unitario'] ?? 0);
            if (abs($cantOtra - $cantidadMinima) < 0.0001) {
                continue;
            }
            $cantNewTxt = rtrim(rtrim(number_format($cantidadMinima, 4, '.', ''), '0'), '.');
            $cantOtraTxt = rtrim(rtrim(number_format($cantOtra, 4, '.', ''), '0'), '.');
            if ($cantOtra < $cantidadMinima && $precio > $precioOtro + 0.00001) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Coherencia de volumen: desde %s el precio (S/ %s) no puede ser mayor que el tramo desde %s (S/ %s).',
                        $cantNewTxt,
                        number_format($precio, 2),
                        $cantOtraTxt,
                        number_format($precioOtro, 2)
                    ),
                    'data'    => [],
                ];
            }
            if ($cantOtra > $cantidadMinima && $precio < $precioOtro - 0.00001) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Coherencia de volumen: desde %s el precio (S/ %s) no puede ser menor que el tramo de mayor volumen desde %s (S/ %s).',
                        $cantNewTxt,
                        number_format($precio, 2),
                        $cantOtraTxt,
                        number_format($precioOtro, 2)
                    ),
                    'data'    => [],
                ];
            }
        }

        $this->repository->guardarItemPrecio(
            $empresaId,
            $listaId,
            $itemId,
            number_format($precio, 4, '.', ''),
            $usuarioId,
            number_format($cantidadMinima, 4, '.', '')
        );

        return [
            'ok'      => true,
            'message' => 'Tarifa actualizada en la lista.',
            'data'    => ['items' => $this->repository->listarItems($listaId, $empresaId)],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminarItem(
        int $empresaId,
        int $listaId,
        int $itemId,
        ?int $tramoId = null,
        ?string $cantidadMinima = null
    ): array {
        $this->repository->eliminarItemPrecio($empresaId, $listaId, $itemId, $tramoId, $cantidadMinima);

        return [
            'ok'      => true,
            'message' => 'Tramo retirado de la lista de precios.',
            'data'    => ['items' => $this->repository->listarItems($listaId, $empresaId)],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obtenerHistorial(
        int $empresaId,
        string $origen,
        int $itemId,
        ?int $listaPrecioId = null,
        ?int $terceroId = null
    ): array {
        return $this->repository->listarHistorial($empresaId, $origen, $itemId, $listaPrecioId, $terceroId);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerListaDefault(int $empresaId): array
    {
        return $this->repository->obtenerListaDefault($empresaId);
    }
}
