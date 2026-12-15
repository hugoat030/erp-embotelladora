<?php

declare(strict_types=1);

$userName = (string) ($userName ?? 'Usuario');
$userUsuario = (string) ($userUsuario ?? '');
$userRole = (string) ($userRole ?? '');
$csrfToken = (string) ($csrfToken ?? '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Principal | ERP Embotelladora</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars(BASE_URL . '/assets/css/core/tokens.css', ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-dark bg-primary px-4">
        <span class="navbar-brand fw-semibold">ERP Embotelladora</span>
        <div class="d-flex align-items-center text-white gap-3">
            <span class="small">
                <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                <?php if ($userUsuario !== ''): ?>
                    <span class="opacity-75">(@<?= htmlspecialchars($userUsuario, ENT_QUOTES, 'UTF-8') ?>)</span>
                <?php endif; ?>
                — <strong><?= htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8') ?></strong>
            </span>
            <form method="POST" action="<?= htmlspecialchars(BASE_URL . '/logout', ENT_QUOTES, 'UTF-8') ?>" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-outline-light btn-sm">Cerrar sesión</button>
            </form>
        </div>
    </nav>

    <main class="container py-4">
        <div class="alert alert-success">
            Sesión iniciada correctamente. Bienvenido al panel de control de la embotelladora.
        </div>
    </main>
</body>
</html>
