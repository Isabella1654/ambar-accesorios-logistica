<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

try {
    $buscar = trim($_GET['q'] ?? '');
    $material = trim($_GET['material'] ?? '');
    $tipo = trim($_GET['tipo'] ?? '');
    $soloRojo = ($_GET['solo_rojo'] ?? '') === '1';

    $sql = "
        SELECT
            p.id,
            p.sku,
            p.nombre,
            p.tipo_producto,
            p.material,
            p.imagen_url,
            p.stock_actual,
            p.stock_minimo,
            p.stock_objetivo,
            p.precio_costo,
            p.precio_venta,
            p.descuento_porcentaje,
            p.proveedor_id,
            p.actualizado_en,
            pr.nombre_proveedor,
            pr.especialidad_material,
            pr.telefono AS proveedor_telefono,
            pr.tiempo_entrega_dias,
            (
                SELECT COUNT(*)
                FROM alertas_reabastecimiento a
                WHERE a.producto_id = p.id AND a.estado = 'PENDIENTE'
            ) AS alertas_pendientes,
            (
                SELECT m.disminuyo
                FROM movimientos_inventario m
                WHERE m.producto_id = p.id
                ORDER BY m.id DESC
                LIMIT 1
            ) AS ultima_disminucion
        FROM productos p
        LEFT JOIN proveedores pr ON p.proveedor_id = pr.id
        WHERE 1=1
    ";

    $params = [];

    if ($buscar !== '') {
        $sql .= " AND (p.nombre LIKE :buscar OR p.sku LIKE :buscar OR pr.nombre_proveedor LIKE :buscar)";
        $params[':buscar'] = '%' . $buscar . '%';
    }

    if ($material !== '' && $material !== 'todos') {
        $sql .= " AND p.material = :material";
        $params[':material'] = $material;
    }

    if ($tipo !== '' && $tipo !== 'todos') {
        $sql .= " AND p.tipo_producto = :tipo";
        $params[':tipo'] = $tipo;
    }

    if ($soloRojo) {
        $sql .= " AND p.stock_actual < 5";
    }

    $sql .= " ORDER BY (p.stock_actual < 5) DESC, p.stock_actual ASC, p.nombre ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filas = $stmt->fetchAll();

    $productos = [];
    $totalRojo = 0;
    $totalAgotados = 0;
    $totalFaltanteObjetivo = 0;
    $totalUnidadesFisicas = 0;

    foreach ($filas as $row) {
        $stockActual = (int) $row['stock_actual'];
        $stockMinimo = (int) $row['stock_minimo'];
        $stockObjetivo = (int) $row['stock_objetivo'];
        $precioVenta = (float) $row['precio_venta'];
        $descuentoPct = (float) $row['descuento_porcentaje'];

        $alertaRoja = $stockActual < 5;
        $agotado = $stockActual <= 0;
        $faltanteObjetivo = max(0, $stockObjetivo - $stockActual);
        $faltanteMinimo5 = max(0, 5 - $stockActual);
        $precioFinal = round($precioVenta * (1 - ($descuentoPct / 100)), 2);

        $totalUnidadesFisicas += $stockActual;
        if ($alertaRoja) {
            $totalRojo++;
        }
        if ($agotado) {
            $totalAgotados++;
        }
        $totalFaltanteObjetivo += $faltanteObjetivo;

        $estadoTexto = 'Disponible';
        if ($agotado) {
            $estadoTexto = 'Agotado (Pedir urgente)';
        } elseif ($alertaRoja) {
            $estadoTexto = 'Alerta roja (< 5 unidades)';
        }

        $imagenUrl = !empty($row['imagen_url'])
            ? (string) $row['imagen_url']
            : 'assets/img/productos/' . ($row['tipo_producto'] ?? 'cadenas') . '.svg';

        $productos[] = [
            'id' => (int) $row['id'],
            'sku' => $row['sku'],
            'nombre' => $row['nombre'],
            'tipo_producto' => $row['tipo_producto'],
            'material' => $row['material'],
            'imagen_url' => $imagenUrl,
            'stock_actual' => $stockActual,
            'stock_minimo' => $stockMinimo,
            'stock_objetivo' => $stockObjetivo,
            'faltante_objetivo' => $faltanteObjetivo,
            'faltante_minimo_5' => $faltanteMinimo5,
            'alerta_roja' => $alertaRoja,
            'agotado' => $agotado,
            'estado_texto' => $estadoTexto,
            'precio_costo' => (float) $row['precio_costo'],
            'precio_venta' => $precioVenta,
            'descuento_porcentaje' => $descuentoPct,
            'precio_final' => $precioFinal,
            'alertas_pendientes' => (int) $row['alertas_pendientes'],
            'ultima_disminucion' => (int) ($row['ultima_disminucion'] ?? 0) === 1,
            'proveedor' => [
                'id' => $row['proveedor_id'] ? (int) $row['proveedor_id'] : null,
                'nombre' => $row['nombre_proveedor'] ?? 'Sin asignar',
                'especialidad' => $row['especialidad_material'] ?? null,
                'telefono' => $row['proveedor_telefono'] ?? null,
                'tiempo_entrega_dias' => $row['tiempo_entrega_dias'] ? (int) $row['tiempo_entrega_dias'] : null,
            ],
            'actualizado_en' => $row['actualizado_en'],
        ];
    }

    echo json_encode([
        'ok' => true,
        'resumen' => [
            'total_referencias' => count($productos),
            'total_unidades_fisicas' => $totalUnidadesFisicas,
            'en_alerta_roja_menor_5' => $totalRojo,
            'agotados' => $totalAgotados,
            'unidades_faltantes_objetivo' => $totalFaltanteObjetivo,
        ],
        'data' => $productos,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'No se pudo consultar el inventario',
        'detalle' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}