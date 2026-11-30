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

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$productoId = isset($input['producto_id']) ? (int) $input['producto_id'] : 0;
$tipo = strtoupper(trim((string) ($input['tipo_movimiento'] ?? '')));
$cantidad = isset($input['cantidad']) ? (int) $input['cantidad'] : 0;
$motivo = trim((string) ($input['motivo'] ?? ''));

if ($productoId <= 0 || !in_array($tipo, ['ENTRADA', 'SALIDA'], true) || $cantidad <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Indica producto válido, tipo (ENTRADA/SALIDA) y cantidad mayor a 0.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id, sku, nombre, stock_actual, stock_maximo, umbral_alerta
        FROM productos
        WHERE id = :id AND activo = 1
        FOR UPDATE
    ");
    $stmt->execute([':id' => $productoId]);
    $prod = $stmt->fetch();

    if (!$prod) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stockAnt = (int) $prod['stock_actual'];
    $stockMax = (int) $prod['stock_maximo'];
    $umbral = (int) $prod['umbral_alerta'];

    if ($tipo === 'ENTRADA') {
        $stockNvo = $stockAnt + $cantidad;
        if ($stockNvo > $stockMax) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => "La entrada supera el máximo permitido ({$stockMax} und.) para este producto. Stock actual: {$stockAnt}."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $disminuyo = 0;
    } else {
        if ($cantidad > $stockAnt) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => "No hay suficientes existencias. Stock actual: {$stockAnt}, salida solicitada: {$cantidad}."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stockNvo = $stockAnt - $cantidad;
        $disminuyo = 1;
    }

    $upd = $pdo->prepare("UPDATE productos SET stock_actual = :s WHERE id = :id");
    $upd->execute([':s' => $stockNvo, ':id' => $productoId]);

    $insMov = $pdo->prepare("
        INSERT INTO movimientos_inventario (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, disminuyo, motivo)
        VALUES (:pid, :tipo, :cant, :sa, :sn, :dism, :motivo)
    ");
    $insMov->execute([
        ':pid' => $productoId,
        ':tipo' => $tipo,
        ':cant' => $cantidad,
        ':sa' => $stockAnt,
        ':sn' => $stockNvo,
        ':dism' => $disminuyo,
        ':motivo' => $motivo !== '' ? $motivo : ($tipo === 'ENTRADA' ? 'Entrada de inventario' : 'Salida de inventario'),
    ]);

    $faltante = max(0, $stockMax - $stockNvo);
    if ($stockNvo <= $umbral) {
        $tipoAl = $stockNvo === 0 ? 'AGOTADO' : 'STOCK_BAJO';
        $chk = $pdo->prepare("SELECT id FROM alertas_reabastecimiento WHERE producto_id = :pid AND estado = 'PENDIENTE' LIMIT 1");
        $chk->execute([':pid' => $productoId]);
        $al = $chk->fetch();
        if ($al) {
            $updAl = $pdo->prepare("UPDATE alertas_reabastecimiento SET tipo_alerta = :t, cantidad_faltante = :f WHERE id = :id");
            $updAl->execute([':t' => $tipoAl, ':f' => $faltante, ':id' => $al['id']]);
        } else {
            $insAl = $pdo->prepare("INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado) VALUES (:pid, :t, :f, 'PENDIENTE')");
            $insAl->execute([':pid' => $productoId, ':t' => $tipoAl, ':f' => $faltante]);
        }
    } else {
        $resAl = $pdo->prepare("UPDATE alertas_reabastecimiento SET estado = 'RESUELTA' WHERE producto_id = :pid AND estado = 'PENDIENTE'");
        $resAl->execute([':pid' => $productoId]);
    }

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'mensaje' => "{$tipo} registrada. Existencias actuales: {$stockNvo} / {$stockMax}.",
        'stock_actual' => $stockNvo,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al actualizar existencias.', 'detalle' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}