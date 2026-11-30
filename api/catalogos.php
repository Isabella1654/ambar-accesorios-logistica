<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth_guard.php';
requireAdminAuth();
require_once __DIR__ . '/../config/db.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $categorias = $pdo->query("SELECT id, nombre, activa FROM categorias WHERE activa = 1 ORDER BY id ASC")->fetchAll();
        $materiales = $pdo->query("SELECT id, nombre, activo FROM materiales WHERE activo = 1 ORDER BY id ASC")->fetchAll();
        $proveedores = $pdo->query("SELECT id, nombre_proveedor, especialidad_material, telefono FROM proveedores WHERE activo = 1 ORDER BY id ASC")->fetchAll();
        $configRows = $pdo->query("SELECT clave, valor, descripcion FROM configuracion_sistema")->fetchAll();
        $config = [];
        foreach ($configRows as $c) {
            $config[$c['clave']] = $c['valor'];
        }

        $movimientos = $pdo->query("
            SELECT m.id, p.sku, p.nombre AS producto_nombre, m.tipo_movimiento, m.cantidad, m.stock_anterior, m.stock_nuevo, m.motivo, m.creado_en
            FROM movimientos_inventario m
            INNER JOIN productos p ON m.producto_id = p.id
            ORDER BY m.id DESC
            LIMIT 25
        ")->fetchAll();

        $resumenMateriales = $pdo->query("
            SELECT COALESCE(ma.nombre, 'Sin material') AS material,
                   COUNT(p.id) AS referencias,
                   COALESCE(SUM(p.stock_actual), 0) AS unidades,
                   COALESCE(SUM(p.stock_actual * p.precio_venta), 0) AS valor_estimado
            FROM productos p
            LEFT JOIN materiales ma ON p.material_id = ma.id
            WHERE p.activo = 1
            GROUP BY ma.nombre
            ORDER BY unidades DESC
        ")->fetchAll();

        echo json_encode([
            'ok' => true,
            'categorias' => $categorias,
            'materiales' => $materiales,
            'proveedores' => $proveedores,
            'config' => $config,
            'reportes' => [
                'movimientos' => $movimientos,
                'por_material' => $resumenMateriales,
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $accion = trim((string) ($input['accion'] ?? ''));

    if ($accion === 'add_categoria') {
        $nombre = trim((string) ($input['nombre'] ?? ''));
        if ($nombre === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Escribe el nombre de la categoría.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO categorias (nombre, activa) VALUES (:n, 1) ON DUPLICATE KEY UPDATE activa = 1");
        $stmt->execute([':n' => $nombre]);
        echo json_encode(['ok' => true, 'mensaje' => "Categoría '{$nombre}' guardada."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'del_categoria') {
        $id = (int) ($input['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE categorias SET activa = 0 WHERE id = :id");
        $stmt->execute([':id' => $id]);
        echo json_encode(['ok' => true, 'mensaje' => 'Categoría desactivada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'add_material') {
        $nombre = trim((string) ($input['nombre'] ?? ''));
        if ($nombre === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Escribe el nombre del material.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO materiales (nombre, activo) VALUES (:n, 1) ON DUPLICATE KEY UPDATE activa = 1");
        $stmt->execute([':n' => $nombre]);
        echo json_encode(['ok' => true, 'mensaje' => "Material '{$nombre}' guardado."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'del_material') {
        $id = (int) ($input['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE materiales SET activo = 0 WHERE id = :id");
        $stmt->execute([':id' => $id]);
        echo json_encode(['ok' => true, 'mensaje' => 'Material desactivado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'save_config') {
        $maxDef = max(1, (int) ($input['stock_maximo_default'] ?? 5));
        $umbDef = max(0, min($maxDef, (int) ($input['umbral_alerta_default'] ?? 2)));
        $aplicarTodos = !empty($input['aplicar_a_todos']);

        $upd = $pdo->prepare("UPDATE configuracion_sistema SET valor = :v WHERE clave = :k");
        $upd->execute([':v' => (string) $maxDef, ':k' => 'stock_maximo_default']);
        $upd->execute([':v' => (string) $umbDef, ':k' => 'umbral_alerta_default']);

        if ($aplicarTodos) {
            $updProds = $pdo->prepare("
                UPDATE productos
                SET stock_maximo = :m,
                    umbral_alerta = :u,
                    stock_actual = LEAST(stock_actual, :m2)
                WHERE activo = 1
            ");
            $updProds->execute([':m' => $maxDef, ':u' => $umbDef, ':m2' => $maxDef]);
        }

        echo json_encode(['ok' => true, 'mensaje' => 'Configuración de reglas de negocio actualizada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error en administración de catálogos.', 'detalle' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}