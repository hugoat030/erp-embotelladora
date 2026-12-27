<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, string> $tiposComprobante */
$tiposComprobante = isset($tiposComprobante) && is_array($tiposComprobante) ? $tiposComprobante : [];
/** @var array<string, string> $modosIgv */
$modosIgv = isset($modosIgv) && is_array($modosIgv) ? $modosIgv : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.editar') : false;
$puedeConfirmar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.confirmar') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.anular') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.eliminar') : false;
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.exportar') : false;
$puedeVerAdj = isset($tienePermiso) ? (bool) $tienePermiso('adjuntos.documentos.ver') : false;
$puedePagoRapido = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.pagos.rapido') : false;
$puedeProformas = isset($tienePermiso) ? (bool) $tienePermiso('ventas.proformas.gestionar') : false;
$puedeBonificar = isset($tienePermiso) ? (bool) $tienePermiso('ventas.ordenes.bonificar') : false;
$puedeCobrarCxc = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cxc.cobrar') : false;

$permisosUi = [
    'crear'        => $puedeCrear,
    'editar'       => $puedeEditar,
    'confirmar'    => $puedeConfirmar,
    'anular'       => $puedeAnular,
    'eliminar'     => $puedeEliminar,
    'exportar'     => $puedeExportar,
    'adjuntos_ver' => $puedeVerAdj,
    'pago_rapido'  => $puedePagoRapido,
    'proformas'    => $puedeProformas,
    'bonificar'    => $puedeBonificar,
    'cxc_cobrar'   => $puedeCobrarCxc,
];
?>

<div
    id="erpVentasApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['ventas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Ventas a Clientes
            </h1>
            <p class="small text-secondary mb-0">
                Registra ventas en borrador, confirma la salida automática en Kardex y emite comprobantes PDF o reportes Excel.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeExportar): ?>
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Reportes</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li>
                            <button type="button" class="dropdown-item d-flex align-items-center gap-2" id="btnExportVentasExcel">
                                <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-success" aria-hidden="true"></i>
                                <span>Exportar Excel</span>
                            </button>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/almacen/reportes', ENT_QUOTES, 'UTF-8') ?>" class="dropdown-item d-flex align-items-center gap-2">
                                <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                                <span>Centro de Reportes</span>
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaVenta">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva venta</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total documentos</div>
                <div class="erp-alm-kpi-value" id="kpiVentasTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['ventas'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Borradores</div>
                <div class="erp-alm-kpi-value text-warning" id="kpiVentasBorradores">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['borrador'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Confirmadas (mes)</div>
                <div class="erp-alm-kpi-value text-success" id="kpiVentasConfirmadas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total vendido (mes PEN)</div>
                <div class="erp-alm-kpi-value" id="kpiVentasMonto">S/ 0.00</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-alm-filters">
                <div class="input-group input-group-sm erp-alm-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="ventasSearch"
                        placeholder="Buscar por código, comprobante, cliente u observaciones..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm" id="ventasFilterCliente" aria-label="Filtrar por cliente"></select>

                <select class="form-select form-select-sm w-auto" id="ventasFilterEstado" aria-label="Estado">
                    <option value="">Todos los estados</option>
                    <option value="BORRADOR">Borradores</option>
                    <option value="CONFIRMADO">Confirmadas</option>
                    <option value="ANULADO">Anuladas</option>
                </select>

                <input type="date" class="form-control form-control-sm w-auto" id="ventasFilterDesde" aria-label="Fecha desde" title="Desde">
                <input type="date" class="form-control form-control-sm w-auto" id="ventasFilterHasta" aria-label="Fecha hasta" title="Hasta">

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosVentas">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="ventasPerPage" class="mb-0">Mostrar</label>
                <select id="ventasPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="ventasTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="ventasTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Emisión</th>
                        <th>Cliente</th>
                        <th>Comprobante</th>
                        <th>Almacén / Kardex</th>
                        <th class="text-center">Ítems</th>
                        <th class="text-end">Total</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="ventasTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="ventasSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de ventas">
                <ul class="pagination pagination-sm mb-0" id="ventasPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_venta.php'; ?>
<?php require __DIR__ . '/partials/_modal_venta_detalle.php'; ?>
<?php require __DIR__ . '/partials/_modal_confirmar_venta.php'; ?>
<?php require dirname(__DIR__) . '/components/_modal_adjuntos.php'; ?>

<div class="modal fade" id="modalVentaPrint" tabindex="-1" aria-labelledby="modalVentaPrintTitle" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2 mb-0" id="modalVentaPrintTitle">
                    <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalVentaPrintTitleText">Imprimir documento</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formVentaPrint" novalidate>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="vntPrintTipo" class="form-label small fw-semibold mb-1">Tipo de documento</label>
                        <select class="form-select form-select-sm" id="vntPrintTipo" name="tipo"></select>
                    </div>
                    <div class="mb-3">
                        <label for="vntPrintFormato" class="form-label small fw-semibold mb-1">Formato</label>
                        <select class="form-select form-select-sm" id="vntPrintFormato" name="formato">
                            <option value="a4">A4 / A5</option>
                            <option value="ticket">Ticket 80mm</option>
                        </select>
                    </div>
                    <div>
                        <label for="vntPrintCopias" class="form-label small fw-semibold mb-1">Cantidad de copias</label>
                        <input type="number" class="form-control form-control-sm erp-mono text-end" id="vntPrintCopias" name="copias" min="1" max="10" value="1" required>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center justify-content-center gap-1 flex-fill flex-sm-grow-0" id="btnPrintModalEjecutar">
                        <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Imprimir</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<iframe id="vntHiddenPrintFrame" title="Impresión directa" class="d-none" src="about:blank"></iframe>
