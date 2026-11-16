-- ============================================================================
-- Actualización no destructiva para instalaciones existentes
-- MySQL 5.7+ / MariaDB 10.3+
-- ============================================================================
-- Antes de ejecutar:
-- 1. Haga una copia de seguridad de la base de datos.
-- 2. Seleccione la base de datos correcta en phpMyAdmin.
-- 3. Importe este archivo completo. No importa database.sql sobre una instalación
--    existente: ese archivo elimina y vuelve a crear las tablas.
--
-- El script conserva los registros y no reemplaza las tarifas o categorías que
-- ya existan. Puede volver a ejecutarse sin duplicar las columnas y tablas.

SET NAMES utf8mb4;

-- Habilitar el rol de caja y el estado PAGADO que usa la versión actual.
ALTER TABLE usuarios
    MODIFY COLUMN rol ENUM('ADMIN', 'CAJERO_COMUNALES', 'CLIENTE', 'COCHERO', 'OPERARIO_FUNERARIO')
    NOT NULL DEFAULT 'CLIENTE';

ALTER TABLE servicios_funerarios
    MODIFY COLUMN estado ENUM('SOLICITADO', 'PAGADO', 'EN_PROCESO', 'FINALIZADO', 'CANCELADO')
    NOT NULL DEFAULT 'SOLICITADO';

-- Agregar campos de seguimiento de pago solo si aún no existen.
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contratos_desechos'
       AND COLUMN_NAME = 'ultimo_periodo_pagado') = 0,
    'ALTER TABLE contratos_desechos ADD COLUMN ultimo_periodo_pagado INT NULL AFTER tarifa_mensual',
    'SELECT 1'
);
PREPARE actualizacion FROM @ddl;
EXECUTE actualizacion;
DEALLOCATE PREPARE actualizacion;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contratos_desechos'
       AND COLUMN_NAME = 'ultimo_mes_pagado') = 0,
    'ALTER TABLE contratos_desechos ADD COLUMN ultimo_mes_pagado TINYINT UNSIGNED NULL AFTER ultimo_periodo_pagado',
    'SELECT 1'
);
PREPARE actualizacion FROM @ddl;
EXECUTE actualizacion;
DEALLOCATE PREPARE actualizacion;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contratos_desechos'
       AND COLUMN_NAME = 'fecha_ultimo_pago') = 0,
    'ALTER TABLE contratos_desechos ADD COLUMN fecha_ultimo_pago DATETIME NULL AFTER ultimo_mes_pagado',
    'SELECT 1'
);
PREPARE actualizacion FROM @ddl;
EXECUTE actualizacion;
DEALLOCATE PREPARE actualizacion;

-- Confirmaciones de transferencias reportadas por los clientes.
CREATE TABLE IF NOT EXISTS pagos_confirmaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    tipo_servicio ENUM('DESECHOS_SOLIDOS', 'MANTENIMIENTO_BOVEDA', 'SERVICIO_FUNERARIO') NOT NULL,
    referencia_id INT UNSIGNED NOT NULL,
    monto DECIMAL(10, 2) NOT NULL,
    codigo_transferencia VARCHAR(60) NOT NULL,
    periodo_fiscal INT NOT NULL,
    mes_afectado TINYINT UNSIGNED NULL,
    estado ENUM('PENDIENTE', 'APROBADO', 'RECHAZADO') NOT NULL DEFAULT 'PENDIENTE',
    motivo_rechazo VARCHAR(255) NULL,
    fecha_reporte DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_validacion DATETIME NULL,
    admin_id INT UNSIGNED NULL,
    codigo_activo VARCHAR(60) GENERATED ALWAYS AS (
        CASE WHEN estado IN ('PENDIENTE', 'APROBADO') THEN codigo_transferencia ELSE NULL END
    ) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pagos_confirmaciones_codigo_activo (codigo_activo),
    KEY idx_pagos_confirmaciones_usuario_fecha (usuario_id, fecha_reporte),
    KEY idx_pagos_confirmaciones_estado_fecha (estado, fecha_reporte),
    KEY idx_pagos_confirmaciones_tipo_referencia (tipo_servicio, referencia_id),
    KEY idx_pagos_confirmaciones_admin (admin_id),
    CONSTRAINT fk_pagos_confirmaciones_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pagos_confirmaciones_admin FOREIGN KEY (admin_id)
        REFERENCES usuarios (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorías configurables del catálogo. El tipo mantiene compatible el flujo
-- existente de solicitudes funerarias y mantenimiento de bóvedas.
CREATE TABLE IF NOT EXISTS catalogo_categorias (
    codigo VARCHAR(30) NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    tipo_servicio ENUM('FUNERARIO', 'MANTENIMIENTO_BOVEDA') NOT NULL DEFAULT 'FUNERARIO',
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (codigo),
    KEY idx_catalogo_categorias_orden (orden, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO catalogo_categorias (codigo, nombre, tipo_servicio, orden) VALUES
    ('FUNERARIO', 'Servicio funerario', 'FUNERARIO', 10),
    ('MANTENIMIENTO_BOVEDA', 'Mantenimiento de bóveda', 'MANTENIMIENTO_BOVEDA', 20);

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'catalogo_servicios'
       AND COLUMN_NAME = 'categoria' AND DATA_TYPE = 'varchar'
       AND CHARACTER_MAXIMUM_LENGTH = 30 AND IS_NULLABLE = 'NO') = 1,
    'SELECT 1',
    'ALTER TABLE catalogo_servicios MODIFY COLUMN categoria VARCHAR(30) NOT NULL'
);
PREPARE actualizacion FROM @ddl;
EXECUTE actualizacion;
DEALLOCATE PREPARE actualizacion;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'catalogo_servicios'
       AND CONSTRAINT_NAME = 'fk_catalogo_categoria') = 0,
    'ALTER TABLE catalogo_servicios ADD CONSTRAINT fk_catalogo_categoria FOREIGN KEY (categoria) REFERENCES catalogo_categorias (codigo) ON UPDATE CASCADE ON DELETE RESTRICT',
    'SELECT 1'
);
PREPARE actualizacion FROM @ddl;
EXECUTE actualizacion;
DEALLOCATE PREPARE actualizacion;

-- Tarifas iniciales: INSERT IGNORE conserva cualquier precio ya ajustado.
CREATE TABLE IF NOT EXISTS tarifas_desechos (
    tipo ENUM('RESIDENCIAL', 'COMERCIAL', 'ESTATAL') NOT NULL,
    tarifa_mensual DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tarifas_desechos (tipo, tarifa_mensual) VALUES
    ('RESIDENCIAL', 25.00),
    ('COMERCIAL', 120.00),
    ('ESTATAL', 250.00);

-- Datos de la cuenta y nombre del archivo QR que cargará administración.
CREATE TABLE IF NOT EXISTS configuracion_pagos (
    id TINYINT UNSIGNED NOT NULL,
    beneficiario VARCHAR(120) NULL,
    cuenta VARCHAR(60) NULL,
    qr_filename VARCHAR(80) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO configuracion_pagos (id) VALUES (1);

-- Fin: las imágenes QR se cargan luego desde el panel de administración.