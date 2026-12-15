<?php

declare(strict_types=1);

namespace App\Controllers;

class DashboardController
{
    public function index(): void
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $userName = $_SESSION['user_name'] ?? 'Usuario';
        $userRole = $_SESSION['user_role'] ?? '';
        $csrfToken = $_SESSION['csrf_token'] ?? '';

        require dirname(__DIR__, 2) . '/views/dashboard/index.php';
    }
}