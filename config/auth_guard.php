<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function isAdminAuthenticated(): bool
{
    return !empty($_SESSION['ambar_admin_id']) && !empty($_SESSION['ambar_admin_user']);
}

function requireAdminAuth(): array
{
    if (!isAdminAuthenticated()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => 'Acceso no autorizado. Inicia sesión como administrador.',
            'requiere_login' => true,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    return [
        'id' => (int) $_SESSION['ambar_admin_id'],
        'usuario' => (string) $_SESSION['ambar_admin_user'],
        'nombre' => (string) ($_SESSION['ambar_admin_nombre'] ?? $_SESSION['ambar_admin_user']),
    ];
}