<?php

declare(strict_types=1);

namespace App\Controllers\Compras;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Compras\CompraService;
use App\Services\Configuracion\BrandingService;
use App\Validators\Compras\CompraValidator;
use Throwable;

class CompraController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $service = new CompraService();

        View::renderWithLayout('compras/index', [
            'pageTitle'           => 'Compras a Proveedores',
            'breadcrumbs'         => [
                ['etiqueta' => 'Compras'],
                ['etiqueta' => 'Registro de Compras'],
            ],
            'almacenesPermitidos' => $service->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'tiposComprobante'    => CompraService::TIPO_COMPROBANTE_META,
            'modosIgv'            => CompraService::MODO_IGV_META,
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/compras/compras.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new CompraService())->listarPaginado($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Compras obtenidas correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar compras: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el listado de compras.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de compra inválido.', [], [], null, 422);
        }

        try {
            $res = (new CompraService())->obtenerDetalle($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el detalle de la compra.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $this->guardar(false);
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    public function confirmar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new CompraValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Compra inválida.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new CompraService())->confirmar($empresaId, $actorId, $val['data']['id']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al confirmar compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo confirmar la compra e ingresar al Kardex.', [], [], null, 500);
        }
    }

    public function anular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new CompraValidator())->validateAnular($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new CompraService())->anular($empresaId, $actorId, $val['data']['id'], $val['data']['motivo']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al anular compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo anular la compra.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new CompraValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Compra inválida.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new CompraService())->eliminarBorrador($empresaId, $actorId, $val['data']['id']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar borrador de compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el borrador.', [], [], null, 500);
        }
    }

    public function completarComprobante(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new CompraValidator())->validateCompletarComprobante($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos de comprobante inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new CompraService())->completarComprobante($empresaId, $actorId, $val['data']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'] ?? [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al completar comprobante de compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el comprobante de la compra.', [], [], null, 500);
        }
    }

    public function pdf(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            http_response_code(422);
            echo 'Identificador de compra inválido.';
            return;
        }

        try {
            $res = (new CompraService())->generarPdfCompra($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                http_response_code(404);
                echo htmlspecialchars((string) ($res['message'] ?? 'No encontrado.'), ENT_QUOTES, 'UTF-8');
                return;
            }
            $this->emitirDescarga((string) $res['content'], (string) $res['filename'], 'application/pdf', true);
        } catch (Throwable $e) {
            $this->logError('Error al generar PDF de compra: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el PDF de la compra.';
        }
    }

    public function excel(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new CompraService())->exportarExcel($empresaId, $usuarioId, $filtros);
            $this->emitirDescarga(
                $res['content'],
                $res['filename'],
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                false
            );
        } catch (Throwable $e) {
            $this->logError('Error al exportar compras Excel: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo exportar el listado de compras.';
        }
    }

    public function imprimir(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        $formato = in_array((string) ($_GET['formato'] ?? 'a4'), ['80mm', 'a4'], true)
            ? (string) ($_GET['formato'] ?? 'a4')
            : 'a4';

        if ($id <= 0) {
            http_response_code(422);
            echo 'Identificador de compra inválido.';
            return;
        }

        try {
            $res = (new CompraService())->obtenerDetalle($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                http_response_code(404);
                echo htmlspecialchars((string) ($res['message'] ?? 'No encontrado.'), ENT_QUOTES, 'UTF-8');
                return;
            }

            $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
            $empresaRepo = new EmpresaRepository();
            $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];

            View::render('compras/imprimir', [
                'compra'   => $res['data']['compra'],
                'detalles' => $res['data']['detalles'],
                'formato'  => $formato,
                'branding' => $branding,
                'empresa'  => $empresa,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al imprimir compra: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo cargar la vista de impresión.';
        }
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new CompraValidator())->validateGuardar($input, $esEdicion);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos de la compra.', [], $val['errors'], null, 422);
        }

        try {
            $perms = is_array($_SESSION['user_permissions'] ?? null) ? $_SESSION['user_permissions'] : [];
            $dataGuardar = array_merge($val['data'], [
                'puede_pago_rapido' => in_array('tesoreria.pagos.rapido', $perms, true),
            ]);
            $res = (new CompraService())->guardarBorrador($empresaId, $actorId, $dataGuardar, $esEdicion);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, $esEdicion ? 200 : 201);
        } catch (Throwable $e) {
            $this->logError('Error al guardar borrador de compra: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar el borrador de compra.', [], [], null, 500);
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

    private function emitirDescarga(string $content, string $filename, string $mime, bool $inline): void
    {
        $disp = $inline ? 'inline' : 'attachment';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disp . '; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $content;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [COMPRAS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
