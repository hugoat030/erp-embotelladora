<?php
declare(strict_types=1);

/** @var string $pageTitle */
/** @var array<int, array<string, mixed>> $almacenes */
/** @var array<int, array<string, mixed>> $clientes */
/** @var array<int, array<string, mixed>> $items */
/** @var array<string, string> $tiposComp */
/** @var array<string, string> $modosIgv */
/** @var string $csrfToken */
/** @var array<string, bool> $permisos */

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<div class="container-fluid py-3" id="ventasApp" data-csrf="<?= $esc($csrfToken) ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h4 mb-0"><?= $esc($pageTitle) ?></h1>
            <small class="text-muted">Borrador → Confirmado (salida en Kardex) → Anulado · Base PEN con snapshot USD</small>
        </div>
        <?php if (!empty($permisos['crear'])): ?>
            <button type="button" class="btn btn-primary" id="btnNuevaVenta">
                Nueva venta
            </button>
        <?php endif; ?>
    </div>

    <div class="row g-2 mb-3" id="ventasKpis">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="small text-muted">Documentos</div>
                    <div class="h5 mb-0" id="kpiTotalDocs">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="small text-muted">Borradores</div>
                    <div class="h5 mb-0" id="kpiBorradores">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="small text-muted">Confirmadas (mes)</div>
                    <div class="h5 mb-0" id="kpiConfirmadasMes">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="small text-muted">Monto mes (S/)</div>
                    <div class="h5 mb-0" id="kpiMontoMes">0.00</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-4">
                    <input type="text" class="form-control" id="filtroQ" placeholder="Buscar por código, comprobante o cliente...">
                </div>
                <div class="col-md-2">
                    <select class="form-select" id="filtroEstado">
                        <option value="">Todos los estados</option>
                        <option value="BORRADOR">Borrador</option>
                        <option value="CONFIRMADO">Confirmado</option>
                        <option value="ANULADO">Anulado</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="date" class="form-control" id="filtroDesde">
                </div>
                <div class="col-md-2">
                    <input type="date" class="form-control" id="filtroHasta">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary" id="btnFiltrar">Buscar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="tablaVentas">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Comprobante</th>
                        <th>Almacén</th>
                        <th>Moneda</th>
                        <th class="text-end">Total</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Cargando ventas...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal simple para crear/editar borrador -->
<div class="modal fade" id="modalVenta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="formVenta">
            <div class="modal-header">
                <h5 class="modal-title" id="modalVentaTitulo">Nueva venta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id" id="ventaId">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                            <label class="form-label">Cliente</label>
                            <input type="text" class="form-control form-control-sm mb-1" id="buscarClienteVenta" placeholder="Escribir nombre o RUC/DNI para filtrar...">
                            <select class="form-select" name="tercero_id" id="ventaCliente" required>
                                <option value="">Selecciona un cliente...</option>
                                <?php foreach ($clientes as $cli): ?>
                                    <?php
                                    $doc = trim((string) ($cli['numero_documento'] ?? $cli['documento'] ?? ''));
                                    $nombre = (string) ($cli['nombre_completo'] ?? $cli['razon_social'] ?? $cli['nombre'] ?? '');
                                    $etiqueta = $doc !== '' ? "{$doc} - {$nombre}" : $nombre;
                                    ?>
                                    <option value="<?= (int) $cli['id'] ?>">
                                        <?= $esc($etiqueta) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <div class="col-md-6">
                        <label class="form-label">Almacén origen</label>
                        <select class="form-select" name="almacen_origen_id" id="ventaAlmacen">
                            <option value="">Solo servicios / Sin almacén</option>
                            <?php foreach ($almacenes as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>">
                                    <?= $esc((string) ($alm['codigo'] ?? '') . ' - ' . (string) ($alm['nombre'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Comprobante</label>
                        <select class="form-select" name="tipo_comprobante" id="ventaTipoComp">
                            <?php foreach ($tiposComp as $k => $lbl): ?>
                                <option value="<?= $esc($k) ?>"><?= $esc($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Fecha emisión</label>
                        <input type="date" class="form-control" name="fecha_emision" id="ventaFecha" value="<?= $esc(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Moneda</label>
                        <select class="form-select" name="moneda" id="ventaMoneda">
                            <option value="PEN">PEN</option>
                            <option value="USD">USD</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">T.C. snapshot (si USD)</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control" name="tipo_cambio_snapshot" id="ventaTc" value="1.0000">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Condición pago</label>
                        <select class="form-select" name="condicion_pago" id="ventaCondicion">
                            <option value="CONTADO">Contado</option>
                            <option value="CREDITO">Crédito</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Modo IGV</label>
                        <select class="form-select" name="modo_igv" id="ventaModoIgv">
                            <?php foreach ($modosIgv as $k => $lbl): ?>
                                <option value="<?= $esc($k) ?>"><?= $esc($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Serie - Número</label>
                        <div class="input-group">
                            <input type="text" class="form-control" name="serie_comprobante" id="ventaSerie" placeholder="NV01">
                            <input type="text" class="form-control" name="numero_comprobante" id="ventaNumero" placeholder="000001">
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>Detalle de ítems</strong>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnAgregarLinea">+ Agregar ítem</button>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle" id="tablaLineasVenta">
                        <thead>
                            <tr>
                                <th>Ítem</th>
                                <th style="width: 110px;">Cant.</th>
                                <th style="width: 130px;">P. Unit.</th>
                                <th style="width: 130px;">Lote</th>
                                <th style="width: 50px;"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div>
                    <label class="form-label">Observaciones</label>
                    <textarea class="form-control" name="observaciones" id="ventaObs" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="btnGuardarVenta">Guardar borrador</button>
            </div>
        </form>
    </div>
</div>

<script>
window.VENTAS_CATALOGO_ITEMS = <?= json_encode($items, JSON_UNESCAPED_UNICODE) ?>;
window.VENTAS_PERMISOS = <?= json_encode($permisos, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="/assets/js/ventas/ventas.js" defer></script>