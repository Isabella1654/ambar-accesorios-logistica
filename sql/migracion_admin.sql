USE ambar_accesorios_db;

-- 1. Usuarios administrativos con hash seguro
CREATE TABLE IF NOT EXISTS usuarios_admin (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nombre_completo VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  rol VARCHAR(40) NOT NULL DEFAULT 'ADMINISTRADOR',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  ultimo_acceso TIMESTAMP NULL,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Categorías administrables
CREATE TABLE IF NOT EXISTS categorias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL UNIQUE,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Materiales administrables
CREATE TABLE IF NOT EXISTS materiales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL UNIQUE,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 4. Configuración global del negocio (regla de máximo y umbral de alerta)
CREATE TABLE IF NOT EXISTS configuracion_sistema (
  clave VARCHAR(60) PRIMARY KEY,
  valor VARCHAR(120) NOT NULL,
  descripcion VARCHAR(255) NULL,
  actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO configuracion_sistema (clave, valor, descripcion) VALUES
('stock_maximo_default', '5', 'Máximo inicial configurable de unidades por referencia'),
('umbral_alerta_default', '2', 'Umbral de unidades para activar alerta de stock bajo (<= 2)'),
('nombre_tienda', 'Ámbar Accesorios', 'Nombre comercial del sistema administrativo');

INSERT IGNORE INTO categorias (nombre) VALUES
('Aretes'),
('Cadenas'),
('Pulseras'),
('Anillos'),
('Collares'),
('Dijes'),
('Otros accesorios');

INSERT IGNORE INTO materiales (nombre) VALUES
('Oro laminado'),
('Rodio'),
('Plata'),
('Otros materiales');

-- 5. Ajustes en tabla productos conservando datos existentes
ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS categoria_id INT NULL AFTER nombre,
  ADD COLUMN IF NOT EXISTS material_id INT NULL AFTER categoria_id,
  ADD COLUMN IF NOT EXISTS stock_maximo INT NOT NULL DEFAULT 5 AFTER stock_actual,
  ADD COLUMN IF NOT EXISTS umbral_alerta INT NOT NULL DEFAULT 2 AFTER stock_maximo,
  ADD COLUMN IF NOT EXISTS promo_activa TINYINT(1) NOT NULL DEFAULT 1 AFTER descuento_porcentaje,
  ADD COLUMN IF NOT EXISTS activo TINYINT(1) NOT NULL DEFAULT 1 AFTER proveedor_id;

-- Mapear categorías antiguas a la nueva tabla categorias
UPDATE productos p
JOIN categorias c ON c.nombre = 'Aretes'
SET p.categoria_id = c.id
WHERE p.categoria_id IS NULL AND p.tipo_producto = 'areticos';

UPDATE productos p
JOIN categorias c ON c.nombre = 'Cadenas'
SET p.categoria_id = c.id
WHERE p.categoria_id IS NULL AND p.tipo_producto = 'cadenas';

UPDATE productos p
JOIN categorias c ON c.nombre = 'Pulseras'
SET p.categoria_id = c.id
WHERE p.categoria_id IS NULL AND p.tipo_producto = 'manillas';

UPDATE productos p
JOIN categorias c ON c.nombre = 'Dijes'
SET p.categoria_id = c.id
WHERE p.categoria_id IS NULL AND p.tipo_producto = 'escapulario';

UPDATE productos p
JOIN categorias c ON c.nombre = 'Otros accesorios'
SET p.categoria_id = c.id
WHERE p.categoria_id IS NULL;

-- Mapear materiales antiguos a la nueva tabla materiales
UPDATE productos p
JOIN materiales m ON LOWER(m.nombre) = LOWER(p.material)
SET p.material_id = m.id
WHERE p.material_id IS NULL;

UPDATE productos p
JOIN materiales m ON m.nombre = 'Otros materiales'
SET p.material_id = m.id
WHERE p.material_id IS NULL;

-- Ajustar existencias iniciales a la regla de negocio (máximo 5 unidades)
UPDATE productos
SET stock_maximo = 5,
    umbral_alerta = 2,
    stock_actual = LEAST(stock_actual, 5),
    promo_activa = IF(descuento_porcentaje > 0, 1, 0);

-- Claves foráneas e índices
ALTER TABLE productos
  ADD INDEX idx_prod_categoria (categoria_id),
  ADD INDEX idx_prod_material (material_id),
  ADD INDEX idx_prod_activo (activo);

-- Actualizar enum de alertas para reflejar STOCK_BAJO configurable
ALTER TABLE alertas_reabastecimiento
  MODIFY COLUMN tipo_alerta ENUM('STOCK_BAJO', 'STOCK_MENOR_5', 'AGOTADO', 'DISMINUCION') NOT NULL;

UPDATE alertas_reabastecimiento SET tipo_alerta = 'STOCK_BAJO' WHERE tipo_alerta = 'STOCK_MENOR_5';