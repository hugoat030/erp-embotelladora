<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Services\Seguridad\AuditService;
use DateTimeImmutable;
use Throwable;

class AuditController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $service = new AuditService();
        $opciones = $service->obtenerOpcionesFiltros($empresaId);

        $hoy = new DateTimeImmutable('now');
        $fechaHastaDefecto = $hoy->format('Y-m-d');
        $fechaDesdeDefecto = $hoy->modify('-30 days')->format('Y-m-d');

        View::renderWithLayout('seguridad/auditoria', [
            'pageTitle'         => 'Auditoría Forense',
            'breadcrumbs'       => [
                ['etiqueta' => 'Seguridad'],
                ['etiqueta' => 'Auditoría'],
            ],
            'opcionesFiltros'   => $opciones,
            'fechaDesdeDefecto' => $fechaDesdeDefecto,
            'fechaHastaDefecto' => $fechaHastaDefecto,
            'pageStyles'        => ['/assets/css/seguridad/seguridad.css'],
            'pageScripts'       => ['/assets/js/seguridad/auditoria.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = $this->extraerFiltrosGet();

        try {
            $service = new AuditService();
            $resultado = $service->listarPaginado($empresaId, $filtros, $page, $perPage);

            Response::json(
                true,
                'Bitácora de auditoría obtenida correctamente.',
                [
                    'items'   => $resultado['items'],
                    'resumen' => $resultado['resumen'],
                ],
                [],
                $resultado['meta']
            );
        } catch (Throwable $e) {
            $this->logError('Error al listar auditoría: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar la bitácora en este momento.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Registro de auditoría no especificado.', [], ['id' => 'ID inválido.'], null, 422);
        }

        try {
            $service = new AuditService();
            $resultado = $service->obtenerDetalle($id, $empresaId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 404);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de auditoría: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el detalle del evento.', [], [], null, 500);
        }
    }

    public function buscarUsuarios(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $q = (string) ($_GET['q'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 20);

        try {
            $service = new AuditService();
            $items = $service->buscarUsuariosParaFiltro($empresaId, $q, $limit);

            Response::json(true, 'Usuarios obtenidos correctamente.', [
                'items' => $items,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al buscar usuarios para filtro de auditoría: ' . $e->getMessage());
            Response::json(false, 'No se pudieron buscar usuarios en este momento.', [], [], null, 500);
        }
    }

    public function exportar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $filtros = $this->extraerFiltrosGet();

        try {
            $service = new AuditService();
            $export = $service->generarCsvExportacion($empresaId, $filtros, $actorId);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Content-Length: ' . (string) strlen($export['content']));

            echo $export['content'];
            exit;
        } catch (Throwable $e) {
            $this->logError('Error al exportar auditoría: ' . $e->getMessage());
            Response::redirect('/seguridad/auditoria');
        }
    }

    /**
     * @return array{
     *     q: string,
     *     usuario_id: int,
     *     entidad: string,
     *     accion: string,
     *     fecha_desde: string,
     *     fecha_hasta: string
     * }
     */
    private function extraerFiltrosGet(): array
    {
        return [
            'q'           => (string) ($_GET['q'] ?? ''),
            'usuario_id'  => (int) ($_GET['usuario_id'] ?? 0),
            'entidad'     => (string) ($_GET['entidad'] ?? ''),
            'accion'      => (string) ($_GET['accion'] ?? ''),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [AUDITORIA] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
