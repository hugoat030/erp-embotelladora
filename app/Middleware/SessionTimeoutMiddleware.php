<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Services\Seguridad\SessionManager;

class SessionTimeoutMiddleware implements MiddlewareInterface
{
    public function handle(string $route, string $method, array $options = []): void
    {
        if (empty($_SESSION['user_id'])) {
            return;
        }

        $sessionId = isset($_SERVER['ERP_SESSION_DB_ID'])
            ? (int) $_SERVER['ERP_SESSION_DB_ID']
            : (isset($_SESSION['session_db_id']) ? (int) $_SESSION['session_db_id'] : null);

        $sessionManager = new SessionManager();
        $sessionManager->renovarActividad($sessionId);
    }
}
