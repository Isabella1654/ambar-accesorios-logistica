<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['ambar_admin_auth'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Debes iniciar sesión como Andrea para crear productos.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$sku = strtoupper(trim((string) ($input['sku'] ?? '')));
$nombre = trim((string) ($input['nombre'] ?? ''));
$tipoProducto = strtolower(trim((string) ($input['tipo_producto'] ?? 'otro')));
$material = strtolower(trim((string) ($input['material'] ?? 'complementos/otros')));
$imagenUrl = trim((string) ($input['imagen_url'] ?? ''));
$stockActual = isset($input['stock_actual']) ? max(0, (int) $input['stock_actual']) : 0;
$stockMinimo = isset($input['stock_minimo']) ? max(1, (int) $input['stock_minimo']) : 5;
$stockObjetivo = isset($input['stock_objetivo']) ? max(1, (int) $input['stock_objetivo']) : 12;
$precioCosto = isset($input['precio_costo']) ? max(0.0, (float) $input['precio_costo']) : 0.0;
$precioVenta = isset($input['precio_venta']) ? max(0.0, (float) $input['precio_venta']) : 0.0;
$descuentoPct = isset($input['descuento_porcentaje']) ? min(100.0, max(0.0, (float) $input['descuento_porcentaje'])) : 0.0;
$proveedorId = isset($input['proveedor_id']) && $input['proveedor_id'] !== '' ? (int) $input['proveedor_id'] : null;

$tiposValidos = ['areticos', 'manillas', 'cadenas', 'escapulario', 'bolsos', 'gafas', 'relojes', 'otro'];
$materialesValidos = ['oro laminado', 'rodio', 'plata', 'complementos/otros'];

if ($sku === '' || $nombre === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'SKU y nombre del accesorio son obligatorios.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array($tipoProducto, $tiposValidos, true)) {
    $tipoProducto = 'otro';
}

if (!in_array($material, $materialesValidos, true)) {
    $material = 'complementos/otros';
}

if (!empty($_FILES['imagen_archivo']) && $_FILES['imagen_archivo']['error'] === UPLOAD_ERR_OK) {
    $tmpPath = $_FILES['imagen_archivo']['tmp_name'];
    $origName = (string) $_FILES['imagen_archivo']['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $permitidas = ['jpg', 'jpeg', 'png', 'webp', 'svg'];
    if (in_array($ext, $permitidas, true)) {
        $dirSubidas = __DIR__ . '/../assets/img/productos';
        if (!is_dir($dirSubidas)) {
            mkdir($dirSubidas, 0775, true);
        }
        $nombreArchivo = 'prod_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $destino = $dirSubidas . '/' . $nombreArchivo;
        if (move_uploaded_file($tmpPath, $destino)) {
            $imagenUrl = 'assets/img/productos/' . $nombreArchivo;
        }
    }
}

if ($imagenUrl === '') {
    $baseSvg = in_array($tipoProducto, ['cadenas', 'areticos', 'manillas', 'escapulario', 'bolsos', 'gafas', 'relojes'], true)
        ? $tipoProducto
        : 'cadenas';
    $imagenUrl = "assets/img/productos/{$baseSvg}.svg";
}

try {
    $pdo->beginTransaction();

    $chkSku = $pdo->prepare("SELECT id FROM productos WHERE sku = :sku LIMIT 1");
    $chkSku->execute([':sku' => $sku]);
    if ($chkSku->fetch()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => "Ya existe un producto con el SKU {$sku}."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($proveedorId !== null) {
        $chkProv = $pdo->prepare("SELECT id FROM proveedores WHERE id = :id LIMIT 1");
        $chkProv->execute([':id' => $proveedorId]);
        if (!$chkProv->fetch()) {
            $proveedorId = null;
        }
    }

    $ins = $pdo->prepare("
        INSERT INTO productos (
            sku, nombre, tipo_producto, material, imagen_url,
            stock_actual, stock_minimo, stock_objetivo,
            precio_costo, precio_venta, descuento_porcentaje, proveedor_id
        ) VALUES (
            :sku, :nombre, :tipo, :material, :imagen_url,
            :stock_actual, :stock_minimo, :stock_objetivo,
            :precio_costo, :precio_venta, :descuento_porcentaje, :proveedor_id
        )
    ");
    $ins->execute([
        ':sku' => $sku,
        ':nombre' => $nombre,
        ':tipo' => $tipoProducto,
        ':material' => $material,
        ':imagen_url' => $imagenUrl,
        ':stock_actual' => $stockActual,
        ':stock_minimo' => $stockMinimo,
        ':stock_objetivo' => $stockObjetivo,
        ':precio_costo' => $precioCosto,
        ':precio_venta' => $precioVenta,
        ':descuento_porcentaje' => $descuentoPct,
        ':proveedor_id' => $proveedorId,
    ]);

    $nuevoId = (int) $pdo->lastInsertId();

    if ($stockActual > 0) {
        $insMov = $pdo->prepare("
            INSERT INTO movimientos_inventario
                (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, disminuyo, motivo)
            VALUES
                (:pid, 'ENTRADA', :cant, 0, :stock_nvo, 0, 'Ingreso inicial en almacén')
        ");
        $insMov->execute([
            ':pid' => $nuevoId,
            ':cant' => $stockActual,
            ':stock_nvo' => $stockActual,
        ]);
    }

    if ($stockActual < 5) {
        $tipoAlerta = $stockActual <= 0 ? 'AGOTADO' : 'STOCK_MENOR_5';
        $faltante = max(0, $stockObjetivo - $stockActual);
        $insAl = $pdo->prepare("
            INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado)
            VALUES (:pid, :tipo, :faltante, 'PENDIENTE')
        ");
        $insAl->execute([
            ':pid' => $nuevoId,
            ':tipo' => $tipoAlerta,
            ':faltante' => $faltante,
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'mensaje' => "Accesorio '{$nombre}' agregado al almacén.",
        'producto_id' => $nuevoId,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'No se pudo guardar el producto.',
        'detalle' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}