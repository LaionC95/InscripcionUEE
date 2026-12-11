-- =====================================================================
--  InscripcionesUEE - moodle_usuario_v8.sql
--
--  Guarda el usuario Moodle realmente creado para cada estudiante.
--  Desde v8 el usuario lleva 3 numeros aleatorios (kmzambrano576@...),
--  por lo que ya no puede recalcularse a partir de nombres y apellidos.
--
--  Ejecutar UNA vez, antes de subir los archivos PHP de v8.
--  No modifica ni borra datos existentes.
-- =====================================================================

ALTER TABLE estudiantes
  ADD COLUMN usuario_moodle VARCHAR(100) NULL DEFAULT NULL;

-- Verificacion:
-- SHOW COLUMNS FROM estudiantes LIKE 'usuario_moodle';
