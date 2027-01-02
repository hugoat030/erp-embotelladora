<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\EnvaseRetornableRepository;
use App\Repositories\Almacen\ItemCategoriaRepository;
use App\Repositories\Almacen\KardexRepository;
use App\Repositories\Almacen\StockRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\AuditLogger;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReporteAlmacenService
{
    private StockRepository $stockRepo;
    private KardexRepository $kardexRepo;
    private EnvaseRetornableRepository $envaseRepo;
    private AlmacenRepository $almacenRepo;
    private ItemCategoriaRepository $categoriaRepo;
    private AuditLogger $auditLogger;

    public function __construct(?PDO $pdo = null)
    {
        $conn = $pdo ?? Database::getConnection();
        $this->stockRepo = new StockRepository($conn);
        $this->kardexRepo = new KardexRepository($conn);
        $this->envaseRepo = new EnvaseRetornableRepository($conn);
        $this->almacenRepo = new AlmacenRepository($conn);
        $this->categoriaRepo = new ItemCategoriaRepository($conn);
        $this->auditLogger = new AuditLogger();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obtenerCategoriasActivas(int $empresaId): array
    {
        return $this->categoriaRepo->listarActivas($empresaId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obtenerAlmacenesPermitidos(int $usuarioId, int $empresaId): array
    {
        return $this->almacenRepo->obtenerAlmacenesPermitidosUsuario($usuarioId, $empresaId);
    }

    /**
     * Genera reporte Excel (.xlsx) de Stock Valorizado / Alertas sanitizado contra inyección de fórmulas.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarStockExcel(int $empresaId, int $usuarioId, array $filtros): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $filas = $this->stockRepo->listarParaReporte($empresaId, $ids, $filtros);

        $headers = [
            'Sucursal', 'Almacén', 'SKU', 'Ítem', 'Tipo', 'Unidad',
            'Stock Actual', 'Stock Mínimo', 'Peso Unit. (kg)', 'Peso Total (kg)', 'Toneladas (t)',
            'Costo Prom. (S/)', 'Valor Total (S/)', 'Nivel', 'Últ. Movimiento',
        ];
        $rows = [];
        foreach ($filas as $r) {
            $st = (float) $r['stock_actual'];
            $min = (float) $r['stock_minimo_efectivo'];
            $pesoUnit = isset($r['peso_unitario_kg']) && $r['peso_unitario_kg'] !== null ? (float) $r['peso_unitario_kg'] : 0.0;
            $pesoTotal = round($st * $pesoUnit, 4);
            $toneladas = round($pesoTotal / 1000, 4);
            $nivel = $min <= 0 ? 'SIN UMBRAL' : ($st <= 0 ? 'AGOTADO' : ($st <= $min ? 'STOCK MINIMO' : 'SALUDABLE'));
            $tipoClave = (string) $r['tipo_item'];
            $tipoEtiqueta = ItemService::TIPO_ITEM_META[$tipoClave]['etiqueta'] ?? $tipoClave;
            $rows[] = [
                (string) $r['sucursal_nombre'],
                (string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre'],
                (string) $r['sku'],
                (string) $r['item_nombre'],
                $tipoEtiqueta,
                (string) $r['unidad_abrev'],
                $st,
                $min,
                $pesoUnit,
                $pesoTotal,
                $toneladas,
                (float) $r['costo_promedio'],
                (float) $r['valor_total'],
                $nivel,
                $this->formatearFecha($r['ultimo_movimiento_at'] ?? null),
            ];
        }

        $content = $this->construirXlsx('Stock Valorizado', 'Reporte de Existencias, Peso (kg / t) y Valorización de Inventario', $headers, $rows, [7, 8, 9, 10, 11, 12, 13]);
        $this->auditarExportacion($empresaId, $usuarioId, 'STOCK_EXCEL', count($rows), $filtros);

        return [
            'filename' => sprintf('stock_almacen_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    /**
     * Genera reporte PDF de Stock Valorizado / Alertas.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarStockPdf(int $empresaId, int $usuarioId, array $filtros): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $filas = $this->stockRepo->listarParaReporte($empresaId, $ids, $filtros, 1000);

        $valorTotal = 0.0;
        $pesoTotalKg = 0.0;
        $tbodyHtml = '';
        foreach ($filas as $r) {
            $st = (float) $r['stock_actual'];
            $min = (float) $r['stock_minimo_efectivo'];
            $val = (float) $r['valor_total'];
            $pesoUnit = isset($r['peso_unitario_kg']) && $r['peso_unitario_kg'] !== null ? (float) $r['peso_unitario_kg'] : 0.0;
            $pesoFila = round($st * $pesoUnit, 4);
            $valorTotal += $val;
            $pesoTotalKg += $pesoFila;
            $nivel = $min <= 0 ? 'SIN UMBRAL' : ($st <= 0 ? 'AGOTADO' : ($st <= $min ? 'MÍNIMO' : 'SALUDABLE'));
            $cls = $min <= 0 ? 'badge-info' : ($st <= 0 ? 'badge-danger' : ($st <= $min ? 'badge-warning' : 'badge-success'));
            $pesoTxt = $pesoFila > 0
                ? sprintf('%s kg (%s t)', number_format($pesoFila, 2), number_format($pesoFila / 1000, 3))
                : '—';

            $tbodyHtml .= sprintf(
                '<tr>
                    <td>%s</td>
                    <td class="mono">%s</td>
                    <td>%s</td>
                    <td class="num mono">%s %s</td>
                    <td class="num mono">%s</td>
                    <td class="num mono">%s</td>
                    <td class="num mono">S/ %s</td>
                    <td class="num mono">S/ %s</td>
                    <td class="center"><span class="badge %s">%s</span></td>
                </tr>',
                $this->esc((string) $r['almacen_codigo']),
                $this->esc((string) $r['sku']),
                $this->esc((string) $r['item_nombre']),
                number_format($st, 2),
                $this->esc((string) $r['unidad_abrev']),
                number_format($min, 2),
                $pesoTxt,
                number_format((float) $r['costo_promedio'], 4),
                number_format($val, 2),
                $cls,
                $nivel
            );
        }

        if ($tbodyHtml === '') {
            $tbodyHtml = '<tr><td colspan="9" class="center">No hay existencias con los filtros aplicados.</td></tr>';
        }

        $tabla = '<table>
            <thead>
                <tr>
                    <th>Almacén</th><th>SKU</th><th>Ítem</th>
                    <th class="num">Stock</th><th class="num">Mínimo</th><th class="num">Peso (kg / t)</th>
                    <th class="num">Costo Prom.</th><th class="num">Valor Total</th><th class="center">Estado</th>
                </tr>
            </thead>
            <tbody>' . $tbodyHtml . '</tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="num"><strong>Totales del Inventario:</strong></td>
                    <td class="num mono"><strong>' . number_format($pesoTotalKg, 2) . ' kg (' . number_format($pesoTotalKg / 1000, 3) . ' t)</strong></td>
                    <td></td>
                    <td class="num mono"><strong>S/ ' . number_format($valorTotal, 2) . '</strong></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>';

        $pdf = $this->renderPdf('Reporte de Stock Valorizado y Alertas', $tabla, true);
        $this->auditarExportacion($empresaId, $usuarioId, 'STOCK_PDF', count($filas), $filtros);

        return [
            'filename' => sprintf('stock_almacen_%s.pdf', date('Ymd_His')),
            'content'  => $pdf,
        ];
    }

    /**
     * Genera reporte Excel (.xlsx) del Kardex detallado.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarKardexExcel(int $empresaId, int $usuarioId, array $filtros): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $filas = $this->kardexRepo->listarMovimientosParaReporte($empresaId, $ids, $filtros);

        $headers = [
            'Fecha', 'Documento', 'Operación', 'Estado', 'Almacén', 'SKU', 'Ítem', 'Sentido',
            'Cant. Base', 'Und', 'Saldo Ant.', 'Saldo Post.', 'Costo Unit. (S/)', 'Total (S/)',
            'Lote', 'Tercero', 'Motivo',
        ];
        $rows = [];
        foreach ($filas as $r) {
            $rows[] = [
                $this->formatearFecha($r['fecha_movimiento'] ?? null),
                (string) $r['codigo_documento'],
                (string) $r['tipo_operacion'],
                (string) $r['documento_estado'],
                (string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre'],
                (string) $r['sku'],
                (string) $r['item_nombre'],
                (string) $r['sentido'],
                (float) $r['cantidad_base'],
                (string) $r['unidad_base_abrev'],
                (float) $r['stock_anterior'],
                (float) $r['stock_posterior'],
                (float) $r['costo_unitario'],
                (float) $r['costo_total'],
                (string) ($r['lote_codigo'] ?? ''),
                (string) ($r['tercero_nombre'] ?? ''),
                (string) $r['motivo'],
            ];
        }

        $content = $this->construirXlsx('Kardex Detallado', 'Reporte de Movimientos de Kardex Valorizado', $headers, $rows, [9, 11, 12, 13, 14]);
        $this->auditarExportacion($empresaId, $usuarioId, 'KARDEX_EXCEL', count($rows), $filtros);

        return [
            'filename' => sprintf('kardex_almacen_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    /**
     * Genera reporte PDF de Kardex Detallado.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarKardexPdf(int $empresaId, int $usuarioId, array $filtros): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $filas = $this->kardexRepo->listarMovimientosParaReporte($empresaId, $ids, $filtros, 1000);

        $tbodyHtml = '';
        foreach ($filas as $r) {
            $cls = (string) $r['sentido'] === 'ENTRADA' ? 'badge-success' : 'badge-danger';
            $tbodyHtml .= sprintf(
                '<tr>
                    <td class="mono">%s</td>
                    <td class="mono">%s</td>
                    <td>%s</td>
                    <td class="mono">%s</td>
                    <td>%s</td>
                    <td class="center"><span class="badge %s">%s</span></td>
                    <td class="num mono">%s %s</td>
                    <td class="num mono">%s → %s</td>
                    <td class="num mono">S/ %s</td>
                </tr>',
                $this->esc($this->formatearFecha($r['fecha_movimiento'] ?? null)),
                $this->esc((string) $r['codigo_documento']),
                $this->esc((string) $r['almacen_codigo']),
                $this->esc((string) $r['sku']),
                $this->esc((string) $r['item_nombre']),
                $cls,
                $this->esc((string) $r['sentido']),
                number_format((float) $r['cantidad_base'], 2),
                $this->esc((string) $r['unidad_base_abrev']),
                number_format((float) $r['stock_anterior'], 2),
                number_format((float) $r['stock_posterior'], 2),
                number_format((float) $r['costo_total'], 2)
            );
        }

        if ($tbodyHtml === '') {
            $tbodyHtml = '<tr><td colspan="9" class="center">Sin movimientos de Kardex en el rango indicado.</td></tr>';
        }

        $tabla = '<table>
            <thead>
                <tr>
                    <th>Fecha</th><th>Documento</th><th>Alm.</th><th>SKU</th><th>Ítem</th>
                    <th class="center">Sentido</th><th class="num">Cantidad</th><th class="num">Ant. → Post.</th><th class="num">Valor Total</th>
                </tr>
            </thead>
            <tbody>' . $tbodyHtml . '</tbody>
        </table>';

        $pdf = $this->renderPdf('Reporte de Kardex Transaccional', $tabla, true);
        $this->auditarExportacion($empresaId, $usuarioId, 'KARDEX_PDF', count($filas), $filtros);

        return [
            'filename' => sprintf('kardex_almacen_%s.pdf', date('Ymd_His')),
            'content'  => $pdf,
        ];
    }

    /**
     * Genera reporte Excel (.xlsx) de Envases Retornables (2 hojas: Saldos Planta + Cuenta Corriente Terceros).
     *
     * @return array{filename: string, content: string}
     */
    public function exportarEnvasesExcel(int $empresaId, int $usuarioId, int $almacenId = 0): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $data = $this->envaseRepo->listarParaReporte($empresaId, $ids, $almacenId);

        $spreadsheet = new Spreadsheet();
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Envases en Almacén');

        $h1 = ['Almacén', 'SKU', 'Envase', 'Llenos', 'Vacíos Disp.', 'Por Lavar', 'Dañados', 'Total Físico'];
        $rows1 = [];
        foreach ($data['saldos_almacen'] as $r) {
            $tot = (float) $r['cantidad_llenos'] + (float) $r['cantidad_vacios_disponibles'] + (float) $r['cantidad_vacios_por_lavar'] + (float) $r['cantidad_danados'];
            $rows1[] = [
                (string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre'],
                (string) $r['sku'],
                (string) $r['item_nombre'],
                (float) $r['cantidad_llenos'],
                (float) $r['cantidad_vacios_disponibles'],
                (float) $r['cantidad_vacios_por_lavar'],
                (float) $r['cantidad_danados'],
                $tot,
            ];
        }
        $this->poblarHoja($sheet1, 'Control de Envases Retornables en Planta / Almacén', $h1, $rows1, [4, 5, 6, 7, 8]);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('En Poder de Terceros');
        $h2 = ['Documento', 'Cliente / Distribuidor', 'Teléfono', 'SKU', 'Envase', 'En Poder', 'Últ. Movimiento'];
        $rows2 = [];
        foreach ($data['saldos_terceros'] as $r) {
            $rows2[] = [
                (string) $r['numero_documento'],
                (string) $r['tercero_nombre'],
                (string) ($r['tercero_telefono'] ?? ''),
                (string) $r['sku'],
                (string) $r['item_nombre'],
                (float) $r['cantidad_en_poder'],
                $this->formatearFecha($r['ultimo_movimiento_at'] ?? null),
            ];
        }
        $this->poblarHoja($sheet2, 'Cuenta Corriente de Envases en Poder de Terceros', $h2, $rows2, [6]);

        $spreadsheet->setActiveSheetIndex(0);
        $content = $this->emitirXlsxBinario($spreadsheet);
        $this->auditarExportacion($empresaId, $usuarioId, 'ENVASES_EXCEL', count($rows1) + count($rows2), ['almacen_id' => $almacenId]);

        return [
            'filename' => sprintf('envases_retornables_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    /**
     * Genera reporte PDF de Envases Retornables (Planta + Terceros).
     *
     * @return array{filename: string, content: string}
     */
    public function exportarEnvasesPdf(int $empresaId, int $usuarioId, int $almacenId = 0): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $data = $this->envaseRepo->listarParaReporte($empresaId, $ids, $almacenId);

        $rows1 = '';
        foreach ($data['saldos_almacen'] as $r) {
            $tot = (float) $r['cantidad_llenos'] + (float) $r['cantidad_vacios_disponibles'] + (float) $r['cantidad_vacios_por_lavar'] + (float) $r['cantidad_danados'];
            $rows1 .= sprintf(
                '<tr><td>%s</td><td class="mono">%s</td><td>%s</td><td class="num mono">%s</td><td class="num mono">%s</td><td class="num mono">%s</td><td class="num mono">%s</td><td class="num mono"><strong>%s</strong></td></tr>',
                $this->esc((string) $r['almacen_codigo']),
                $this->esc((string) $r['sku']),
                $this->esc((string) $r['item_nombre']),
                number_format((float) $r['cantidad_llenos'], 0),
                number_format((float) $r['cantidad_vacios_disponibles'], 0),
                number_format((float) $r['cantidad_vacios_por_lavar'], 0),
                number_format((float) $r['cantidad_danados'], 0),
                number_format($tot, 0)
            );
        }
        if ($rows1 === '') {
            $rows1 = '<tr><td colspan="8" class="center">Sin saldos en almacén.</td></tr>';
        }

        $rows2 = '';
        foreach ($data['saldos_terceros'] as $r) {
            $rows2 .= sprintf(
                '<tr><td class="mono">%s</td><td>%s</td><td class="mono">%s</td><td>%s</td><td class="num mono"><strong>%s</strong></td><td class="mono">%s</td></tr>',
                $this->esc((string) $r['numero_documento']),
                $this->esc((string) $r['tercero_nombre']),
                $this->esc((string) $r['sku']),
                $this->esc((string) $r['item_nombre']),
                number_format((float) $r['cantidad_en_poder'], 0),
                $this->esc($this->formatearFecha($r['ultimo_movimiento_at'] ?? null))
            );
        }
        if ($rows2 === '') {
            $rows2 = '<tr><td colspan="6" class="center">Sin envases pendientes en poder de terceros.</td></tr>';
        }

        $html = '<h3>1. Saldos Físicos en Planta / Almacenes</h3>
            <table>
                <thead><tr><th>Almacén</th><th>SKU</th><th>Envase</th><th class="num">Llenos</th><th class="num">Vacíos Disp.</th><th class="num">Por Lavar</th><th class="num">Dañados</th><th class="num">Total</th></tr></thead>
                <tbody>' . $rows1 . '</tbody>
            </table>
            <h3 style="margin-top:16px;">2. Envases Retornables en Poder de Clientes y Distribuidores</h3>
            <table>
                <thead><tr><th>Doc.</th><th>Cliente / Distribuidor</th><th>SKU</th><th>Envase</th><th class="num">Pendiente</th><th>Últ. Mov.</th></tr></thead>
                <tbody>' . $rows2 . '</tbody>
            </table>';

        $pdf = $this->renderPdf('Reporte Integral de Envases Retornables', $html, false);
        $this->auditarExportacion($empresaId, $usuarioId, 'ENVASES_PDF', count($data['saldos_almacen']) + count($data['saldos_terceros']), ['almacen_id' => $almacenId]);

        return [
            'filename' => sprintf('envases_retornables_%s.pdf', date('Ymd_His')),
            'content'  => $pdf,
        ];
    }

    /**
     * Prepara los datos agrupados por presentación/tamaño y ordenados alfabéticamente por nombre
     * para la vista imprimible de Toma Física de Inventario (solo lectura).
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function obtenerDatosTomaFisica(int $empresaId, int $usuarioId, array $filtros): array
    {
        $almacenes = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $almacenes);

        $almacenId = (int) ($filtros['almacen_id'] ?? 0);
        $tipoItem = strtoupper(trim((string) ($filtros['tipo_item'] ?? '')));
        $categoriaId = (int) ($filtros['categoria_id'] ?? 0);
        $incluirCero = !empty($filtros['incluir_cero']);

        $almacenEtiqueta = 'Todos los almacenes permitidos';
        if ($almacenId > 0) {
            foreach ($almacenes as $a) {
                if ((int) $a['id'] === $almacenId) {
                    $almacenEtiqueta = trim((string) $a['codigo'] . ' — ' . (string) $a['nombre']);
                    break;
                }
            }
        }

        $categoriaEtiqueta = 'Todas';
        if ($categoriaId > 0) {
            foreach ($this->obtenerCategoriasActivas($empresaId) as $cat) {
                if ((int) $cat['id'] === $categoriaId) {
                    $categoriaEtiqueta = (string) $cat['nombre'];
                    break;
                }
            }
        }

        $tipoEtiqueta = $tipoItem !== ''
            ? (ItemService::TIPO_ITEM_META[$tipoItem]['etiqueta'] ?? $tipoItem)
            : 'Todos';

        $filas = $this->stockRepo->listarParaTomaFisica($empresaId, $ids, [
            'almacen_id'   => $almacenId,
            'tipo_item'    => $tipoItem,
            'categoria_id' => $categoriaId,
            'incluir_cero' => $incluirCero,
        ]);

        $gruposMap = [];
        foreach ($filas as $r) {
            $grupo = $this->detectarGrupoPresentacion($r);
            $gruposMap[$grupo][] = $r;
        }

        uksort($gruposMap, static function (string $a, string $b): int {
            if ($a === 'Sin presentación / Otros') {
                return 1;
            }
            if ($b === 'Sin presentación / Otros') {
                return -1;
            }
            return strnatcasecmp($a, $b);
        });

        foreach ($gruposMap as &$items) {
            usort($items, static function (array $x, array $y): int {
                $cmp = strcasecmp((string) ($x['item_nombre'] ?? ''), (string) ($y['item_nombre'] ?? ''));
                if ($cmp !== 0) {
                    return $cmp;
                }
                return strcasecmp((string) ($x['almacen_codigo'] ?? ''), (string) ($y['almacen_codigo'] ?? ''));
            });
        }
        unset($items);

        $empresaRepo = new EmpresaRepository();
        $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];
        $brandingService = new BrandingService();
        $branding = $brandingService->obtenerConfiguracion($empresaId);
        $rutaLogo = $brandingService->obtenerRutaFisicaLogo($empresaId);
        if ($rutaLogo !== null) {
            $branding['logo_fisico_path'] = $rutaLogo;
        }

        return [
            'empresa'            => $empresa,
            'branding'           => $branding,
            'almacen_etiqueta'   => $almacenEtiqueta,
            'es_todos_almacenes' => $almacenId <= 0,
            'tipo_etiqueta'      => $tipoEtiqueta,
            'categoria_etiqueta' => $categoriaEtiqueta,
            'incluir_cero'       => $incluirCero,
            'fecha_hora'         => date('d/m/Y H:i'),
            'usuario_nombre'     => (string) ($_SESSION['user_nombre'] ?? $_SESSION['nombre'] ?? $_SESSION['username'] ?? 'Usuario'),
            'grupos'             => $gruposMap,
            'total_items'        => count($filas),
            'filtros_raw'        => [
                'almacen_id'   => $almacenId,
                'tipo_item'    => $tipoItem,
                'categoria_id' => $categoriaId,
                'incluir_cero' => $incluirCero ? 1 : 0,
            ],
        ];
    }

    /**
     * Genera archivo Excel (.xlsx) de Toma Física de Inventario con las mismas columnas
     * que la vista imprimible para facilitar el cruce posterior.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarTomaFisicaExcel(int $empresaId, int $usuarioId, array $filtros): array
    {
        $datos = $this->obtenerDatosTomaFisica($empresaId, $usuarioId, $filtros);

        $headers = [
            'Presentación / Grupo',
            'Almacén',
            'SKU',
            'Ítem',
            'Unidad',
            'Stock Sistema',
            'Conteo Físico',
            'Diferencia',
            'Observaciones',
        ];

        $rows = [];
        foreach ($datos['grupos'] as $grupo => $items) {
            foreach ($items as $r) {
                $rows[] = [
                    $grupo,
                    (string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre'],
                    (string) $r['sku'],
                    (string) $r['item_nombre'],
                    (string) $r['unidad_abrev'],
                    (float) $r['stock_actual'],
                    '',
                    '',
                    '',
                ];
            }
        }

        $subtitulo = sprintf(
            'Hoja de Toma Física de Inventario — %s (Corte: %s)',
            $datos['almacen_etiqueta'],
            $datos['fecha_hora']
        );
        $content = $this->construirXlsx('Toma Física', $subtitulo, $headers, $rows, [6]);
        $this->auditarExportacion($empresaId, $usuarioId, 'TOMA_FISICA_EXCEL', count($rows), $datos['filtros_raw']);

        return [
            'filename' => sprintf('toma_fisica_inventario_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    /**
     * Determina el grupo de presentación/tamaño de un ítem para la Toma Física.
     * Prioriza formato/capacidad explícita en el nombre (ej. 20 L, 625 ml, 28 mm, 1 kg),
     * luego la categoría del catálogo y finalmente la etiqueta de tipo de ítem.
     *
     * @param array<string, mixed> $row
     */
    private function detectarGrupoPresentacion(array $row): string
    {
        $nombre = trim((string) ($row['item_nombre'] ?? ''));
        if ($nombre !== '' && preg_match('/\b(\d+(?:[.,]\d+)?)\s*(ml|cc|litros?|lts?|lt|l|gal(?:ones|ón)?|oz|kg|gr|g|mm)\b/i', $nombre, $m)) {
            $num = str_replace(',', '.', $m[1]);
            $uRaw = mb_strtolower($m[2], 'UTF-8');
            $unidad = match (true) {
                in_array($uRaw, ['l', 'lt', 'lts', 'litro', 'litros'], true) => 'L',
                $uRaw === 'ml'                                              => 'ml',
                $uRaw === 'cc'                                              => 'cc',
                str_starts_with($uRaw, 'gal')                               => 'gal',
                $uRaw === 'oz'                                              => 'oz',
                $uRaw === 'kg'                                              => 'kg',
                in_array($uRaw, ['g', 'gr'], true)                          => 'g',
                $uRaw === 'mm'                                              => 'mm',
                default                                                     => $uRaw,
            };
            return $num . ' ' . $unidad;
        }

        $categoria = trim((string) ($row['categoria_nombre'] ?? ''));
        if ($categoria !== '') {
            return $categoria;
        }

        $tipoClave = (string) ($row['tipo_item'] ?? '');
        if ($tipoClave !== '' && isset(ItemService::TIPO_ITEM_META[$tipoClave]['etiqueta'])) {
            return ItemService::TIPO_ITEM_META[$tipoClave]['etiqueta'];
        }

        return 'Sin presentación / Otros';
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, int> $numericCols1Based
     */
    private function construirXlsx(string $sheetTitle, string $reportTitle, array $headers, array $rows, array $numericCols1Based): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle, 0, 31));
        $this->poblarHoja($sheet, $reportTitle, $headers, $rows, $numericCols1Based);

        return $this->emitirXlsxBinario($spreadsheet);
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, int> $numericCols1Based
     */
    private function poblarHoja(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        string $title,
        array $headers,
        array $rows,
        array $numericCols1Based
    ): void {
        $colCount = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('0F4C81');

        $sheet->setCellValue('A2', 'Generado: ' . date('d/m/Y H:i') . ' (America/Lima)');
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('475569');

        foreach ($headers as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue($col . '4', $h);
        }
        $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F4C81']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $rowNum = 5;
        foreach ($rows as $r) {
            foreach ($r as $idx => $val) {
                $colIdx = $idx + 1;
                $col = Coordinate::stringFromColumnIndex($colIdx);
                if (in_array($colIdx, $numericCols1Based, true) && is_numeric($val)) {
                    $sheet->setCellValue($col . $rowNum, (float) $val);
                    $sheet->getStyle($col . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    $sheet->setCellValueExplicit(
                        $col . $rowNum,
                        $this->sanitizarCelda((string) $val),
                        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                    );
                }
            }
            $rowNum++;
        }

        if ($rowNum > 5) {
            $lastRow = $rowNum - 1;
            $sheet->getStyle("A4:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('DCE3EC');
        }

        for ($c = 1; $c <= $colCount; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }
    }

    private function emitirXlsxBinario(Spreadsheet $spreadsheet): string
    {
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return (string) ob_get_clean();
    }

    private function renderPdf(string $titulo, string $contenidoHtml, bool $landscape): string
    {
        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><style>
            body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #0f172a; }
            .header { border-bottom: 2px solid #0f4c81; padding-bottom: 8px; margin-bottom: 12px; }
            .header h1 { margin: 0; font-size: 15px; color: #0f4c81; }
            .header .meta { font-size: 9px; color: #475569; margin-top: 3px; }
            h3 { font-size: 11px; color: #0f4c81; margin: 0 0 6px 0; }
            table { width: 100%; border-collapse: collapse; margin-top: 4px; }
            th { background: #0f4c81; color: #ffffff; text-align: left; padding: 5px 6px; font-size: 9px; border: 1px solid #0f4c81; }
            td { padding: 4px 6px; border: 1px solid #dce3ec; vertical-align: top; }
            tfoot td { background: #f8fafc; border-top: 2px solid #cbd5e1; }
            .num { text-align: right; }
            .center { text-align: center; }
            .mono { font-family: DejaVu Sans Mono, monospace; font-size: 9px; }
            .badge { display: inline-block; padding: 2px 5px; border-radius: 4px; font-size: 8px; font-weight: bold; }
            .badge-success { background: #dcfce7; color: #15803d; }
            .badge-warning { background: #fef3c7; color: #b45309; }
            .badge-danger { background: #fee2e2; color: #b91c1c; }
        </style></head><body>
            <div class="header">
                <h1>' . $this->esc($titulo) . '</h1>
                <div class="meta">ERP Manufacturero Embotelladora · Emitido: ' . date('d/m/Y H:i') . ' (PEN)</div>
            </div>
            ' . $contenidoHtml . '
        </body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Sanitiza celdas contra inyección de fórmulas en Excel (`=`, `+`, `-`, `@`, TAB).
     */
    private function sanitizarCelda(string $valor): string
    {
        $limpio = str_replace(["\r", "\n"], ' ', $valor);
        if ($limpio !== '' && preg_match('/^[=+\-@\t]/', $limpio)) {
            return "'" . $limpio;
        }
        return $limpio;
    }

    private function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }

    private function formatearFecha(mixed $raw): string
    {
        if (!is_string($raw) || trim($raw) === '') {
            return '—';
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('d/m/Y H:i', $ts) : $raw;
    }

    /**
     * @param array<string, mixed> $filtros
     */
    private function auditarExportacion(int $empresaId, int $usuarioId, string $tipo, int $totalFilas, array $filtros): void
    {
        $this->auditLogger->registrar(
            'EXPORTAR_REPORTE_ALMACEN',
            'reportes_almacen',
            null,
            null,
            [
                'tipo_reporte' => $tipo,
                'total_filas'  => $totalFilas,
                'filtros'      => array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== null),
            ],
            $usuarioId,
            $empresaId
        );
    }
}
