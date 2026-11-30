<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const ANDREA_USER = 'Andrea';
const ANDREA_PASS = '1234';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok' => true,
        'autenticado' => !empty($_SESSION['ambar_admin_auth']),
        'usuario' => !empty($_SESSION['ambar_admin_auth']) ? 'Andrea' : null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$accion = strtolower(trim((string) ($input['accion'] ?? 'login')));

if ($accion === 'logout') {
    $_SESSION['ambar_admin_auth'] = false;
    echo json_encode(['ok' => true, 'autenticado' => false, 'mensaje' => 'Sesión cerrada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$usuario = trim((string) ($input['usuario'] ?? ''));
$clave = trim((string) ($input['clave'] ?? ''));

if (strcasecmp($usuario, ANDREA_USER) === 0 && $clave === ANDREA_PASS) {
    $_SESSION['ambar_admin_auth'] = true;
    echo json_encode([
        'ok' => true,
        'autenticado' => true,
        'usuario' => 'Andrea',
        'mensaje' => 'Bienvenida, Andrea. Acceso administrativo habilitado.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(401);
echo json_encode([
    'ok' => false,
    'autenticado' => false,
    'error' => 'Usuario o contraseña incorrectos.',
], JSON_UNESCAPED_UNICODE);