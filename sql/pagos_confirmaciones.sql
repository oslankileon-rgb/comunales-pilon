-- ============================================================================
-- Migración: Confirmación y verificación de pagos por transferencia
-- Motor: MySQL 5.7+ / MariaDB 10.3+ · InnoDB · utf8mb4
-- ============================================================================
-- Ejecute este archivo UNA SOLA VEZ sobre una instalación existente.
-- Para una instalación nueva use `database.sql`, que ya incluye todo.
--
-- Antes de ejecutar:
--   1. Haga copia de seguridad de la base de datos.
--   2. Seleccione la base de datos (USE comunales_pilon;).
--   3. Si alguna columna ya existe, omita el ALTER correspondiente.
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Roles: se agrega CAJERO_COMUNALES
-- ----------------------------------------------------------------------------
ALTER TABLE usuarios
    MODIFY COLUMN rol ENUM('ADMIN', 'CAJERO_COMUNALES', 'CLIENTE', 'COCHERO', 'OPERARIO_FUNERARIO')
    NOT NULL DEFAULT 'CLIENTE';

-- ----------------------------------------------------------------------------
-- 2. Estados funerarios: se agrega PAGADO
-- ----------------------------------------------------------------------------
ALTER TABLE servicios_funerarios
    MODIFY COLUMN estado ENUM('SOLICITADO', 'PAGADO', 'EN_PROCESO', 'FINALIZADO', 'CANCELADO')
    NOT NULL DEFAULT 'SOLICITADO';

-- ----------------------------------------------------------------------------
-- 3. Seguimiento del último pago en contratos de desechos
-- ----------------------------------------------------------------------------
ALTER TABLE contratos_desechos
    ADD COLUMN ultimo_periodo_pagado INT NULL AFTER tarifa_mensual,
    ADD COLUMN ultimo_mes_pagado TINYINT UNSIGNED NULL AFTER ultimo_periodo_pagado,
    ADD COLUMN fecha_ultimo_pago DATETIME NULL AFTER ultimo_mes_pagado;

-- ----------------------------------------------------------------------------
-- 4. Tabla de confirmaciones
--
-- `codigo_activo` es una columna generada: solo contiene el código cuando el
-- pago está PENDIENTE o APROBADO. El índice único impide duplicados activos y
-- permite reutilizar un código rechazado.
-- ----------------------------------------------------------------------------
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

-- Si la tabla ya existía creada por un borrador anterior sin la columna
-- generada, ejecute manualmente estas dos sentencias:
--
-- ALTER TABLE pagos_confirmaciones
--     ADD COLUMN codigo_activo VARCHAR(60) GENERATED ALWAYS AS (
--         CASE WHEN estado IN ('PENDIENTE', 'APROBADO') THEN codigo_transferencia ELSE NULL END
--     ) STORED;
-- ALTER TABLE pagos_confirmaciones
--     ADD UNIQUE KEY uq_pagos_confirmaciones_codigo_activo (codigo_activo);

-- ----------------------------------------------------------------------------
-- 5. Cuenta de caja (opcional; cámbiela antes de producción)
--
-- Contraseña de demostración: Comunales2026!
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO usuarios
    (nombre, apellidos, carnet_identidad, telefono, calle_reparto, numero_vivienda,
     entrecalles, latitud, longitud, password_hash, rol, activo)
VALUES
    ('Dalia', 'Suárez Romero', '81050467890', '55901011', 'Calle Maceo', '21',
     'Martí y Céspedes', 19.9056000, -77.3215000,
     '$2y$12$r36zRDohmweLRrsWjyW.Ley0yJIIMH./NVPHnJrO/gBNf1Zr74GCK', 'CAJERO_COMUNALES', 1);

-- ============================================================================
-- Fin de la migración
-- ============================================================================
