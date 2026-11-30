<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function obtenerOCrearCarrito(PDO $pdo): int
{
    if (empty($_SESSION['ambar_cart_token'])) {
        $_SESSION['ambar_cart_token'] = bin2hex(random_bytes(16));
    }
    $token = (string) $_SESSION['ambar_cart_token'];

    $stmt = $pdo->prepare("SELECT id FROM carritos WHERE session_token = :token AND estado = 'ACTIVO' LIMIT 1");
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch();

    if ($row) {
        return (int) $row['id'];
    }

    // Si el token anterior ya fue convertido, generar uno nuevo para el siguiente carrito
    $stmtAny = $pdo->prepare("SELECT id, estado FROM carritos WHERE session_token = :token LIMIT 1");
    $stmtAny->execute([':token' => $token]);
    $any = $stmtAny->fetch();
    if ($any && $any['estado'] !== 'ACTIVO') {
        $token = bin2hex(random_bytes(16));
        $_SESSION['ambar_cart_token'] = $token;
    }

    $ins = $pdo->prepare("INSERT INTO carritos (session_token, estado) VALUES (:token, 'ACTIVO')");
    $ins->execute([':token' => $token]);
    return (int) $pdo->lastInsertId();
}

function buscarPromocionActiva(PDO $pdo, ?string $codigo): ?array
{
    if ($codigo === null || trim($codigo) === '') {
        return null;
    }
    $cod = strtoupper(trim($codigo));
    $stmt = $pdo->prepare("
        SELECT id, nombre, tipo_promo, valor_descuento, codigo_promo
        FROM promociones
        WHERE UPPER(codigo_promo) = :codigo
          AND activa = 1
          AND CURDATE() BETWEEN fecha_inicio AND fecha_fin
        LIMIT 1
    ");
    $stmt->execute([':codigo' => $cod]);
    $promo = $stmt->fetch();
    return $promo ?: null;
}

function calcularEstadoCarrito(PDO $pdo, int $carritoId, ?string $codigoPromo = null): array
{
    $stmt = $pdo->prepare("
        SELECT
            ci.id AS item_id,
            ci.producto_id,
            ci.cantidad,
            p.sku,
            p.nombre,
            p.tipo_producto,
            p.material,
            p.stock_actual,
            p.precio_venta,
            p.descuento_porcentaje
        FROM carrito_items ci
        INNER JOIN productos p ON ci.producto_id = p.id
        WHERE ci.carrito_id = :carrito_id
        ORDER BY ci.id ASC
    ");
    $stmt->execute([':carrito_id' => $carritoId]);
    $rows = $stmt->fetchAll();

    $promo = buscarPromocionActiva($pdo, $codigoPromo);
    $promoValida = $promo !== null;
    $promoUsada = false;

    $items = [];
    $subtotalBruto = 0.0;
    $descuentoProductoTotal = 0.0;
    $descuentoPromoTotal = 0.0;
    $totalUnidades = 0;

    foreach ($rows as $r) {
        $cant = (int) $r['cantidad'];
        $stock = (int) $r['stock_actual'];
        $precioUnit = (float) $r['precio_venta'];
        $pctRebaja = (float) $r['descuento_porcentaje'];

        $lineaBruta = round($precioUnit * $cant, 2);
        $rebajaItem = round($lineaBruta * ($pctRebaja / 100), 2);
        $lineaTrasRebaja = round($lineaBruta - $rebajaItem, 2);

        $descPromoLinea = 0.0;
        if ($promo !== null) {
            $tipoPromo = $promo['tipo_promo'];
            $valPromo = (float) $promo['valor_descuento'];

            if ($tipoPromo === 'PORCENTAJE') {
                $descPromoLinea = round($lineaTrasRebaja * ($valPromo / 100), 2);
                $promoUsada = true;
            } elseif ($tipoPromo === '2X1' && $cant >= 2) {
                $unidadesGratis = intdiv($cant, 2);
                $precioConRebajaUnit = $precioUnit * (1 - ($pctRebaja / 100));
                $descPromoLinea = round($unidadesGratis * $precioConRebajaUnit, 2);
                $promoUsada = true;
            } elseif ($tipoPromo === 'LLEVA_3_PAGA_2' && $cant >= 3) {
                $unidadesGratis = intdiv($cant, 3);
                $precioConRebajaUnit = $precioUnit * (1 - ($pctRebaja / 100));
                $descPromoLinea = round($unidadesGratis * $precioConRebajaUnit, 2);
                $promoUsada = true;
            }
        }

        $subtotalLineaFinal = round(max(0.0, $lineaTrasRebaja - $descPromoLinea), 2);
        $descuentoItemTotal = round($rebajaItem + $descPromoLinea, 2);

        $updItem = $pdo->prepare("
            UPDATE carrito_items
            SET precio_unitario = :precio_unit, descuento_aplicado = :desc_apl
            WHERE id = :item_id
        ");
        $updItem->execute([
            ':precio_unit' => $precioUnit,
            ':desc_apl' => $descuentoItemTotal,
            ':item_id' => (int) $r['item_id'],
        ]);

        $subtotalBruto += $lineaBruta;
        $descuentoProductoTotal += $rebajaItem;
        $descuentoPromoTotal += $descPromoLinea;
        $totalUnidades += $cant;

        $items[] = [
            'item_id' => (int) $r['item_id'],
            'producto_id' => (int) $r['producto_id'],
            'sku' => $r['sku'],
            'nombre' => $r['nombre'],
            'tipo_producto' => $r['tipo_producto'],
            'material' => $r['material'],
            'stock_actual' => $stock,
            'cantidad' => $cant,
            'precio_unitario' => $precioUnit,
            'descuento_porcentaje' => $pctRebaja,
            'subtotal_bruto' => $lineaBruta,
            'descuento_rebaja' => $rebajaItem,
            'descuento_promo' => $descPromoLinea,
            'subtotal_final' => $subtotalLineaFinal,
        ];
    }

    if ($promo !== null && $promo['tipo_promo'] === 'MONTO_FIJO' && $subtotalBruto > 0) {
        $baseRestante = max(0.0, $subtotalBruto - $descuentoProductoTotal);
        $descuentoPromoTotal = min($baseRestante, round((float) $promo['valor_descuento'], 2));
        $promoUsada = $descuentoPromoTotal > 0;
    }

    $descuentoTotal = round($descuentoProductoTotal + $descuentoPromoTotal, 2);
    $totalPagar = round(max(0.0, $subtotalBruto - $descuentoTotal), 2);

    return [
        'carrito_id' => $carritoId,
        'total_unidades' => $totalUnidades,
        'items' => $items,
        'subtotal' => round($subtotalBruto, 2),
        'descuento_rebajas' => round($descuentoProductoTotal, 2),
        'descuento_promocion' => round($descuentoPromoTotal, 2),
        'descuento_total' => $descuentoTotal,
        'total' => $totalPagar,
        'promocion' => [
            'codigo_ingresado' => $codigoPromo ? strtoupper(trim($codigoPromo)) : null,
            'valida' => $promoValida,
            'aplicada' => $promoUsada,
            'nombre' => $promo['nombre'] ?? null,
            'tipo_promo' => $promo['tipo_promo'] ?? null,
        ],
    ];
}

try {
    $carritoId = obtenerOCrearCarrito($pdo);
    $codigoPromo = isset($_GET['codigo_promo']) ? (string) $_GET['codigo_promo'] : null;

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $estado = calcularEstadoCarrito($pdo, $carritoId, $codigoPromo);
        echo json_encode(['ok' => true, 'carrito' => $estado], JSON_UNESCAPED_UNICODE);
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

    $accion = strtolower(trim((string) ($input['accion'] ?? '')));
    if (!empty($input['codigo_promo'])) {
        $codigoPromo = (string) $input['codigo_promo'];
    }

    if ($accion === 'clear') {
        $del = $pdo->prepare("DELETE FROM carrito_items WHERE carrito_id = :cid");
        $del->execute([':cid' => $carritoId]);
        echo json_encode(['ok' => true, 'mensaje' => 'Carrito vaciado.', 'carrito' => calcularEstadoCarrito($pdo, $carritoId, $codigoPromo)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'checkout') {
        $clienteNombre = trim((string) ($input['cliente_nombre'] ?? 'Cliente Mostrador'));
        $clienteTelefono = trim((string) ($input['cliente_telefono'] ?? ''));

        $pdo->beginTransaction();
        $estado = calcularEstadoCarrito($pdo, $carritoId, $codigoPromo);

        if (empty($estado['items'])) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El carrito está vacío.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        foreach ($estado['items'] as $it) {
            $stmtLock = $pdo->prepare("SELECT stock_actual, stock_objetivo, nombre FROM productos WHERE id = :id FOR UPDATE");
            $stmtLock->execute([':id' => $it['producto_id']]);
            $pLock = $stmtLock->fetch();

            if (!$pLock || (int) $pLock['stock_actual'] < (int) $it['cantidad']) {
                $pdo->rollBack();
                http_response_code(409);
                $disp = $pLock ? (int) $pLock['stock_actual'] : 0;
                echo json_encode([
                    'ok' => false,
                    'error' => "Stock insuficiente para {$it['nombre']}. Disponible: {$disp}, en carrito: {$it['cantidad']}."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $insPedido = $pdo->prepare("
            INSERT INTO pedidos (cliente_nombre, cliente_telefono, subtotal, descuento_total, total, estado)
            VALUES (:cliente, :tel, :subtotal, :desc_total, :total, 'CONFIRMADO')
        ");
        $insPedido->execute([
            ':cliente' => $clienteNombre !== '' ? $clienteNombre : 'Cliente Mostrador',
            ':tel' => $clienteTelefono !== '' ? $clienteTelefono : null,
            ':subtotal' => $estado['subtotal'],
            ':desc_total' => $estado['descuento_total'],
            ':total' => $estado['total'],
        ]);
        $pedidoId = (int) $pdo->lastInsertId();

        foreach ($estado['items'] as $it) {
            $pid = (int) $it['producto_id'];
            $cant = (int) $it['cantidad'];

            $stmtLock = $pdo->prepare("SELECT stock_actual, stock_objetivo FROM productos WHERE id = :id FOR UPDATE");
            $stmtLock->execute([':id' => $pid]);
            $pLock = $stmtLock->fetch();
            $stockAnt = (int) $pLock['stock_actual'];
            $stockObj = (int) $pLock['stock_objetivo'];
            $stockNvo = $stockAnt - $cant;

            $updProd = $pdo->prepare("UPDATE productos SET stock_actual = :stock_nvo WHERE id = :id");
            $updProd->execute([':stock_nvo' => $stockNvo, ':id' => $pid]);

            $descUnit = $cant > 0 ? round((float) $it['descuento_rebaja'] / $cant, 2) : 0.0;
            $insDet = $pdo->prepare("
                INSERT INTO detalle_pedido (pedido_id, producto_id, cantidad, precio_unitario, descuento_unitario, subtotal_linea)
                VALUES (:pedido_id, :producto_id, :cantidad, :precio_unit, :desc_unit, :subtotal_linea)
            ");
            $insDet->execute([
                ':pedido_id' => $pedidoId,
                ':producto_id' => $pid,
                ':cantidad' => $cant,
                ':precio_unit' => $it['precio_unitario'],
                ':desc_unit' => $descUnit,
                ':subtotal_linea' => $it['subtotal_final'],
            ]);

            $insMov = $pdo->prepare("
                INSERT INTO movimientos_inventario
                    (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, disminuyo, motivo)
                VALUES
                    (:producto_id, 'SALIDA', :cantidad, :stock_ant, :stock_nvo, 1, :motivo)
            ");
            $insMov->execute([
                ':producto_id' => $pid,
                ':cantidad' => $cant,
                ':stock_ant' => $stockAnt,
                ':stock_nvo' => $stockNvo,
                ':motivo' => "Pedido #{$pedidoId}",
            ]);

            $faltanteObj = max(0, $stockObj - $stockNvo);
            if ($stockNvo < 5) {
                $tipoAlerta = $stockNvo <= 0 ? 'AGOTADO' : 'STOCK_MENOR_5';
                $chkAlert = $pdo->prepare("
                    SELECT id FROM alertas_reabastecimiento
                    WHERE producto_id = :pid AND estado = 'PENDIENTE'
                    ORDER BY id DESC LIMIT 1
                ");
                $chkAlert->execute([':pid' => $pid]);
                $al = $chkAlert->fetch();
                if ($al) {
                    $updAl = $pdo->prepare("
                        UPDATE alertas_reabastecimiento
                        SET tipo_alerta = :tipo, cantidad_faltante = :faltante
                        WHERE id = :id
                    ");
                    $updAl->execute([':tipo' => $tipoAlerta, ':faltante' => $faltanteObj, ':id' => $al['id']]);
                } else {
                    $insAl = $pdo->prepare("
                        INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado)
                        VALUES (:pid, :tipo, :faltante, 'PENDIENTE')
                    ");
                    $insAl->execute([':pid' => $pid, ':tipo' => $tipoAlerta, ':faltante' => $faltanteObj]);
                }
            } else {
                $insBaja = $pdo->prepare("
                    INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado)
                    VALUES (:pid, 'DISMINUCION', :faltante, 'PENDIENTE')
                ");
                $insBaja->execute([':pid' => $pid, ':faltante' => $faltanteObj]);
            }
        }

        $delItems = $pdo->prepare("DELETE FROM carrito_items WHERE carrito_id = :cid");
        $delItems->execute([':cid' => $carritoId]);

        $updCart = $pdo->prepare("UPDATE carritos SET estado = 'CONVERTIDO' WHERE id = :cid");
        $updCart->execute([':cid' => $carritoId]);

        $pdo->commit();

        echo json_encode([
            'ok' => true,
            'mensaje' => "Pedido #{$pedidoId} confirmado y descontado del almacén.",
            'pedido_id' => $pedidoId,
            'carrito' => calcularEstadoCarrito($pdo, obtenerOCrearCarrito($pdo), null),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $productoId = isset($input['producto_id']) ? (int) $input['producto_id'] : 0;
    if ($productoId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'producto_id inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmtP = $pdo->prepare("SELECT id, nombre, stock_actual, precio_venta FROM productos WHERE id = :id");
    $stmtP->execute([':id' => $productoId]);
    $prod = $stmtP->fetch();
    if (!$prod) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stockDisp = (int) $prod['stock_actual'];
    $precioVenta = (float) $prod['precio_venta'];

    $stmtItem = $pdo->prepare("SELECT id, cantidad FROM carrito_items WHERE carrito_id = :cid AND producto_id = :pid LIMIT 1");
    $stmtItem->execute([':cid' => $carritoId, ':pid' => $productoId]);
    $itemExist = $stmtItem->fetch();
    $cantActual = $itemExist ? (int) $itemExist['cantidad'] : 0;

    if ($accion === 'remove') {
        if ($itemExist) {
            $del = $pdo->prepare("DELETE FROM carrito_items WHERE id = :id");
            $del->execute([':id' => (int) $itemExist['id']]);
        }
    } elseif ($accion === 'add' || $accion === 'increment') {
        $sumar = isset($input['cantidad']) && $accion === 'add' ? max(1, (int) $input['cantidad']) : 1;
        $nuevaCant = $cantActual + $sumar;
        if ($nuevaCant > $stockDisp) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => "Solo hay {$stockDisp} unidades disponibles de {$prod['nombre']} en el almacén."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($itemExist) {
            $upd = $pdo->prepare("UPDATE carrito_items SET cantidad = :cant WHERE id = :id");
            $upd->execute([':cant' => $nuevaCant, ':id' => (int) $itemExist['id']]);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO carrito_items (carrito_id, producto_id, cantidad, precio_unitario, descuento_aplicado)
                VALUES (:cid, :pid, :cant, :precio, 0.00)
            ");
            $ins->execute([
                ':cid' => $carritoId,
                ':pid' => $productoId,
                ':cant' => $nuevaCant,
                ':precio' => $precioVenta,
            ]);
        }
    } elseif ($accion === 'decrement') {
        $nuevaCant = $cantActual - 1;
        if ($itemExist) {
            if ($nuevaCant <= 0) {
                $del = $pdo->prepare("DELETE FROM carrito_items WHERE id = :id");
                $del->execute([':id' => (int) $itemExist['id']]);
            } else {
                $upd = $pdo->prepare("UPDATE carrito_items SET cantidad = :cant WHERE id = :id");
                $upd->execute([':cant' => $nuevaCant, ':id' => (int) $itemExist['id']]);
            }
        }
    } elseif ($accion === 'set_qty') {
        $nuevaCant = max(0, (int) ($input['cantidad'] ?? 0));
        if ($nuevaCant > $stockDisp) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => "Solo hay {$stockDisp} unidades disponibles de {$prod['nombre']}."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($nuevaCant === 0 && $itemExist) {
            $del = $pdo->prepare("DELETE FROM carrito_items WHERE id = :id");
            $del->execute([':id' => (int) $itemExist['id']]);
        } elseif ($nuevaCant > 0) {
            if ($itemExist) {
                $upd = $pdo->prepare("UPDATE carrito_items SET cantidad = :cant WHERE id = :id");
                $upd->execute([':cant' => $nuevaCant, ':id' => (int) $itemExist['id']]);
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO carrito_items (carrito_id, producto_id, cantidad, precio_unitario, descuento_aplicado)
                    VALUES (:cid, :pid, :cant, :precio, 0.00)
                ");
                $ins->execute([
                    ':cid' => $carritoId,
                    ':pid' => $productoId,
                    ':cant' => $nuevaCant,
                    ':precio' => $precioVenta,
                ]);
            }
        }
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Acción de carrito no válida.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'carrito' => calcularEstadoCarrito($pdo, $carritoId, $codigoPromo),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Error en el carrito de compras.',
        'detalle' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}