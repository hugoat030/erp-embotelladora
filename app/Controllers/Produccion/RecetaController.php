<?php

declare(strict_types=1);

namespace App\Controllers\Produccion;

use App\Core\Response;
use App\Core\View;
use App\Services\Produccion\OrdenProduccionService;
use App\Services\Produccion\ProduccionIAService;
use App\Services\Produccion\RecetaService;
use App\Validators\Produccion\ProduccionIAValidator;
use App\Validators\Produccion\RecetaValidator;
use Throwable;

class RecetaController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $almacenes = (new RecetaService())->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almacenDefaultId = OrdenProduccionService::resolverAlmacenDefaultId($almacenes);
        $iaService = new ProduccionIAService();

        View::renderWithLayout('produccion/recetas', [
            'pageTitle'   => 'Recetas (BOM)',
            'breadcrumbs' => [
                ['etiqueta' => 'Producción'],
                ['etiqueta' => 'Recetas (BOM)'],
            ],
            'pageStyles'       => ['/assets/css/almacen/almacen.css'],
            'pageScripts'      => ['/assets/js/produccion/recetas.js'],
            'almacenes'        => $almacenes,
            'almacenDefaultId' => $almacenDefaultId,
            'iaEnabled'        => $iaService->estaHabilitado(),
            'iaMaxImageMb'     => $iaService->getMaxImageMb(),
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'            => (string) ($_GET['q'] ?? ''),
            'estado'       => (string) ($_GET['estado'] ?? ''),
            'solo_vigente' => !empty($_GET['solo_vigente']) && $_GET['solo_vigente'] !== '0',
        ];

        try {
            $res = (new RecetaService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Recetas obtenidas.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            error_log('[RecetaController::listar] ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener las recetas.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new RecetaService())->obtenerDetalle($id, $empresaId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 404);
        } catch (Throwable $e) {
            error_log('[RecetaController::detalle] ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el detalle de la receta.', [], [], null, 500);
        }
    }

    public function buscar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $q = (string) ($_GET['q'] ?? '');
        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
        $soloVigentes = !empty($_GET['solo_vigentes']) && $_GET['solo_vigentes'] !== '0';

        try {
            $items = (new RecetaService())->buscarParaSelector($empresaId, $q, $limit, $soloVigentes);
            Response::json(true, 'Recetas encontradas.', ['items' => $items]);
        } catch (Throwable $e) {
            error_log('[RecetaController::buscar] ' . $e->getMessage());
            Response::json(false, 'No se pudieron buscar recetas.', [], [], null, 500);
        }
    }

    public function simular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $_SERVER['REQUEST_METHOD'] === 'POST' ? $this->obtenerPayload() : $_GET;

        $val = (new RecetaValidator())->validarSimulacion($input);
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa los datos de simulación.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new RecetaService())->simularExplosion(
                $empresaId,
                $usuarioId,
                (int) $val['data']['receta_id'],
                (float) $val['data']['cantidad_lotes'],
                (int) $val['data']['almacen_id']
            );
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[RecetaController::simular] ' . $e->getMessage());
            Response::json(false, 'No se pudo calcular la explosión de materiales.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $this->guardar(false);
    }

    public function extraerConIA(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);

        $iaService = new ProduccionIAService();
        $file = isset($_FILES['archivo']) && is_array($_FILES['archivo']) ? $_FILES['archivo'] : null;
        $val = (new ProduccionIAValidator())->validarExtraccion($_POST, $file, $iaService->getMaxImageMb());
        if (!$val['valid']) {
            Response::json(false, $val['message'], [], [], null, 422);
        }

        try {
            $res = $iaService->extraerSugerenciaReceta(
                $empresaId,
                $usuarioId,
                (string) $val['data']['texto'],
                $val['data']['archivo_base64'],
                $val['data']['archivo_mime']
            );
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['status']);
        } catch (Throwable $e) {
            error_log('[RecetaController::extraerConIA] ' . $e->getMessage());
            Response::json(false, 'No se pudo procesar la solicitud de IA en este momento.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    public function clonar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        $val = (new RecetaValidator())->validarClonar($input);
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa los datos para clonar.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new RecetaService())->clonar($empresaId, $val['data'], $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 201 : 422);
        } catch (Throwable $e) {
            error_log('[RecetaController::clonar] ' . $e->getMessage());
            Response::json(false, 'No se pudo clonar la receta.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);
        $estado = (string) ($input['estado'] ?? 'ACTIVO');
        $marcarVigente = array_key_exists('es_vigente', $input) ? (bool) $input['es_vigente'] : null;

        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new RecetaService())->cambiarEstado($empresaId, $id, $estado, $marcarVigente, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[RecetaController::cambiarEstado] ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el estado de la receta.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new RecetaService())->eliminar($empresaId, $id, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[RecetaController::eliminar] ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la receta.', [], [], null, 500);
        }
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        $val = (new RecetaValidator())->validarGuardar($input, $esEdicion);
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa los datos de la receta.', [], $val['errors'], null, 422);
        }

        try {
            $service = new RecetaService();
            $res = $esEdicion
                ? $service->editar($empresaId, $val['data'], $usuarioId)
                : $service->crear($empresaId, $val['data'], $usuarioId);

            Response::json(
                $res['ok'],
                $res['message'],
                $res['data'],
                $res['errors'],
                null,
                $res['ok'] ? ($esEdicion ? 200 : 201) : 422
            );
        } catch (Throwable $e) {
            error_log('[RecetaController::guardar] ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar la receta.', [], [], null, 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerPayload(): array
    {
        $raw = (string) file_get_contents('php://input');
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $_POST;
    }
}
