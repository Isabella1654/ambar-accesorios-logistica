<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $auth = !empty($_SESSION['ambar_admin_id']);
    echo json_encode([
        'ok' => true,
        'autenticado' => $auth,
        'admin' => $auth ? [
            'id' => (int) $_SESSION['ambar_admin_id'],
            'usuario' => (string) $_SESSION['ambar_admin_user'],
            'nombre' => (string) ($_SESSION['ambar_admin_nombre'] ?? $_SESSION['ambar_admin_user']),
        ] : null,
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
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    echo json_encode(['ok' => true, 'autenticado' => false, 'mensaje' => 'Sesión cerrada correctamente.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$usuario = trim((string) ($input['usuario'] ?? ''));
$clave = (string) ($input['clave'] ?? '');

if ($usuario === '' || $clave === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ingresa usuario y contraseña.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, usuario, nombre_completo, password_hash, activo
    FROM usuarios_admin
    WHERE LOWER(usuario) = LOWER(:usuario)
    LIMIT 1
");
$stmt->execute([':usuario' => $usuario]);
$admin = $stmt->fetch();

if (!$admin || (int) $admin['activo'] !== 1 || !password_verify($clave, (string) $admin['password_hash'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'autenticado' => false,
        'error' => 'Usuario o contraseña incorrectos. Verifica tus credenciales.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

session_regenerate_id(true);
$_SESSION['ambar_admin_id'] = (int) $admin['id'];
$_SESSION['ambar_admin_user'] = (string) $admin['usuario'];
$_SESSION['ambar_admin_nombre'] = (string) $admin['nombre_completo'];

$upd = $pdo->prepare("UPDATE usuarios_admin SET ultimo_acceso = NOW() WHERE id = :id");
$upd->execute([':id' => (int) $admin['id']]);

echo json_encode([
    'ok' => true,
    'autenticado' => true,
    'admin' => [
        'id' => (int) $admin['id'],
        'usuario' => (string) $admin['usuario'],
        'nombre' => (string) $admin['nombre_completo'],
    ],
    'mensaje' => "Bienvenida, {$admin['usuario']}.",
], JSON_UNESCAPED_UNICODE);