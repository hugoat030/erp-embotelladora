<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalCategorias" tabindex="-1" aria-labelledby="modalCategoriasTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalCategoriasTitle">
                    <i class="<?= htmlspecialchars($icons['categorias'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Categorías / Familias de Ítems</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <form id="formCategoria" class="erp-alm-section-box mb-3" novalidate>
                    <input type="hidden" id="cat_id" name="id" value="">
                    <div class="erp-alm-section-title" id="catFormTitle">Nueva categoría</div>
                    <div class="row g-2 align-items-start">
                        <div class="col-12 col-sm-3">
                            <input type="text" class="form-control form-control-sm erp-mono text-uppercase" id="cat_codigo" name="codigo" maxlength="30" placeholder="Código (ej. PREF)" required>
                            <div class="invalid-feedback" data-error-for="codigo"></div>
                        </div>
                        <div class="col-12 col-sm-4">
                            <input type="text" class="form-control form-control-sm text-uppercase" id="cat_nombre" name="nombre" maxlength="100" placeholder="Nombre de categoría" required>
                            <div class="invalid-feedback" data-error-for="nombre"></div>
                        </div>
                        <div class="col-12 col-sm-5 d-flex gap-1">
                            <input type="text" class="form-control form-control-sm" id="cat_descripcion" name="descripcion" maxlength="255" placeholder="Descripción breve (opcional)">
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap" id="btnGuardarCategoria">
                                <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btnCancelarEditCat" title="Cancelar edición">
                                <i class="<?= htmlspecialchars($icons['cancelar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle erp-table mb-0">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre / Descripción</th>
                                <th class="text-center">Ítems</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="categoriasTableBody">
                            <tr>
                                <td colspan="4" class="text-center small text-secondary py-3">Cargando categorías...</td>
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
