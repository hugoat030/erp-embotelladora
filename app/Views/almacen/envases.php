<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, array{etiqueta: string, badge: string}> $eventosMeta */
$eventosMeta = isset($eventosMeta) && is_array($eventosMeta) ? $eventosMeta : [];

/** @var callable(string): bool $tienePermiso */
$puedeRegistrar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.envases.crear') : false;
$puedeEditarEstado = isset($tienePermiso) ? (bool) $tienePermiso('almacen.envases.editar') : false;
$puedeOperarEnvases = $puedeRegistrar || $puedeEditarEstado;
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('almacen.reportes.exportar') : false;
?>

<div id="erpEnvasesApp">
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Control de Envases Retornables
            </h1>
            <p class="small text-secondary mb-0">
                Trazabilidad de bidones llenos, vacíos disponibles, por lavar, dañados y cuenta corriente en poder de clientes y distribuidores.
            </p>
        </div>

        <div class="erp-alm-header-actions">
            <?php if ($puedeExportar): ?>
                <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/almacen/reportes/envases/excel', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-success d-inline-flex align-items-center gap-1">
                    <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Excel</span>
                </a>
                <a href="<?= htmlspecialchars((defined('BASE_URL') ? (string) BASE_URL : '') . '/almacen/reportes/envases/pdf', ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-outline-danger d-inline-flex align-items-center gap-1">
                    <i class="<?= htmlspecialchars($icons['exportar_pdf'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>PDF</span>
                </a>
            <?php endif; ?>
            <?php if ($puedeOperarEnvases): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoEventoEnvase">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Registrar operación</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="erp-alm-kpi-grid">
        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Llenos en planta</div>
                <div class="erp-alm-kpi-value text-success" id="kpiEnvLlenos">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-success" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['envase_lleno'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Vacíos disponibles</div>
                <div class="erp-alm-kpi-value text-info" id="kpiEnvVaciosDisp">—</div>
                <div class="erp-alm-kpi-sub" id="kpiEnvPorLavar">0 por lavar</div>
            </div>
            <span class="erp-alm-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['envase_vacio'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">En poder de terceros</div>
                <div class="erp-alm-kpi-value text-primary" id="kpiEnvTerceros">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['terceros'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-alm-kpi">
            <div>
                <div class="erp-alm-kpi-label">Dañados / Merma</div>
                <div class="erp-alm-kpi-value text-danger" id="kpiEnvDanados">—</div>
            </div>
            <span class="erp-alm-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['envase_danado'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <ul class="nav nav-tabs erp-alm-nav-tabs mb-0" id="envasesTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-env-almacen" data-bs-toggle="tab" data-bs-target="#pane-env-almacen" type="button" role="tab">
                Saldos en Almacén
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-env-terceros" data-bs-toggle="tab" data-bs-target="#pane-env-terceros" type="button" role="tab">
                En Poder de Terceros
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-env-historial" data-bs-toggle="tab" data-bs-target="#pane-env-historial" type="button" role="tab">
                Historial de Operaciones
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- PESTAÑA 1: SALDOS EN ALMACÉN -->
        <div class="tab-pane fade show active" id="pane-env-almacen" role="tabpanel">
            <div class="erp-table-card rounded-top-0 border-top-0">
                <div class="erp-table-toolbar">
                    <div class="erp-alm-filters">
                        <div class="input-group input-group-sm erp-alm-search">
                            <span class="input-group-text bg-white text-secondary">
                                <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </span>
                            <input type="search" class="form-control" id="envAlmSearch" placeholder="Buscar envase o almacén..." autocomplete="off">
                        </div>

                        <select class="form-select form-select-sm erp-alm-filter-select" id="envAlmFilterAlmacen" aria-label="Almacén">
                            <option value="">Todos los almacenes</option>
                            <?php foreach ($almacenesPermitidos as $alm): ?>
                                <option value="<?= (int) $alm['id'] ?>">
                                    <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarEnvAlm">
                            <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Limpiar</span>
                        </button>
                    </div>
                </div>

                <div class="erp-table-state d-none" id="envAlmState" role="status" aria-live="polite"></div>

                <div class="table-responsive" id="envAlmWrapper">
                    <table class="table table-hover align-middle erp-table">
                        <thead>
                            <tr>
                                <th>Almacén</th>
                                <th>Envase (SKU / Nombre)</th>
                                <th class="text-end">Llenos</th>
                                <th class="text-end">Vacíos disp.</th>
                                <th class="text-end">Por lavar</th>
                                <th class="text-end">Dañados</th>
                                <th class="text-end">Total físico</th>
                            </tr>
                        </thead>
                        <tbody id="envAlmBody"></tbody>
                    </table>
                </div>

                <div class="erp-table-footer">
                    <div id="envAlmSummary">Mostrando 0 de 0 registros</div>
                    <nav><ul class="pagination pagination-sm mb-0" id="envAlmPagination"></ul></nav>
                </div>
            </div>
        </div>

        <!-- PESTAÑA 2: EN PODER DE TERCEROS -->
        <div class="tab-pane fade" id="pane-env-terceros" role="tabpanel">
            <div class="erp-table-card rounded-top-0 border-top-0">
                <div class="erp-table-toolbar">
                    <div class="erp-alm-filters">
                        <div class="input-group input-group-sm erp-alm-search">
                            <span class="input-group-text bg-white text-secondary">
                                <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </span>
                            <input type="search" class="form-control" id="envTerSearch" placeholder="Buscar cliente, distribuidor, DNI/RUC o envase..." autocomplete="off">
                        </div>

                        <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarEnvTer">
                            <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Limpiar</span>
                        </button>
                    </div>
                </div>

                <div class="erp-table-state d-none" id="envTerState" role="status" aria-live="polite"></div>

                <div class="table-responsive" id="envTerWrapper">
                    <table class="table table-hover align-middle erp-table">
                        <thead>
                            <tr>
                                <th>Cliente / Distribuidor</th>
                                <th>Teléfono</th>
                                <th>Envase</th>
                                <th class="text-end">Pendiente de retorno</th>
                                <th>Último movimiento</th>
                            </tr>
                        </thead>
                        <tbody id="envTerBody"></tbody>
                    </table>
                </div>

                <div class="erp-table-footer">
                    <div id="envTerSummary">Mostrando 0 de 0 registros</div>
                    <nav><ul class="pagination pagination-sm mb-0" id="envTerPagination"></ul></nav>
                </div>
            </div>
        </div>

        <!-- PESTAÑA 3: HISTORIAL -->
        <div class="tab-pane fade" id="pane-env-historial" role="tabpanel">
            <div class="erp-table-card rounded-top-0 border-top-0">
                <div class="erp-table-toolbar">
                    <div class="erp-alm-filters">
                        <div class="input-group input-group-sm erp-alm-search">
                            <span class="input-group-text bg-white text-secondary">
                                <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </span>
                            <input type="search" class="form-control" id="envMovSearch" placeholder="Buscar por envase, tercero o motivo..." autocomplete="off">
                        </div>

                        <select class="form-select form-select-sm erp-alm-filter-select" id="envMovFilterTipo" aria-label="Evento">
                            <option value="">Todas las operaciones</option>
                            <?php foreach ($eventosMeta as $clave => $meta): ?>
                                <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarEnvMov">
                            <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Limpiar</span>
                        </button>
                    </div>
                </div>

                <div class="erp-table-state d-none" id="envMovState" role="status" aria-live="polite"></div>

                <div class="table-responsive" id="envMovWrapper">
                    <table class="table table-hover align-middle erp-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Operación</th>
                                <th>Almacén</th>
                                <th>Envase</th>
                                <th>Transición</th>
                                <th class="text-end">Cantidad</th>
                                <th>Tercero / Motivo</th>
                            </tr>
                        </thead>
                        <tbody id="envMovBody"></tbody>
                    </table>
                </div>

                <div class="erp-table-footer">
                    <div id="envMovSummary">Mostrando 0 de 0 registros</div>
                    <nav><ul class="pagination pagination-sm mb-0" id="envMovPagination"></ul></nav>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_envase_evento.php'; ?>
