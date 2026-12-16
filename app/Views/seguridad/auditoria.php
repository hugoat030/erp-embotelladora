<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array{entidades: array<int, array<string, string>>, acciones: array<int, array<string, string>>, usuarios: array<int, array<string, mixed>>} $opcionesFiltros */
$opcionesFiltros = isset($opcionesFiltros) && is_array($opcionesFiltros)
    ? $opcionesFiltros
    : ['entidades' => [], 'acciones' => [], 'usuarios' => []];
$fechaDesdeDefecto = (string) ($fechaDesdeDefecto ?? '');
$fechaHastaDefecto = (string) ($fechaHastaDefecto ?? '');

/** @var callable(string): bool $tienePermiso */
$puedeExportar = isset($tienePermiso) ? (bool) $tienePermiso('seguridad.auditoria.exportar') : false;
?>

<div id="erpAuditoriaApp">
    <div class="erp-seg-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex flex-wrap align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['auditoria'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                <span>Auditoría Forense (Bitácora)</span>
                <span class="badge erp-badge-info fw-medium">Solo lectura · Inmutable</span>
            </h1>
            <p class="small text-secondary mb-0">
                Registro cronológico e inalterable de accesos, cambios de permisos, restablecimientos de clave y operaciones críticas del ERP.
            </p>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-2" id="btnRecargarAuditoria">
                <i class="<?= htmlspecialchars($icons['recargar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <span>Actualizar</span>
            </button>

            <?php if ($puedeExportar): ?>
                <a
                    href="<?= htmlspecialchars(BASE_URL . '/seguridad/auditoria/exportar', ENT_QUOTES, 'UTF-8') ?>"
                    class="btn btn-primary btn-sm d-inline-flex align-items-center gap-2"
                    id="btnExportarAuditoria"
                >
                    <i class="<?= htmlspecialchars($icons['exportar_excel'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Exportar CSV</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Indicadores forenses rápidos -->
    <div class="erp-seg-kpi-grid">
        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Eventos registrados</div>
                <div class="erp-seg-kpi-value" id="kpiAuditTotal">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-primary" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['auditoria'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Eventos hoy</div>
                <div class="erp-seg-kpi-value" id="kpiAuditHoy">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-info" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['reloj'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Alertas acceso (7d)</div>
                <div class="erp-seg-kpi-value" id="kpiAuditAlertas">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-danger" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['advertencia'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>

        <div class="erp-seg-kpi">
            <div>
                <div class="erp-seg-kpi-label">Cambios críticos (7d)</div>
                <div class="erp-seg-kpi-value" id="kpiAuditCriticos">—</div>
            </div>
            <span class="erp-seg-kpi-icon is-warning" aria-hidden="true">
                <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
            </span>
        </div>
    </div>

    <!-- Tabla forense estándar -->
    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="erp-seg-filters">
                <div class="input-group input-group-sm erp-seg-search">
                    <span class="input-group-text bg-white text-secondary">
                        <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        class="form-control"
                        id="auditSearch"
                        placeholder="Buscar por usuario, IP, acción, ID o detalle..."
                        autocomplete="off"
                    >
                </div>

                <select class="form-select form-select-sm erp-seg-filter-select" id="auditFilterEntidad" aria-label="Filtrar por módulo o entidad">
                    <option value="">Todas las entidades</option>
                    <?php foreach ($opcionesFiltros['entidades'] as $ent): ?>
                        <option value="<?= htmlspecialchars((string) $ent['valor'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $ent['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-seg-filter-select" id="auditFilterAccion" aria-label="Filtrar por tipo de acción">
                    <option value="">Todas las acciones</option>
                    <?php foreach ($opcionesFiltros['acciones'] as $acc): ?>
                        <option value="<?= htmlspecialchars((string) $acc['valor'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) $acc['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="form-select form-select-sm erp-seg-filter-select" id="auditFilterUsuario" aria-label="Filtrar por usuario">
                    <option value="">Todos los usuarios</option>
                    <?php foreach ($opcionesFiltros['usuarios'] as $usr): ?>
                        <option value="<?= (int) $usr['id'] ?>">
                            <?= htmlspecialchars((string) $usr['nombre'] . ' (@' . (string) $usr['usuario'] . ')', ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="d-inline-flex align-items-center gap-1">
                    <input
                        type="date"
                        class="form-control form-control-sm erp-audit-date"
                        id="auditFechaDesde"
                        value="<?= htmlspecialchars($fechaDesdeDefecto, ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="Fecha desde"
                        title="Desde"
                    >
                    <span class="small text-muted">—</span>
                    <input
                        type="date"
                        class="form-control form-control-sm erp-audit-date"
                        id="auditFechaHasta"
                        value="<?= htmlspecialchars($fechaHastaDefecto, ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="Fecha hasta"
                        title="Hasta"
                    >
                </div>

                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" id="btnLimpiarFiltrosAudit">
                    <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Limpiar filtros</span>
                </button>
            </div>

            <div class="d-flex align-items-center gap-2 small text-secondary">
                <label for="auditPerPage" class="mb-0">Mostrar</label>
                <select id="auditPerPage" class="form-select form-select-sm w-auto">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <div class="erp-table-state d-none" id="auditTableState" role="status" aria-live="polite"></div>

        <div class="table-responsive" id="auditTableWrapper">
            <table class="table table-hover align-middle erp-table">
                <thead>
                    <tr>
                        <th>Fecha y hora</th>
                        <th>Usuario / Origen</th>
                        <th>Acción</th>
                        <th>Entidad / Registro</th>
                        <th>Resumen</th>
                        <th class="text-end">Detalle</th>
                    </tr>
                </thead>
                <tbody id="auditTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div id="auditSummary">Mostrando 0 de 0 registros</div>
            <nav aria-label="Paginación de auditoría">
                <ul class="pagination pagination-sm mb-0" id="auditPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/_modal_detalle_auditoria.php'; ?>
