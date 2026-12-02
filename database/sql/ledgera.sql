-- =====================================================================
-- LEDGERA · BASE DE DATOS COMPLETA
-- Un solo archivo: crea la base 'ledgera' con todas sus tablas, vistas,
-- reglas y datos de prueba.
--
-- CÓMO USARLO (MySQL Workbench / XAMPP)
--   1. Abrir este archivo y ejecutarlo completo con el rayo (⚡).
--   2. En la terminal del proyecto:  php artisan ledgera:cifrar-datos
--      (cifra con AES-256 las cédulas y teléfonos de los datos de prueba).
--   ⚠ BORRA la base 'ledgera' y la crea de nuevo: se pierden los datos.
--     Úsalo solo en el PC de desarrollo.
--
-- CÓMO SE MANTIENE
--   Cuando haya un cambio en la base, se edita AQUÍ MISMO (en la tabla que
--   corresponda), no en archivos aparte.
--
-- REGLAS DE DISEÑO (para sustentación)
--  R1. Ningún dato derivado se guarda a mano (saldos, estados de pago, saldo de
--      crédito): se calculan en vistas. Excepciones aceptadas y justificadas:
--      stock_actual, id_puesto en tablas transaccionales, jornadas_caja.estado,
--      stock_antes/stock_despues, valor_acordado (ver comentarios).
--  R2. Aislamiento por puesto (RF-002 c.7): toda tabla transaccional lleva
--      id_puesto y sus FK son COMPUESTAS (id, id_puesto). La BD impide mezclar puestos.
--  R3. Registros financieros inmutables: abonos, cierres, ajustes y auditoría no
--      se editan ni se borran (triggers). Las correcciones son filas nuevas.
--  R4. La lógica transaccional vive en Laravel (DB::transaction + lockForUpdate).
--      La BD garantiza integridad estructural, no flujos.
--
-- CONTENIDO
--   1. Seguridad, maestros, productos, caja, ventas, fiado, egresos, auditoría
--   2. Vistas (cálculos)
--   3. Cierre del puesto (consolidado del día)
--   4. Ajustes después del cierre (RF-016)
--   5. Datos de prueba (catálogo real de Corabastos y 9 días de operación que cuadran)
-- =====================================================================

SET NAMES utf8mb4;
DROP DATABASE IF EXISTS ledgera;
CREATE DATABASE ledgera CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ledgera;

-- ============================ SEGURIDAD ============================
CREATE TABLE puestos (
  id_puesto        INT AUTO_INCREMENT PRIMARY KEY,
  nombre_puesto    VARCHAR(100) NOT NULL,
  ubicacion_bodega VARCHAR(100) NOT NULL DEFAULT 'Bodega 21 - Corabastos',
  umbral_descuadre DECIMAL(12,2) NOT NULL DEFAULT 1000.00,   -- RF-015 c.4
  estado           ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  fecha_creacion   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_puesto_nombre_bodega UNIQUE (nombre_puesto, ubicacion_bodega),
  CONSTRAINT chk_puesto_umbral CHECK (umbral_descuadre >= 0)
) ENGINE=InnoDB COMMENT='Puestos comerciales';

CREATE TABLE usuarios (
  id_usuario         INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto          INT NULL,
  usuario            VARCHAR(50)  NOT NULL,
  nombre_completo    VARCHAR(150) NOT NULL,
  -- Cifrada con AES-256 por Laravel (Ley 1581). La huella (HMAC-SHA256) permite
  -- impedir cédulas repetidas sin guardar el número legible.
  num_identificacion      VARCHAR(300) NOT NULL,
  num_identificacion_hash CHAR(64) NULL,
  password_hash      VARCHAR(255) NOT NULL,
  rol                ENUM('Administrador','Dueno','Vendedor') NOT NULL,
  -- Vendedor de confianza: recibe algunos poderes del Dueño (pagar y gestionar
  -- proveedores, gestionar productos, ajustes del cierre). Lo activa el Dueño.
  es_encargado       BOOLEAN  NOT NULL DEFAULT FALSE,
  encargado_desde    DATETIME NULL,
  estado             ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  intentos_fallidos  INT NOT NULL DEFAULT 0,
  bloqueado_hasta    DATETIME NULL,
  debe_cambiar_clave BOOLEAN NOT NULL DEFAULT TRUE,
  fecha_creacion     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Solo tiene valor si es Dueño activo: el UNIQUE garantiza 1 Dueño activo por puesto
  dueno_activo_puesto INT GENERATED ALWAYS AS
      (IF(rol = 'Dueno' AND estado = 'Activo', id_puesto, NULL)) VIRTUAL,
  CONSTRAINT uk_usuario_nombre         UNIQUE (usuario),
  CONSTRAINT uk_usuario_identificacion UNIQUE (num_identificacion_hash),
  CONSTRAINT uk_un_dueno_activo        UNIQUE (dueno_activo_puesto),
  CONSTRAINT fk_usuario_puesto FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
  CONSTRAINT chk_usuario_intentos CHECK (intentos_fallidos >= 0),
  CONSTRAINT chk_encargado_solo_vendedor CHECK (es_encargado = FALSE OR rol = 'Vendedor'),
  CONSTRAINT chk_usuario_rol_puesto CHECK (
    (rol = 'Administrador' AND id_puesto IS NULL) OR
    (rol IN ('Dueno','Vendedor') AND id_puesto IS NOT NULL))
) ENGINE=InnoDB COMMENT='Usuarios y roles';

-- ============================ MAESTROS =============================
CREATE TABLE proveedores (
  id_proveedor         INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto            INT NOT NULL,
  nombre_razon_social  VARCHAR(150) NOT NULL,
  telefono             VARCHAR(300) NULL,          -- cifrado AES-256 (Ley 1581)
  contacto_principal   VARCHAR(100) NULL,
  estado               ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  consentimiento_datos DATETIME NULL,           -- pendiente de decisión (RNF-013)
  fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_proveedor_nombre    UNIQUE (id_puesto, nombre_razon_social),
  CONSTRAINT uk_proveedor_id_puesto UNIQUE (id_proveedor, id_puesto),
  CONSTRAINT fk_proveedor_puesto FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto)
) ENGINE=InnoDB COMMENT='Proveedores de mercancía';

CREATE TABLE clientes (
  id_cliente           INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto            INT NOT NULL,
  nombre_completo      VARCHAR(150) NOT NULL,
  telefono             VARCHAR(300) NOT NULL,      -- cifrado AES-256 (Ley 1581)
  telefono_hash        CHAR(64) NULL,              -- huella: evita repetidos y permite buscar
  plazo_credito_dias   INT NOT NULL DEFAULT 15,
  estado               ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  consentimiento_datos DATETIME NOT NULL,        -- Ley 1581: sin consentimiento no se guarda
  fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_cliente_telefono  UNIQUE (id_puesto, telefono_hash),
  CONSTRAINT uk_cliente_id_puesto UNIQUE (id_cliente, id_puesto),
  CONSTRAINT fk_cliente_puesto FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
  CONSTRAINT chk_cliente_plazo CHECK (plazo_credito_dias > 0)
) ENGINE=InnoDB COMMENT='Clientes de crédito (fiado)';

CREATE TABLE productos (
  id_producto     INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto       INT NOT NULL,
  nombre_producto VARCHAR(100) NOT NULL,
  descripcion     TEXT NULL,
  estado          ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  CONSTRAINT uk_producto UNIQUE (id_puesto, nombre_producto),
  CONSTRAINT fk_producto_puesto FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto)
) ENGINE=InnoDB COMMENT='Catálogo base';

-- Tipo (variedad) de cada producto. Ej.: Papa -> Pastusa, Criolla.
CREATE TABLE tipos_producto (
  id_tipo     INT AUTO_INCREMENT PRIMARY KEY,
  id_producto INT NOT NULL,
  nombre_tipo VARCHAR(100) NOT NULL,
  CONSTRAINT uk_tipo_producto UNIQUE (id_producto, nombre_tipo),
  CONSTRAINT fk_tipo_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto)
) ENGINE=InnoDB COMMENT='Tipos (variedades) de cada producto';

-- Presentación de cada tipo, con su stock y precio. Ej.: Pastusa -> Bulto 50 kg.
-- (La tabla conserva el nombre inventario_calidades para no romper el código.)
CREATE TABLE inventario_calidades (
  id_inventario       INT AUTO_INCREMENT PRIMARY KEY,
  id_tipo             INT NOT NULL,
  unidad_comercial    VARCHAR(30) NOT NULL,          -- presentación: bulto, canastilla, kilo...
  -- Saldo materializado (desnormalización aceptada: RNF-010 < 500 ms y lock por fila).
  -- Solo lo modifica Laravel dentro de una transacción; puede ser negativo (RF-010).
  stock_actual        INT NOT NULL DEFAULT 0,
  stock_minimo        INT NOT NULL DEFAULT 0,
  precio_venta_diario DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT uk_tipo_presentacion UNIQUE (id_tipo, unidad_comercial),
  CONSTRAINT fk_inventario_tipo FOREIGN KEY (id_tipo) REFERENCES tipos_producto (id_tipo),
  CONSTRAINT chk_inv_minimo CHECK (stock_minimo >= 0),
  CONSTRAINT chk_inv_precio CHECK (precio_venta_diario >= 0)
) ENGINE=InnoDB COMMENT='Inventario por presentación de cada tipo';

-- ============================ CAJA: JORNADA (RF-020) ===============
CREATE TABLE jornadas_caja (
  id_jornada          INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto           INT NOT NULL,
  id_usuario_apertura INT NOT NULL,
  efectivo_inicial    DECIMAL(12,2) NOT NULL,
  efectivo_sugerido   DECIMAL(12,2) NULL,        -- precargado del último cierre (RF-020 c.1)
  -- 'estado' es redundante con la existencia de un cierre, pero habilita el UNIQUE de
  -- "una caja abierta por persona". Lo pasa a 'Cerrada' el trigger de cierres_caja.
  estado              ENUM('Abierta','Cerrada') NOT NULL DEFAULT 'Abierta',
  fecha_apertura      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_operativa     DATE GENERATED ALWAYS AS (DATE(fecha_apertura)) STORED,  -- RF-020 c.2
  -- Cajas independientes: cada persona tiene su propia caja; solo una abierta a la vez
  abierta_usuario     INT GENERATED ALWAYS AS (IF(estado = 'Abierta', id_usuario_apertura, NULL)) VIRTUAL,
  CONSTRAINT uk_jornada_abierta_usuario UNIQUE (abierta_usuario),
  CONSTRAINT uk_jornada_id_puesto   UNIQUE (id_jornada, id_puesto),
  CONSTRAINT fk_jornada_puesto  FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
  CONSTRAINT fk_jornada_usuario FOREIGN KEY (id_usuario_apertura) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_jornada_inicial CHECK (efectivo_inicial >= 0),
  INDEX idx_jornada_puesto_fecha (id_puesto, fecha_operativa)
) ENGINE=InnoDB COMMENT='Caja de una persona; puede cruzar medianoche';

-- ============================ COMPRAS ==============================
CREATE TABLE entradas_mercancia (
  id_entrada        INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto         INT NOT NULL,
  id_proveedor      INT NOT NULL,
  id_usuario        INT NOT NULL,
  documento_soporte VARCHAR(50) NOT NULL,        -- si no lo digitan, Laravel genera uno interno
  valor_acordado    DECIMAL(12,2) NOT NULL,      -- RF-006 c.4: se conserva junto al total calculado
  fecha_entrada     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_entrada_doc UNIQUE (id_proveedor, documento_soporte),
  CONSTRAINT uk_entrada_id_puesto UNIQUE (id_entrada, id_puesto),
  CONSTRAINT fk_entrada_proveedor FOREIGN KEY (id_proveedor, id_puesto)
      REFERENCES proveedores (id_proveedor, id_puesto),
  CONSTRAINT fk_entrada_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_entrada_valor CHECK (valor_acordado > 0),
  INDEX idx_entradas_puesto_fecha (id_puesto, fecha_entrada)
) ENGINE=InnoDB COMMENT='Factura de compra (saldo y estado de pago: ver v_entradas_saldo)';

CREATE TABLE detalle_entrada (
  id_detalle_entrada INT AUTO_INCREMENT PRIMARY KEY,
  id_entrada         INT NOT NULL,
  id_inventario      INT NOT NULL,
  cantidad_recibida  INT NOT NULL,
  costo_unitario     DECIMAL(12,2) NOT NULL,
  subtotal DECIMAL(14,2) GENERATED ALWAYS AS (cantidad_recibida * costo_unitario) STORED,
  CONSTRAINT fk_detent_entrada FOREIGN KEY (id_entrada)    REFERENCES entradas_mercancia (id_entrada),
  CONSTRAINT fk_detent_inv     FOREIGN KEY (id_inventario) REFERENCES inventario_calidades (id_inventario),
  CONSTRAINT chk_detent CHECK (cantidad_recibida > 0 AND costo_unitario > 0)
) ENGINE=InnoDB COMMENT='Líneas de la factura de compra';

-- ============================ VENTAS Y FIADO =======================
CREATE TABLE ventas (
  id_venta       INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto      INT NOT NULL,
  id_jornada     INT NOT NULL,
  id_usuario     INT NOT NULL,
  id_cliente     INT NULL,
  canal          ENUM('Mostrador','Domicilio') NOT NULL DEFAULT 'Mostrador',
  total_venta    DECIMAL(12,2) NOT NULL,
  monto_efectivo DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  monto_digital  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  medio_digital  ENUM('Nequi','Daviplata','Bre-B') NULL,
  monto_credito  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  estado         ENUM('Confirmada','Anulada') NOT NULL DEFAULT 'Confirmada',
  fecha_venta    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_venta_id_puesto UNIQUE (id_venta, id_puesto),
  CONSTRAINT fk_venta_jornada FOREIGN KEY (id_jornada, id_puesto)
      REFERENCES jornadas_caja (id_jornada, id_puesto),
  CONSTRAINT fk_venta_cliente FOREIGN KEY (id_cliente, id_puesto)
      REFERENCES clientes (id_cliente, id_puesto),
  CONSTRAINT fk_venta_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_venta_montos CHECK (
      total_venta > 0 AND monto_efectivo >= 0 AND monto_digital >= 0 AND monto_credito >= 0
      AND monto_efectivo + monto_digital + monto_credito = total_venta),
  CONSTRAINT chk_venta_digital CHECK (
      (monto_digital > 0 AND medio_digital IS NOT NULL) OR (monto_digital = 0 AND medio_digital IS NULL)),
  CONSTRAINT chk_venta_credito CHECK (monto_credito = 0 OR id_cliente IS NOT NULL),
  INDEX idx_ventas_puesto_fecha (id_puesto, fecha_venta)
) ENGINE=InnoDB COMMENT='Ventas de contado, crédito y mixtas';

CREATE TABLE detalle_venta (
  id_detalle_venta INT AUTO_INCREMENT PRIMARY KEY,
  id_venta         INT NOT NULL,
  id_inventario    INT NOT NULL,
  cantidad_vendida INT NOT NULL,
  precio_unitario  DECIMAL(12,2) NOT NULL,
  subtotal DECIMAL(14,2) GENERATED ALWAYS AS (cantidad_vendida * precio_unitario) STORED,
  CONSTRAINT fk_detven_venta FOREIGN KEY (id_venta)      REFERENCES ventas (id_venta),
  CONSTRAINT fk_detven_inv   FOREIGN KEY (id_inventario) REFERENCES inventario_calidades (id_inventario),
  CONSTRAINT chk_detven CHECK (cantidad_vendida > 0 AND precio_unitario > 0)
) ENGINE=InnoDB COMMENT='Líneas de la venta';

-- Cliente y monto salen de la venta (no se repiten aquí). Se guarda solo lo que
-- NO es derivable: el plazo vigente al momento de la venta (RF-005 c.3, RF-013 c.5).
CREATE TABLE creditos_cliente (
  id_credito        INT AUTO_INCREMENT PRIMARY KEY,
  id_venta          INT NOT NULL,
  id_puesto         INT NOT NULL,
  plazo_dias        INT NOT NULL,
  fecha_vencimiento DATE NOT NULL,
  fecha_registro    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_credito_venta     UNIQUE (id_venta),
  CONSTRAINT uk_credito_id_puesto UNIQUE (id_credito, id_puesto),
  CONSTRAINT fk_credito_venta FOREIGN KEY (id_venta, id_puesto)
      REFERENCES ventas (id_venta, id_puesto),
  CONSTRAINT chk_credito CHECK (plazo_dias > 0),
  INDEX idx_credito_vencimiento (fecha_vencimiento)
) ENGINE=InnoDB COMMENT='Plazo y vencimiento por venta fiada (saldo/estado: ver v_creditos_saldo)';

CREATE TABLE abonos_cartera (
  id_abono       INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto      INT NOT NULL,
  id_jornada     INT NOT NULL,
  id_credito     INT NOT NULL,
  id_usuario     INT NOT NULL,
  medio_pago     ENUM('Efectivo','Nequi','Daviplata','Bre-B') NOT NULL DEFAULT 'Efectivo',
  monto_recibido DECIMAL(12,2) NOT NULL,
  monto_aplicado DECIMAL(12,2) NOT NULL,         -- recibido - aplicado = excedente (RF-012 c.3)
  fecha_abono    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_abono_id_puesto UNIQUE (id_abono, id_puesto),
  CONSTRAINT fk_abono_jornada FOREIGN KEY (id_jornada, id_puesto)
      REFERENCES jornadas_caja (id_jornada, id_puesto),
  CONSTRAINT fk_abono_credito FOREIGN KEY (id_credito, id_puesto)
      REFERENCES creditos_cliente (id_credito, id_puesto),
  CONSTRAINT fk_abono_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_abono CHECK (monto_recibido > 0 AND monto_aplicado >= 0 AND monto_aplicado <= monto_recibido)
) ENGINE=InnoDB COMMENT='Abonos inmutables';

CREATE TABLE abonos_correcciones (               -- RF-025
  id_correccion     INT AUTO_INCREMENT PRIMARY KEY,
  id_abono_original INT NOT NULL,
  id_abono_nuevo    INT NULL,
  id_puesto         INT NOT NULL,
  id_jornada        INT NOT NULL,                -- jornada donde ocurre la corrección
  id_usuario        INT NOT NULL,
  motivo            VARCHAR(255) NOT NULL,
  fecha_correccion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uk_correccion_original UNIQUE (id_abono_original),
  CONSTRAINT fk_corr_original FOREIGN KEY (id_abono_original, id_puesto)
      REFERENCES abonos_cartera (id_abono, id_puesto),
  CONSTRAINT fk_corr_nuevo FOREIGN KEY (id_abono_nuevo, id_puesto)
      REFERENCES abonos_cartera (id_abono, id_puesto),
  CONSTRAINT fk_corr_jornada FOREIGN KEY (id_jornada, id_puesto)
      REFERENCES jornadas_caja (id_jornada, id_puesto),
  CONSTRAINT fk_corr_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_corr CHECK (CHAR_LENGTH(TRIM(motivo)) > 0
      AND (id_abono_nuevo IS NULL OR id_abono_nuevo <> id_abono_original))
) ENGINE=InnoDB COMMENT='Reversión de abonos sin borrar el original';

-- ============================ EGRESOS (RF-014) =====================
CREATE TABLE egresos_caja (
  id_egreso    INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto    INT NOT NULL,
  id_jornada   INT NOT NULL,
  id_usuario   INT NOT NULL,
  id_proveedor INT NULL,
  categoria    ENUM('Pago_proveedor','Gasto_urgencia','Otros') NOT NULL,
  medio_pago   ENUM('Efectivo','Nequi','Daviplata','Bre-B') NOT NULL DEFAULT 'Efectivo',
  monto        DECIMAL(12,2) NOT NULL,
  nota         VARCHAR(255) NULL,
  soporte      VARCHAR(255) NULL,
  fecha_egreso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_egreso_jornada FOREIGN KEY (id_jornada, id_puesto)
      REFERENCES jornadas_caja (id_jornada, id_puesto),
  CONSTRAINT fk_egreso_proveedor FOREIGN KEY (id_proveedor, id_puesto)
      REFERENCES proveedores (id_proveedor, id_puesto),
  CONSTRAINT fk_egreso_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_egreso_monto CHECK (monto > 0),
  CONSTRAINT chk_egreso_categoria CHECK (
      (categoria = 'Pago_proveedor' AND id_proveedor IS NOT NULL)
      OR (categoria <> 'Pago_proveedor' AND id_proveedor IS NULL
          AND nota IS NOT NULL AND CHAR_LENGTH(TRIM(nota)) > 0)),
  INDEX idx_egresos_jornada (id_jornada)
) ENGINE=InnoDB COMMENT='Salidas de dinero';

-- Un egreso cubre varias facturas (RF-014 c.3-4).
-- Reglas en Laravel: sum(monto_aplicado) = egreso.monto; la entrada es del mismo proveedor;
-- monto_aplicado <= saldo vigente (bloquear la fila de entradas_mercancia con lockForUpdate).
CREATE TABLE pagos_proveedor_detalle (
  id_pago_detalle INT AUTO_INCREMENT PRIMARY KEY,
  id_egreso       INT NOT NULL,
  id_entrada      INT NOT NULL,
  monto_aplicado  DECIMAL(12,2) NOT NULL,
  CONSTRAINT uk_pago_egreso_entrada UNIQUE (id_egreso, id_entrada),
  CONSTRAINT fk_pagodet_egreso  FOREIGN KEY (id_egreso)  REFERENCES egresos_caja (id_egreso),
  CONSTRAINT fk_pagodet_entrada FOREIGN KEY (id_entrada) REFERENCES entradas_mercancia (id_entrada),
  CONSTRAINT chk_pagodet CHECK (monto_aplicado > 0)
) ENGINE=InnoDB COMMENT='Aplicación de un egreso a facturas de compra';

-- ============================ INVENTARIO: AJUSTES (RF-008) =========
CREATE TABLE ajustes_inventario (
  id_ajuste     INT AUTO_INCREMENT PRIMARY KEY,
  id_inventario INT NOT NULL,
  id_usuario    INT NOT NULL,
  tipo_ajuste   ENUM('Merma','Devolucion','Correccion_conteo') NOT NULL,
  cantidad      INT NOT NULL,
  stock_antes   INT NOT NULL,                    -- hecho histórico (kardex), no derivable después
  stock_despues INT NOT NULL,
  motivo        VARCHAR(255) NOT NULL,
  fecha_ajuste  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ajuste_inv     FOREIGN KEY (id_inventario) REFERENCES inventario_calidades (id_inventario),
  CONSTRAINT fk_ajuste_usuario FOREIGN KEY (id_usuario)    REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_ajuste CHECK (cantidad >= 0 AND (tipo_ajuste = 'Correccion_conteo' OR cantidad > 0)
      AND CHAR_LENGTH(TRIM(motivo)) > 0)
) ENGINE=InnoDB COMMENT='Mermas, devoluciones y correcciones de conteo';

-- ============================ CIERRE DE CAJA (RF-015) ==============
CREATE TABLE cierres_caja (
  id_cierre         INT AUTO_INCREMENT PRIMARY KEY,
  id_jornada        INT NOT NULL,
  id_puesto         INT NOT NULL,
  id_usuario        INT NOT NULL,
  efectivo_esperado DECIMAL(12,2) NOT NULL,      -- foto de lo que vio el usuario al cerrar
  efectivo_contado  DECIMAL(12,2) NOT NULL,
  umbral_aplicado   DECIMAL(12,2) NOT NULL,
  explicacion       VARCHAR(500) NULL,
  fecha_registro    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diferencia    DECIMAL(12,2) GENERATED ALWAYS AS (efectivo_contado - efectivo_esperado) STORED,
  con_descuadre TINYINT(1) GENERATED ALWAYS AS
      (ABS(efectivo_contado - efectivo_esperado) > umbral_aplicado) STORED,
  CONSTRAINT uk_cierre_jornada UNIQUE (id_jornada),
  CONSTRAINT fk_cierre_jornada FOREIGN KEY (id_jornada, id_puesto)
      REFERENCES jornadas_caja (id_jornada, id_puesto),
  CONSTRAINT fk_cierre_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_cierre_explicacion CHECK (
      ABS(efectivo_contado - efectivo_esperado) <= umbral_aplicado
      OR (explicacion IS NOT NULL AND CHAR_LENGTH(TRIM(explicacion)) > 0))
) ENGINE=InnoDB COMMENT='Cierre inmutable, 1:1 con jornada';

-- ============================ AUDITORÍA E INCIDENCIAS ==============
-- Sin dirección IP: es dato personal (Ley 1581) y el diseño original (001) la excluía.
CREATE TABLE auditoria (
  id_auditoria   BIGINT AUTO_INCREMENT PRIMARY KEY,
  id_usuario     INT NULL,                       -- NULL: login con usuario inexistente / sistema
  id_puesto      INT NULL,
  accion         VARCHAR(50) NOT NULL,
  entidad        VARCHAR(50) NULL,
  id_entidad     BIGINT NULL,
  valor_anterior JSON NULL,
  valor_nuevo    JSON NULL,
  motivo         VARCHAR(255) NULL,
  fecha          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_aud_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT fk_aud_puesto  FOREIGN KEY (id_puesto)  REFERENCES puestos (id_puesto),
  INDEX idx_aud_entidad (entidad, id_entidad),
  INDEX idx_aud_accion (accion),
  INDEX idx_aud_fecha (fecha)
) ENGINE=InnoDB COMMENT='Solo INSERT (RSM-007)';

CREATE TABLE incidencias (                       -- RSM-002 / RSM-003
  id_incidencia       INT AUTO_INCREMENT PRIMARY KEY,
  id_usuario          INT NOT NULL,
  id_puesto           INT NULL,
  modulo              VARCHAR(40) NOT NULL,
  descripcion         VARCHAR(500) NOT NULL,
  impacto             ENUM('Alto','Medio','Bajo') NOT NULL DEFAULT 'Medio',
  estado              ENUM('Abierta','En proceso','Resuelta') NOT NULL DEFAULT 'Abierta',
  fecha_reporte       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NULL,
  CONSTRAINT fk_inc_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT fk_inc_puesto  FOREIGN KEY (id_puesto)  REFERENCES puestos (id_puesto),
  INDEX idx_inc_estado (estado, impacto),
  INDEX idx_inc_fecha (fecha_reporte)
) ENGINE=InnoDB COMMENT='Problemas reportados por usuarios';

-- ============================ TRIGGERS (solo integridad) ===========
-- Inmutabilidad (R3)
CREATE TRIGGER trg_aud_no_update BEFORE UPDATE ON auditoria FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoría no se modifica.';
CREATE TRIGGER trg_aud_no_delete BEFORE DELETE ON auditoria FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoría no se borra.';
CREATE TRIGGER trg_abono_no_update BEFORE UPDATE ON abonos_cartera FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un abono no se modifica: se corrige con una reversión.';
CREATE TRIGGER trg_abono_no_delete BEFORE DELETE ON abonos_cartera FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un abono no se borra: se corrige con una reversión.';
CREATE TRIGGER trg_cierre_no_update BEFORE UPDATE ON cierres_caja FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un cierre confirmado no se modifica.';
CREATE TRIGGER trg_cierre_no_delete BEFORE DELETE ON cierres_caja FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un cierre confirmado no se borra.';

-- Mantiene coherente la redundancia controlada jornadas_caja.estado
CREATE TRIGGER trg_cierre_cierra_jornada AFTER INSERT ON cierres_caja FOR EACH ROW
  UPDATE jornadas_caja SET estado = 'Cerrada' WHERE id_jornada = NEW.id_jornada;

-- ============================ VISTAS ===============================
CREATE VIEW v_entradas_saldo AS
SELECT t.*, (t.valor_acordado - t.pagado) AS saldo_pendiente,
       CASE WHEN t.pagado = 0 THEN 'Pendiente'
            WHEN t.pagado >= t.valor_acordado THEN 'Pagado' ELSE 'Parcial' END AS estado_pago
FROM (SELECT e.id_entrada, e.id_puesto, e.id_proveedor, e.valor_acordado,
             COALESCE((SELECT SUM(d.subtotal) FROM detalle_entrada d
                       WHERE d.id_entrada = e.id_entrada), 0) AS total_calculado,
             COALESCE((SELECT SUM(p.monto_aplicado) FROM pagos_proveedor_detalle p
                       WHERE p.id_entrada = e.id_entrada), 0) AS pagado
      FROM entradas_mercancia e) t;

CREATE VIEW v_creditos_saldo AS
SELECT t.*,
       CASE WHEN t.estado_venta = 'Anulada' THEN 'Anulado'
            WHEN t.saldo_pendiente <= 0     THEN 'Pagado'
            ELSE 'Pendiente' END AS estado_credito
FROM (SELECT c.id_credito, c.id_puesto, c.id_venta, v.id_cliente,
             v.monto_credito AS monto_original, c.plazo_dias, c.fecha_vencimiento,
             v.monto_credito - COALESCE((SELECT SUM(a.monto_aplicado) FROM abonos_cartera a
                  WHERE a.id_credito = c.id_credito
                    AND NOT EXISTS (SELECT 1 FROM abonos_correcciones x
                                    WHERE x.id_abono_original = a.id_abono)), 0) AS saldo_pendiente,
             v.estado AS estado_venta
      FROM creditos_cliente c JOIN ventas v ON v.id_venta = c.id_venta) t;

CREATE VIEW v_cartera_vencida AS
SELECT s.id_credito, s.id_puesto, cl.nombre_completo, cl.telefono,
       s.fecha_vencimiento, DATEDIFF(CURDATE(), s.fecha_vencimiento) AS dias_mora,
       s.saldo_pendiente
FROM v_creditos_saldo s JOIN clientes cl ON cl.id_cliente = s.id_cliente
WHERE s.estado_credito = 'Pendiente' AND s.fecha_vencimiento < CURDATE();

-- Efectivo esperado por jornada (RF-015 c.1). Un abono revertido sigue contando en SU jornada;
-- la reversión resta en la jornada donde se registra la corrección (RF-025 c.6).
CREATE VIEW v_efectivo_jornada AS
SELECT t.*,
       t.efectivo_inicial + t.ventas_efectivo + t.abonos_efectivo
         - t.reversiones_efectivo - t.egresos_efectivo AS efectivo_esperado
FROM (SELECT j.id_jornada, j.id_puesto, j.efectivo_inicial,
        COALESCE((SELECT SUM(v.monto_efectivo) FROM ventas v
                  WHERE v.id_jornada = j.id_jornada AND v.estado = 'Confirmada'), 0) AS ventas_efectivo,
        COALESCE((SELECT SUM(v.monto_digital) FROM ventas v
                  WHERE v.id_jornada = j.id_jornada AND v.estado = 'Confirmada'), 0) AS ventas_digital,
        COALESCE((SELECT SUM(v.monto_credito) FROM ventas v
                  WHERE v.id_jornada = j.id_jornada AND v.estado = 'Confirmada'), 0) AS ventas_credito,
        COALESCE((SELECT SUM(a.monto_recibido) FROM abonos_cartera a
                  WHERE a.id_jornada = j.id_jornada AND a.medio_pago = 'Efectivo'), 0) AS abonos_efectivo,
        COALESCE((SELECT SUM(a.monto_recibido) FROM abonos_cartera a
                  WHERE a.id_jornada = j.id_jornada AND a.medio_pago <> 'Efectivo'), 0) AS abonos_digital,
        COALESCE((SELECT SUM(a.monto_recibido) FROM abonos_correcciones x
                  JOIN abonos_cartera a ON a.id_abono = x.id_abono_original
                  WHERE x.id_jornada = j.id_jornada AND a.medio_pago = 'Efectivo'), 0) AS reversiones_efectivo,
        COALESCE((SELECT SUM(e.monto) FROM egresos_caja e
                  WHERE e.id_jornada = j.id_jornada AND e.medio_pago = 'Efectivo'), 0) AS egresos_efectivo,
        COALESCE((SELECT SUM(e.monto) FROM egresos_caja e
                  WHERE e.id_jornada = j.id_jornada AND e.medio_pago <> 'Efectivo'), 0) AS egresos_digital
      FROM jornadas_caja j) t;

CREATE VIEW v_alertas_inventario AS
SELECT p.id_puesto, p.nombre_producto, i.id_inventario, t.nombre_tipo AS calidad,
       i.stock_actual, i.stock_minimo, i.unidad_comercial
FROM inventario_calidades i
JOIN tipos_producto t ON t.id_tipo = i.id_tipo
JOIN productos p      ON p.id_producto = t.id_producto
WHERE p.estado = 'Activo' AND i.stock_actual <= i.stock_minimo;

-- ============================ 3. CIERRE DEL PUESTO =================
-- Cada persona cierra su propia caja (cierres_caja). Cuando TODAS las cajas
-- del puesto están cerradas, cualquiera del puesto hace el cierre del puesto:
-- suma los cierres individuales en un solo cierre del día.
CREATE TABLE cierres_puesto (
  id_cierre_puesto  INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto         INT NOT NULL,
  id_usuario        INT NOT NULL,                 -- quién consolidó
  fecha_operativa   DATE NOT NULL,                -- día de la apertura más temprana incluida
  cantidad_cajas    INT NOT NULL,
  efectivo_inicial  DECIMAL(12,2) NOT NULL,
  efectivo_esperado DECIMAL(12,2) NOT NULL,
  efectivo_contado  DECIMAL(12,2) NOT NULL,
  total_digital     DECIMAL(12,2) NOT NULL DEFAULT 0.00,   -- ventas + abonos digitales
  egresos_digital   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_fiado       DECIMAL(12,2) NOT NULL DEFAULT 0.00,   -- vendido a crédito
  cajas_con_descuadre INT NOT NULL DEFAULT 0,
  fecha_registro    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diferencia DECIMAL(12,2) GENERATED ALWAYS AS (efectivo_contado - efectivo_esperado) STORED,
  CONSTRAINT fk_cpuesto_puesto  FOREIGN KEY (id_puesto)  REFERENCES puestos (id_puesto),
  CONSTRAINT fk_cpuesto_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_cpuesto CHECK (cantidad_cajas > 0),
  INDEX idx_cpuesto_fecha (id_puesto, fecha_operativa)
) ENGINE=InnoDB COMMENT='Cierre consolidado del puesto (suma de cierres individuales)';

-- Qué cierres individuales entraron en cada cierre del puesto.
-- UNIQUE(id_cierre): un cierre individual solo se consolida una vez.
CREATE TABLE cierres_puesto_detalle (
  id_cierre_puesto INT NOT NULL,
  id_cierre        INT NOT NULL,
  CONSTRAINT pk_cpuesto_detalle PRIMARY KEY (id_cierre_puesto, id_cierre),
  CONSTRAINT uk_cierre_consolidado UNIQUE (id_cierre),
  CONSTRAINT fk_cpdet_puesto FOREIGN KEY (id_cierre_puesto) REFERENCES cierres_puesto (id_cierre_puesto),
  CONSTRAINT fk_cpdet_cierre FOREIGN KEY (id_cierre) REFERENCES cierres_caja (id_cierre)
) ENGINE=InnoDB COMMENT='Cierres individuales incluidos en cada cierre del puesto';

-- Igual que el cierre individual: confirmado, no se edita ni se borra
CREATE TRIGGER trg_cpuesto_no_update BEFORE UPDATE ON cierres_puesto FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un cierre del puesto no se modifica.';
CREATE TRIGGER trg_cpuesto_no_delete BEFORE DELETE ON cierres_puesto FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un cierre del puesto no se borra.';
CREATE TRIGGER trg_cpdet_no_update BEFORE UPDATE ON cierres_puesto_detalle FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El detalle del cierre del puesto no se modifica.';
CREATE TRIGGER trg_cpdet_no_delete BEFORE DELETE ON cierres_puesto_detalle FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El detalle del cierre del puesto no se borra.';

-- ============================ 4. AJUSTES DESPUÉS DEL CIERRE (RF-016) ===
-- El cierre confirmado NUNCA se modifica. Un ajuste es un registro aparte:
--   Correccion_conteo  -> el efectivo contado real era otro
--   Egreso_omitido     -> salió plata del cajón y no se registró
--   Correccion_egreso  -> un gasto de esa caja tenía el monto mal
-- El Vendedor solicita (Pendiente); el Dueño o el encargado aprueban o rechazan.
CREATE TABLE ajustes_post_cierre (
  id_ajuste        INT AUTO_INCREMENT PRIMARY KEY,
  id_puesto        INT NOT NULL,
  id_cierre        INT NOT NULL,                       -- cierre individual que se corrige
  tipo             ENUM('Correccion_conteo','Egreso_omitido','Correccion_egreso') NOT NULL,
  id_egreso        INT NULL,                           -- solo Correccion_egreso
  valor_anterior   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_nuevo      DECIMAL(12,2) NOT NULL,
  efecto_esperado  DECIMAL(12,2) NOT NULL DEFAULT 0.00, -- cuánto cambia el efectivo esperado
  efecto_contado   DECIMAL(12,2) NOT NULL DEFAULT 0.00, -- cuánto cambia el efectivo contado
  medio_pago       ENUM('Efectivo','Nequi','Daviplata','Bre-B') NULL,  -- Egreso_omitido
  detalle          VARCHAR(255) NULL,                  -- en qué se gastó (Egreso_omitido)
  motivo           VARCHAR(255) NOT NULL,
  estado           ENUM('Pendiente','Aprobado','Rechazado') NOT NULL DEFAULT 'Pendiente',
  id_solicitante   INT NOT NULL,
  fecha_solicitud  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  id_resolutor     INT NULL,
  fecha_resolucion DATETIME NULL,
  motivo_rechazo   VARCHAR(255) NULL,
  -- Solo una solicitud Pendiente por cierre (NULL cuando ya se resolvió)
  pendiente_cierre INT GENERATED ALWAYS AS (IF(estado = 'Pendiente', id_cierre, NULL)) STORED,
  CONSTRAINT fk_apc_puesto  FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
  CONSTRAINT fk_apc_cierre  FOREIGN KEY (id_cierre) REFERENCES cierres_caja (id_cierre),
  CONSTRAINT fk_apc_egreso  FOREIGN KEY (id_egreso) REFERENCES egresos_caja (id_egreso),
  CONSTRAINT fk_apc_solic   FOREIGN KEY (id_solicitante) REFERENCES usuarios (id_usuario),
  CONSTRAINT fk_apc_resol   FOREIGN KEY (id_resolutor) REFERENCES usuarios (id_usuario),
  CONSTRAINT uk_apc_un_pendiente UNIQUE (pendiente_cierre),
  CONSTRAINT chk_apc_valor  CHECK (valor_nuevo >= 0 AND valor_anterior >= 0),
  CONSTRAINT chk_apc_egreso CHECK ((tipo = 'Correccion_egreso') = (id_egreso IS NOT NULL)),
  CONSTRAINT chk_apc_rechazo CHECK (estado <> 'Rechazado' OR (motivo_rechazo IS NOT NULL AND motivo_rechazo <> '')),
  INDEX idx_apc_puesto_estado (id_puesto, estado)
) ENGINE=InnoDB COMMENT='Ajustes después del cierre (RF-016). El cierre original no cambia.';

-- Un ajuste no se borra. Solo se puede pasar de Pendiente a Aprobado o Rechazado, una vez.
CREATE TRIGGER trg_apc_no_delete BEFORE DELETE ON ajustes_post_cierre FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un ajuste después del cierre no se borra.';

-- DELIMITER: este trigger tiene un IF con ; adentro (Workbench y la consola lo necesitan)
DELIMITER //
CREATE TRIGGER trg_apc_solo_resolver BEFORE UPDATE ON ajustes_post_cierre FOR EACH ROW
  IF OLD.estado <> 'Pendiente' OR NEW.estado = 'Pendiente'
     OR NEW.id_cierre <> OLD.id_cierre OR NEW.tipo <> OLD.tipo
     OR NEW.valor_nuevo <> OLD.valor_nuevo OR NEW.valor_anterior <> OLD.valor_anterior
     OR NEW.efecto_esperado <> OLD.efecto_esperado OR NEW.efecto_contado <> OLD.efecto_contado THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un ajuste solo se puede aprobar o rechazar una vez.';
  END IF;
//
DELIMITER ;

-- ============================ 5. DATOS DE PRUEBA ===================
-- Solo para desarrollo y demostración. Generados para que TODO cuadre: el stock sale de
-- entradas − ventas − mermas, cada cierre coincide con v_efectivo_jornada y los saldos de
-- fiados y facturas salen de los abonos y pagos registrados.
-- Fechas relativas a hoy: el historial siempre son los últimos 9 días; hoy el Dueño ya abrió caja.
-- Usuarios (todos con la misma contraseña de prueba): soporte (Administrador), cmendoza (Dueño),
-- afelipe (Vendedor), lgomez (Vendedora encargada), mrojas (Dueña del puesto 2).
-- Después de ejecutar: php artisan ledgera:cifrar-datos

SET @hoy = CURDATE();
SET @hash = '$2y$10$.gUZKfDl0dbq1SP/t5xxpuxC4nMIzYH5HpYL3/8uyzoEdM9TvgtmC';

INSERT INTO puestos (id_puesto, nombre_puesto) VALUES
 (1, 'Comercializadora LEDGERA - Puesto 104'),
 (2, 'Distribuidora El Campesino - Puesto 208');

INSERT INTO usuarios (id_usuario, id_puesto, usuario, nombre_completo, num_identificacion, password_hash, rol, debe_cambiar_clave, es_encargado, encargado_desde) VALUES
 (1, NULL, 'soporte', 'Soporte Técnico', '1018293800', @hash, 'Administrador', FALSE, FALSE, NULL),
 (2, 1, 'cmendoza', 'Carlos Mendoza', '1018293801', @hash, 'Dueno', FALSE, FALSE, NULL),
 (3, 1, 'afelipe', 'Andrés Felipe', '1018293803', @hash, 'Vendedor', FALSE, FALSE, NULL),
 (5, 1, 'lgomez', 'Luisa Gómez', '1018293804', @hash, 'Vendedor', FALSE, TRUE, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '02:00:00')),
 (4, 2, 'mrojas', 'María Rojas', '1018293802', @hash, 'Dueno', FALSE, FALSE, NULL);

INSERT INTO proveedores (id_proveedor, id_puesto, nombre_razon_social, telefono, contacto_principal, consentimiento_datos) VALUES
 (1, 1, 'Don Pedro - Finca El Salitre', '3109876543', 'Pedro Gómez', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (2, 1, 'Agrícola La Sabana', '3124567890', 'Jorge Ruiz', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (3, 1, 'Frutas del Tolima', '3135551212', 'Ana Lucía Pardo', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (4, 2, 'Cultivos Boyacá', '3146667788', 'Hernán Díaz', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00'));

INSERT INTO clientes (id_cliente, id_puesto, nombre_completo, telefono, plazo_credito_dias, consentimiento_datos) VALUES
 (1, 1, 'Don Juan (Tienda La Esquina)', '3201112233', 15, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (2, 1, 'María Rodríguez (Fruver Suba)', '3154445566', 10, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (3, 1, 'Restaurante El Fogón', '3167778899', 8, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (4, 1, 'Doña Rosa (Plaza de Kennedy)', '3178889900', 5, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (5, 1, 'Supermercado Mi Barrio', '3189990011', 15, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (6, 1, 'Luis Ortega (domicilios)', '3190001122', 7, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00')),
 (7, 2, 'Cafetería Central', '3001234000', 15, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 11 DAY), '08:00:00'));

-- Catálogo (de Jonathan): producto → tipo → presentación
INSERT INTO productos (id_producto, id_puesto, nombre_producto) VALUES
 (14, 1, 'Papa'),
 (15, 1, 'Tomate'),
 (16, 2, 'Papa'),
 (17, 2, 'Tomate'),
 (18, 2, 'Cebolla'),
 (19, 2, 'Aguacate'),
 (20, 2, 'Platano'),
 (21, 2, 'Mango'),
 (22, 2, 'Zanahoria'),
 (23, 2, 'Limon'),
 (24, 2, 'Naranja'),
 (25, 2, 'Pepino'),
 (61, 1, 'Cebolla'),
 (62, 1, 'Aguacate'),
 (63, 1, 'Platano'),
 (64, 1, 'Mango'),
 (65, 1, 'Zanahoria'),
 (66, 1, 'Limon'),
 (67, 1, 'Naranja'),
 (68, 1, 'Pepino');

INSERT INTO tipos_producto (id_tipo, id_producto, nombre_tipo) VALUES
 (24, 14, 'Pastusa'),
 (25, 14, 'Criolla'),
 (26, 15, 'Chonto'),
 (27, 16, 'Pastusa'),
 (28, 16, 'Criolla'),
 (29, 16, 'Sabanera'),
 (30, 17, 'Chonto'),
 (31, 17, 'Larga vida'),
 (32, 17, 'Cherry'),
 (33, 18, 'Cabezona'),
 (34, 18, 'Larga'),
 (35, 18, 'Morada'),
 (36, 19, 'Hass'),
 (37, 19, 'Criollo'),
 (38, 19, 'Papelillo'),
 (39, 20, 'Hartón'),
 (40, 20, 'Dominico'),
 (41, 20, 'Dominico hartón'),
 (42, 21, 'Tommy'),
 (43, 21, 'Azúcar'),
 (44, 21, 'Común'),
 (45, 22, 'Primera'),
 (46, 22, 'Segunda'),
 (47, 22, 'Tercera'),
 (48, 23, 'Tahití'),
 (49, 23, 'Común'),
 (50, 23, 'Mandarino'),
 (51, 24, 'Valencia'),
 (52, 24, 'Tangelo'),
 (53, 24, 'Común'),
 (54, 25, 'Cohombro'),
 (55, 25, 'Europeo'),
 (56, 25, 'Persa'),
 (120, 14, 'Sabanera'),
 (121, 15, 'Larga vida'),
 (122, 15, 'Cherry'),
 (123, 61, 'Cabezona'),
 (124, 61, 'Larga'),
 (125, 61, 'Morada'),
 (126, 62, 'Hass'),
 (127, 62, 'Criollo'),
 (128, 62, 'Papelillo'),
 (129, 63, 'Hartón'),
 (130, 63, 'Dominico'),
 (131, 63, 'Dominico hartón'),
 (132, 64, 'Tommy'),
 (133, 64, 'Azúcar'),
 (134, 64, 'Común'),
 (135, 65, 'Primera'),
 (136, 65, 'Segunda'),
 (137, 65, 'Tercera'),
 (138, 66, 'Tahití'),
 (139, 66, 'Común'),
 (140, 66, 'Mandarino'),
 (141, 67, 'Valencia'),
 (142, 67, 'Tangelo'),
 (143, 67, 'Común'),
 (144, 68, 'Cohombro'),
 (145, 68, 'Europeo'),
 (146, 68, 'Persa');

INSERT INTO inventario_calidades (id_inventario, id_tipo, unidad_comercial, stock_actual, stock_minimo, precio_venta_diario) VALUES
 (18, 25, 'Bulto', 13, 0, 75000),
 (19, 26, 'Canastilla', 1, 0, 40000),
 (20, 27, 'Bulto', 8, 3, 150000),
 (21, 27, 'Unidad', 20, 10, 3000),
 (22, 28, 'Bulto', 8, 3, 325000),
 (23, 28, 'Unidad', 20, 10, 6500),
 (24, 29, 'Bulto', 8, 3, 160000),
 (25, 29, 'Unidad', 20, 10, 3200),
 (26, 30, 'Canastilla', 8, 3, 60000),
 (27, 30, 'Unidad', 20, 10, 3000),
 (28, 31, 'Canastilla', 8, 3, 70000),
 (29, 31, 'Unidad', 20, 10, 3500),
 (30, 32, 'Canastilla', 8, 3, 120000),
 (31, 32, 'Unidad', 20, 10, 6000),
 (32, 33, 'Bulto', 8, 3, 100000),
 (33, 33, 'Unidad', 20, 10, 2000),
 (34, 34, 'Bulto', 8, 3, 125000),
 (35, 34, 'Unidad', 20, 10, 2500),
 (36, 35, 'Bulto', 8, 3, 150000),
 (37, 35, 'Unidad', 20, 10, 3000),
 (38, 36, 'Canastilla', 8, 3, 200000),
 (39, 36, 'Unidad', 20, 10, 10000),
 (40, 37, 'Canastilla', 8, 3, 180000),
 (41, 37, 'Unidad', 20, 10, 9000),
 (42, 38, 'Canastilla', 8, 3, 240000),
 (43, 38, 'Unidad', 20, 10, 12000),
 (44, 39, 'Canastilla', 8, 3, 50000),
 (45, 39, 'Unidad', 20, 10, 2500),
 (46, 40, 'Canastilla', 8, 3, 44000),
 (47, 40, 'Unidad', 20, 10, 2200),
 (48, 41, 'Canastilla', 8, 3, 56000),
 (49, 41, 'Unidad', 20, 10, 2800),
 (50, 42, 'Canastilla', 8, 3, 60000),
 (51, 42, 'Unidad', 20, 10, 3000),
 (52, 43, 'Canastilla', 8, 3, 150000),
 (53, 43, 'Unidad', 20, 10, 7500),
 (54, 44, 'Canastilla', 8, 3, 50000),
 (55, 44, 'Unidad', 20, 10, 2500),
 (56, 45, 'Bulto', 8, 3, 100000),
 (57, 45, 'Unidad', 20, 10, 2000),
 (58, 46, 'Bulto', 8, 3, 80000),
 (59, 46, 'Unidad', 20, 10, 1600),
 (60, 47, 'Bulto', 8, 3, 60000),
 (61, 47, 'Unidad', 20, 10, 1200),
 (62, 48, 'Bulto', 8, 3, 104000),
 (63, 48, 'Unidad', 20, 10, 2600),
 (64, 49, 'Bulto', 8, 3, 120000),
 (65, 49, 'Unidad', 20, 10, 3000),
 (66, 50, 'Bulto', 8, 3, 88000),
 (67, 50, 'Unidad', 20, 10, 2200),
 (68, 51, 'Canastilla', 8, 3, 40000),
 (69, 51, 'Unidad', 20, 10, 2000),
 (70, 52, 'Canastilla', 8, 3, 60000),
 (71, 52, 'Unidad', 20, 10, 3000),
 (72, 53, 'Canastilla', 8, 3, 36000),
 (73, 53, 'Unidad', 20, 10, 1800),
 (74, 54, 'Canastilla', 8, 3, 70000),
 (75, 54, 'Unidad', 20, 10, 3500),
 (76, 55, 'Canastilla', 8, 3, 90000),
 (77, 55, 'Unidad', 20, 10, 4500),
 (78, 56, 'Canastilla', 8, 3, 80000),
 (79, 56, 'Unidad', 20, 10, 4000),
 (83, 24, 'Bulto', 2, 3, 150000),
 (84, 24, 'Unidad', 30, 10, 3000),
 (85, 25, 'Unidad', 30, 10, 6500),
 (86, 120, 'Bulto', 11, 3, 160000),
 (87, 120, 'Unidad', 30, 10, 3200),
 (88, 26, 'Unidad', 30, 10, 3000),
 (89, 121, 'Canastilla', 5, 3, 70000),
 (90, 121, 'Unidad', 30, 10, 3500),
 (91, 122, 'Canastilla', 14, 3, 120000),
 (92, 122, 'Unidad', 30, 10, 6000),
 (93, 123, 'Bulto', 7, 3, 100000),
 (94, 123, 'Unidad', 30, 10, 2000),
 (95, 124, 'Bulto', 8, 3, 125000),
 (96, 124, 'Unidad', 30, 10, 2500),
 (97, 125, 'Bulto', 8, 3, 150000),
 (98, 125, 'Unidad', 30, 10, 3000),
 (99, 126, 'Canastilla', 2, 3, 200000),
 (100, 126, 'Unidad', 30, 10, 10000),
 (101, 127, 'Canastilla', 5, 3, 180000),
 (102, 127, 'Unidad', 30, 10, 9000),
 (103, 128, 'Canastilla', 2, 3, 240000),
 (104, 128, 'Unidad', 30, 10, 12000),
 (105, 129, 'Canastilla', 2, 3, 50000),
 (106, 129, 'Unidad', 30, 10, 2500),
 (107, 130, 'Canastilla', 0, 3, 44000),
 (108, 130, 'Unidad', 30, 10, 2200),
 (109, 131, 'Canastilla', 4, 3, 56000),
 (110, 131, 'Unidad', 30, 10, 2800),
 (111, 132, 'Canastilla', 7, 3, 60000),
 (112, 132, 'Unidad', 30, 10, 3000),
 (113, 133, 'Canastilla', 6, 3, 150000),
 (114, 133, 'Unidad', 30, 10, 7500),
 (115, 134, 'Canastilla', 8, 3, 50000),
 (116, 134, 'Unidad', 30, 10, 2500),
 (117, 135, 'Bulto', 10, 3, 100000),
 (118, 135, 'Unidad', 30, 10, 2000),
 (119, 136, 'Bulto', 4, 3, 80000),
 (120, 136, 'Unidad', 30, 10, 1600),
 (121, 137, 'Bulto', 5, 3, 60000),
 (122, 137, 'Unidad', 30, 10, 1200),
 (123, 138, 'Bulto', 9, 3, 104000),
 (124, 138, 'Unidad', 30, 10, 2600),
 (125, 139, 'Bulto', 3, 3, 120000),
 (126, 139, 'Unidad', 30, 10, 3000),
 (127, 140, 'Bulto', 8, 3, 88000),
 (128, 140, 'Unidad', 30, 10, 2200),
 (129, 141, 'Canastilla', 10, 3, 40000),
 (130, 141, 'Unidad', 30, 10, 2000),
 (131, 142, 'Canastilla', 0, 3, 60000),
 (132, 142, 'Unidad', 30, 10, 3000),
 (133, 143, 'Canastilla', 2, 3, 36000),
 (134, 143, 'Unidad', 30, 10, 1800),
 (135, 144, 'Canastilla', 8, 3, 70000),
 (136, 144, 'Unidad', 30, 10, 3500),
 (137, 145, 'Canastilla', 4, 3, 90000),
 (138, 145, 'Unidad', 30, 10, 4500),
 (139, 146, 'Canastilla', 5, 3, 80000),
 (140, 146, 'Unidad', 30, 10, 4000),
 (146, 52, 'Bulto', 8, 0, 40000);

-- Compras (facturas) y su detalle
INSERT INTO entradas_mercancia (id_entrada, id_puesto, id_proveedor, id_usuario, documento_soporte, valor_acordado, fecha_entrada) VALUES
 (1, 1, 1, 2, 'REM-1001', 17605800, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 10 DAY), '02:10:00')),
 (2, 1, 3, 2, 'FT-55821', 10759000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 10 DAY), '02:40:00')),
 (3, 2, 4, 4, 'CB-0091', 20434400, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 10 DAY), '03:00:00')),
 (4, 1, 2, 2, 'REP-2006', 1601600, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '01:50:00')),
 (5, 1, 1, 2, 'REP-2003', 6071200, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '01:50:00'));

INSERT INTO detalle_entrada (id_entrada, id_inventario, cantidad_recibida, costo_unitario) VALUES
 (1, 18, 14, 54000),
 (1, 19, 14, 28800),
 (1, 83, 14, 108000),
 (1, 84, 30, 2200),
 (1, 85, 30, 4700),
 (1, 86, 14, 115200),
 (1, 87, 30, 2300),
 (1, 88, 30, 2200),
 (1, 89, 14, 50400),
 (1, 90, 30, 2500),
 (1, 91, 14, 86400),
 (1, 92, 30, 4300),
 (1, 93, 14, 72000),
 (1, 94, 30, 1400),
 (1, 95, 14, 90000),
 (1, 96, 30, 1800),
 (1, 97, 14, 108000),
 (1, 98, 30, 2200),
 (1, 99, 14, 144000),
 (1, 100, 30, 7200),
 (1, 101, 14, 129600),
 (1, 102, 30, 6500),
 (1, 103, 14, 172800),
 (1, 104, 30, 8600),
 (2, 105, 10, 36000),
 (2, 106, 30, 1800),
 (2, 107, 10, 31700),
 (2, 108, 30, 1600),
 (2, 109, 10, 40300),
 (2, 110, 30, 2000),
 (2, 111, 10, 43200),
 (2, 112, 30, 2200),
 (2, 113, 10, 108000),
 (2, 114, 30, 5400),
 (2, 115, 10, 36000),
 (2, 116, 30, 1800),
 (2, 117, 10, 72000),
 (2, 118, 30, 1400),
 (2, 119, 10, 57600),
 (2, 120, 30, 1200),
 (2, 121, 10, 43200),
 (2, 122, 30, 900),
 (2, 123, 10, 74900),
 (2, 124, 30, 1900),
 (2, 125, 10, 86400),
 (2, 126, 30, 2200),
 (2, 127, 10, 63400),
 (2, 128, 30, 1600),
 (2, 129, 10, 28800),
 (2, 130, 30, 1400),
 (2, 131, 10, 43200),
 (2, 132, 30, 2200),
 (2, 133, 10, 25900),
 (2, 134, 30, 1300),
 (2, 135, 10, 50400),
 (2, 136, 30, 2500),
 (2, 137, 10, 64800),
 (2, 138, 30, 3200),
 (2, 139, 10, 57600),
 (2, 140, 30, 2900),
 (3, 20, 8, 108000),
 (3, 21, 20, 2200),
 (3, 22, 8, 234000),
 (3, 23, 20, 4700),
 (3, 24, 8, 115200),
 (3, 25, 20, 2300),
 (3, 26, 8, 43200),
 (3, 27, 20, 2200),
 (3, 28, 8, 50400),
 (3, 29, 20, 2500),
 (3, 30, 8, 86400),
 (3, 31, 20, 4300),
 (3, 32, 8, 72000),
 (3, 33, 20, 1400),
 (3, 34, 8, 90000),
 (3, 35, 20, 1800),
 (3, 36, 8, 108000),
 (3, 37, 20, 2200),
 (3, 38, 8, 144000),
 (3, 39, 20, 7200),
 (3, 40, 8, 129600),
 (3, 41, 20, 6500),
 (3, 42, 8, 172800),
 (3, 43, 20, 8600),
 (3, 44, 8, 36000),
 (3, 45, 20, 1800),
 (3, 46, 8, 31700),
 (3, 47, 20, 1600),
 (3, 48, 8, 40300),
 (3, 49, 20, 2000),
 (3, 50, 8, 43200),
 (3, 51, 20, 2200),
 (3, 52, 8, 108000),
 (3, 53, 20, 5400),
 (3, 54, 8, 36000),
 (3, 55, 20, 1800),
 (3, 56, 8, 72000),
 (3, 57, 20, 1400),
 (3, 58, 8, 57600),
 (3, 59, 20, 1200),
 (3, 60, 8, 43200),
 (3, 61, 20, 900),
 (3, 62, 8, 74900),
 (3, 63, 20, 1900),
 (3, 64, 8, 86400),
 (3, 65, 20, 2200),
 (3, 66, 8, 63400),
 (3, 67, 20, 1600),
 (3, 68, 8, 28800),
 (3, 69, 20, 1400),
 (3, 70, 8, 43200),
 (3, 71, 20, 2200),
 (3, 72, 8, 25900),
 (3, 73, 20, 1300),
 (3, 74, 8, 50400),
 (3, 75, 20, 2500),
 (3, 76, 8, 64800),
 (3, 77, 20, 3200),
 (3, 78, 8, 57600),
 (3, 79, 20, 2900),
 (3, 146, 8, 28800),
 (4, 111, 8, 43200),
 (4, 127, 8, 63400),
 (4, 129, 8, 28800),
 (4, 137, 8, 64800),
 (5, 83, 8, 108000),
 (5, 86, 8, 115200),
 (5, 91, 8, 86400),
 (5, 93, 8, 72000),
 (5, 107, 8, 31700),
 (5, 115, 8, 36000),
 (5, 117, 8, 72000),
 (5, 119, 8, 57600),
 (5, 121, 8, 43200),
 (5, 129, 8, 28800),
 (5, 135, 8, 50400),
 (5, 139, 8, 57600);

-- Cajas (una por persona y día)
INSERT INTO jornadas_caja (id_jornada, id_puesto, id_usuario_apertura, efectivo_inicial, estado, fecha_apertura) VALUES
 (1, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '02:30:00')),
 (2, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '02:45:00')),
 (3, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '02:30:00')),
 (4, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '02:45:00')),
 (5, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '02:30:00')),
 (6, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '02:45:00')),
 (7, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '02:30:00')),
 (8, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '02:45:00')),
 (9, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '02:30:00')),
 (10, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '02:45:00')),
 (11, 1, 5, 80000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:05:00')),
 (12, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '02:30:00')),
 (13, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '02:45:00')),
 (14, 1, 5, 80000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:05:00')),
 (15, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '02:30:00')),
 (16, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '02:45:00')),
 (17, 1, 5, 80000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:05:00')),
 (18, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '02:30:00')),
 (19, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '02:45:00')),
 (20, 1, 5, 80000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:05:00')),
 (21, 1, 2, 200000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '02:30:00')),
 (22, 1, 3, 100000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '02:45:00')),
 (23, 1, 5, 80000, 'Cerrada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:05:00')),
 (24, 1, 2, 200000, 'Abierta', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '02:35:00'));

INSERT INTO ventas (id_venta, id_puesto, id_jornada, id_usuario, id_cliente, canal, total_venta, monto_efectivo, monto_digital, medio_digital, monto_credito, fecha_venta) VALUES
 (1, 1, 1, 2, NULL, 'Mostrador', 88000, 88000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '03:10:00')),
 (2, 1, 1, 2, NULL, 'Domicilio', 76000, 76000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '03:17:00')),
 (3, 1, 1, 2, 5, 'Mostrador', 80000, 40000, 0, NULL, 40000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '04:24:00')),
 (4, 1, 1, 2, NULL, 'Mostrador', 485000, 485000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '04:31:00')),
 (5, 1, 2, 3, NULL, 'Mostrador', 422000, 422000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '03:10:00')),
 (6, 1, 2, 3, NULL, 'Mostrador', 180000, 0, 180000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '03:17:00')),
 (7, 1, 2, 3, NULL, 'Domicilio', 184800, 184800, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '04:24:00')),
 (8, 1, 2, 3, NULL, 'Domicilio', 168500, 168500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '04:31:00')),
 (9, 1, 2, 3, NULL, 'Domicilio', 366500, 366500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '05:38:00')),
 (10, 1, 3, 2, NULL, 'Mostrador', 315000, 315000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '03:10:00')),
 (11, 1, 3, 2, NULL, 'Mostrador', 180000, 0, 180000, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '03:17:00')),
 (12, 1, 3, 2, NULL, 'Mostrador', 147000, 147000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '04:24:00')),
 (13, 1, 3, 2, NULL, 'Mostrador', 100000, 100000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '04:31:00')),
 (14, 1, 3, 2, NULL, 'Domicilio', 276000, 0, 276000, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '05:38:00')),
 (15, 1, 4, 3, NULL, 'Domicilio', 95000, 95000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '03:10:00')),
 (16, 1, 4, 3, NULL, 'Mostrador', 240000, 240000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '03:17:00')),
 (17, 1, 4, 3, NULL, 'Mostrador', 100000, 100000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '04:24:00')),
 (18, 1, 4, 3, NULL, 'Mostrador', 60000, 60000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '04:31:00')),
 (19, 1, 4, 3, NULL, 'Mostrador', 137000, 0, 137000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '05:38:00')),
 (20, 1, 4, 3, 4, 'Mostrador', 300000, 0, 0, NULL, 300000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '05:45:00')),
 (21, 1, 4, 3, 4, 'Mostrador', 80000, 0, 0, NULL, 80000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '06:30:00')),
 (22, 1, 5, 2, NULL, 'Domicilio', 270000, 270000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:10:00')),
 (23, 1, 5, 2, 3, 'Mostrador', 80000, 0, 0, NULL, 80000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:17:00')),
 (24, 1, 5, 2, NULL, 'Mostrador', 90000, 0, 90000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '04:24:00')),
 (25, 1, 5, 2, NULL, 'Mostrador', 120000, 120000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '04:31:00')),
 (26, 1, 5, 2, 4, 'Mostrador', 256000, 128000, 0, NULL, 128000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '05:38:00')),
 (27, 1, 5, 2, NULL, 'Mostrador', 228000, 228000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '05:45:00')),
 (28, 1, 6, 3, 5, 'Mostrador', 88000, 0, 0, NULL, 88000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:10:00')),
 (29, 1, 6, 3, NULL, 'Mostrador', 140000, 140000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:17:00')),
 (30, 1, 6, 3, NULL, 'Mostrador', 131200, 131200, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '04:24:00')),
 (31, 1, 6, 3, NULL, 'Mostrador', 66500, 66500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '04:31:00')),
 (32, 1, 6, 3, NULL, 'Mostrador', 120000, 120000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '05:38:00')),
 (33, 1, 6, 3, 4, 'Mostrador', 126000, 0, 0, NULL, 126000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '06:30:00')),
 (34, 1, 7, 2, NULL, 'Mostrador', 592000, 0, 592000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '03:10:00')),
 (35, 1, 7, 2, NULL, 'Mostrador', 105000, 0, 105000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '03:17:00')),
 (36, 1, 7, 2, NULL, 'Mostrador', 88000, 88000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '04:24:00')),
 (37, 1, 7, 2, NULL, 'Mostrador', 228000, 228000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '04:31:00')),
 (38, 1, 7, 2, NULL, 'Mostrador', 438000, 0, 438000, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '05:38:00')),
 (39, 1, 8, 3, NULL, 'Mostrador', 150000, 150000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '03:10:00')),
 (40, 1, 8, 3, NULL, 'Mostrador', 465000, 465000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '03:17:00')),
 (41, 1, 8, 3, NULL, 'Domicilio', 40000, 40000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '04:24:00')),
 (42, 1, 8, 3, NULL, 'Mostrador', 240000, 240000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '04:31:00')),
 (43, 1, 8, 3, NULL, 'Mostrador', 124000, 124000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '05:38:00')),
 (44, 1, 8, 3, NULL, 'Domicilio', 320000, 320000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '05:45:00')),
 (45, 1, 8, 3, NULL, 'Domicilio', 213000, 0, 213000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '06:52:00')),
 (46, 1, 9, 2, 2, 'Mostrador', 356400, 178000, 0, NULL, 178400, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:10:00')),
 (47, 1, 9, 2, 1, 'Mostrador', 60000, 0, 0, NULL, 60000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:17:00')),
 (48, 1, 9, 2, NULL, 'Mostrador', 240000, 240000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:24:00')),
 (49, 1, 9, 2, 6, 'Mostrador', 252000, 0, 0, NULL, 252000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:31:00')),
 (50, 1, 9, 2, NULL, 'Mostrador', 200000, 200000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:38:00')),
 (51, 1, 9, 2, NULL, 'Mostrador', 294500, 294500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:45:00')),
 (52, 1, 10, 3, NULL, 'Mostrador', 379000, 379000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:10:00')),
 (53, 1, 10, 3, NULL, 'Mostrador', 380000, 380000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:17:00')),
 (54, 1, 10, 3, NULL, 'Mostrador', 75600, 75600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:24:00')),
 (55, 1, 10, 3, NULL, 'Domicilio', 168000, 168000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:31:00')),
 (56, 1, 10, 3, NULL, 'Mostrador', 620000, 620000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:38:00')),
 (57, 1, 10, 3, NULL, 'Mostrador', 84000, 84000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:45:00')),
 (58, 1, 10, 3, 2, 'Mostrador', 120000, 0, 0, NULL, 120000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '06:52:00')),
 (59, 1, 11, 5, NULL, 'Mostrador', 80000, 0, 80000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:10:00')),
 (60, 1, 11, 5, NULL, 'Mostrador', 150000, 150000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:17:00')),
 (61, 1, 11, 5, NULL, 'Mostrador', 76000, 0, 76000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:24:00')),
 (62, 1, 11, 5, 5, 'Mostrador', 315000, 0, 0, NULL, 315000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:31:00')),
 (63, 1, 11, 5, NULL, 'Mostrador', 38000, 38000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:38:00')),
 (64, 1, 12, 2, NULL, 'Mostrador', 70000, 0, 70000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:10:00')),
 (65, 1, 12, 2, 6, 'Mostrador', 83600, 0, 0, NULL, 83600, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:17:00')),
 (66, 1, 12, 2, NULL, 'Mostrador', 450000, 450000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:24:00')),
 (67, 1, 12, 2, 4, 'Mostrador', 150000, 75000, 0, NULL, 75000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:31:00')),
 (68, 1, 12, 2, 6, 'Mostrador', 200000, 100000, 0, NULL, 100000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:38:00')),
 (69, 1, 12, 2, 6, 'Domicilio', 100000, 50000, 0, NULL, 50000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:45:00')),
 (70, 1, 12, 2, NULL, 'Mostrador', 125000, 125000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '06:52:00')),
 (71, 1, 13, 3, NULL, 'Domicilio', 133500, 133500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:10:00')),
 (72, 1, 13, 3, NULL, 'Mostrador', 125400, 125400, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:17:00')),
 (73, 1, 13, 3, NULL, 'Mostrador', 126000, 126000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:24:00')),
 (74, 1, 13, 3, NULL, 'Mostrador', 126000, 0, 126000, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:31:00')),
 (75, 1, 13, 3, NULL, 'Mostrador', 75000, 75000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:38:00')),
 (76, 1, 14, 5, NULL, 'Mostrador', 694000, 694000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:10:00')),
 (77, 1, 14, 5, 2, 'Mostrador', 240000, 120000, 0, NULL, 120000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:17:00')),
 (78, 1, 14, 5, 4, 'Mostrador', 264000, 0, 0, NULL, 264000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:24:00')),
 (79, 1, 14, 5, NULL, 'Domicilio', 157500, 0, 157500, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:31:00')),
 (80, 1, 14, 5, NULL, 'Mostrador', 157500, 0, 157500, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:38:00')),
 (81, 1, 14, 5, 1, 'Mostrador', 88000, 44000, 0, NULL, 44000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:45:00')),
 (82, 1, 15, 2, 6, 'Mostrador', 556000, 0, 0, NULL, 556000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:10:00')),
 (83, 1, 15, 2, NULL, 'Mostrador', 600000, 0, 600000, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:17:00')),
 (84, 1, 15, 2, NULL, 'Mostrador', 210000, 210000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:24:00')),
 (85, 1, 15, 2, NULL, 'Domicilio', 180000, 180000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:31:00')),
 (86, 1, 15, 2, NULL, 'Mostrador', 57000, 0, 57000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:38:00')),
 (87, 1, 15, 2, NULL, 'Mostrador', 720000, 720000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:45:00')),
 (88, 1, 15, 2, NULL, 'Mostrador', 440000, 440000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '06:52:00')),
 (89, 1, 16, 3, NULL, 'Mostrador', 84000, 0, 84000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:10:00')),
 (90, 1, 16, 3, NULL, 'Domicilio', 84000, 84000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:17:00')),
 (91, 1, 16, 3, NULL, 'Mostrador', 450000, 0, 450000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:24:00')),
 (92, 1, 16, 3, NULL, 'Domicilio', 142500, 142500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:31:00')),
 (93, 1, 16, 3, NULL, 'Mostrador', 275000, 275000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:38:00')),
 (94, 1, 16, 3, 4, 'Mostrador', 180000, 90000, 0, NULL, 90000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:45:00')),
 (95, 1, 17, 5, NULL, 'Mostrador', 210000, 210000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:10:00')),
 (96, 1, 17, 5, NULL, 'Mostrador', 159600, 159600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:17:00')),
 (97, 1, 17, 5, NULL, 'Mostrador', 243600, 243600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:24:00')),
 (98, 1, 17, 5, NULL, 'Mostrador', 240000, 0, 240000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '04:31:00')),
 (99, 1, 17, 5, NULL, 'Mostrador', 66500, 66500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:38:00')),
 (100, 1, 18, 2, NULL, 'Mostrador', 720000, 720000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:10:00')),
 (101, 1, 18, 2, NULL, 'Mostrador', 60000, 60000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:17:00')),
 (102, 1, 18, 2, NULL, 'Mostrador', 266000, 266000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:24:00')),
 (103, 1, 18, 2, 5, 'Mostrador', 867000, 433000, 0, NULL, 434000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:31:00')),
 (104, 1, 18, 2, NULL, 'Mostrador', 92400, 92400, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '05:38:00')),
 (105, 1, 19, 3, NULL, 'Mostrador', 420000, 0, 420000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:10:00')),
 (106, 1, 19, 3, 5, 'Mostrador', 100000, 50000, 0, NULL, 50000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:17:00')),
 (107, 1, 19, 3, 6, 'Mostrador', 42000, 21000, 0, NULL, 21000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:24:00')),
 (108, 1, 19, 3, 4, 'Domicilio', 240000, 120000, 0, NULL, 120000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:31:00')),
 (109, 1, 19, 3, NULL, 'Mostrador', 200000, 200000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '05:38:00')),
 (110, 1, 19, 3, NULL, 'Mostrador', 52500, 0, 52500, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '05:45:00')),
 (111, 1, 20, 5, 6, 'Mostrador', 472500, 236000, 0, NULL, 236500, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:10:00')),
 (112, 1, 20, 5, NULL, 'Domicilio', 56000, 56000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:17:00')),
 (113, 1, 20, 5, NULL, 'Mostrador', 180000, 0, 180000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:24:00')),
 (114, 1, 20, 5, NULL, 'Domicilio', 138600, 0, 138600, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:31:00')),
 (115, 1, 20, 5, NULL, 'Mostrador', 200000, 200000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '05:38:00')),
 (116, 1, 21, 2, 3, 'Mostrador', 108000, 54000, 0, NULL, 54000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:10:00')),
 (117, 1, 21, 2, NULL, 'Mostrador', 288600, 288600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:17:00')),
 (118, 1, 21, 2, NULL, 'Domicilio', 83600, 83600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:24:00')),
 (119, 1, 21, 2, NULL, 'Mostrador', 84000, 84000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:31:00')),
 (120, 1, 21, 2, 2, 'Mostrador', 196000, 98000, 0, NULL, 98000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:38:00')),
 (121, 1, 21, 2, NULL, 'Mostrador', 46200, 0, 46200, 'Bre-B', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:45:00')),
 (122, 1, 21, 2, NULL, 'Mostrador', 94500, 94500, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '06:52:00')),
 (123, 1, 22, 3, NULL, 'Mostrador', 126000, 126000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:10:00')),
 (124, 1, 22, 3, NULL, 'Mostrador', 47500, 0, 47500, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:17:00')),
 (125, 1, 22, 3, NULL, 'Mostrador', 335000, 335000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:24:00')),
 (126, 1, 22, 3, NULL, 'Mostrador', 113400, 113400, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:31:00')),
 (127, 1, 22, 3, NULL, 'Mostrador', 300000, 300000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:38:00')),
 (128, 1, 22, 3, NULL, 'Mostrador', 352000, 0, 352000, 'Daviplata', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:45:00')),
 (129, 1, 23, 5, NULL, 'Mostrador', 464000, 464000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:10:00')),
 (130, 1, 23, 5, NULL, 'Mostrador', 70000, 0, 70000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:17:00')),
 (131, 1, 23, 5, NULL, 'Mostrador', 138600, 138600, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:24:00')),
 (132, 1, 23, 5, NULL, 'Mostrador', 349000, 349000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '04:31:00')),
 (133, 1, 23, 5, 2, 'Mostrador', 114000, 0, 0, NULL, 114000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:38:00')),
 (134, 1, 23, 5, 5, 'Mostrador', 120000, 0, 0, NULL, 120000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:45:00')),
 (135, 1, 24, 2, NULL, 'Mostrador', 80000, 80000, 0, NULL, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '03:05:00')),
 (136, 1, 24, 2, NULL, 'Mostrador', 300000, 0, 300000, 'Nequi', 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '03:40:00')),
 (137, 1, 24, 2, 3, 'Mostrador', 180000, 0, 0, NULL, 180000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '04:15:00'));

INSERT INTO detalle_venta (id_venta, id_inventario, cantidad_vendida, precio_unitario) VALUES
 (1, 127, 1, 88000),
 (2, 139, 1, 76000),
 (3, 129, 2, 40000),
 (4, 105, 2, 52500),
 (4, 99, 2, 190000),
 (5, 91, 3, 114000),
 (5, 119, 1, 80000),
 (6, 101, 1, 180000),
 (7, 127, 2, 92400),
 (8, 89, 1, 73500),
 (8, 115, 2, 47500),
 (9, 93, 3, 100000),
 (9, 89, 1, 66500),
 (10, 83, 2, 157500),
 (11, 111, 3, 60000),
 (12, 135, 2, 73500),
 (13, 117, 1, 100000),
 (14, 137, 2, 85500),
 (14, 117, 1, 105000),
 (15, 117, 1, 95000),
 (16, 91, 2, 120000),
 (17, 93, 1, 100000),
 (18, 121, 1, 60000),
 (19, 139, 1, 80000),
 (19, 111, 1, 57000),
 (20, 83, 2, 150000),
 (21, 19, 2, 40000),
 (22, 137, 3, 90000),
 (23, 139, 1, 80000),
 (24, 137, 1, 90000),
 (25, 91, 1, 120000),
 (26, 19, 2, 38000),
 (26, 101, 1, 180000),
 (27, 103, 1, 228000),
 (28, 127, 1, 88000),
 (29, 89, 2, 70000),
 (30, 95, 1, 131200),
 (31, 89, 1, 66500),
 (32, 125, 1, 120000),
 (33, 129, 3, 42000),
 (34, 86, 3, 168000),
 (34, 107, 2, 44000),
 (35, 93, 1, 105000),
 (36, 107, 2, 44000),
 (37, 119, 3, 76000),
 (38, 131, 1, 60000),
 (38, 101, 2, 189000),
 (39, 115, 3, 50000),
 (40, 97, 1, 150000),
 (40, 83, 2, 157500),
 (41, 129, 1, 40000),
 (42, 103, 1, 240000),
 (43, 129, 1, 40000),
 (43, 129, 2, 42000),
 (44, 86, 2, 160000),
 (45, 135, 2, 66500),
 (45, 119, 1, 80000),
 (46, 95, 3, 118800),
 (47, 121, 1, 60000),
 (48, 139, 3, 80000),
 (49, 91, 2, 126000),
 (50, 117, 2, 100000),
 (51, 93, 2, 100000),
 (51, 137, 1, 94500),
 (52, 121, 3, 63000),
 (52, 117, 2, 95000),
 (53, 99, 2, 190000),
 (54, 133, 2, 37800),
 (55, 86, 1, 168000),
 (56, 86, 2, 160000),
 (56, 83, 2, 150000),
 (57, 119, 1, 84000),
 (58, 131, 2, 60000),
 (59, 119, 1, 80000),
 (60, 83, 1, 150000),
 (61, 139, 1, 76000),
 (62, 83, 2, 157500),
 (63, 129, 1, 38000),
 (64, 135, 1, 70000),
 (65, 107, 2, 41800),
 (66, 83, 3, 150000),
 (67, 113, 1, 150000),
 (68, 93, 2, 100000),
 (69, 117, 1, 100000),
 (70, 95, 1, 125000),
 (71, 111, 1, 60000),
 (71, 135, 1, 73500),
 (72, 107, 3, 41800),
 (73, 129, 3, 42000),
 (74, 121, 2, 63000),
 (75, 18, 1, 75000),
 (76, 103, 2, 252000),
 (76, 99, 1, 190000),
 (77, 119, 3, 80000),
 (78, 127, 3, 88000),
 (79, 115, 3, 52500),
 (80, 97, 1, 157500),
 (81, 127, 1, 88000),
 (82, 103, 2, 240000),
 (82, 19, 2, 38000),
 (83, 93, 2, 100000),
 (83, 99, 2, 200000),
 (84, 135, 3, 70000),
 (85, 131, 3, 60000),
 (86, 131, 1, 57000),
 (87, 103, 3, 240000),
 (88, 99, 1, 200000),
 (88, 139, 3, 80000),
 (89, 139, 1, 84000),
 (90, 119, 1, 84000),
 (91, 83, 3, 150000),
 (92, 113, 1, 142500),
 (93, 111, 3, 60000),
 (93, 115, 2, 47500),
 (94, 121, 3, 60000),
 (95, 99, 1, 210000),
 (96, 109, 3, 53200),
 (97, 107, 2, 41800),
 (97, 119, 2, 80000),
 (98, 129, 2, 40000),
 (98, 86, 1, 160000),
 (99, 135, 1, 66500),
 (100, 103, 3, 240000),
 (101, 121, 1, 60000),
 (102, 105, 2, 47500),
 (102, 137, 2, 85500),
 (103, 101, 3, 189000),
 (103, 97, 2, 150000),
 (104, 127, 1, 92400),
 (105, 99, 2, 210000),
 (106, 105, 2, 50000),
 (107, 129, 1, 42000),
 (108, 125, 2, 120000),
 (109, 99, 1, 200000),
 (110, 105, 1, 52500),
 (111, 83, 3, 157500),
 (112, 109, 1, 56000),
 (113, 111, 3, 60000),
 (114, 107, 3, 46200),
 (115, 93, 2, 100000),
 (116, 133, 3, 36000),
 (117, 109, 2, 58800),
 (117, 131, 3, 57000),
 (118, 127, 1, 83600),
 (119, 19, 2, 42000),
 (120, 119, 1, 76000),
 (120, 121, 2, 60000),
 (121, 107, 1, 46200),
 (122, 137, 1, 94500),
 (123, 125, 1, 126000),
 (124, 105, 1, 47500),
 (125, 95, 1, 125000),
 (125, 89, 3, 70000),
 (126, 133, 3, 37800),
 (127, 97, 2, 150000),
 (128, 125, 2, 126000),
 (128, 93, 1, 100000),
 (129, 101, 2, 180000),
 (129, 123, 1, 104000),
 (130, 89, 1, 70000),
 (131, 107, 3, 46200),
 (132, 139, 2, 80000),
 (132, 137, 2, 94500),
 (133, 19, 3, 38000),
 (134, 125, 1, 120000),
 (135, 19, 2, 40000),
 (136, 113, 2, 150000),
 (137, 137, 2, 90000);

INSERT INTO creditos_cliente (id_credito, id_venta, id_puesto, plazo_dias, fecha_vencimiento, fecha_registro) VALUES
 (1, 3, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 9 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '04:24:00')),
 (2, 20, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 8 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '05:45:00')),
 (3, 21, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 8 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '06:30:00')),
 (4, 23, 1, 8, DATE_ADD(DATE_SUB(@hoy, INTERVAL 7 DAY), INTERVAL 8 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:17:00')),
 (5, 26, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 7 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '05:38:00')),
 (6, 28, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 7 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '03:10:00')),
 (7, 33, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 7 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '06:30:00')),
 (8, 46, 1, 10, DATE_ADD(DATE_SUB(@hoy, INTERVAL 5 DAY), INTERVAL 10 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:10:00')),
 (9, 47, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 5 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '03:17:00')),
 (10, 49, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 5 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:31:00')),
 (11, 58, 1, 10, DATE_ADD(DATE_SUB(@hoy, INTERVAL 5 DAY), INTERVAL 10 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '06:52:00')),
 (12, 62, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 5 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '04:31:00')),
 (13, 65, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:17:00')),
 (14, 67, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:31:00')),
 (15, 68, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:38:00')),
 (16, 69, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:45:00')),
 (17, 77, 1, 10, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 10 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '03:17:00')),
 (18, 78, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:24:00')),
 (19, 81, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 4 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:45:00')),
 (20, 82, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 3 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '03:10:00')),
 (21, 94, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 3 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:45:00')),
 (22, 103, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 2 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:31:00')),
 (23, 106, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 2 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:17:00')),
 (24, 107, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 2 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:24:00')),
 (25, 108, 1, 5, DATE_ADD(DATE_SUB(@hoy, INTERVAL 2 DAY), INTERVAL 5 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '04:31:00')),
 (26, 111, 1, 7, DATE_ADD(DATE_SUB(@hoy, INTERVAL 2 DAY), INTERVAL 7 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '03:10:00')),
 (27, 116, 1, 8, DATE_ADD(DATE_SUB(@hoy, INTERVAL 1 DAY), INTERVAL 8 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '03:10:00')),
 (28, 120, 1, 10, DATE_ADD(DATE_SUB(@hoy, INTERVAL 1 DAY), INTERVAL 10 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:38:00')),
 (29, 133, 1, 10, DATE_ADD(DATE_SUB(@hoy, INTERVAL 1 DAY), INTERVAL 10 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:38:00')),
 (30, 134, 1, 15, DATE_ADD(DATE_SUB(@hoy, INTERVAL 1 DAY), INTERVAL 15 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:45:00')),
 (31, 137, 1, 8, DATE_ADD(DATE_SUB(@hoy, INTERVAL 0 DAY), INTERVAL 8 DAY), TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '04:15:00'));

INSERT INTO abonos_cartera (id_puesto, id_jornada, id_credito, id_usuario, medio_pago, monto_recibido, monto_aplicado, fecha_abono) VALUES
 (1, 5, 1, 2, 'Nequi', 20000, 20000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '08:05:00')),
 (1, 6, 1, 3, 'Efectivo', 10000, 10000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '07:20:00')),
 (1, 6, 1, 3, 'Efectivo', 10000, 10000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '08:05:00')),
 (1, 7, 4, 2, 'Efectivo', 80000, 80000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '07:20:00')),
 (1, 9, 6, 2, 'Efectivo', 44000, 44000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '07:20:00')),
 (1, 9, 6, 2, 'Nequi', 44000, 44000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '08:05:00')),
 (1, 10, 8, 3, 'Efectivo', 89000, 89000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '08:05:00')),
 (1, 11, 8, 5, 'Efectivo', 44000, 44000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '07:20:00')),
 (1, 11, 8, 5, 'Nequi', 22000, 22000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '08:05:00')),
 (1, 12, 8, 2, 'Efectivo', 23400, 23400, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '07:20:00')),
 (1, 12, 9, 2, 'Efectivo', 60000, 60000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '08:05:00')),
 (1, 13, 10, 3, 'Efectivo', 126000, 126000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '07:20:00')),
 (1, 13, 10, 3, 'Nequi', 126000, 126000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '08:05:00')),
 (1, 14, 11, 5, 'Nequi', 60000, 60000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '07:20:00')),
 (1, 14, 11, 5, 'Efectivo', 60000, 60000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '08:05:00')),
 (1, 15, 12, 2, 'Nequi', 315000, 315000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '07:20:00')),
 (1, 15, 13, 2, 'Efectivo', 41000, 41000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '08:05:00')),
 (1, 16, 13, 3, 'Efectivo', 42600, 42600, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '07:20:00')),
 (1, 17, 15, 5, 'Efectivo', 50000, 50000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '07:20:00')),
 (1, 17, 15, 5, 'Nequi', 50000, 50000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '08:05:00')),
 (1, 18, 16, 2, 'Efectivo', 25000, 25000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '07:20:00')),
 (1, 19, 16, 3, 'Nequi', 12000, 12000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '08:05:00')),
 (1, 20, 16, 5, 'Nequi', 10000, 10000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '07:20:00')),
 (1, 20, 16, 5, 'Efectivo', 3000, 3000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '08:05:00')),
 (1, 21, 17, 2, 'Efectivo', 120000, 120000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '07:20:00')),
 (1, 22, 19, 3, 'Efectivo', 22000, 22000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '07:20:00')),
 (1, 23, 19, 5, 'Efectivo', 22000, 22000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '07:20:00')),
 (1, 23, 20, 5, 'Nequi', 556000, 556000, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '08:05:00'));

INSERT INTO egresos_caja (id_egreso, id_puesto, id_jornada, id_usuario, id_proveedor, categoria, medio_pago, monto, nota, fecha_egreso) VALUES
 (1, 1, 2, 3, NULL, 'Gasto_urgencia', 'Efectivo', 30000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '05:40:00')),
 (2, 1, 4, 3, NULL, 'Gasto_urgencia', 'Efectivo', 20000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '05:40:00')),
 (3, 1, 3, 2, 1, 'Pago_proveedor', 'Nequi', 2500000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '08:30:00')),
 (4, 1, 6, 3, NULL, 'Gasto_urgencia', 'Efectivo', 15000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '05:40:00')),
 (5, 1, 8, 3, NULL, 'Gasto_urgencia', 'Efectivo', 20000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '05:40:00')),
 (6, 1, 7, 2, NULL, 'Otros', 'Efectivo', 45000, 'Bolsas y lazos', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '09:00:00')),
 (7, 1, 10, 3, NULL, 'Gasto_urgencia', 'Efectivo', 15000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '05:40:00')),
 (8, 1, 9, 2, 1, 'Pago_proveedor', 'Nequi', 2500000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '08:30:00')),
 (9, 1, 13, 3, NULL, 'Gasto_urgencia', 'Efectivo', 20000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '05:40:00')),
 (10, 1, 16, 3, NULL, 'Gasto_urgencia', 'Efectivo', 30000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '05:40:00')),
 (11, 1, 19, 3, NULL, 'Gasto_urgencia', 'Efectivo', 15000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '05:40:00')),
 (12, 1, 18, 2, 1, 'Pago_proveedor', 'Nequi', 2500000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '08:30:00')),
 (13, 1, 22, 3, NULL, 'Gasto_urgencia', 'Efectivo', 20000, 'Descargue de mercancía', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '05:40:00'));

INSERT INTO pagos_proveedor_detalle (id_egreso, id_entrada, monto_aplicado) VALUES
 (3, 1, 2500000),
 (8, 1, 2500000),
 (12, 1, 2500000);

INSERT INTO ajustes_inventario (id_inventario, id_usuario, tipo_ajuste, cantidad, stock_antes, stock_despues, motivo, fecha_ajuste) VALUES
 (86, 2, 'Merma', 2, 14, 12, 'Se dañaron con la lluvia', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '04:00:00')),
 (93, 3, 'Merma', 1, 5, 4, 'Canastilla aplastada en el descargue', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '04:10:00'));

-- Cierres de cada caja y cierre del puesto de cada día
INSERT INTO cierres_caja (id_cierre, id_jornada, id_puesto, id_usuario, efectivo_esperado, efectivo_contado, umbral_aplicado, explicacion, fecha_registro) VALUES
 (1, 1, 1, 2, 889000, 889000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '11:30:00')),
 (2, 2, 1, 3, 1211800, 1211800, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '11:30:00')),
 (3, 3, 1, 2, 762000, 762000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '11:30:00')),
 (4, 4, 1, 3, 575000, 575000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '11:30:00')),
 (5, 5, 1, 2, 946000, 946000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '11:30:00')),
 (6, 6, 1, 3, 562700, 562700, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '11:30:00')),
 (7, 7, 1, 2, 551000, 551000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '11:30:00')),
 (8, 8, 1, 3, 1419000, 1407000, 1000, 'Di mal un cambio en la madrugada', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '11:30:00')),
 (9, 9, 1, 2, 1156500, 1156500, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '11:30:00')),
 (10, 10, 1, 3, 1880600, 1880600, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '11:30:00')),
 (11, 11, 1, 5, 312000, 312000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '11:30:00')),
 (12, 12, 1, 2, 1083400, 1083400, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '11:30:00')),
 (13, 13, 1, 3, 665900, 665900, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '11:30:00')),
 (14, 14, 1, 5, 998000, 998000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '11:30:00')),
 (15, 15, 1, 2, 1791000, 1791000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '11:30:00')),
 (16, 16, 1, 3, 704100, 684100, 1000, 'Faltó plata al contar, lo reviso mañana', TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '11:30:00')),
 (17, 17, 1, 5, 809700, 809700, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '11:30:00')),
 (18, 18, 1, 2, 1796400, 1796400, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '11:30:00')),
 (19, 19, 1, 3, 476000, 476000, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '11:30:00')),
 (20, 20, 1, 5, 575000, 575500, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '11:30:00')),
 (21, 21, 1, 2, 1022700, 1022700, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '11:30:00')),
 (22, 22, 1, 3, 976400, 976400, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '11:30:00')),
 (23, 23, 1, 5, 1053600, 1053600, 1000, NULL, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '11:30:00'));

INSERT INTO cierres_puesto (id_cierre_puesto, id_puesto, id_usuario, fecha_operativa, cantidad_cajas, efectivo_inicial, efectivo_esperado, efectivo_contado, total_digital, egresos_digital, total_fiado, cajas_con_descuadre, fecha_registro) VALUES
 (1, 1, 2, DATE_SUB(@hoy, INTERVAL 9 DAY), 2, 300000, 2100800, 2100800, 180000, 0, 40000, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 9 DAY), '11:50:00')),
 (2, 1, 2, DATE_SUB(@hoy, INTERVAL 8 DAY), 2, 300000, 1337000, 1337000, 593000, 2500000, 380000, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 8 DAY), '11:50:00')),
 (3, 1, 2, DATE_SUB(@hoy, INTERVAL 7 DAY), 2, 300000, 1508700, 1508700, 110000, 0, 422000, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 7 DAY), '11:50:00')),
 (4, 1, 2, DATE_SUB(@hoy, INTERVAL 6 DAY), 2, 300000, 1970000, 1958000, 1348000, 0, 0, 1, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 6 DAY), '11:50:00')),
 (5, 1, 2, DATE_SUB(@hoy, INTERVAL 5 DAY), 3, 380000, 3349100, 3349100, 222000, 2500000, 925400, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 5 DAY), '11:50:00')),
 (6, 1, 2, DATE_SUB(@hoy, INTERVAL 4 DAY), 3, 380000, 2747300, 2747300, 697000, 0, 736600, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 4 DAY), '11:50:00')),
 (7, 1, 2, DATE_SUB(@hoy, INTERVAL 3 DAY), 3, 380000, 3304800, 3284800, 1796000, 0, 646000, 1, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 3 DAY), '11:50:00')),
 (8, 1, 2, DATE_SUB(@hoy, INTERVAL 2 DAY), 3, 380000, 2847400, 2847900, 813100, 2500000, 861500, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '11:50:00')),
 (9, 1, 2, DATE_SUB(@hoy, INTERVAL 1 DAY), 3, 380000, 3052700, 3052700, 1071700, 0, 386000, 0, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 1 DAY), '11:50:00'));

INSERT INTO cierres_puesto_detalle (id_cierre_puesto, id_cierre) VALUES
 (1, 1),
 (1, 2),
 (2, 3),
 (2, 4),
 (3, 5),
 (3, 6),
 (4, 7),
 (4, 8),
 (5, 9),
 (5, 10),
 (5, 11),
 (6, 12),
 (6, 13),
 (6, 14),
 (7, 15),
 (7, 16),
 (7, 17),
 (8, 18),
 (8, 19),
 (8, 20),
 (9, 21),
 (9, 22),
 (9, 23);

INSERT INTO ajustes_post_cierre (id_puesto, id_cierre, tipo, id_egreso, valor_anterior, valor_nuevo, efecto_esperado, efecto_contado, medio_pago, detalle, motivo, estado, id_solicitante, fecha_solicitud, id_resolutor, fecha_resolucion, motivo_rechazo) VALUES
 (1, 16, 'Correccion_conteo', NULL, 684100, 704100, 0, 20000, NULL, NULL, 'Encontré $20.000 en el otro bolsillo del delantal', 'Aprobado', 3, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '06:00:00'), 2, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 2 DAY), '07:15:00'), NULL),
 (1, 22, 'Egreso_omitido', NULL, 0, 8000, -8000, 0, 'Efectivo', 'Tinto y desayuno del cotero', 'Se me olvidó anotar el gasto', 'Pendiente', 3, TIMESTAMP(DATE_SUB(@hoy, INTERVAL 0 DAY), '03:20:00'), NULL, NULL, NULL);

