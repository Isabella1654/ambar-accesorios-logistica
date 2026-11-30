<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => 'Método no permitido. Usa POST.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$productoId = isset($input['producto_id']) ? (int) $input['producto_id'] : 0;
$tipoMovimiento = strtoupper(trim((string) ($input['tipo_movimiento'] ?? '')));
$cantidad = isset($input['cantidad']) ? (int) $input['cantidad'] : 0;
$motivo = trim((string) ($input['motivo'] ?? ''));

$nuevoCosto = isset($input['precio_costo']) && $input['precio_costo'] !== '' ? (float) $input['precio_costo'] : null;
$nuevoVenta = isset($input['precio_venta']) && $input['precio_venta'] !== '' ? (float) $input['precio_venta'] : null;
$nuevoDescuento = isset($input['descuento_porcentaje']) && $input['descuento_porcentaje'] !== '' ? (float) $input['descuento_porcentaje'] : null;
$motivoPrecio = trim((string) ($input['motivo_precio'] ?? ($motivo !== '' ? $motivo : 'Actualización de precio')));

if ($productoId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Debes indicar un producto_id válido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$hayMovimientoStock = $tipoMovimiento !== '' || $cantidad > 0;
$hayCambioPrecio = $nuevoCosto !== null || $nuevoVenta !== null || $nuevoDescuento !== null;

if (!$hayMovimientoStock && !$hayCambioPrecio) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Debes enviar un movimiento de inventario (tipo_movimiento y cantidad) o un cambio de precio.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmtProd = $pdo->prepare("
        SELECT id, sku, nombre, stock_actual, stock_minimo, stock_objetivo, precio_costo, precio_venta, descuento_porcentaje
        FROM productos
        WHERE id = :id
        FOR UPDATE
    ");
    $stmtProd->execute([':id' => $productoId]);
    $prod = $stmtProd->fetch();

    if (!$prod) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stockAnterior = (int) $prod['stock_actual'];
    $stockNuevo = $stockAnterior;
    $stockObjetivo = (int) $prod['stock_objetivo'];
    $disminuyo = 0;

    if ($hayMovimientoStock) {
        if (!in_array($tipoMovimiento, ['ENTRADA', 'SALIDA', 'AJUSTE'], true)) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'tipo_movimiento debe ser ENTRADA, SALIDA o AJUSTE.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($tipoMovimiento === 'AJUSTE') {
            if ($cantidad < 0) {
                $pdo->rollBack();
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Para AJUSTE, la cantidad (stock final) no puede ser negativa.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $stockNuevo = $cantidad;
            $disminuyo = $stockNuevo < $stockAnterior ? 1 : 0;
        } else {
            if ($cantidad <= 0) {
                $pdo->rollBack();
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'La cantidad debe ser mayor a 0.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($tipoMovimiento === 'ENTRADA') {
                $stockNuevo = $stockAnterior + $cantidad;
                $disminuyo = 0;
            } elseif ($tipoMovimiento === 'SALIDA') {
                if ($cantidad > $stockAnterior) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode([
                        'ok' => false,
                        'error' => "Stock insuficiente. Hay {$stockAnterior} unidades disponibles y solicitaste {$cantidad}."
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $stockNuevo = $stockAnterior - $cantidad;
                $disminuyo = $stockNuevo < $stockAnterior ? 1 : 0;
            }
        }

        $stmtMov = $pdo->prepare("
            INSERT INTO movimientos_inventario
                (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, disminuyo, motivo)
            VALUES
                (:producto_id, :tipo_movimiento, :cantidad, :stock_anterior, :stock_nuevo, :disminuyo, :motivo)
        ");
        $stmtMov->execute([
            ':producto_id' => $productoId,
            ':tipo_movimiento' => $tipoMovimiento,
            ':cantidad' => $cantidad,
            ':stock_anterior' => $stockAnterior,
            ':stock_nuevo' => $stockNuevo,
            ':disminuyo' => $disminuyo,
            ':motivo' => $motivo !== '' ? $motivo : null,
        ]);

        $faltanteObjetivo = max(0, $stockObjetivo - $stockNuevo);

        if ($stockNuevo < 5) {
            $tipoAlerta = $stockNuevo <= 0 ? 'AGOTADO' : 'STOCK_MENOR_5';
            $stmtCheckAlerta = $pdo->prepare("
                SELECT id FROM alertas_reabastecimiento
                WHERE producto_id = :producto_id AND estado = 'PENDIENTE'
                ORDER BY id DESC LIMIT 1
            ");
            $stmtCheckAlerta->execute([':producto_id' => $productoId]);
            $alertaExistente = $stmtCheckAlerta->fetch();

            if ($alertaExistente) {
                $stmtUpdAlerta = $pdo->prepare("
                    UPDATE alertas_reabastecimiento
                    SET tipo_alerta = :tipo_alerta, cantidad_faltante = :faltante
                    WHERE id = :id
                ");
                $stmtUpdAlerta->execute([
                    ':tipo_alerta' => $tipoAlerta,
                    ':faltante' => $faltanteObjetivo,
                    ':id' => $alertaExistente['id'],
                ]);
            } else {
                $stmtInsAlerta = $pdo->prepare("
                    INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado)
                    VALUES (:producto_id, :tipo_alerta, :faltante, 'PENDIENTE')
                ");
                $stmtInsAlerta->execute([
                    ':producto_id' => $productoId,
                    ':tipo_alerta' => $tipoAlerta,
                    ':faltante' => $faltanteObjetivo,
                ]);
            }
        } elseif ($disminuyo === 1) {
            $stmtInsBaja = $pdo->prepare("
                INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado)
                VALUES (:producto_id, 'DISMINUCION', :faltante, 'PENDIENTE')
            ");
            $stmtInsBaja->execute([
                ':producto_id' => $productoId,
                ':faltante' => $faltanteObjetivo,
            ]);
        } else {
            $stmtRes = $pdo->prepare("
                UPDATE alertas_reabastecimiento
                SET estado = 'RESUELTA'
                WHERE producto_id = :producto_id AND estado = 'PENDIENTE'
            ");
            $stmtRes->execute([':producto_id' => $productoId]);
        }
    }

    $costoAnterior = (float) $prod['precio_costo'];
    $ventaAnterior = (float) $prod['precio_venta'];
    $descuentoAnterior = (float) $prod['descuento_porcentaje'];

    $costoFinal = $nuevoCosto !== null ? max(0, round($nuevoCosto, 2)) : $costoAnterior;
    $ventaFinal = $nuevoVenta !== null ? max(0, round($nuevoVenta, 2)) : $ventaAnterior;
    $descuentoFinal = $nuevoDescuento !== null ? min(100, max(0, round($nuevoDescuento, 2))) : $descuentoAnterior;

    if ($hayCambioPrecio && ($costoFinal !== $costoAnterior || $ventaFinal !== $ventaAnterior)) {
        $stmtHist = $pdo->prepare("
            INSERT INTO historial_precios
                (producto_id, precio_costo_anterior, precio_costo_nuevo, precio_venta_anterior, precio_venta_nuevo, motivo)
            VALUES
                (:producto_id, :costo_ant, :costo_nvo, :venta_ant, :venta_nvo, :motivo)
        ");
        $stmtHist->execute([
            ':producto_id' => $productoId,
            ':costo_ant' => $costoAnterior,
            ':costo_nvo' => $costoFinal,
            ':venta_ant' => $ventaAnterior,
            ':venta_nvo' => $ventaFinal,
            ':motivo' => $motivoPrecio,
        ]);
    }

    $stmtUpdProd = $pdo->prepare("
        UPDATE productos
        SET stock_actual = :stock_actual,
            precio_costo = :precio_costo,
            precio_venta = :precio_venta,
            descuento_porcentaje = :descuento_porcentaje
        WHERE id = :id
    ");
    $stmtUpdProd->execute([
        ':stock_actual' => $stockNuevo,
        ':precio_costo' => $costoFinal,
        ':precio_venta' => $ventaFinal,
        ':descuento_porcentaje' => $descuentoFinal,
        ':id' => $productoId,
    ]);

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'mensaje' => 'Operación registrada correctamente.',
        'producto' => [
            'id' => $productoId,
            'sku' => $prod['sku'],
            'nombre' => $prod['nombre'],
            'stock_anterior' => $stockAnterior,
            'stock_actual' => $stockNuevo,
            'alerta_roja' => $stockNuevo < 5,
            'agotado' => $stockNuevo <= 0,
            'disminuyo' => $disminuyo === 1,
            'faltante_objetivo' => max(0, $stockObjetivo - $stockNuevo),
            'precio_costo' => $costoFinal,
            'precio_venta' => $ventaFinal,
            'descuento_porcentaje' => $descuentoFinal,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Error al procesar la operación.',
        'detalle' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}