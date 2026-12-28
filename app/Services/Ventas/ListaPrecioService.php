<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Core\Database;
use App\Core\TextNormalizer;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Repositories\Ventas\ListaPrecioRepository;
use App\Services\Configuracion\BrandingService;
use App\Services\Documentos\PdfService;
use App\Services\Seguridad\AuditLogger;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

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

    /**
     * Genera el PDF comercial del Tarifario (por Lista de Precios o por Cliente específico).
     *
     * @return array{filename: string, content: string}
     */
    public function exportarTarifarioPdf(
        int $empresaId,
        int $usuarioId,
        string $modo = 'LISTA',
        int $listaId = 0,
        int $terceroId = 0
    ): array {
        $datos = $this->construirDatosTarifario($empresaId, $modo, $listaId, $terceroId);

        $empresaRepo = new EmpresaRepository($this->pdo);
        $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];
        $brandingService = new BrandingService(null, null, null, $this->pdo, $empresaRepo);
        $branding = $brandingService->obtenerConfiguracion($empresaId);

        $rutaLogo = $brandingService->obtenerRutaFisicaLogo($empresaId);
        if ($rutaLogo !== null) {
            $branding['logo_fisico_path'] = $rutaLogo;
            $branding['logo_url'] = PdfService::fileToBase64($rutaLogo);
        } elseif (!empty($branding['logo_url'])) {
            $branding['logo_url'] = PdfService::logoToBase64((string) $branding['logo_url']);
        }

        $viewFile = dirname(__DIR__, 2) . '/Views/ventas/reporte_tarifario_pdf.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException('No se encontró la plantilla PDF del tarifario.');
        }

        ob_start();
        require $viewFile;
        $html = (string) ob_get_clean();

        $pdfBinary = (new PdfService())->renderPdfBinary($html, 'a4', 'portrait');

        $filename = $datos['modo'] === 'CLIENTE'
            ? PdfService::construirNombreArchivo('TARIFARIO', date('Ymd'), (string) $datos['cliente_nombre'])
            : PdfService::construirNombreArchivo('TARIFARIO', date('Ymd'), (string) $datos['titulo_comercial']);

        $this->auditarExportacionTarifario($empresaId, $usuarioId, 'TARIFARIO_PDF', count($datos['productos']), [
            'modo'       => $datos['modo'],
            'lista_id'   => $datos['lista_id'],
            'tercero_id' => $datos['tercero_id'],
        ]);

        return [
            'filename' => $filename,
            'content'  => $pdfBinary,
        ];
    }

    /**
     * Genera el archivo Excel (.xlsx) del Tarifario bajo el estándar corporativo único.
     *
     * @return array{filename: string, content: string}
     */
    public function exportarTarifarioExcel(
        int $empresaId,
        int $usuarioId,
        string $modo = 'LISTA',
        int $listaId = 0,
        int $terceroId = 0
    ): array {
        $datos = $this->construirDatosTarifario($empresaId, $modo, $listaId, $terceroId);

        $empresaRepo = new EmpresaRepository($this->pdo);
        $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];
        $razonSocial = trim((string) ($empresa['razon_social'] ?? ($empresa['nombre_comercial'] ?? 'ERP Embotelladora')));
        $ruc = trim((string) ($empresa['ruc'] ?? ''));
        $lineaEmpresa = TextNormalizer::abreviarRazonSocial($razonSocial) . ($ruc !== '' ? ' — RUC: ' . $ruc : '');

        $tituloReporte = $datos['modo'] === 'CLIENTE'
            ? 'TARIFARIO COMERCIAL — CLIENTE: ' . (string) $datos['cliente_nombre']
            : 'TARIFARIO COMERCIAL — ' . (string) $datos['titulo_comercial'];

        $lineaFiltros = sprintf(
            '%s · Moneda: Soles (PEN) · Generado: %s',
            (string) $datos['filtro_resumen'],
            date('d/m/Y H:i')
        );

        $headers = ['Producto', 'Unidad'];
        $priceColIndices1Based = [];
        if ($datos['modo_columnas'] === 'MATRIZ') {
            foreach ($datos['columnas_escalas'] as $idx => $col) {
                $headers[] = (string) $col['etiqueta_excel'];
                $priceColIndices1Based[] = 3 + $idx;
            }
        } else {
            $headers[] = 'Precio Base (S/)';
            $headers[] = 'Escalas por Volumen';
            $priceColIndices1Based[] = 3;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tarifario');

        $colCount = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        // Encabezado estándar corporativo (Empresa, Título, Filtros y Fecha)
        $sheet->setCellValue('A1', $lineaEmpresa);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('0F4C81');

        $sheet->setCellValue('A2', $tituloReporte);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0F172A');

        $sheet->setCellValue('A3', $lineaFiltros);
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('475569');

        $headerRow = 5;
        foreach ($headers as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue($col . $headerRow, $h);
            if (in_array($idx + 1, $priceColIndices1Based, true)) {
                $sheet->getStyle($col . $headerRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } elseif ($idx === 1) {
                $sheet->getStyle($col . $headerRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
        }

        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F4C81']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $rowNum = $headerRow + 1;
        foreach ($datos['productos'] as $prod) {
            $sheet->setCellValueExplicit(
                'A' . $rowNum,
                $this->sanitizarCeldaExcel((string) ($prod['item_nombre'] ?? '')),
                DataType::TYPE_STRING
            );
            $sheet->setCellValueExplicit(
                'B' . $rowNum,
                $this->sanitizarCeldaExcel((string) ($prod['unidad_abrev'] ?? '')),
                DataType::TYPE_STRING
            );
            $sheet->getStyle('B' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            if ($datos['modo_columnas'] === 'MATRIZ') {
                $preciosCols = is_array($prod['precios_columnas'] ?? null) ? $prod['precios_columnas'] : [];
                foreach ($datos['columnas_escalas'] as $cIdx => $_col) {
                    $colLetter = Coordinate::stringFromColumnIndex(3 + $cIdx);
                    $val = $preciosCols[$cIdx] ?? null;
                    if ($val !== null) {
                        $sheet->setCellValue($colLetter . $rowNum, round((float) $val, 2));
                        $sheet->getStyle($colLetter . $rowNum)->getNumberFormat()->setFormatCode('"S/ "#,##0.00');
                    } else {
                        $sheet->setCellValueExplicit($colLetter . $rowNum, '—', DataType::TYPE_STRING);
                    }
                    $sheet->getStyle($colLetter . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            } else {
                if ($prod['precio_base'] !== null) {
                    $sheet->setCellValue('C' . $rowNum, round((float) $prod['precio_base'], 2));
                    $sheet->getStyle('C' . $rowNum)->getNumberFormat()->setFormatCode('"S/ "#,##0.00');
                } else {
                    $sheet->setCellValueExplicit('C' . $rowNum, '—', DataType::TYPE_STRING);
                }
                $sheet->getStyle('C' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                $sheet->setCellValueExplicit(
                    'D' . $rowNum,
                    $this->sanitizarCeldaExcel((string) ($prod['resumen_escalas'] ?? '—')),
                    DataType::TYPE_STRING
                );
            }

            $rowNum++;
        }

        $lastDataRow = max($headerRow, $rowNum - 1);
        if ($lastDataRow > $headerRow) {
            $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastDataRow}")
                ->getBorders()
                ->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)
                ->getColor()
                ->setRGB('DCE3EC');
            $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$lastDataRow}");
            $sheet->freezePane('A' . ($headerRow + 1));
        }

        for ($c = 1; $c <= $colCount; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $xlsxBinary = (string) ob_get_clean();

        $basePdfName = $datos['modo'] === 'CLIENTE'
            ? PdfService::construirNombreArchivo('TARIFARIO', date('Ymd'), (string) $datos['cliente_nombre'])
            : PdfService::construirNombreArchivo('TARIFARIO', date('Ymd'), (string) $datos['titulo_comercial']);
        $xlsxFilename = preg_replace('/\.pdf$/i', '.xlsx', $basePdfName) ?: sprintf('tarifario_%s.xlsx', date('Ymd_His'));

        $this->auditarExportacionTarifario($empresaId, $usuarioId, 'TARIFARIO_EXCEL', count($datos['productos']), [
            'modo'       => $datos['modo'],
            'lista_id'   => $datos['lista_id'],
            'tercero_id' => $datos['tercero_id'],
        ]);

        return [
            'filename' => $xlsxFilename,
            'content'  => $xlsxBinary,
        ];
    }

    /**
     * Resuelve y estructura el Tarifario comercial (por Lista o Tarifa Efectiva de Cliente) sin consultas N+1.
     *
     * @return array{
     *   modo: string,
     *   lista_id: int,
     *   tercero_id: int,
     *   titulo_comercial: string,
     *   descripcion: string,
     *   cliente_nombre: string,
     *   cliente_documento: string,
     *   filtro_resumen: string,
     *   fecha_emision: string,
     *   modo_columnas: string,
     *   columnas_escalas: array<int, array{min: float, etiqueta_pdf: string, etiqueta_excel: string}>,
     *   productos: array<int, array<string, mixed>>,
     *   mostrar_categorias: bool
     * }
     */
    private function construirDatosTarifario(int $empresaId, string $modoRaw, int $listaId, int $terceroId): array
    {
        $modo = strtoupper(trim($modoRaw)) === 'CLIENTE' ? 'CLIENTE' : 'LISTA';
        $productosMap = [];
        $tituloComercial = '';
        $descripcion = '';
        $clienteNombre = '';
        $clienteDocumento = '';
        $filtroResumen = '';
        $resolvedListaId = 0;
        $resolvedTerceroId = 0;

        if ($modo === 'CLIENTE') {
            $cliente = $this->repository->obtenerClienteConLista($empresaId, $terceroId);
            if ($cliente === null) {
                throw new RuntimeException('Selecciona un cliente válido para generar su tarifario.');
            }
            $resolvedTerceroId = (int) $cliente['id'];
            $clienteNombre = TextNormalizer::abreviarRazonSocial((string) $cliente['nombre_completo']);

            $docRaw = trim((string) ($cliente['numero_documento'] ?? ''));
            $esSinDoc = !empty($cliente['sin_documento'])
                || $docRaw === ''
                || str_starts_with(strtoupper($docRaw), 'SIN');
            if (!$esSinDoc) {
                $tipoDoc = strtoupper(trim((string) ($cliente['tipo_documento'] ?? '')));
                $clienteDocumento = $tipoDoc !== '' && $tipoDoc !== 'SIN_DOC'
                    ? $tipoDoc . ' ' . $docRaw
                    : $docRaw;
            }

            // Resolver lista base del cliente (asignada activa -> default activa de la empresa)
            $baseListaId = 0;
            $asignadaId = (int) ($cliente['lista_precio_id'] ?? 0);
            if ($asignadaId > 0 && strtoupper((string) ($cliente['lista_asignada_estado'] ?? '')) === 'ACTIVO') {
                $baseListaId = $asignadaId;
            } else {
                $def = $this->repository->obtenerListaDefault($empresaId);
                $baseListaId = (int) ($def['lista_id'] ?? 0);
            }
            $resolvedListaId = $baseListaId;

            if ($baseListaId > 0) {
                foreach ($this->repository->listarItemsParaTarifario($baseListaId, $empresaId) as $r) {
                    $itemId = (int) $r['item_id'];
                    if (!isset($productosMap[$itemId])) {
                        $productosMap[$itemId] = [
                            'item_id'          => $itemId,
                            'item_nombre'      => (string) $r['item_nombre'],
                            'unidad_abrev'     => (string) $r['unidad_abrev'],
                            'categoria_nombre' => trim((string) ($r['categoria_nombre'] ?? '')),
                            'tramos'           => [],
                        ];
                    }
                    $productosMap[$itemId]['tramos'][] = [
                        'cantidad_minima' => (float) $r['cantidad_minima'],
                        'precio_unitario' => (float) $r['precio_unitario'],
                    ];
                }
            }

            // Aplicar prioridad estricta de precios pactados por cliente (GEMINI.md §6.3)
            foreach ($this->repository->listarExcepcionesClienteParaTarifario($empresaId, $resolvedTerceroId) as $exc) {
                $itemId = (int) $exc['item_id'];
                $productosMap[$itemId] = [
                    'item_id'          => $itemId,
                    'item_nombre'      => (string) $exc['item_nombre'],
                    'unidad_abrev'     => (string) $exc['unidad_abrev'],
                    'categoria_nombre' => trim((string) ($exc['categoria_nombre'] ?? '')),
                    'tramos'           => [
                        [
                            'cantidad_minima' => 1.0,
                            'precio_unitario' => (float) $exc['precio_pactado'],
                        ],
                    ],
                ];
            }

            $tituloComercial = 'TARIFA PERSONALIZADA';
            $filtroResumen = 'Cliente: ' . $clienteNombre . ($clienteDocumento !== '' ? ' (' . $clienteDocumento . ')' : '');
        } else {
            if ($listaId <= 0) {
                $activas = $this->repository->listarActivas($empresaId);
                $listaId = isset($activas[0]['id']) ? (int) $activas[0]['id'] : 0;
            }
            $lista = $listaId > 0 ? $this->repository->buscarPorId($listaId, $empresaId) : null;
            if ($lista === null) {
                throw new RuntimeException('Selecciona una lista de precios válida para exportar.');
            }
            $resolvedListaId = (int) $lista['id'];
            $tituloComercial = trim((string) $lista['nombre']);
            $descripcion = trim((string) ($lista['descripcion'] ?? ''));

            foreach ($this->repository->listarItemsParaTarifario($resolvedListaId, $empresaId) as $r) {
                $itemId = (int) $r['item_id'];
                if (!isset($productosMap[$itemId])) {
                    $productosMap[$itemId] = [
                        'item_id'          => $itemId,
                        'item_nombre'      => (string) $r['item_nombre'],
                        'unidad_abrev'     => (string) $r['unidad_abrev'],
                        'categoria_nombre' => trim((string) ($r['categoria_nombre'] ?? '')),
                        'tramos'           => [],
                    ];
                }
                $productosMap[$itemId]['tramos'][] = [
                    'cantidad_minima' => (float) $r['cantidad_minima'],
                    'precio_unitario' => (float) $r['precio_unitario'],
                ];
            }

            $filtroResumen = 'Lista de Precios: ' . $tituloComercial;
        }

        // Ordenar tramos internos de cada producto y recolectar quiebres de cantidad
        $breakpointsMap = [];
        $categoriasSet = [];
        $productos = array_values($productosMap);

        foreach ($productos as &$prod) {
            usort(
                $prod['tramos'],
                static fn (array $a, array $b): int => $a['cantidad_minima'] <=> $b['cantidad_minima']
            );
            foreach ($prod['tramos'] as $t) {
                $cantKey = number_format((float) $t['cantidad_minima'], 4, '.', '');
                $breakpointsMap[$cantKey] = (float) $t['cantidad_minima'];
            }
            if ($prod['categoria_nombre'] !== '') {
                $categoriasSet[mb_strtoupper($prod['categoria_nombre'], 'UTF-8')] = true;
            }
        }
        unset($prod);

        // Orden comercial embotelladora: Agua sin gas -> Agua con gas -> Agua -> Gaseosa -> Otras categorías -> Nombre
        $prioridadCategoria = static function (string $cat): int {
            $c = mb_strtoupper(trim($cat), 'UTF-8');
            if ($c === '') {
                return 90;
            }
            if (str_contains($c, 'AGUA')) {
                if (str_contains($c, 'SIN GAS')) {
                    return 10;
                }
                if (str_contains($c, 'CON GAS')) {
                    return 11;
                }
                return 12;
            }
            if (str_contains($c, 'GASEOSA')) {
                return 20;
            }
            return 30;
        };

        usort($productos, static function (array $a, array $b) use ($prioridadCategoria): int {
            $catA = (string) $a['categoria_nombre'];
            $catB = (string) $b['categoria_nombre'];
            $pA = $prioridadCategoria($catA);
            $pB = $prioridadCategoria($catB);
            if ($pA !== $pB) {
                return $pA <=> $pB;
            }
            $cmpCat = strcasecmp($catA, $catB);
            if ($cmpCat !== 0) {
                return $cmpCat;
            }
            return strcasecmp((string) $a['item_nombre'], (string) $b['item_nombre']);
        });

        if (empty($breakpointsMap)) {
            $breakpointsMap['1.0000'] = 1.0;
        }
        $breakpoints = array_values($breakpointsMap);
        sort($breakpoints, SORT_NUMERIC);

        $columnasEscalas = [];
        $modoColumnas = count($breakpoints) <= 6 ? 'MATRIZ' : 'RESUMEN';

        if ($modoColumnas === 'MATRIZ') {
            if (count($breakpoints) === 1 && abs($breakpoints[0] - 1.0) < 0.0001) {
                $columnasEscalas[] = [
                    'min'            => 1.0,
                    'etiqueta_pdf'   => 'Precio Unit.',
                    'etiqueta_excel' => 'Precio Unit. (S/)',
                ];
            } else {
                foreach ($breakpoints as $idx => $bp) {
                    $rango = $this->formatearRangoEscala($breakpoints, $idx);
                    $columnasEscalas[] = [
                        'min'            => $bp,
                        'etiqueta_pdf'   => $rango,
                        'etiqueta_excel' => $rango . ' (S/)',
                    ];
                }
            }

            foreach ($productos as &$prod) {
                $preciosCols = [];
                foreach ($columnasEscalas as $col) {
                    $elegido = null;
                    foreach ($prod['tramos'] as $t) {
                        if ($t['cantidad_minima'] <= $col['min'] + 0.00001) {
                            $elegido = (float) $t['precio_unitario'];
                        } else {
                            break;
                        }
                    }
                    $preciosCols[] = $elegido;
                }
                $prod['precios_columnas'] = $preciosCols;
            }
            unset($prod);
        } else {
            foreach ($productos as &$prod) {
                $tramos = $prod['tramos'];
                $prod['precio_base'] = isset($tramos[0]['precio_unitario']) ? (float) $tramos[0]['precio_unitario'] : null;
                $mins = array_map(static fn (array $t): float => (float) $t['cantidad_minima'], $tramos);
                $partes = [];
                foreach ($tramos as $idx => $t) {
                    $rango = $this->formatearRangoEscala($mins, $idx);
                    $partes[] = sprintf('%s: S/ %s', $rango, number_format((float) $t['precio_unitario'], 2));
                }
                $prod['resumen_escalas'] = implode('  |  ', $partes);
            }
            unset($prod);
        }

        return [
            'modo'               => $modo,
            'lista_id'           => $resolvedListaId,
            'tercero_id'         => $resolvedTerceroId,
            'titulo_comercial'   => $tituloComercial,
            'descripcion'        => $descripcion,
            'cliente_nombre'     => $clienteNombre,
            'cliente_documento'  => $clienteDocumento,
            'filtro_resumen'     => $filtroResumen,
            'fecha_emision'      => date('d/m/Y'),
            'modo_columnas'      => $modoColumnas,
            'columnas_escalas'   => $columnasEscalas,
            'productos'          => $productos,
            'mostrar_categorias' => count($categoriasSet) >= 2,
        ];
    }

    /**
     * @param array<int, float> $breakpoints
     */
    private function formatearRangoEscala(array $breakpoints, int $idx): string
    {
        $cantMin = (float) ($breakpoints[$idx] ?? 1.0);
        $minTxt = $this->formatearCantidadLimpia($cantMin);
        if (!isset($breakpoints[$idx + 1])) {
            return $minTxt . '+';
        }

        $nextCant = (float) $breakpoints[$idx + 1];
        $esMinEntero = abs($cantMin - round($cantMin)) < 0.0001;
        $esNextEntero = abs($nextCant - round($nextCant)) < 0.0001;

        if ($esMinEntero && $esNextEntero && ((int) round($nextCant) - 1) >= (int) round($cantMin)) {
            $fin = (int) round($nextCant) - 1;
            $ini = (int) round($cantMin);
            return $fin === $ini ? (string) $ini : sprintf('%d–%d', $ini, $fin);
        }

        return sprintf('%s–<%s', $minTxt, $this->formatearCantidadLimpia($nextCant));
    }

    private function formatearCantidadLimpia(float $val): string
    {
        if (abs($val - round($val)) < 0.0001) {
            return (string) ((int) round($val));
        }

        return rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.');
    }

    private function sanitizarCeldaExcel(string $valor): string
    {
        $limpio = str_replace(["\r", "\n"], ' ', $valor);
        if ($limpio !== '' && preg_match('/^[=+\-@\t]/', $limpio)) {
            return "'" . $limpio;
        }

        return $limpio;
    }

    /**
     * @param array<string, mixed> $filtros
     */
    private function auditarExportacionTarifario(int $empresaId, int $usuarioId, string $tipo, int $totalProductos, array $filtros): void
    {
        $this->auditLogger->registrar(
            'EXPORTAR_REPORTE_ALMACEN',
            'listas_precios',
            null,
            null,
            [
                'tipo_reporte'    => $tipo,
                'total_productos' => $totalProductos,
                'filtros'         => array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== null),
            ],
            $usuarioId,
            $empresaId
        );
    }
}
