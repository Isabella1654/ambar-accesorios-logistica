<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth_guard.php';
requireAdminAuth();
require_once __DIR__ . '/../config/db.php';

try {
    // Detalle individual de producto + historial reciente
    if (isset($_GET['detalle_id'])) {
        $detId = (int) $_GET['detalle_id'];
        $stmtDet = $pdo->prepare("
            SELECT p.*, c.nombre AS categoria_nombre, m.nombre AS material_nombre, pr.nombre_proveedor, pr.telefono AS proveedor_telefono
            FROM productos p
            LEFT JOIN categorias c ON p.categoria_id = c.id
            LEFT JOIN materiales m ON p.material_id = m.id
            LEFT JOIN proveedores pr ON p.proveedor_id = pr.id
            WHERE p.id = :id LIMIT 1
        ");
        $stmtDet->execute([':id' => $detId]);
        $prod = $stmtDet->fetch();
        if (!$prod) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Producto no encontrado.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmtMovs = $pdo->prepare("
            SELECT id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, motivo, creado_en
            FROM movimientos_inventario
            WHERE producto_id = :id
            ORDER BY id DESC
            LIMIT 10
        ");
        $stmtMovs->execute([':id' => $detId]);

        echo json_encode([
            'ok' => true,
            'producto' => $prod,
            'movimientos' => $stmtMovs->fetchAll(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // KPIs globales reales desde toda la base activa
    $stmtKpi = $pdo->query("
        SELECT
            COUNT(*) AS total_productos,
            COALESCE(SUM(stock_actual), 0) AS total_unidades,
            COALESCE(SUM(CASE WHEN stock_actual = 0 THEN 1 ELSE 0 END), 0) AS total_agotados,
            COALESCE(SUM(CASE WHEN stock_actual > 0 AND stock_actual <= umbral_alerta THEN 1 ELSE 0 END), 0) AS total_bajos,
            COALESCE(SUM(
                stock_actual * (
                    CASE WHEN promo_activa = 1 AND descuento_porcentaje > 0
                         THEN precio_venta * (1 - (descuento_porcentaje / 100))
                         ELSE precio_venta
                    END
                )
            ), 0) AS valor_total_inventario
        FROM productos
        WHERE activo = 1
    ");
    $kpiRow = $stmtKpi->fetch();

    $buscar = trim($_GET['q'] ?? '');
    $materialId = isset($_GET['material_id']) && $_GET['material_id'] !== '' ? (int) $_GET['material_id'] : 0;
    $categoriaId = isset($_GET['categoria_id']) && $_GET['categoria_id'] !== '' ? (int) $_GET['categoria_id'] : 0;
    $estadoFiltro = trim($_GET['estado'] ?? 'todos'); // todos | bajos | agotados | alertas

    $sql = "
        SELECT
            p.id,
            p.sku,
            p.nombre,
            p.categoria_id,
            COALESCE(c.nombre, p.tipo_producto) AS categoria_nombre,
            p.material_id,
            COALESCE(m.nombre, p.material) AS material_nombre,
            p.imagen_url,
            p.stock_actual,
            p.stock_maximo,
            p.umbral_alerta,
            p.precio_costo,
            p.precio_venta,
            p.descuento_porcentaje,
            p.promo_activa,
            p.proveedor_id,
            p.actualizado_en,
            pr.nombre_proveedor,
            pr.telefono AS proveedor_telefono
        FROM productos p
        LEFT JOIN categorias c ON p.categoria_id = c.id
        LEFT JOIN materiales m ON p.material_id = m.id
        LEFT JOIN proveedores pr ON p.proveedor_id = pr.id
        WHERE p.activo = 1
    ";

    $params = [];

    if ($buscar !== '') {
        $sql .= " AND (p.nombre LIKE :buscar OR p.sku LIKE :buscar OR CAST(p.id AS CHAR) = :exacto)";
        $params[':buscar'] = '%' . $buscar . '%';
        $params[':exacto'] = $buscar;
    }

    if ($materialId > 0) {
        $sql .= " AND p.material_id = :material_id";
        $params[':material_id'] = $materialId;
    }

    if ($categoriaId > 0) {
        $sql .= " AND p.categoria_id = :categoria_id";
        $params[':categoria_id'] = $categoriaId;
    }

    if ($estadoFiltro === 'agotados') {
        $sql .= " AND p.stock_actual = 0";
    } elseif ($estadoFiltro === 'bajos') {
        $sql .= " AND p.stock_actual > 0 AND p.stock_actual <= p.umbral_alerta";
    } elseif ($estadoFiltro === 'alertas') {
        $sql .= " AND p.stock_actual <= p.umbral_alerta";
    }

    $sql .= " ORDER BY (p.stock_actual = 0) DESC, (p.stock_actual <= p.umbral_alerta) DESC, p.nombre ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filas = $stmt->fetchAll();

    $productos = [];
    foreach ($filas as $r) {
        $stock = (int) $r['stock_actual'];
        $maximo = (int) $r['stock_maximo'];
        $umbral = (int) $r['umbral_alerta'];
        $precioVenta = (float) $r['precio_venta'];
        $descuento = (float) $r['descuento_porcentaje'];
        $promoActiva = (int) $r['promo_activa'] === 1 && $descuento > 0;
        $precioFinal = $promoActiva
            ? round($precioVenta * (1 - ($descuento / 100)), 2)
            : $precioVenta;

        $estadoCodigo = 'disponible';
        $estadoEtiqueta = 'Disponible';
        if ($stock <= 0) {
            $estadoCodigo = 'agotado';
            $estadoEtiqueta = 'Agotado';
        } elseif ($stock <= $umbral) {
            $estadoCodigo = 'bajo';
            $estadoEtiqueta = 'Existencias bajas';
        }

        $tieneFotoReal = !empty($r['imagen_url']);
        $imagenMostrar = $tieneFotoReal
            ? (string) $r['imagen_url']
            : 'assets/img/brand/default-accesorio.svg';

        $productos[] = [
            'id' => (int) $r['id'],
            'sku' => $r['sku'],
            'nombre' => $r['nombre'],
            'categoria_id' => $r['categoria_id'] ? (int) $r['categoria_id'] : null,
            'categoria_nombre' => $r['categoria_nombre'],
            'material_id' => $r['material_id'] ? (int) $r['material_id'] : null,
            'material_nombre' => $r['material_nombre'],
            'imagen_url' => $imagenMostrar,
            'tiene_foto_real' => $tieneFotoReal,
            'stock_actual' => $stock,
            'stock_maximo' => $maximo,
            'umbral_alerta' => $umbral,
            'faltante_maximo' => max(0, $maximo - $stock),
            'estado_codigo' => $estadoCodigo,
            'estado_etiqueta' => $estadoEtiqueta,
            'precio_costo' => (float) $r['precio_costo'],
            'precio_venta' => $precioVenta,
            'descuento_porcentaje' => $descuento,
            'promo_activa' => $promoActiva,
            'precio_final' => $precioFinal,
            'proveedor_id' => $r['proveedor_id'] ? (int) $r['proveedor_id'] : null,
            'proveedor_nombre' => $r['nombre_proveedor'] ?? 'Sin asignar',
            'proveedor_telefono' => $r['proveedor_telefono'] ?? null,
            'actualizado_en' => $r['actualizado_en'],
        ];
    }

    echo json_encode([
        'ok' => true,
        'kpis' => [
            'total_productos' => (int) $kpiRow['total_productos'],
            'total_unidades' => (int) $kpiRow['total_unidades'],
            'total_bajos' => (int) $kpiRow['total_bajos'],
            'total_agotados' => (int) $kpiRow['total_agotados'],
            'valor_total_inventario' => round((float) $kpiRow['valor_total_inventario'], 2),
        ],
        'data' => $productos,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Error al consultar el inventario administrativo.',
        'detalle' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}