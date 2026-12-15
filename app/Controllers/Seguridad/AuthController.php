<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Database;

class AuthController
{
    public function showLogin(): void
    {
        if (!empty($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/dashboard');
            exit;
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $error = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_error']);

        require dirname(__DIR__, 2) . '/Views/seguridad/login.php';
    }

    public function login(): void
    {
        $token = $_POST['csrf_token'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            $_SESSION['flash_error'] = 'Token de seguridad inválido. Recarga la página e intenta de nuevo.';
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
        $password = $_POST['password'] ?? '';

        if (!$email || $password === '') {
            $_SESSION['flash_error'] = 'Ingresa tu correo electrónico y contraseña.';
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.password_hash, u.is_active, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !(bool) $user['is_active'] || !password_verify($password, $user['password_hash'])) {
            $_SESSION['flash_error'] = 'Credenciales incorrectas o usuario inactivo.';
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        session_regenerate_id(true);
        $_SESSION['user_id']   = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['user_role'] = $user['role_name'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        header('Location: ' . BASE_URL . '/dashboard');
        exit;
    }

    public function logout(): void
    {
        $token = $_POST['csrf_token'] ?? '';
        if (hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            $_SESSION = [];
            session_destroy();
        }

        header('Location: ' . BASE_URL . '/login');
        exit;
    }
}
