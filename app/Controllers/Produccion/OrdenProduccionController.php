<?php

declare(strict_types=1);

namespace App\Controllers\Produccion;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Configuracion\BrandingService;
use App\Services\Produccion\OrdenProduccionService;
use App\Services\Produccion\ProduccionIAService;
use App\Validators\Produccion\OrdenProduccionValidator;
use App\Validators\Produccion\ProduccionIAValidator;
use Throwable;

class OrdenProduccionController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $almacenes = (new OrdenProduccionService())->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almacenDefaultId = OrdenProduccionService::resolverAlmacenDefaultId($almacenes);
        usort($almacenes, static function (array $a, array $b) use ($almacenDefaultId): int {
            $aDef = ((int) ($a['id'] ?? 0)) === $almacenDefaultId ? 0 : 1;
            $bDef = ((int) ($b['id'] ?? 0)) === $almacenDefaultId ? 0 : 1;
            if ($aDef !== $bDef) {
                return $aDef <=> $bDef;
            }
            return strcmp((string) ($a['nombre'] ?? ''), (string) ($b['nombre'] ?? ''));
        });

        $iaService = new ProduccionIAService();

        View::renderWithLayout('produccion/ordenes', [
            'pageTitle'   => 'Órdenes de Producción',
            'breadcrumbs' => [
                ['etiqueta' => 'Producción'],
                ['etiqueta' => 'Órdenes de Producción'],
            ],
            'pageStyles'       => ['/assets/css/almacen/almacen.css'],
            'pageScripts'      => ['/assets/js/produccion/ordenes.js'],
            'almacenes'        => $almacenes,
            'almacenDefaultId' => $almacenDefaultId,
            'iaEnabled'        => $iaService->estaHabilitado(),
            'iaMaxImageMb'     => $iaService->getMaxImageMb(),
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new OrdenProduccionService())->listarPaginado($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Órdenes obtenidas.', ['items' => $res['items'], 'resumen' => $res['resumen']], [], $res['meta']);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::listar] ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener las órdenes de producción.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new OrdenProduccionService())->obtenerDetalle($id, $empresaId, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 404);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::detalle] ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener la orden de producción.', [], [], null, 500);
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
            $res = $iaService->extraerSugerenciaOrden(
                $empresaId,
                $usuarioId,
                (string) $val['data']['texto'],
                $val['data']['archivo_base64'],
                $val['data']['archivo_mime']
            );
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['status']);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::extraerConIA] ' . $e->getMessage());
            Response::json(false, 'No se pudo procesar la solicitud de IA en este momento.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    public function confirmar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $val = (new OrdenProduccionValidator())->validarConfirmar($this->obtenerPayload());
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa los datos para confirmar.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new OrdenProduccionService())->confirmar($empresaId, $usuarioId, $val['data']);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::confirmar] ' . $e->getMessage());
            Response::json(false, 'No se pudo confirmar la orden de producción.', [], [], null, 500);
        }
    }

    public function anular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $val = (new OrdenProduccionValidator())->validarAnular($this->obtenerPayload());
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa el motivo de anulación.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new OrdenProduccionService())->anular($empresaId, $usuarioId, (int) $val['data']['id'], (string) $val['data']['motivo']);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::anular] ' . $e->getMessage());
            Response::json(false, 'No se pudo anular la orden de producción.', [], [], null, 500);
        }
    }

    public function resumenIA(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($this->obtenerPayload()['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            Response::json(false, 'Identificador de orden inválido.', [], [], null, 422);
        }

        try {
            $res = (new ProduccionIAService())->generarResumenOrden($empresaId, $usuarioId, $id);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['status']);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::resumenIA] ' . $e->getMessage());
            Response::json(false, 'No se pudo generar el resumen de análisis.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($this->obtenerPayload()['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new OrdenProduccionService())->eliminarBorrador($empresaId, $usuarioId, $id);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::eliminar] ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el borrador.', [], [], null, 500);
        }
    }

    public function imprimir(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(422);
            echo 'Identificador inválido.';
            return;
        }

        $det = (new OrdenProduccionService())->obtenerDetalle($id, $empresaId, $usuarioId);
        if (!$det['ok']) {
            http_response_code(404);
            echo htmlspecialchars($det['message'], ENT_QUOTES, 'UTF-8');
            return;
        }

        $empresaRepo = new EmpresaRepository();
        $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];
        $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
        $orden = $det['data']['orden'];
        $consumos = $det['data']['consumos'];
        $modoPdf = false;
        $es80mm = false;

        require dirname(__DIR__, 2) . '/Views/produccion/imprimir.php';
    }

    public function pdf(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(422);
            echo 'Identificador inválido.';
            return;
        }

        try {
            $res = (new OrdenProduccionService())->exportarPdf($empresaId, $usuarioId, $id);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $res['filename'] . '"');
            header('Cache-Control: no-store');
            echo $res['content'];
            exit;
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::pdf] ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el PDF de la orden.';
        }
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $val = (new OrdenProduccionValidator())->validarGuardar($this->obtenerPayload(), $esEdicion);
        if (!$val['valid']) {
            Response::json(false, reset($val['errors']) ?: 'Revisa los datos de la orden.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new OrdenProduccionService())->guardarBorrador($empresaId, $usuarioId, $val['data'], $esEdicion);
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? ($esEdicion ? 200 : 201) : 422);
        } catch (Throwable $e) {
            error_log('[OrdenProduccionController::guardar] ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar la orden de producción.', [], [], null, 500);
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
