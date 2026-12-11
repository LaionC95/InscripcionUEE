-- =====================================================================
--  InscripcionesUEE - Pre-Inscripcion en Linea
--  preinscripcion_cambios_v3.sql
--
--  Cambios de la reunion institucional (septiembre 2026).
--  Ejecutar UNA vez, ANTES de copiar los archivos PHP.
--  Solo AGREGA columnas; no borra ni modifica datos existentes.
--  Puede ejecutarse dos veces sin error (IF NOT EXISTS).
-- =====================================================================

-- 1. Mama / papa sin datos: la solicitud registra que la informacion
--    no fue proporcionada y el motivo. Los datos no se inventan.
ALTER TABLE `preinscripciones`
    ADD COLUMN IF NOT EXISTS `madre_sin_datos` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'El representante no pudo proporcionar los datos de la madre',
    ADD COLUMN IF NOT EXISTS `madre_sin_datos_motivo` VARCHAR(255) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `padre_sin_datos` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'El representante no pudo proporcionar los datos del padre',
    ADD COLUMN IF NOT EXISTS `padre_sin_datos_motivo` VARCHAR(255) NULL DEFAULT NULL;

-- 2. Cedula del estudiante (la consulta el perfil Academico).
ALTER TABLE `preinscripcion_estudiantes`
    ADD COLUMN IF NOT EXISTS `cedula` VARCHAR(13) NULL DEFAULT NULL AFTER `apellidos`;

-- Comprobacion: deben aparecer las 5 columnas nuevas.
SELECT TABLE_NAME, COLUMN_NAME
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND ((TABLE_NAME = 'preinscripciones' AND COLUMN_NAME LIKE '%sin_datos%')
     OR (TABLE_NAME = 'preinscripcion_estudiantes' AND COLUMN_NAME = 'cedula'));
