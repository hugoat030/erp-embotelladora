<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Services\Seguridad\CargoService;
use App\Validators\Seguridad\CargoValidator;
use Throwable;

class CargoController
{
    public function index(): void
    {
        View::renderWithLayout('seguridad/cargos', [
            'pageTitle'   => 'Cargos y Permisos',
            'breadcrumbs' => [
                ['etiqueta' => 'Seguridad'],
                ['etiqueta' => 'Cargos y Permisos'],
            ],
            'pageStyles'  => ['/assets/css/seguridad/seguridad.css'],
            'pageScripts' => ['/assets/js/seguridad/cargos.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $service = new CargoService();
            $resultado = $service->listarPaginado($empresaId, $filtros, $page, $perPage);

            Response::json(
                true,
                'Cargos obtenidos correctamente.',
                [
                    'items'   => $resultado['items'],
                    'resumen' => $resultado['resumen'],
                ],
                [],
                $resultado['meta']
            );
        } catch (Throwable $e) {
            $this->logError('Error al listar cargos: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los cargos en este momento.', [], [], null, 500);
        }
    }

    public function matriz(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cargoId = (int) ($_GET['id'] ?? 0);

        if ($cargoId <= 0) {
            Response::json(false, 'Cargo no especificado.', [], ['id' => 'ID inválido.'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->obtenerMatrizCargo($cargoId, $empresaId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 404);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener matriz de permisos: ' . $e->getMessage());
            Response::json(false, 'No se pudo cargar la matriz de permisos.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new CargoValidator();
        $validation = $validator->validateGuardar($input, false);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->crear($empresaId, $validation['data'], $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear cargo: ' . $e->getMessage());
            Response::json(false, 'No se pudo crear el cargo en este momento.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new CargoValidator();
        $validation = $validator->validateGuardar($input, true);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->editar($empresaId, $validation['data'], $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar cargo: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el cargo en este momento.', [], [], null, 500);
        }
    }

    public function duplicar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new CargoValidator();
        $validation = $validator->validateDuplicar($input);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->duplicar($empresaId, $validation['data'], $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al duplicar cargo: ' . $e->getMessage());
            Response::json(false, 'No se pudo duplicar el cargo en este momento.', [], [], null, 500);
        }
    }

    public function guardarPermisos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new CargoValidator();
        $validation = $validator->validatePermisos($input);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->guardarPermisos(
                $empresaId,
                $validation['data']['cargo_id'],
                $validation['data']['permiso_ids'],
                $actorId
            );

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al guardar permisos del cargo: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar la matriz de permisos.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new CargoValidator();
        $validation = $validator->validateEstado($input);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new CargoService();
            $resultado = $service->cambiarEstado(
                $empresaId,
                $validation['data']['id'],
                $validation['data']['estado'],
                $actorId
            );

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de cargo: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el estado del cargo.', [], [], null, 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerEntradaJsonOForm(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }

        return $_POST;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [CARGOS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
