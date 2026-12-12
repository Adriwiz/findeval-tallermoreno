CREATE DATABASE IF NOT EXISTS tallermoreno_secure
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE tallermoreno_secure;

CREATE TABLE personal (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE clientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE citas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    cliente_id INT NOT NULL,
    matricula VARCHAR(15) NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    observaciones TEXT,
    INDEX idx_citas_cliente (cliente_id),
    INDEX idx_citas_fecha (fecha),
    CONSTRAINT fk_citas_clientes
        FOREIGN KEY (cliente_id) REFERENCES clientes(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO personal (nombre, email, password) VALUES
('Antonio Moreno', 'jefe@tallermoreno.es', '$2y$10$MAFxfnegkJD0oFPMTreBYuKa24s1FrS/sP3TLsGmNlT1X2jE7Ua/a'),
('Sonia Gil', 'mecanico@tallermoreno.es', '$2y$10$PnqgYCoAd3V8Ru9DqGKmTuVCOLJB1CgMMan0KHz8Nh9UqyowQkb1O');

INSERT INTO clientes (nombre, email) VALUES
('Marta Pinto', 'marta@demo.es'),
('Luis Arroyo', 'luis@demo.es'),
('Nerea Gil', 'nerea@demo.es');

INSERT INTO citas (fecha, cliente_id, matricula, tipo, estado, observaciones) VALUES
('2026-12-01', 1, '1234ABC', 'frenos', 'pendiente', 'Ruido al frenar. Revisar pastillas traseras.'),
('2026-12-03', 2, '5678DEF', 'revision', 'pendiente', 'Viene para la revision de los 60.000 km.'),
('2026-12-04', 3, '9012GHI', 'emision', 'listo', 'Aprobado a la primera.');
