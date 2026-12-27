<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
?>
<div class="modal fade" id="modalPermisosCargo" tabindex="-1" aria-labelledby="modalPermisosCargoTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalPermisosCargoTitle">
                        <i class="<?= htmlspecialchars($icons['permisos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        <span>Matriz de permisos — <span id="permisosCargoNombre">Cargo</span></span>
                    </h2>
                    <div class="small text-secondary" id="permisosCargoSubtitulo">
                        Los permisos "Ver módulo" controlan qué enlaces aparecen en el menú lateral (Sidebar).
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="permisos_cargo_id" value="">

                <div class="alert alert-info py-2 px-3 small d-none mb-3" id="permisosSistemaAviso" role="note">
                    <i class="<?= htmlspecialchars($icons['seguridad'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Este es el cargo principal de sistema: los permisos críticos de administración están bloqueados para evitar pérdida accidental de acceso.
                </div>

                <div class="erp-perm-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge erp-badge-info erp-mono" id="permisosContadorBadge">0 / 0 seleccionados</span>
                        <span class="small text-secondary">Al marcar una acción operativa se habilita automáticamente "Ver módulo".</span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-1" id="permisosQuickActions">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnPermisosMarcarTodos">
                            Seleccionar todo
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnPermisosSoloLectura">
                            Solo lectura (Ver)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnPermisosLimpiar">
                            Limpiar
                        </button>
                    </div>
                </div>

                <div id="permisosMatrizContainer"></div>
            </div>

            <div class="modal-footer justify-content-between">
                <div class="small text-secondary">
                    <i class="<?= htmlspecialchars($icons['info'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                    Los cambios se propagan en tiempo real a las sesiones activas de este cargo.
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarPermisosCargo">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar permisos</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
