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
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.editar') : false;
$puedeConfirmar = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.confirmar') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.anular') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.eliminar') : false;
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.exportar') : false;
$puedeVerReportes = isset($tienePermiso) ? (bool) $tienePermiso('almacen.reportes.ver') : false;
$puedeCompletarComp = isset($tienePermiso) ? (bool) $tienePermiso('compras.ordenes.completar_comprobante') : false;
$puedeAdjuntosVer = isset($tienePermiso) ? (bool) $tienePermiso('adjuntos.documentos.ver') : false;
$puedePagoRapido = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.pagos.rapido') : false;
$puedePagarCxp = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cxp.pagar') : false;

$permisosUi = [
    'crear'                 => $puedeCrear,
    'editar'                => $puedeEditar,
    'confirmar'             => $puedeConfirmar,
    'anular'                => $puedeAnular,
    'eliminar'              => $puedeEliminar,
    'exportar'              => $puedeExportar,
    'completar_comprobante' => $puedeCompletarComp,
    'adjuntos_ver'          => $puedeAdjuntosVer,
    'pago_rapido'           => $puedePagoRapido,
    'cxp_pagar'             => $puedePagarCxp,
];
?>

<div
    id="erpComprasApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['compras'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Compras a Proveedores
            </h1>
            <p class="small text-secondary mb-0">
                Registra compras en borrador, confirma el ingreso automático al Kardex y emite comprobantes PDF o reportes Excel.
            </p>
        </div>

        <div class="erp-alm-header-actions flex-shrink-0">
            <?php if ($puedeVerReportes): ?>
                <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/reportes', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-1">
                    <i class="<?= htmlspecialchars($icons['reportes'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Reportes</span>
                </a>
            <?php endif; ?>
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaCompra">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva compra</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total documentos</div>
                <div class="erp-alm-kpi-value" id="kpiComprasTotal">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['compras'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Borradores</div>
                <div class="erp-alm-kpi-value text-warning" id="kpiComprasBorradores">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['borrador'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Confirmadas (mes)</div>
                <div class="erp-alm-kpi-value text-success" id="kpiComprasConfirmadas">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['confirmar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Total comprado (mes PEN)</div>
                <div class="erp-alm-kpi-value" id="kpiComprasMonto">S/ 0.00</div>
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
                        id="comprasSearch"
                        placeholder="Buscar por código, comprobante o proveedor..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm" id="comprasFilterProveedor" aria-label="Filtrar por proveedor"></select>

                <select class="form-select form-select-sm w-auto" id="comprasFilterTipo" aria-label="Tipo">
                    <option value="">Todos los tipos</option>
                    <option value="MERCADERIA">Mercadería</option>
                    <option value="GASTO_SERVICIO">Gasto / Servicio</option>
                </select>

                <select class="form-select form-select-sm w-auto" id="comprasFilterEstado" aria-label="Estado">
                    <option value="">Todos los estados</option>
                    <option value="BORRADOR">Borradores</option>
                    <option value="CONFIRMADO">Confirmadas</option>
                    <option value="ANULADO">Anuladas</option>
                </select>

                <input type="date" class="form-control form-control-sm w-auto" id="comprasFilterDesde" aria-label="Fecha desde" title="Desde">
                <input type="date" class="form-control form-control-sm w-auto" id="comprasFilterHasta" aria-label="Fecha hasta" title="Hasta">

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosCompras">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="comprasPerPage" class="mb-0">Mostrar</label>
                <select id="comprasPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="comprasTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="comprasTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Emisión</th>
                        <th>Proveedor</th>
                        <th>Comprobante</th>
                        <th>Almacén / Kardex</th>
                        <th class="text-end">Total</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="comprasTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="comprasSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de compras">
                <ul class="pagination pagination-sm mb-0" id="comprasPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_compra.php'; ?>
<?php require __DIR__ . '/partials/_modal_compra_detalle.php'; ?>
<?php require __DIR__ . '/partials/_modal_confirmar_compra.php'; ?>
<?php require __DIR__ . '/partials/_modal_completar_comprobante.php'; ?>
<?php require dirname(__DIR__) . '/components/_modal_adjuntos.php'; ?>

<div class="modal fade" id="modalCompraPrint" tabindex="-1" aria-labelledby="modalCompraPrintTitle" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2 mb-0" id="modalCompraPrintTitle">
                    <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalCompraPrintTitleText">Imprimir compra</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formCompraPrint" novalidate>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="cmpPrintFormato" class="form-label small fw-semibold mb-1">Formato</label>
                        <select class="form-select form-select-sm" id="cmpPrintFormato" name="formato">
                            <option value="a4">A4 / A5</option>
                            <option value="ticket">Ticket 80mm</option>
                        </select>
                    </div>
                    <div>
                        <label for="cmpPrintCopias" class="form-label small fw-semibold mb-1">Cantidad de copias</label>
                        <input type="number" class="form-control form-control-sm erp-mono text-end" id="cmpPrintCopias" name="copias" min="1" max="10" value="1" required>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center justify-content-center gap-1 flex-fill flex-sm-grow-0" id="btnCmpPrintEjecutar">
                        <i class="<?= htmlspecialchars($icons['imprimir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Imprimir</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<iframe id="cmpHiddenPrintFrame" title="Impresión directa" class="d-none" src="about:blank"></iframe>
