-- Crear la base de datos
CREATE DATABASE IF NOT EXISTS `u881824383_yopracticandoo`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_general_ci;

-- Usar la base de datos
USE `u881824383_yopracticandoo`;

-- Tabla registro_usuarios
CREATE TABLE `registro_usuarios` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `password` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `codigo_pais` VARCHAR(10) NOT NULL COLLATE utf8mb4_general_ci,
    `telefono` VARCHAR(20) NOT NULL COLLATE utf8mb4_general_ci,
    `nombre_usuario` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci,
    `tipo_usuario` ENUM('alumno', 'empresa') NOT NULL COLLATE utf8mb4_general_ci,
    `fecha_registro` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_email` (`email`),
    INDEX `idx_telefono` (`telefono`),
    INDEX `idx_tipo_usuario` (`tipo_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla empresas
CREATE TABLE `empresas` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `usuario_id` INT(11) NOT NULL,
    `nombre_empresa` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `categorias` VARCHAR(100) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `descripcion` TEXT DEFAULT NULL COLLATE utf8mb4_general_ci,
    `pagina_web` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `telefono` VARCHAR(20) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `email` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `anio_fundacion` YEAR(4) DEFAULT NULL,
    `tamano_empresa` ENUM('Unipersonal', 'Pequeña', 'Mediana', 'Grande') DEFAULT NULL COLLATE utf8mb4_general_ci COMMENT 'Tamaño de la empresa',
    `direccion` VARCHAR(100) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `ubicacion` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `x` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `tiktok` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `facebook` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `instagram` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `logo` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `imagen_portada` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `fecha_actualizacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `activo` TINYINT(1) DEFAULT 1,
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`usuario_id`) REFERENCES `registro_usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_usuario_id` (`usuario_id`),
    INDEX `idx_email` (`email`),
    INDEX `idx_telefono` (`telefono`),
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla perfil_infob
CREATE TABLE `perfil_infob` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `usuario_id` INT(11) NOT NULL,
    `nombre` VARCHAR(100) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `apellido` VARCHAR(100) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `email` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `codigo_pais` VARCHAR(10) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `telefono` VARCHAR(20) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `idiomas` TEXT DEFAULT NULL COLLATE utf8mb4_general_ci COMMENT 'Lista de idiomas separados por comas (por ejemplo: Español, Inglés)',
    `universidad` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `carrera` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `descripcion` TEXT DEFAULT NULL COLLATE utf8mb4_general_ci,
    `foto` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `cv` VARCHAR(255) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `fecha_actualizacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`usuario_id`) REFERENCES `registro_usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_usuario_id` (`usuario_id`),
    INDEX `idx_fecha_actualizacion` (`fecha_actualizacion`),
    INDEX `idx_fecha_creacion` (`fecha_creacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla educacion
CREATE TABLE `educacion` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `perfil_id` INT(11) NOT NULL,
    `titulo` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci COMMENT 'Título de la educación (por ejemplo: Licenciatura en Ingeniería)',
    `nivel` ENUM('licenciatura', 'maestria', 'doctorado', 'tecnico', 'bachillerato', 'certificacion') NOT NULL COLLATE utf8mb4_general_ci COMMENT 'Nivel de estudios',
    `fecha_desde` DATE NOT NULL COMMENT 'Fecha de inicio',
    `fecha_hasta` DATE DEFAULT NULL COMMENT 'Fecha de fin (NULL si estudia actualmente)',
    `estudia_actualmente` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si el alumno estudia actualmente, 0 si no',
    `descripcion` TEXT DEFAULT NULL COLLATE utf8mb4_general_ci COMMENT 'Descripción de la educación',
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_actualizacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`perfil_id`) REFERENCES `perfil_infob` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_perfil_id` (`perfil_id`),
    INDEX `idx_nivel` (`nivel`),
    INDEX `idx_fecha_desde` (`fecha_desde`),
    INDEX `idx_fecha_hasta` (`fecha_hasta`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla habilidades
CREATE TABLE `habilidades` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `perfil_id` INT(11) NOT NULL,
    `habilidad` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci COMMENT 'Nombre de la habilidad (por ejemplo: adaptabilidad, comunicacion)',
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`perfil_id`) REFERENCES `perfil_infob` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_perfil_id` (`perfil_id`),
    INDEX `idx_habilidad` (`habilidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla reconocimientos
CREATE TABLE `reconocimientos` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `perfil_id` INT(11) NOT NULL,
    `titulo` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci COMMENT 'Título del reconocimiento',
    `fecha_otorgamiento` DATE NOT NULL COMMENT 'Fecha en que se otorgó el reconocimiento',
    `descripcion` TEXT DEFAULT NULL COLLATE utf8mb4_general_ci COMMENT 'Descripción del reconocimiento',
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_actualizacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`perfil_id`) REFERENCES `perfil_infob` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_perfil_id` (`perfil_id`),
    INDEX `idx_fecha_otorgamiento` (`fecha_otorgamiento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla vacantes
CREATE TABLE `vacantes` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `titulo` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `categoria` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci,
    `tipo` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci,
    `descripcion` TEXT NOT NULL COLLATE utf8mb4_general_ci,
    `carrera` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci,
    `ciudad` VARCHAR(100) NOT NULL COLLATE utf8mb4_general_ci,
    `modalidad` TEXT NOT NULL COLLATE utf8mb4_general_ci,
    `cantidad` VARCHAR(50) DEFAULT NULL COLLATE utf8mb4_general_ci,
    `dias_cierre` INT(11) DEFAULT NULL,
    `tipo_pago` VARCHAR(20) NOT NULL COLLATE utf8mb4_general_ci,
    `moneda` VARCHAR(10) NOT NULL COLLATE utf8mb4_general_ci,
    `salario_minimo` DECIMAL(10,2) DEFAULT NULL,
    `salario_maximo` DECIMAL(10,2) DEFAULT NULL,
    `salario_fijo` DECIMAL(10,2) DEFAULT NULL,
    `tipo_tarifa` VARCHAR(20) NOT NULL COLLATE utf8mb4_general_ci,
    `fecha_publicacion` DATE NOT NULL,
    `fecha_expiracion` DATE NOT NULL,
    `empresa_id` INT(11) NOT NULL,
    `usuario_id` INT(11) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `estado` ENUM('activa', 'pausada', 'desactivada', 'expirada') DEFAULT 'activa' COLLATE utf8mb4_general_ci COMMENT 'Estado de la vacante',
    PRIMARY KEY (`id`),
    FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (`usuario_id`) REFERENCES `registro_usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_empresa_id` (`empresa_id`),
    INDEX `idx_usuario_id` (`usuario_id`),
    INDEX `idx_estado` (`estado`),
    INDEX `idx_fecha_publicacion` (`fecha_publicacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla postulaciones
CREATE TABLE `postulaciones` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `perfil_id` INT(11) NOT NULL,
    `vacante_id` INT(11) NOT NULL,
    `fecha_postulacion` DATETIME NOT NULL,
    `estado` ENUM('pendiente', 'leida', 'aceptada', 'rechazada') DEFAULT 'pendiente' COLLATE utf8mb4_general_ci,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`perfil_id`) REFERENCES `perfil_infob` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (`vacante_id`) REFERENCES `vacantes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_perfil_id` (`perfil_id`),
    INDEX `idx_vacante_id` (`vacante_id`),
    INDEX `idx_estado` (`estado`),
    INDEX `idx_fecha_postulacion` (`fecha_postulacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Tabla recuperacion_contrasena
CREATE TABLE `recuperacion_contrasena` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `usuario_id` INT(11) NOT NULL,
    `token` VARCHAR(255) NOT NULL COLLATE utf8mb4_general_ci,
    `fecha_expiracion` DATETIME NOT NULL,
    `usado` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`usuario_id`) REFERENCES `registro_usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_token` (`token`),
    INDEX `idx_usuario_id` (`usuario_id`),
    INDEX `idx_usado` (`usado`),
    INDEX `idx_fecha_expiracion` (`fecha_expiracion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;