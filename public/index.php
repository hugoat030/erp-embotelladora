<?php

declare(strict_types=1);

use App\Core\Database;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

try {
    $pdo = Database::getConnection();
    echo '<h1>ERP Embotelladora - Entorno activo</h1>';
    echo '<p>Conexión a base de datos <strong>' . htmlspecialchars($_ENV['DB_DATABASE'] ?? '') . '</strong> verificada correctamente.</p>';
} catch (Throwable $e) {
    http_response_code(500);
    echo '<h1>Error de conexión</h1>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
}