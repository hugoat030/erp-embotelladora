<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<string, mixed> $config */
$config = isset($config) && is_array($config) ? $config : [];
/** @var array<string, string> $flashErrors */
$flashErrors = isset($flashErrors) && is_array($flashErrors) ? $flashErrors : [];

$csrfToken = (string) ($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$flashSuccess = $flashSuccess ?? null;
$flashError = $flashError ?? null;

$logoUrl = is_string($config['logo_url'] ?? null) && $config['logo_url'] !== '' ? $config['logo_url'] : null;
$brandingLogoUrl = is_string($config['branding_logo_url'] ?? null) && $config['branding_logo_url'] !== '' ? $config['branding_logo_url'] : null;
$empresaLogoUrl = is_string($config['empresa_logo_url'] ?? null) && $config['empresa_logo_url'] !== '' ? $config['empresa_logo_url'] : null;
$tieneLogoOverride = !empty($config['tiene_logo_override']) && $brandingLogoUrl !== null;
$loginBgUrl = is_string($config['login_bg_url'] ?? null) && $config['login_bg_url'] !== '' ? $config['login_bg_url'] : null;
$faviconUrl = !empty($config['tiene_favicon_propio']) && is_string($config['favicon_url'] ?? null) ? $config['favicon_url'] : null;
$tieneFondoSubido = !empty($config['tiene_fondo_subido']);
?>

<?php if (!empty($flashSuccess)): ?>
    <div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="status">
        <i class="<?= htmlspecialchars($icons['exito'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0" aria-hidden="true"></i>
        <span><?= htmlspecialchars((string) $flashSuccess, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="<?= htmlspecialchars($icons['error'] ?? '', ENT_QUOTES, 'UTF-8') ?> flex-shrink-0" aria-hidden="true"></i>
        <span><?= htmlspecialchars((string) $flashError, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<form
    id="erpBrandingForm"
    method="POST"
    action="<?= htmlspecialchars(BASE_URL . '/configuracion/branding', ENT_QUOTES, 'UTF-8') ?>"
    enctype="multipart/form-data"
    novalidate
>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" id="quitar_logo" name="quitar_logo" value="0">
    <input type="hidden" id="quitar_fondo" name="quitar_fondo" value="0">
    <input type="hidden" id="quitar_favicon" name="quitar_favicon" value="0">

    <div class="row g-4">
        <!-- Columna izquierda: Formulario -->
        <div class="col-12 col-xl-7">
            <!-- 1. Identidad de la empresa -->
            <div class="erp-card p-4 mb-4">
                <div class="mb-3 pb-2 border-bottom">
                    <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="<?= htmlspecialchars($icons['empresas'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        Identidad de la Empresa
                    </h2>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                            <label class="form-label small fw-semibold mb-0">Nombre comercial / del sistema</label>
                            <a href="<?= htmlspecialchars(BASE_URL . '/configuracion/empresas', ENT_QUOTES, 'UTF-8') ?>" class="small text-decoration-none d-inline-flex align-items-center gap-1">
                                <i class="<?= htmlspecialchars($icons['editar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Editar en Empresas</span>
                            </a>
                        </div>
                        <input
                            type="text"
                            class="form-control bg-light text-uppercase"
                            id="nombre_comercial"
                            value="<?= htmlspecialchars((string) ($config['nombre_comercial'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-nombre-comercial="<?= htmlspecialchars((string) ($config['nombre_comercial'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            readonly
                            aria-readonly="true"
                        >
                        <div class="form-text small">Se obtiene automáticamente de la empresa principal registrada en Configuración → Empresas.</div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="subtitulo_login" class="form-label small fw-semibold">Subtítulo del Login</label>
                        <input
                            type="text"
                            class="form-control<?= isset($flashErrors['subtitulo_login']) ? ' is-invalid' : '' ?>"
                            id="subtitulo_login"
                            name="subtitulo_login"
                            value="<?= htmlspecialchars((string) ($config['subtitulo_login'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="180"
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="pie_login" class="form-label small fw-semibold">Pie de página del Login</label>
                        <input
                            type="text"
                            class="form-control<?= isset($flashErrors['pie_login']) ? ' is-invalid' : '' ?>"
                            id="pie_login"
                            name="pie_login"
                            value="<?= htmlspecialchars((string) ($config['pie_login'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="200"
                        >
                    </div>
                </div>
            </div>

            <!-- 2. Imágenes (Logo, Fondo Login, Favicon) -->
            <div class="erp-card p-4 mb-4">
                <div class="mb-3 pb-2 border-bottom">
                    <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="<?= htmlspecialchars($icons['branding'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        Imágenes de Marca
                    </h2>
                </div>

                <div class="row g-3">
                    <!-- Logo (override opcional del logo de la empresa principal) -->
                    <div class="col-12 col-md-4">
                        <div
                            class="erp-upload-box h-100"
                            data-upload-group="logo"
                            data-initial-url="<?= htmlspecialchars($brandingLogoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-fallback-url="<?= htmlspecialchars($empresaLogoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >
                            <div class="small fw-semibold">Logo alternativo (opcional)</div>
                            <div class="erp-upload-thumb-wrap">
                                <img id="thumbLogoImg" src="<?= htmlspecialchars($brandingLogoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>" alt="" class="erp-upload-thumb-img<?= $brandingLogoUrl === null ? ' d-none' : '' ?>">
                                <span id="thumbLogoEmpty" class="erp-upload-empty<?= $brandingLogoUrl !== null ? ' d-none' : '' ?>">
                                    <?= $empresaLogoUrl !== null ? 'Usa el logo de Empresa' : 'Sin logo' ?>
                                </span>
                            </div>
                            <input type="file" class="d-none<?= isset($flashErrors['logo']) ? ' is-invalid' : '' ?>" id="inputLogo" name="logo" accept="image/png,image/jpeg,image/webp">
                            <label for="inputLogo" class="btn btn-outline-primary btn-sm w-100">
                                <i class="<?= htmlspecialchars($icons['subir'] ?? 'bi bi-upload', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Seleccionar imagen</span>
                            </label>
                            <div class="small text-muted">Si está vacío, usa el logo de la empresa principal.</div>
                            <?php if (isset($flashErrors['logo'])): ?>
                                <div class="small text-danger"><?= htmlspecialchars($flashErrors['logo'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm mt-auto<?= !$tieneLogoOverride ? ' d-none' : '' ?>"
                                id="btnQuitarLogo"
                            >
                                <i class="<?= htmlspecialchars($icons['eliminar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Quitar override</span>
                            </button>
                        </div>
                    </div>

                    <!-- Fondo Login -->
                    <div class="col-12 col-md-4">
                        <div class="erp-upload-box h-100" data-upload-group="fondo" data-initial-url="<?= htmlspecialchars($loginBgUrl ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <div class="small fw-semibold">Foto de fondo Login</div>
                            <div class="erp-upload-thumb-wrap is-bg-preview">
                                <img id="thumbFondoImg" src="<?= htmlspecialchars($loginBgUrl ?? '', ENT_QUOTES, 'UTF-8') ?>" alt="Fondo actual" class="erp-upload-thumb-img<?= $loginBgUrl === null ? ' d-none' : '' ?>">
                                <span id="thumbFondoEmpty" class="erp-upload-empty text-white<?= $loginBgUrl !== null ? ' d-none' : '' ?>">Degradado base</span>
                            </div>
                            <input type="file" class="d-none<?= isset($flashErrors['login_bg']) ? ' is-invalid' : '' ?>" id="inputFondo" name="login_bg" accept="image/jpeg,image/png,image/webp">
                            <label for="inputFondo" class="btn btn-outline-primary btn-sm w-100">
                                <i class="<?= htmlspecialchars($icons['subir'] ?? 'bi bi-upload', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Seleccionar imagen</span>
                            </label>
                            <div class="small text-muted">JPG, PNG o WEBP (máx. 4 MB)</div>
                            <?php if (isset($flashErrors['login_bg'])): ?>
                                <div class="small text-danger"><?= htmlspecialchars($flashErrors['login_bg'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm mt-auto<?= !$tieneFondoSubido ? ' d-none' : '' ?>"
                                id="btnQuitarFondo"
                            >
                                <i class="<?= htmlspecialchars($icons['eliminar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Quitar fondo</span>
                            </button>
                        </div>
                    </div>

                    <!-- Favicon -->
                    <div class="col-12 col-md-4">
                        <div class="erp-upload-box h-100" data-upload-group="favicon" data-initial-url="<?= htmlspecialchars($faviconUrl ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <div class="small fw-semibold">Favicon (opcional)</div>
                            <div class="erp-upload-thumb-wrap">
                                <img id="thumbFaviconImg" src="<?= htmlspecialchars($faviconUrl ?? '', ENT_QUOTES, 'UTF-8') ?>" alt="Favicon actual" class="erp-upload-thumb-img<?= $faviconUrl === null ? ' d-none' : '' ?>">
                                <span id="thumbFaviconEmpty" class="erp-upload-empty<?= $faviconUrl !== null ? ' d-none' : '' ?>">Usa el logo principal</span>
                            </div>
                            <input type="file" class="d-none<?= isset($flashErrors['favicon']) ? ' is-invalid' : '' ?>" id="inputFavicon" name="favicon" accept="image/png,image/x-icon,image/webp,.ico">
                            <label for="inputFavicon" class="btn btn-outline-primary btn-sm w-100">
                                <i class="<?= htmlspecialchars($icons['subir'] ?? 'bi bi-upload', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Seleccionar imagen</span>
                            </label>
                            <div class="small text-muted">PNG, ICO o WEBP (máx. 512 KB)</div>
                            <?php if (isset($flashErrors['favicon'])): ?>
                                <div class="small text-danger"><?= htmlspecialchars($flashErrors['favicon'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm mt-auto<?= $faviconUrl === null ? ' d-none' : '' ?>"
                                id="btnQuitarFavicon"
                            >
                                <i class="<?= htmlspecialchars($icons['eliminar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
                                <span>Quitar favicon</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Soporte del Login y Tiempo de Sesión -->
            <div class="erp-card p-4 mb-4">
                <div class="mb-3 pb-2 border-bottom">
                    <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="<?= htmlspecialchars($icons['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                        Soporte del Login y Seguridad de Sesión
                    </h2>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="soporte_nombre" class="form-label small fw-semibold">Área o responsable de soporte</label>
                        <input
                            type="text"
                            class="form-control text-uppercase<?= isset($flashErrors['soporte_nombre']) ? ' is-invalid' : '' ?>"
                            id="soporte_nombre"
                            name="soporte_nombre"
                            value="<?= htmlspecialchars((string) ($config['soporte_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="120"
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="soporte_telefono" class="form-label small fw-semibold">Teléfono / WhatsApp (+51)</label>
                        <input
                            type="text"
                            class="form-control erp-mono<?= isset($flashErrors['soporte_telefono']) ? ' is-invalid' : '' ?>"
                            id="soporte_telefono"
                            name="soporte_telefono"
                            value="<?= htmlspecialchars((string) ($config['soporte_telefono'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="+51 987 654 321"
                            maxlength="25"
                        >
                        <?php if (isset($flashErrors['soporte_telefono'])): ?>
                            <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['soporte_telefono'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="soporte_correo" class="form-label small fw-semibold">Correo de soporte</label>
                        <input
                            type="email"
                            class="form-control<?= isset($flashErrors['soporte_correo']) ? ' is-invalid' : '' ?>"
                            id="soporte_correo"
                            name="soporte_correo"
                            value="<?= htmlspecialchars((string) ($config['soporte_correo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="120"
                        >
                        <?php if (isset($flashErrors['soporte_correo'])): ?>
                            <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['soporte_correo'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="soporte_horario" class="form-label small fw-semibold">Horario de atención</label>
                        <input
                            type="text"
                            class="form-control<?= isset($flashErrors['soporte_horario']) ? ' is-invalid' : '' ?>"
                            id="soporte_horario"
                            name="soporte_horario"
                            value="<?= htmlspecialchars((string) ($config['soporte_horario'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="120"
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="session_timeout_minutes" class="form-label small fw-semibold">
                            Inactividad máxima de sesión (minutos) <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text" aria-hidden="true">
                                <i class="<?= htmlspecialchars($icons['reloj'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></i>
                            </span>
                            <input
                                type="number"
                                class="form-control erp-mono<?= isset($flashErrors['session_timeout_minutes']) ? ' is-invalid' : '' ?>"
                                id="session_timeout_minutes"
                                name="session_timeout_minutes"
                                value="<?= (int) ($config['session_timeout_minutes'] ?? 30) ?>"
                                min="5"
                                max="240"
                                required
                            >
                            <span class="input-group-text small">min</span>
                        </div>
                        <div class="form-text small">Rango permitido: 5 a 240 minutos (aviso interactivo 2 min antes).</div>
                        <?php if (isset($flashErrors['session_timeout_minutes'])): ?>
                            <div class="small text-danger mt-1"><?= htmlspecialchars($flashErrors['session_timeout_minutes'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="<?= htmlspecialchars(BASE_URL . '/configuracion/branding', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary px-4">
                    Descartar cambios
                </a>
                <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar Branding</span>
                </button>
            </div>
        </div>

        <!-- Columna derecha: Vista previa en vivo -->
        <div class="col-12 col-xl-5">
            <?php require __DIR__ . '/partials/_preview_branding.php'; ?>
        </div>
    </div>
</form>
