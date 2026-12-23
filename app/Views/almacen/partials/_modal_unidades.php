<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, string> $sunatSugeridos */
$sunatSugeridos = isset($sunatSugeridos) && is_array($sunatSugeridos) ? $sunatSugeridos : [];
$puedeUndCrear = isset($puedeUndCrear) ? (bool) $puedeUndCrear : false;
$puedeUndEditar = isset($puedeUndEditar) ? (bool) $puedeUndEditar : false;
?>
<div class="modal fade" id="modalUnidades" tabindex="-1" aria-labelledby="modalUnidadesTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalUnidadesTitle">
                    <i class="<?= htmlspecialchars($icons['unidades'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Unidades de Medida</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <?php if ($puedeUndCrear || $puedeUndEditar): ?>
                    <form id="formUnidadModal" class="erp-alm-section-box mb-3<?= !$puedeUndCrear ? ' d-none' : '' ?>" novalidate>
                        <input type="hidden" id="und_id" name="id" value="">
                        <div class="erp-alm-section-title" id="undFormTitle">Nueva unidad de medida</div>
                        <div class="row g-2 align-items-start">
                            <div class="col-6 col-md-2">
                                <input
                                    type="text"
                                    class="form-control form-control-sm erp-mono text-uppercase"
                                    id="und_codigo"
                                    name="codigo"
                                    maxlength="20"
                                    placeholder="Código *"
                                    required
                                >
                                <div class="invalid-feedback" data-error-for="codigo"></div>
                            </div>
                            <div class="col-6 col-md-2">
                                <input
                                    type="text"
                                    class="form-control form-control-sm erp-mono text-uppercase"
                                    id="und_codigo_sunat"
                                    name="codigo_sunat"
                                    maxlength="10"
                                    list="sunatUnidadesModalDatalist"
                                    placeholder="SUNAT *"
                                    value="NIU"
                                    required
                                >
                                <datalist id="sunatUnidadesModalDatalist">
                                    <?php foreach ($sunatSugeridos as $cod => $desc): ?>
                                        <option value="<?= htmlspecialchars($cod, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <div class="invalid-feedback" data-error-for="codigo_sunat"></div>
                            </div>
                            <div class="col-12 col-md-4">
                                <input
                                    type="text"
                                    class="form-control form-control-sm text-uppercase"
                                    id="und_nombre"
                                    name="nombre"
                                    maxlength="80"
                                    placeholder="Nombre (ej. Caja) *"
                                    required
                                >
                                <div class="invalid-feedback" data-error-for="nombre"></div>
                            </div>
                            <div class="col-7 col-md-2">
                                <input
                                    type="text"
                                    class="form-control form-control-sm erp-mono text-uppercase"
                                    id="und_abreviatura"
                                    name="abreviatura"
                                    maxlength="15"
                                    placeholder="Abrev. *"
                                    required
                                >
                                <div class="invalid-feedback" data-error-for="abreviatura"></div>
                            </div>
                            <div class="col-5 col-md-2 d-flex justify-content-end gap-1">
                                <button type="submit" class="btn btn-sm btn-primary text-nowrap" id="btnGuardarUnidadModal" title="Guardar unidad">
                                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btnCancelarEditUnd" title="Cancelar edición">
                                    <i class="<?= htmlspecialchars($icons['cancelar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="und_permite_decimales" name="permite_decimales" value="1">
                                <label class="form-check-label small text-secondary" for="und_permite_decimales">
                                    Permite decimales (kg, litros, etc.)
                                </label>
                            </div>
                            <div class="small text-muted" id="undCodigoHelp">Editable solo sin referencias ni marca de sistema.</div>
                        </div>
                    </form>
                <?php endif; ?>

                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="input-group input-group-sm flex-grow-1" style="min-width: 200px;">
                        <span class="input-group-text bg-white text-secondary">
                            <i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        </span>
                        <input
                            type="search"
                            class="form-control"
                            id="undModalSearch"
                            placeholder="Buscar por código, SUNAT, nombre o abreviatura..."
                            autocomplete="off"
                        >
                    </div>
                    <select class="form-select form-select-sm w-auto" id="undModalFilterEstado" aria-label="Filtrar estado de unidades">
                        <option value="">Todos los estados</option>
                        <option value="ACTIVO">Activas</option>
                        <option value="INACTIVO">Inactivas</option>
                    </select>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle erp-table mb-0">
                        <thead>
                            <tr>
                                <th>Código / SUNAT</th>
                                <th>Nombre / Abrev.</th>
                                <th class="text-center">Dec.</th>
                                <th class="text-center">Refs.</th>
                                <th class="text-center">Estado</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="unidadesModalTableBody">
                            <tr>
                                <td colspan="6" class="text-center small text-secondary py-3">Cargando unidades...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
