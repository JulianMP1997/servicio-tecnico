-- =====================================================================
-- Script de creación de la base de datos
-- Sistema de Gestión de Órdenes de Reparación - Servicio Técnico
-- Motor: MySQL 8 / MariaDB 10.4+
--
-- Uso desde la terminal (cliente mysql):
--   mysql -u root -p < database/crear_base.sql
--
-- También se puede pegar completo en la pestaña "SQL" de phpMyAdmin.
--
-- Este script deja la estructura lista (base + tablas + trigger).
-- Para cargar los datos de demostración, ejecutar además:
--   php database/install.php --seed
-- =====================================================================

CREATE DATABASE IF NOT EXISTS servicio_tecnico_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE servicio_tecnico_db;

CREATE TABLE IF NOT EXISTS clientes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefono VARCHAR(30) NOT NULL,
    direccion VARCHAR(255) NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_clientes_email (email),
    KEY idx_clientes_nombre (nombre)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id BIGINT UNSIGNED NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    marca VARCHAR(80) NOT NULL,
    modelo VARCHAR(80) NOT NULL,
    numero_serie VARCHAR(100) NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_equipos_numero_serie (numero_serie),
    KEY idx_equipos_cliente (cliente_id),
    CONSTRAINT fk_equipos_cliente
        FOREIGN KEY (cliente_id) REFERENCES clientes (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ordenes_reparacion (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    equipo_id BIGINT UNSIGNED NOT NULL,
    fecha_ingreso DATE NOT NULL,
    descripcion_problema TEXT NOT NULL,
    diagnostico TEXT NULL,
    estado ENUM('pendiente', 'en_proceso', 'finalizada') NOT NULL DEFAULT 'pendiente',
    fecha_finalizacion DATETIME NULL,
    -- Columna generada: vale 1 mientras la orden está abierta y NULL cuando
    -- se finaliza. Junto con el índice único garantiza a nivel de base de
    -- datos que un equipo no tenga más de una orden abierta a la vez.
    orden_abierta TINYINT(1) GENERATED ALWAYS AS (
        CASE WHEN estado = 'finalizada' THEN NULL ELSE 1 END
    ) STORED,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orden_abierta_por_equipo (equipo_id, orden_abierta),
    KEY idx_ordenes_equipo (equipo_id),
    KEY idx_ordenes_estado (estado),
    KEY idx_ordenes_fecha_ingreso (fecha_ingreso),
    CONSTRAINT fk_ordenes_equipo
        FOREIGN KEY (equipo_id) REFERENCES equipos (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Regla 3: una orden finalizada no puede volver a un estado abierto.
DROP TRIGGER IF EXISTS trg_orden_finalizada_no_reabrir;

DELIMITER $$

CREATE TRIGGER trg_orden_finalizada_no_reabrir
BEFORE UPDATE ON ordenes_reparacion
FOR EACH ROW
BEGIN
    IF OLD.estado = 'finalizada' AND NEW.estado <> 'finalizada' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Una orden finalizada no puede volver a un estado abierto.';
    END IF;
END$$

DELIMITER ;
