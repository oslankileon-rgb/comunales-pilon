-- ============================================================================
-- Migración: categorías dinámicas, tarifas editables y QR de Transfermóvil
-- Motor: MySQL 5.7+ / MariaDB 10.3+ · InnoDB · utf8mb4
-- ============================================================================
-- Haga una copia de seguridad y seleccione la base antes de ejecutar.
-- Ejecute esta migración UNA SOLA VEZ en una instalación existente.

SET NAMES utf8mb4;

CREATE TABLE catalogo_categorias (
    codigo VARCHAR(30) NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    tipo_servicio ENUM('FUNERARIO', 'MANTENIMIENTO_BOVEDA') NOT NULL DEFAULT 'FUNERARIO',
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (codigo),
    KEY idx_catalogo_categorias_orden (orden, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO catalogo_categorias (codigo, nombre, tipo_servicio, orden) VALUES
    ('FUNERARIO', 'Servicio funerario', 'FUNERARIO', 10),
    ('MANTENIMIENTO_BOVEDA', 'Mantenimiento de bóveda', 'MANTENIMIENTO_BOVEDA', 20);

ALTER TABLE catalogo_servicios
    MODIFY COLUMN categoria VARCHAR(30) NOT NULL;

ALTER TABLE catalogo_servicios
    ADD CONSTRAINT fk_catalogo_categoria FOREIGN KEY (categoria)
        REFERENCES catalogo_categorias (codigo)
        ON UPDATE CASCADE ON DELETE RESTRICT;

CREATE TABLE tarifas_desechos (
    tipo ENUM('RESIDENCIAL', 'COMERCIAL', 'ESTATAL') NOT NULL,
    tarifa_mensual DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tarifas_desechos (tipo, tarifa_mensual) VALUES
    ('RESIDENCIAL', 25.00),
    ('COMERCIAL', 120.00),
    ('ESTATAL', 250.00);

CREATE TABLE configuracion_pagos (
    id TINYINT UNSIGNED NOT NULL,
    beneficiario VARCHAR(120) NULL,
    cuenta VARCHAR(60) NULL,
    qr_filename VARCHAR(80) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO configuracion_pagos (id) VALUES (1);