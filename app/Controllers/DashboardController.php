<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;

class DashboardController
{
    public function index(): void
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        View::render('dashboard/index', [
            'userName'    => (string) ($_SESSION['user_name'] ?? 'Usuario'),
            'userUsuario' => (string) ($_SESSION['user_usuario'] ?? ''),
            'userRole'    => (string) ($_SESSION['user_role'] ?? ''),
            'csrfToken'   => (string) ($_SESSION['csrf_token'] ?? ''),
        ]);
    }
}
