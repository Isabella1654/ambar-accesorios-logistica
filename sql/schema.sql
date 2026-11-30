CREATE DATABASE IF NOT EXISTS ambar_accesorios_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ambar_accesorios_db;

-- 1. Proveedores especializados por material/línea
CREATE TABLE IF NOT EXISTS proveedores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre_proveedor VARCHAR(120) NOT NULL,
  contacto_nombre VARCHAR(100) NULL,
  telefono VARCHAR(40) NULL,
  correo VARCHAR(120) NULL,
  especialidad_material ENUM('oro laminado', 'rodio', 'plata', 'varios/complementos') NOT NULL,
  tiempo_entrega_dias INT NOT NULL DEFAULT 3,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Productos (catálogo, precios, stock y umbral < 5)
CREATE TABLE IF NOT EXISTS productos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL UNIQUE,
  nombre VARCHAR(150) NOT NULL,
  tipo_producto ENUM('areticos', 'manillas', 'cadenas', 'escapulario', 'bolsos', 'gafas', 'relojes', 'otro') NOT NULL,
  material ENUM('oro laminado', 'rodio', 'plata', 'complementos/otros') NOT NULL,
  stock_actual INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 5,
  stock_objetivo INT NOT NULL DEFAULT 12,
  precio_costo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  precio_venta DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  descuento_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  proveedor_id INT NULL,
  actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_producto_proveedor
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id)
    ON DELETE SET NULL
);

-- 3. Movimientos de inventario (entradas, salidas y disminución)
CREATE TABLE IF NOT EXISTS movimientos_inventario (
  id INT AUTO_INCREMENT PRIMARY KEY,
  producto_id INT NOT NULL,
  tipo_movimiento ENUM('ENTRADA', 'SALIDA', 'AJUSTE') NOT NULL,
  cantidad INT NOT NULL,
  stock_anterior INT NOT NULL,
  stock_nuevo INT NOT NULL,
  disminuyo TINYINT(1) NOT NULL DEFAULT 0,
  motivo VARCHAR(200) NULL,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mov_producto
    FOREIGN KEY (producto_id) REFERENCES productos(id)
    ON DELETE CASCADE
);

-- 4. Historial de actualización de precios
CREATE TABLE IF NOT EXISTS historial_precios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  producto_id INT NOT NULL,
  precio_costo_anterior DECIMAL(10,2) NOT NULL,
  precio_costo_nuevo DECIMAL(10,2) NOT NULL,
  precio_venta_anterior DECIMAL(10,2) NOT NULL,
  precio_venta_nuevo DECIMAL(10,2) NOT NULL,
  motivo VARCHAR(200) NULL,
  cambiado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_precio_producto
    FOREIGN KEY (producto_id) REFERENCES productos(id)
    ON DELETE CASCADE
);

-- 5. Alertas de reabastecimiento (alarma roja < 5, agotado, disminución)
CREATE TABLE IF NOT EXISTS alertas_reabastecimiento (
  id INT AUTO_INCREMENT PRIMARY KEY,
  producto_id INT NOT NULL,
  tipo_alerta ENUM('STOCK_MENOR_5', 'AGOTADO', 'DISMINUCION') NOT NULL,
  cantidad_faltante INT NOT NULL DEFAULT 0,
  estado ENUM('PENDIENTE', 'PEDIDO_REALIZADO', 'RESUELTA') NOT NULL DEFAULT 'PENDIENTE',
  creada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_alerta_producto
    FOREIGN KEY (producto_id) REFERENCES productos(id)
    ON DELETE CASCADE
);

-- 6. Promociones y rebajas
CREATE TABLE IF NOT EXISTS promociones (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  tipo_promo ENUM('PORCENTAJE', 'MONTO_FIJO', '2X1', 'LLEVA_3_PAGA_2') NOT NULL,
  valor_descuento DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  codigo_promo VARCHAR(40) NULL UNIQUE,
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  activa TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS promocion_productos (
  promocion_id INT NOT NULL,
  producto_id INT NOT NULL,
  PRIMARY KEY (promocion_id, producto_id),
  CONSTRAINT fk_pp_promocion FOREIGN KEY (promocion_id) REFERENCES promociones(id) ON DELETE CASCADE,
  CONSTRAINT fk_pp_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

-- 7. Carrito de compras
CREATE TABLE IF NOT EXISTS carritos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_token VARCHAR(100) NOT NULL UNIQUE,
  estado ENUM('ACTIVO', 'CONVERTIDO', 'ABANDONADO') NOT NULL DEFAULT 'ACTIVO',
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS carrito_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  carrito_id INT NOT NULL,
  producto_id INT NOT NULL,
  cantidad INT NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(10,2) NOT NULL,
  descuento_aplicado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT fk_ci_carrito FOREIGN KEY (carrito_id) REFERENCES carritos(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

-- 8. Pedidos / Ventas confirmadas
CREATE TABLE IF NOT EXISTS pedidos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_nombre VARCHAR(120) NOT NULL,
  cliente_telefono VARCHAR(40) NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  descuento_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL,
  estado ENUM('PENDIENTE', 'CONFIRMADO', 'DESPACHADO', 'CANCELADO') NOT NULL DEFAULT 'CONFIRMADO',
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS detalle_pedido (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pedido_id INT NOT NULL,
  producto_id INT NOT NULL,
  cantidad INT NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,
  descuento_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  subtotal_linea DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_dp_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
  CONSTRAINT fk_dp_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE RESTRICT
);

-- Datos iniciales de prueba para Ámbar Accesorios
INSERT INTO proveedores (nombre_proveedor, contacto_nombre, telefono, correo, especialidad_material, tiempo_entrega_dias) VALUES
('Oro Laminado del Caribe', 'Laura Méndez', '3001112233', 'ventas@orolaminado-ej.com', 'oro laminado', 2),
('Platería & Rodio Premium', 'Andrés Gómez', '3004445566', 'pedidos@plateriarodio-ej.com', 'plata', 3),
('Distribuidora Rodio Fino', 'Camila Ruiz', '3007778899', 'logistica@rodiofino-ej.com', 'rodio', 2),
('Complementos & Moda Mayorista', 'Jorge Torres', '3009990011', 'compras@complementos-ej.com', 'varios/complementos', 4);

INSERT INTO productos (sku, nombre, tipo_producto, material, stock_actual, stock_minimo, stock_objetivo, precio_costo, precio_venta, descuento_porcentaje, proveedor_id) VALUES
('AMB-CAD-001', 'Cadena tejido cubano 50cm', 'cadenas', 'oro laminado', 2, 5, 12, 28000.00, 58000.00, 10.00, 1),
('AMB-ARE-002', 'Areticos topo circón blanco', 'areticos', 'plata', 0, 5, 15, 12000.00, 28000.00, 0.00, 2),
('AMB-MAN-003', 'Manilla rígida trenzada', 'manillas', 'rodio', 8, 5, 12, 18500.00, 42000.00, 15.00, 3),
('AMB-ESC-004', 'Escapulario clásico doble cara', 'escapulario', 'oro laminado', 4, 5, 10, 24000.00, 52000.00, 0.00, 1),
('AMB-BOL-005', 'Bolso crossbody acolchado negro', 'bolsos', 'complementos/otros', 6, 5, 10, 45000.00, 95000.00, 20.00, 4),
('AMB-GAF-006', 'Gafas de sol UV400 marco dorado', 'gafas', 'complementos/otros', 3, 5, 10, 22000.00, 49000.00, 0.00, 4),
('AMB-REL-007', 'Reloj pulso malla metálica plateado', 'relojes', 'rodio', 9, 5, 10, 55000.00, 115000.00, 5.00, 3);

INSERT INTO alertas_reabastecimiento (producto_id, tipo_alerta, cantidad_faltante, estado) VALUES
(1, 'STOCK_MENOR_5', 10, 'PENDIENTE'),
(2, 'AGOTADO', 15, 'PENDIENTE'),
(4, 'STOCK_MENOR_5', 6, 'PENDIENTE'),
(6, 'STOCK_MENOR_5', 7, 'PENDIENTE');

INSERT INTO promociones (nombre, tipo_promo, valor_descuento, codigo_promo, fecha_inicio, fecha_fin, activa) VALUES
('Semana Ámbar 10% Extra', 'PORCENTAJE', 10.00, 'AMBAR10', '2026-11-01', '2026-12-31', 1);
