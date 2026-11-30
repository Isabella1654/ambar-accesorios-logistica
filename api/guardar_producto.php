<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth_guard.php';
requireAdminAuth();
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$jsonInput = json_decode($raw, true);
$input = is_array($jsonInput) ? $jsonInput : $_POST;

$accion = strtolower(trim((string) ($input['accion'] ?? 'save')));
$id = isset($input['id']) && $input['id'] !== '' ? (int) $input['id'] : 0;

// Desactivación lógica (conserva historial)
if ($accion === 'deactivate') {
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID de producto inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $stmt = $pdo->prepare("UPDATE productos SET activo = 0 WHERE id = :id");
    $stmt->execute([':id' => $id]);
    echo json_encode(['ok' => true, 'mensaje' => 'Producto desactivado correctamente (historial conservado).'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Eliminar fotografía real
if ($accion === 'delete_photo') {
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID de producto inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $stmt = $pdo->prepare("SELECT imagen_url FROM productos WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if ($row && !empty($row['imagen_url'])) {
        $ruta = (string) $row['imagen_url'];
        if (str_starts_with($ruta, 'assets/img/productos/prod_')) {
            $abs = __DIR__ . '/../' . $ruta;
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }
    $upd = $pdo->prepare("UPDATE productos SET imagen_url = NULL WHERE id = :id");
    $upd->execute([':id' => $id]);
    echo json_encode(['ok' => true, 'mensaje' => 'Fotografía eliminada. Se mostrará la imagen predeterminada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Actualizar solo promoción/descuento
if ($accion === 'promo') {
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID de producto inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $precioVenta = isset($input['precio_venta']) ? (float) $input['precio_venta'] : -1;
    $descuento = isset($input['descuento_porcentaje']) ? (float) $input['descuento_porcentaje'] : 0;
    $promoActiva = !empty($input['promo_activa']) && (string) $input['promo_activa'] !== '0' ? 1 : 0;

    if ($precioVenta < 0 || $descuento < 0 || $descuento > 95) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Precio debe ser >= 0 y descuento entre 0% y 95%.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->beginTransaction();
    $cur = $pdo->prepare("SELECT precio_costo, precio_venta FROM productos WHERE id = :id FOR UPDATE");
    $cur->execute([':id' => $id]);
    $old = $cur->fetch();
    if (!$old) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ((float) $old['precio_venta'] !== round($precioVenta, 2)) {
        $hist = $pdo->prepare("
            INSERT INTO historial_precios (producto_id, precio_costo_anterior, precio_costo_nuevo, precio_venta_anterior, precio_venta_nuevo, motivo)
            VALUES (:pid, :ca, :cn, :va, :vn, 'Actualización de precio y promoción')
        ");
        $hist->execute([
            ':pid' => $id,
            ':ca' => $old['precio_costo'],
            ':cn' => $old['precio_costo'],
            ':va' => $old['precio_venta'],
            ':vn' => round($precioVenta, 2),
        ]);
    }

    $upd = $pdo->prepare("
        UPDATE productos
        SET precio_venta = :pv, descuento_porcentaje = :desc, promo_activa = :pa
        WHERE id = :id
    ");
    $upd->execute([
        ':pv' => round($precioVenta, 2),
        ':desc' => round($descuento, 2),
        ':pa' => $promoActiva,
        ':id' => $id,
    ]);
    $pdo->commit();

    echo json_encode(['ok' => true, 'mensaje' => 'Precio y promoción actualizados.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Crear o editar producto completo
$sku = strtoupper(trim((string) ($input['sku'] ?? '')));
$nombre = trim((string) ($input['nombre'] ?? ''));
$categoriaId = isset($input['categoria_id']) ? (int) $input['categoria_id'] : 0;
$materialId = isset($input['material_id']) ? (int) $input['material_id'] : 0;
$stockActual = isset($input['stock_actual']) ? (int) $input['stock_actual'] : 0;
$stockMaximo = isset($input['stock_maximo']) ? (int) $input['stock_maximo'] : 5;
$umbralAlerta = isset($input['umbral_alerta']) ? (int) $input['umbral_alerta'] : 2;
$precioCosto = isset($input['precio_costo']) ? (float) $input['precio_costo'] : 0.0;
$precioVenta = isset($input['precio_venta']) ? (float) $input['precio_venta'] : 0.0;
$descuento = isset($input['descuento_porcentaje']) ? (float) $input['descuento_porcentaje'] : 0.0;
$promoActiva = !empty($input['promo_activa']) && (string) $input['promo_activa'] !== '0' ? 1 : 0;
$proveedorId = isset($input['proveedor_id']) && $input['proveedor_id'] !== '' ? (int) $input['proveedor_id'] : null;

if ($sku === '' || $nombre === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El SKU y el nombre del producto son obligatorios.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($stockMaximo < 1 || $stockActual < 0 || $stockActual > $stockMaximo) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => "Las existencias deben estar entre 0 y el máximo permitido ({$stockMaximo})."], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($umbralAlerta < 0 || $umbralAlerta > $stockMaximo) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El umbral de alerta debe estar entre 0 y el stock máximo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($precioCosto < 0 || $precioVenta < 0 || $descuento < 0 || $descuento > 95) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Precios no pueden ser negativos y el descuento debe estar entre 0% y 95%.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rutaFotoNueva = null;
if (!empty($_FILES['imagen_archivo']) && $_FILES['imagen_archivo']['error'] === UPLOAD_ERR_OK) {
    $tmp = $_FILES['imagen_archivo']['tmp_name'];
    $ext = strtolower(pathinfo((string) $_FILES['imagen_archivo']['name'], PATHINFO_EXTENSION));
    $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $permitidas, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Formato de imagen no válido. Usa JPG, PNG o WEBP.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dir = __DIR__ . '/../assets/img/productos';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $archivo = 'prod_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (move_uploaded_file($tmp, $dir . '/' . $archivo)) {
        $rutaFotoNueva = 'assets/img/productos/' . $archivo;
    }
}

try {
    $pdo->beginTransaction();

    $chkSku = $pdo->prepare("SELECT id FROM productos WHERE sku = :sku AND id <> :id LIMIT 1");
    $chkSku->execute([':sku' => $sku, ':id' => $id]);
    if ($chkSku->fetch()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => "El SKU {$sku} ya está asignado a otro producto."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($id > 0) {
        $cur = $pdo->prepare("SELECT * FROM productos WHERE id = :id FOR UPDATE");
        $cur->execute([':id' => $id]);
        $old = $cur->fetch();
        if (!$old) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $imagenFinal = $rutaFotoNueva ?? $old['imagen_url'];
        if ($rutaFotoNueva && !empty($old['imagen_url']) && str_starts_with((string) $old['imagen_url'], 'assets/img/productos/prod_')) {
            $oldAbs = __DIR__ . '/../' . $old['imagen_url'];
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        if ((float) $old['precio_costo'] !== round($precioCosto, 2) || (float) $old['precio_venta'] !== round($precioVenta, 2)) {
            $hist = $pdo->prepare("
                INSERT INTO historial_precios (producto_id, precio_costo_anterior, precio_costo_nuevo, precio_venta_anterior, precio_venta_nuevo, motivo)
                VALUES (:pid, :ca, :cn, :va, :vn, 'Edición administrativa de producto')
            ");
            $hist->execute([
                ':pid' => $id,
                ':ca' => $old['precio_costo'],
                ':cn' => round($precioCosto, 2),
                ':va' => $old['precio_venta'],
                ':vn' => round($precioVenta, 2),
            ]);
        }

        $upd = $pdo->prepare("
            UPDATE productos
            SET sku = :sku,
                nombre = :nombre,
                categoria_id = :cat_id,
                material_id = :mat_id,
                imagen_url = :img,
                stock_maximo = :smax,
                umbral_alerta = :umbral,
                precio_costo = :pc,
                precio_venta = :pv,
                descuento_porcentaje = :desc,
                promo_activa = :pa,
                proveedor_id = :prov
            WHERE id = :id
        ");
        $upd->execute([
            ':sku' => $sku,
            ':nombre' => $nombre,
            ':cat_id' => $categoriaId > 0 ? $categoriaId : null,
            ':mat_id' => $materialId > 0 ? $materialId : null,
            ':img' => $imagenFinal,
            ':smax' => $stockMaximo,
            ':umbral' => $umbralAlerta,
            ':pc' => round($precioCosto, 2),
            ':pv' => round($precioVenta, 2),
            ':desc' => round($descuento, 2),
            ':pa' => $promoActiva,
            ':prov' => $proveedorId,
            ':id' => $id,
        ]);

        $pdo->commit();
        echo json_encode(['ok' => true, 'mensaje' => 'Producto actualizado correctamente.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ins = $pdo->prepare("
        INSERT INTO productos (
            sku, nombre, categoria_id, material_id, tipo_producto, material, imagen_url,
            stock_actual, stock_minimo, stock_maximo, umbral_alerta, stock_objetivo,
            precio_costo, precio_venta, descuento_porcentaje, promo_activa, proveedor_id, activo
        ) VALUES (
            :sku, :nombre, :cat_id, :mat_id, 'otro', 'complementos/otros', :img,
            :sact, :umbral, :smax, :umbral2, :smax2,
            :pc, :pv, :desc, :pa, :prov, 1
        )
    ");
    $ins->execute([
        ':sku' => $sku,
        ':nombre' => $nombre,
        ':cat_id' => $categoriaId > 0 ? $categoriaId : null,
        ':mat_id' => $materialId > 0 ? $materialId : null,
        ':img' => $rutaFotoNueva,
        ':sact' => $stockActual,
        ':umbral' => $umbralAlerta,
        ':smax' => $stockMaximo,
        ':umbral2' => $umbralAlerta,
        ':smax2' => $stockMaximo,
        ':pc' => round($precioCosto, 2),
        ':pv' => round($precioVenta, 2),
        ':desc' => round($descuento, 2),
        ':pa' => $promoActiva,
        ':prov' => $proveedorId,
    ]);
    $nuevoId = (int) $pdo->lastInsertId();

    if ($stockActual > 0) {
        $mov = $pdo->prepare("
            INSERT INTO movimientos_inventario (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, disminuyo, motivo)
            VALUES (:pid, 'ENTRADA', :cant, 0, :sact, 0, 'Registro inicial de producto')
        ");
        $mov->execute([':pid' => $nuevoId, ':cant' => $stockActual, ':sact' => $stockActual]);
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'mensaje' => "Producto '{$nombre}' creado exitosamente.", 'id' => $nuevoId], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al guardar el producto.', 'detalle' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}