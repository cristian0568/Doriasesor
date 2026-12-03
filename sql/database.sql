CREATE DATABASE IF NOT EXISTS asesoriabot_up CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asesoriabot_up;

DROP TABLE IF EXISTS citas;
DROP TABLE IF EXISTS horarios;
DROP TABLE IF EXISTS asesor_materia;
DROP TABLE IF EXISTS materias;
DROP TABLE IF EXISTS usuarios;

CREATE TABLE usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  correo VARCHAR(100) NOT NULL UNIQUE,
  carrera VARCHAR(120) NULL,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('Alumno', 'Asesor', 'Administrador') NOT NULL,
  telegram_chat_id BIGINT NULL UNIQUE,
  codigo_vinculacion VARCHAR(20) NULL,
  codigo_expira DATETIME NULL,
  bot_estado VARCHAR(50) NULL,
  bot_temp_data JSON NULL
);

CREATE TABLE materias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(20) NOT NULL UNIQUE,
  nombre VARCHAR(100) NOT NULL
);

CREATE TABLE asesor_materia (
  asesor_id INT NOT NULL,
  materia_id INT NOT NULL,
  PRIMARY KEY (asesor_id, materia_id),
  FOREIGN KEY (asesor_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (materia_id) REFERENCES materias(id) ON DELETE CASCADE
);

CREATE TABLE horarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  asesor_id INT NOT NULL,
  materia_id INT NOT NULL,
  fecha DATE NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  modalidad ENUM('Presencial', 'En línea') NOT NULL,
  lugar VARCHAR(120) NOT NULL,
  cupo_maximo INT NOT NULL DEFAULT 1,
  estado ENUM('Activo', 'Cancelado') NOT NULL DEFAULT 'Activo',
  FOREIGN KEY (asesor_id) REFERENCES usuarios(id),
  FOREIGN KEY (materia_id) REFERENCES materias(id)
);

CREATE TABLE citas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  horario_id INT NOT NULL,
  alumno_id INT NOT NULL,
  tema TEXT NOT NULL,
  estado ENUM('Pendiente', 'Atendida', 'No asistió', 'Cancelada') NOT NULL DEFAULT 'Pendiente',
  observaciones TEXT NULL,
  creada_en DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (horario_id) REFERENCES horarios(id),
  FOREIGN KEY (alumno_id) REFERENCES usuarios(id)
);

-- Única cuenta inicial: Administrador (Correo: admin@upslp.edu.mx | Contraseña: secret)
INSERT INTO usuarios (nombre, correo, carrera, password_hash, rol) VALUES
(
  'Coordinación Académica UP',
  'admin@upslp.edu.mx',
  NULL,
  '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B77UdFm',
  'Administrador'
);

-- Catálogo inicial de materias
INSERT INTO materias (clave, nombre) VALUES
('MAT-101', 'Cálculo Diferencial'),
('PRG-201', 'Programación Orientada a Objetos'),
('MAT-102', 'Álgebra Lineal');