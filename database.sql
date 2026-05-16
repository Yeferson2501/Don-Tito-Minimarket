-- ╔══════════════════════════════════════════════════════════════╗
-- ║     MINIMARKET DON TITO — Script MySQL para XAMPP           ║
-- ╚══════════════════════════════════════════════════════════════╝

-- Desactivar checks de FK durante la carga
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS minimarket_don_tito
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE minimarket_don_tito;

-- ─── Limpiar tablas (orden FK) ──────────────────────────────────
DROP TABLE IF EXISTS detalle_ventas;
DROP TABLE IF EXISTS anomalias;
DROP TABLE IF EXISTS ventas;
DROP TABLE IF EXISTS promociones;
DROP TABLE IF EXISTS productos;
DROP TABLE IF EXISTS categorias;
DROP TABLE IF EXISTS usuarios;

-- Reactivar checks
SET FOREIGN_KEY_CHECKS = 1;

-- ─── TABLA: categorias ──────────────────────────────────────────
CREATE TABLE categorias (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(60)   NOT NULL UNIQUE,
    descripcion TEXT,
    activo      TINYINT(1)    NOT NULL DEFAULT 1,
    creado_en   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── TABLA: usuarios ────────────────────────────────────────────
CREATE TABLE usuarios (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(100)  NOT NULL,
    email     VARCHAR(120)  NOT NULL UNIQUE,
    rol       ENUM('admin','cajero','bodeguero') NOT NULL DEFAULT 'cajero',
    activo    TINYINT(1)    NOT NULL DEFAULT 1,
    creado_en DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── TABLA: productos ───────────────────────────────────────────
CREATE TABLE productos (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    codigo         VARCHAR(20)    NOT NULL UNIQUE,
    nombre         VARCHAR(120)   NOT NULL,
    id_categoria   INT            NOT NULL,
    precio         DECIMAL(12,2)  NOT NULL CHECK (precio > 0),
    stock          INT            NOT NULL DEFAULT 0,
    stock_minimo   INT            NOT NULL DEFAULT 5,
    vencimiento    DATE,
    imagen_url     TEXT,
    activo         TINYINT(1)     NOT NULL DEFAULT 1,
    creado_en      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_prod_cat FOREIGN KEY (id_categoria) REFERENCES categorias(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_productos_vencimiento ON productos(vencimiento);
CREATE INDEX idx_productos_categoria   ON productos(id_categoria);
CREATE INDEX idx_productos_stock       ON productos(stock);

-- ─── TABLA: promociones ─────────────────────────────────────────
CREATE TABLE promociones (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    id_producto   INT            NOT NULL,
    descuento_pct DECIMAL(5,2)   NOT NULL,
    precio_promo  DECIMAL(12,2)  NOT NULL,
    motivo        VARCHAR(50)    NOT NULL DEFAULT 'vencimiento',
    activo        TINYINT(1)     NOT NULL DEFAULT 1,
    generada_ia   TINYINT(1)     NOT NULL DEFAULT 1,
    vigencia_desde DATE          NOT NULL DEFAULT (CURDATE()),
    vigencia_hasta DATE,
    creado_en     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_promo_prod FOREIGN KEY (id_producto) REFERENCES productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── TABLA: ventas ──────────────────────────────────────────────
CREATE TABLE ventas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    codigo      VARCHAR(20)   NOT NULL UNIQUE,
    id_usuario  INT,
    total       DECIMAL(12,2) NOT NULL,
    metodo_pago ENUM('efectivo','nequi','daviplata','tarjeta','otro') NOT NULL DEFAULT 'efectivo',
    con_promo   TINYINT(1)    NOT NULL DEFAULT 0,
    fecha       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_venta_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_ventas_fecha ON ventas(fecha);

-- ─── TABLA: detalle_ventas ──────────────────────────────────────
CREATE TABLE detalle_ventas (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    id_venta      INT            NOT NULL,
    id_producto   INT            NOT NULL,
    cantidad      INT            NOT NULL,
    precio_unit   DECIMAL(12,2)  NOT NULL,
    descuento_pct DECIMAL(5,2)   NOT NULL DEFAULT 0,
    subtotal      DECIMAL(12,2)  AS (cantidad * precio_unit * (1 - descuento_pct / 100)) STORED,
    CONSTRAINT fk_det_venta FOREIGN KEY (id_venta)    REFERENCES ventas(id)   ON DELETE CASCADE,
    CONSTRAINT fk_det_prod  FOREIGN KEY (id_producto) REFERENCES productos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── TABLA: anomalias ───────────────────────────────────────────
CREATE TABLE anomalias (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    id_venta     INT          NOT NULL,
    score        DECIMAL(8,4),
    algoritmo    VARCHAR(50)  NOT NULL DEFAULT 'IsolationForest',
    descripcion  TEXT,
    revisado     TINYINT(1)   NOT NULL DEFAULT 0,
    detectado_en DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_anom_venta FOREIGN KEY (id_venta) REFERENCES ventas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── VISTA: productos próximos a vencer ─────────────────────────
CREATE OR REPLACE VIEW v_proximos_vencer AS
SELECT
    p.id, p.codigo, p.nombre,
    c.nombre          AS categoria,
    p.precio, p.stock, p.vencimiento,
    DATEDIFF(p.vencimiento, CURDATE()) AS dias_restantes,
    CASE
        WHEN p.vencimiento < CURDATE()                               THEN 'Vencido'
        WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 2  DAY)  THEN 'Urgente'
        WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 7  DAY)  THEN 'Por vencer'
        WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)  THEN 'Próximo'
        ELSE 'Normal'
    END AS estado
FROM productos p
JOIN categorias c ON c.id = p.id_categoria
WHERE p.activo = 1
ORDER BY dias_restantes ASC;

-- ════════════════════════════════════════════════════════════════
-- DATOS SEMILLA  (orden: categorias → usuarios → productos → ...)
-- ════════════════════════════════════════════════════════════════

INSERT INTO categorias (nombre, descripcion) VALUES
    ('Lácteos',    'Leche, yogur, queso y derivados'),
    ('Panadería',  'Pan, galletas y productos de horno'),
    ('Bebidas',    'Jugos, gaseosas, agua y café'),
    ('Granos',     'Arroz, frijoles, lentejas y azúcar'),
    ('Aceites',    'Aceites de cocina y condimentos'),
    ('Aseo',       'Shampoo, jabón y productos de limpieza'),
    ('Enlatados',  'Atún, sardinas y vegetales en lata'),
    ('Snacks',     'Galletas, papas y dulces');

INSERT INTO usuarios (nombre, email, rol) VALUES
    ('Don Tito',    'tito@minimarket.co',    'admin'),
    ('María López', 'cajera1@minimarket.co', 'cajero'),
    ('Pedro Ruiz',  'bodega@minimarket.co',  'bodeguero');

INSERT INTO productos (codigo, nombre, id_categoria, precio, stock, stock_minimo, vencimiento) VALUES
    ('P-0001', 'Leche entera 1L',        1,  3200,  24, 10, DATE_ADD(CURDATE(), INTERVAL 0   DAY)),
    ('P-0002', 'Yogur fresa 200g',       1,  1900,  18,  8, DATE_ADD(CURDATE(), INTERVAL 1   DAY)),
    ('P-0003', 'Queso doble crema 250g', 1,  8500,  10,  5, DATE_ADD(CURDATE(), INTERVAL 4   DAY)),
    ('P-0004', 'Pan tajado integral',    2,  4500,   6,  5, DATE_ADD(CURDATE(), INTERVAL 2   DAY)),
    ('P-0005', 'Jugo naranja 1L',        3,  4200,  30, 10, DATE_ADD(CURDATE(), INTERVAL 6   DAY)),
    ('P-0006', 'Arroz blanco 500g',      4,  2800, 120, 30, DATE_ADD(CURDATE(), INTERVAL 187 DAY)),
    ('P-0007', 'Aceite girasol 500ml',   5,  8500,  45, 15, DATE_ADD(CURDATE(), INTERVAL 267 DAY)),
    ('P-0008', 'Azúcar blanca 500g',     4,  3100,  80, 20, DATE_ADD(CURDATE(), INTERVAL 150 DAY)),
    ('P-0009', 'Shampoo 400ml',          6, 12000,   3,  5, DATE_ADD(CURDATE(), INTERVAL 450 DAY)),
    ('P-0010', 'Jabón de baño x3',       6,  2200,  22,  8, DATE_ADD(CURDATE(), INTERVAL 200 DAY)),
    ('P-0011', 'Atún lata 170g',         7,  4800,  55, 15, DATE_ADD(CURDATE(), INTERVAL 300 DAY)),
    ('P-0012', 'Frijoles negros 500g',   4,  3600,  70, 20, DATE_ADD(CURDATE(), INTERVAL 240 DAY)),
    ('P-0013', 'Café molido 250g',       3,  9500,  15,  5, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
    ('P-0014', 'Galletas vainilla 200g', 8,  2800,  40, 10, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
    ('P-0015', 'Leche condensada 397g',  1,  5200,   8,  4, DATE_ADD(CURDATE(), INTERVAL 365 DAY));

-- Solo insertar promociones para productos que SÍ tienen descuento > 0
INSERT INTO promociones (id_producto, descuento_pct, precio_promo, motivo, vigencia_hasta)
SELECT
    p.id,
    CASE
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 0  THEN 50
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 1  THEN 30
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 3  THEN 25
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 7  THEN 20
        ELSE 10
    END AS descuento_pct,
    ROUND(p.precio * (1 - CASE
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 0  THEN 0.50
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 1  THEN 0.30
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 3  THEN 0.25
        WHEN DATEDIFF(p.vencimiento, CURDATE()) <= 7  THEN 0.20
        ELSE 0.10
    END), -1) AS precio_promo,
    'vencimiento',
    p.vencimiento
FROM productos p
WHERE DATEDIFF(p.vencimiento, CURDATE()) <= 14;  -- solo los que vencen pronto

INSERT INTO ventas (codigo, id_usuario, total, metodo_pago, con_promo, fecha) VALUES
    ('V-00001', 1, 12400, 'efectivo',  0, DATE_SUB(NOW(), INTERVAL 7 HOUR)),
    ('V-00002', 2,  8700, 'nequi',     1, DATE_SUB(NOW(), INTERVAL 6 HOUR)),
    ('V-00003', 2, 44000, 'efectivo',  0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
    ('V-00004', 1,  5200, 'daviplata', 1, DATE_SUB(NOW(), INTERVAL 4 HOUR)),
    ('V-00005', 2,  3100, 'efectivo',  0, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
    ('V-00006', 1, 29800, 'nequi',     0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
    ('V-00007', 2,  7600, 'efectivo',  1, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
    ('V-00008', 1, 15200, 'tarjeta',   0, DATE_SUB(NOW(), INTERVAL 30 MINUTE));

INSERT INTO detalle_ventas (id_venta, id_producto, cantidad, precio_unit, descuento_pct) VALUES
    (1, 1, 2, 3200, 50),
    (1, 4, 1, 4500, 25);
