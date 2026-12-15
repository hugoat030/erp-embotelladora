<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;

class DashboardController
{
    public function index(): void
    {
        View::renderWithLayout('dashboard/index', [
            'pageTitle'   => 'Dashboard',
            'breadcrumbs' => [
                ['etiqueta' => 'Principal'],
                ['etiqueta' => 'Dashboard'],
            ],
        ]);
    }
}
