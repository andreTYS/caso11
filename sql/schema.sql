-- =====================================================================
-- CASO 11 · Reparto de excedentes de energía solar
-- Esquema MySQL + datos ficticios de partida + procedimiento de resumen
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '-05:00';

DROP DATABASE IF EXISTS caso11;
CREATE DATABASE caso11 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE caso11;

-- ---------------------------------------------------------------------
-- Cooperativa
-- ---------------------------------------------------------------------
CREATE TABLE cooperativas (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    codigo  VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Socio. "activoAlCorte" se deriva de fecha_alta / fecha_baja.
-- ---------------------------------------------------------------------
CREATE TABLE socios (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    cooperativa_id  INT NOT NULL,
    codigo          VARCHAR(10) NOT NULL,
    peso            INT NOT NULL DEFAULT 0,
    fecha_alta      DATE NOT NULL,
    fecha_baja      DATE NULL,
    CONSTRAINT fk_socios_cooperativa FOREIGN KEY (cooperativa_id) REFERENCES cooperativas(id),
    CONSTRAINT uq_socio_codigo UNIQUE (cooperativa_id, codigo),
    CONSTRAINT ck_socio_peso CHECK (peso >= 0)
) ENGINE=InnoDB;

CREATE INDEX idx_socios_cooperativa ON socios(cooperativa_id);

-- ---------------------------------------------------------------------
-- Cuenta (actor de sesión) y sus roles por ámbito (cooperativa)
-- ---------------------------------------------------------------------
CREATE TABLE cuentas (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    usuario         VARCHAR(60) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    nombre          VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE cuenta_roles (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    cuenta_id       INT NOT NULL,
    rol             ENUM('operacion','coordinacion','auditoria') NOT NULL,
    cooperativa_id  INT NOT NULL,
    CONSTRAINT fk_cr_cuenta FOREIGN KEY (cuenta_id) REFERENCES cuentas(id),
    CONSTRAINT fk_cr_cooperativa FOREIGN KEY (cooperativa_id) REFERENCES cooperativas(id),
    CONSTRAINT uq_cuenta_rol_ambito UNIQUE (cuenta_id, rol, cooperativa_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Periodo solar
-- ---------------------------------------------------------------------
CREATE TABLE periodos_solares (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    cooperativa_id      INT NOT NULL,
    codigo              VARCHAR(30) NOT NULL,
    fecha_corte         DATE NOT NULL,
    excedente_wh        INT NOT NULL,
    estado              ENUM('Pendiente','Distribuido','Anulado') NOT NULL DEFAULT 'Pendiente',
    motivo_anulacion    VARCHAR(255) NULL,
    creado_en           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_periodo_cooperativa FOREIGN KEY (cooperativa_id) REFERENCES cooperativas(id),
    CONSTRAINT uq_periodo_codigo UNIQUE (cooperativa_id, codigo),
    CONSTRAINT ck_periodo_excedente CHECK (excedente_wh >= 0)
) ENGINE=InnoDB;

CREATE INDEX idx_periodos_cooperativa_fecha ON periodos_solares(cooperativa_id, fecha_corte);
CREATE INDEX idx_periodos_estado ON periodos_solares(estado);

-- ---------------------------------------------------------------------
-- Línea de reparto (snapshot del peso aplicado, unidades y residuo)
-- ---------------------------------------------------------------------
CREATE TABLE lineas_reparto (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    periodo_id      INT NOT NULL,
    socio_id        INT NOT NULL,
    peso_aplicado   INT NOT NULL,
    unidades_wh     INT NOT NULL,
    residuo         INT NOT NULL,
    creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_linea_periodo FOREIGN KEY (periodo_id) REFERENCES periodos_solares(id),
    CONSTRAINT fk_linea_socio FOREIGN KEY (socio_id) REFERENCES socios(id),
    CONSTRAINT uq_linea_periodo_socio UNIQUE (periodo_id, socio_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Historial de movimientos (auditoría de cambios de estado confirmados)
-- ---------------------------------------------------------------------
CREATE TABLE movimientos (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    periodo_id      INT NOT NULL,
    actor_id        INT NOT NULL,
    accion          VARCHAR(40) NOT NULL,
    detalle         VARCHAR(255) NULL,
    registrado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mov_periodo FOREIGN KEY (periodo_id) REFERENCES periodos_solares(id),
    CONSTRAINT fk_mov_actor FOREIGN KEY (actor_id) REFERENCES cuentas(id)
) ENGINE=InnoDB;

CREATE INDEX idx_movimientos_periodo ON movimientos(periodo_id);

-- =====================================================================
-- Procedimiento almacenado para el resumen (RF05)
-- Total distribuido vigente y número de periodos por estado,
-- filtrado por cooperativa y rango de fecha de corte.
-- =====================================================================
DELIMITER $$

CREATE PROCEDURE sp_resumen_periodos(
    IN p_cooperativa_id INT,
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    -- Total distribuido vigente: suma de unidades_wh de periodos en estado Distribuido
    SELECT
        COALESCE(SUM(l.unidades_wh), 0) AS total_distribuido_vigente
    FROM periodos_solares p
    LEFT JOIN lineas_reparto l ON l.periodo_id = p.id
    WHERE p.cooperativa_id = p_cooperativa_id
      AND p.estado = 'Distribuido'
      AND p.fecha_corte BETWEEN p_desde AND p_hasta;

    -- Número de periodos por estado
    SELECT
        p.estado,
        COUNT(*) AS cantidad
    FROM periodos_solares p
    WHERE p.cooperativa_id = p_cooperativa_id
      AND p.fecha_corte BETWEEN p_desde AND p_hasta
    GROUP BY p.estado;
END$$

DELIMITER ;

-- =====================================================================
-- Datos ficticios de partida (según el enunciado)
-- =====================================================================
INSERT INTO cooperativas (codigo) VALUES ('SOLAR-NORTE'), ('SOLAR-VALLE');

-- Socios de Solar Norte: 02, 05, 08 activos peso 1; 09 inactivo peso 10; 11 activo peso 0
INSERT INTO socios (cooperativa_id, codigo, peso, fecha_alta, fecha_baja) VALUES
    (1, '02', 1,  '2026-01-01', NULL),
    (1, '05', 1,  '2026-01-01', NULL),
    (1, '08', 1,  '2026-01-01', NULL),
    (1, '09', 10, '2026-01-01', '2026-10-01'), -- dado de baja antes del corte 30/11
    (1, '11', 0,  '2026-01-01', NULL);

-- Socios de Solar Valle (ámbito separado, su propio periodo)
INSERT INTO socios (cooperativa_id, codigo, peso, fecha_alta, fecha_baja) VALUES
    (2, '01', 1, '2026-01-01', NULL),
    (2, '02', 1, '2026-01-01', NULL);

-- Periodo P-08 de Solar Norte: Pendiente, corte 30/11, excedente 10 Wh
INSERT INTO periodos_solares (cooperativa_id, codigo, fecha_corte, excedente_wh, estado) VALUES
    (1, 'P-08', '2026-11-30', 10, 'Pendiente');

-- Periodo propio de Solar Valle
INSERT INTO periodos_solares (cooperativa_id, codigo, fecha_corte, excedente_wh, estado) VALUES
    (2, 'P-01', '2026-11-30', 6, 'Pendiente');

-- Cuentas de prueba: contraseña en claro "demo1234" (hash generado con password_hash PHP, bcrypt)
-- Hash de ejemplo para "demo1234": se genera en tiempo de siembra con pruebas/bootstrap.php
INSERT INTO cuentas (usuario, password_hash, nombre) VALUES
    ('operador.norte',  '$2y$10$GU1g4aJ8m5rN2x8kqkT1qeS9r3Z1qv2m3t7C6yqe9m8nq0J0y8m9O', 'Operador Norte'),
    ('coord.norte',     '$2y$10$GU1g4aJ8m5rN2x8kqkT1qeS9r3Z1qv2m3t7C6yqe9m8nq0J0y8m9O', 'Coordinación Norte (CU03 autorizada en Solar Norte)'),
    ('coord.valle',     '$2y$10$GU1g4aJ8m5rN2x8kqkT1qeS9r3Z1qv2m3t7C6yqe9m8nq0J0y8m9O', 'Coordinación Valle (mismo rol, ámbito ajeno: para P06)'),
    ('auditoria.todo',  '$2y$10$GU1g4aJ8m5rN2x8kqkT1qeS9r3Z1qv2m3t7C6yqe9m8nq0J0y8m9O', 'Auditoría (ámbito asignado: ambas cooperativas)');

-- Roles por ámbito (CU06: rolesPorAmbito)
INSERT INTO cuenta_roles (cuenta_id, rol, cooperativa_id) VALUES
    (1, 'operacion',    1), -- Operador Norte: solo Solar Norte
    (2, 'coordinacion', 1), -- Coordinación: autorizada para CU03 sobre Solar Norte
    (3, 'coordinacion', 2), -- Mismo rol que (2), pero asignado SOLO a Solar Valle -> usar para P06
    (4, 'auditoria',    1),
    (4, 'auditoria',    2);
