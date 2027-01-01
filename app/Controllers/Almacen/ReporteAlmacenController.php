<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Ventas\ListaPrecioRepository;
use App\Services\Almacen\ItemService;
use App\Services\Almacen\KardexService;
use App\Services\Almacen\ReporteAlmacenService;
use Throwable;

class ReporteAlmacenController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $service = new ReporteAlmacenService();

        View::renderWithLayout('almacen/reportes', [
            'pageTitle'            => 'Centro de Reportes',
            'breadcrumbs'          => [
                ['etiqueta' => 'Principal'],
                ['etiqueta' => 'Centro de Reportes'],
            ],
            'almacenesPermitidos'  => $service->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'categoriasActivas'    => $service->obtenerCategoriasActivas($empresaId),
            'listasPreciosActivas' => (new ListaPrecioRepository())->listarActivas($empresaId),
            'tiposItem'            => ItemService::TIPO_ITEM_META,
            'tiposOperacion'       => KardexService::TIPO_OPERACION_META,
            'pageStyles'           => ['/assets/css/almacen/almacen.css'],
            'pageScripts'          => ['/assets/js/almacen/reportes.js'],
        ]);
    }

    public function stockExcel(): void
    {
        $this->descargar(function (): array {
            $filtros = [
                'q'          => (string) ($_GET['q'] ?? ''),
                'almacen_id' => (int) ($_GET['almacen_id'] ?? 0),
                'tipo_item'  => (string) ($_GET['tipo_item'] ?? ''),
                'nivel'      => (string) ($_GET['nivel'] ?? ''),
            ];
            return (new ReporteAlmacenService())->exportarStockExcel(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );
        }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true);
    }

    public function stockPdf(): void
    {
        $this->descargar(function (): array {
            $filtros = [
                'q'          => (string) ($_GET['q'] ?? ''),
                'almacen_id' => (int) ($_GET['almacen_id'] ?? 0),
                'tipo_item'  => (string) ($_GET['tipo_item'] ?? ''),
                'nivel'      => (string) ($_GET['nivel'] ?? ''),
            ];
            return (new ReporteAlmacenService())->exportarStockPdf(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );
        }, 'application/pdf', false);
    }

    public function kardexExcel(): void
    {
        $this->descargar(function (): array {
            $filtros = [
                'almacen_id'     => (int) ($_GET['almacen_id'] ?? 0),
                'item_id'        => (int) ($_GET['item_id'] ?? 0),
                'tipo_operacion' => (string) ($_GET['tipo_operacion'] ?? ''),
                'fecha_desde'    => (string) ($_GET['fecha_desde'] ?? ''),
                'fecha_hasta'    => (string) ($_GET['fecha_hasta'] ?? ''),
            ];
            return (new ReporteAlmacenService())->exportarKardexExcel(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );
        }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true);
    }

    public function kardexPdf(): void
    {
        $this->descargar(function (): array {
            $filtros = [
                'almacen_id'     => (int) ($_GET['almacen_id'] ?? 0),
                'item_id'        => (int) ($_GET['item_id'] ?? 0),
                'tipo_operacion' => (string) ($_GET['tipo_operacion'] ?? ''),
                'fecha_desde'    => (string) ($_GET['fecha_desde'] ?? ''),
                'fecha_hasta'    => (string) ($_GET['fecha_hasta'] ?? ''),
            ];
            return (new ReporteAlmacenService())->exportarKardexPdf(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );
        }, 'application/pdf', false);
    }

    public function envasesExcel(): void
    {
        $this->descargar(function (): array {
            return (new ReporteAlmacenService())->exportarEnvasesExcel(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                (int) ($_GET['almacen_id'] ?? 0)
            );
        }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true);
    }

    public function envasesPdf(): void
    {
        $this->descargar(function (): array {
            return (new ReporteAlmacenService())->exportarEnvasesPdf(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                (int) ($_GET['almacen_id'] ?? 0)
            );
        }, 'application/pdf', false);
    }

    public function tomaFisicaImprimir(): void
    {
        try {
            $filtros = [
                'almacen_id'   => (int) ($_GET['almacen_id'] ?? 0),
                'tipo_item'    => (string) ($_GET['tipo_item'] ?? ''),
                'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
                'incluir_cero' => !empty($_GET['incluir_cero']) && (string) $_GET['incluir_cero'] !== '0',
            ];
            $datos = (new ReporteAlmacenService())->obtenerDatosTomaFisica(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );

            View::render('almacen/toma_fisica_imprimir', $datos);
        } catch (Throwable $e) {
            $logDir = dirname(__DIR__, 3) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0775, true);
            }
            @file_put_contents($logDir . '/app.log', sprintf('[%s] [REPORTES_ALMACEN] %s%s', date('Y-m-d H:i:s'), $e->getMessage(), PHP_EOL), FILE_APPEND | LOCK_EX);

            http_response_code(500);
            echo 'No se pudo generar la hoja de toma física de inventario.';
            exit;
        }
    }

    public function tomaFisicaExcel(): void
    {
        $this->descargar(function (): array {
            $filtros = [
                'almacen_id'   => (int) ($_GET['almacen_id'] ?? 0),
                'tipo_item'    => (string) ($_GET['tipo_item'] ?? ''),
                'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
                'incluir_cero' => !empty($_GET['incluir_cero']) && (string) $_GET['incluir_cero'] !== '0',
            ];
            return (new ReporteAlmacenService())->exportarTomaFisicaExcel(
                (int) ($_SESSION['empresa_id'] ?? 1),
                (int) ($_SESSION['user_id'] ?? 0),
                $filtros
            );
        }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true);
    }

    /**
     * @param callable(): array{filename: string, content: string} $generador
     */
    private function descargar(callable $generador, string $mimeType, bool $attachment): void
    {
        try {
            $res = $generador();
            $disposition = $attachment ? 'attachment' : 'inline';
            header('Content-Type: ' . $mimeType);
            header('Content-Disposition: ' . $disposition . '; filename="' . $res['filename'] . '"');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $res['content'];
            exit;
        } catch (Throwable $e) {
            $logDir = dirname(__DIR__, 3) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0775, true);
            }
            @file_put_contents($logDir . '/app.log', sprintf('[%s] [REPORTES_ALMACEN] %s%s', date('Y-m-d H:i:s'), $e->getMessage(), PHP_EOL), FILE_APPEND | LOCK_EX);

            if (Response::isJsonRequest()) {
                Response::json(false, 'No se pudo generar el reporte solicitado.', [], [], null, 500);
            }
            http_response_code(500);
            echo 'No se pudo generar el reporte solicitado.';
            exit;
        }
    }
}
