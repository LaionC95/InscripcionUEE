-- =====================================================================
--  InscripcionesUEE - borrar_estudiantes_prueba.sql
--  ELIMINAR ESTUDIANTES DE PRUEBA DE LA BASE DE DATOS
-- =====================================================================
--
--  Borra los estudiantes que usted indique y TODO lo que depende de ellos:
--    citas_dece, entrevistas_dece, evaluaciones_academicas,
--    ficha_acumulativa (con historia_vital y familiares de esa ficha).
--  Las estadísticas de los dashboards se calculan desde `estudiantes`,
--  así que dejan de contarlos apenas se borran.
--
--  Úselo SOLO con registros de prueba. Un estudiante real no se borra:
--  se niega o se marca como corresponda, porque es parte del historial.
--
--  ANTES DE EMPEZAR: saque un respaldo completo
--      mysqldump -u usuario_bd -p inscripcion_uee > respaldo_antes_borrar.sql
--
--  Ejecute el script POR PASOS (en HeidiSQL / phpMyAdmin / consola),
--  revisando el resultado de cada paso antes de seguir.
-- =====================================================================


-- =====================================================================
--  PASO 1 - IDENTIFIQUE LOS ESTUDIANTES DE PRUEBA
--  Lista los estudiantes con su período. Anote los `id` a borrar.
--  (Puede filtrar descomentando la línea del WHERE.)
-- =====================================================================

SELECT e.id,
       pl.nombre                      AS periodo,
       e.apellidos, e.nombres, e.curso_ingreso, e.grupo, e.estado,
       e.fecha_inscripcion, e.usuario AS registrado_por,
       (SELECT p.codigo FROM preinscripcion_estudiantes pe
          JOIN preinscripciones p ON p.id = pe.preinscripcion_id
         WHERE pe.estudiante_id = e.id LIMIT 1) AS codigo_preinscripcion
  FROM estudiantes e
  LEFT JOIN periodos_lectivos pl ON pl.id = e.periodo_id
-- WHERE e.apellidos LIKE '%PRUEBA%' OR e.nombres LIKE '%PRUEBA%'
 ORDER BY e.periodo_id, e.id;


-- =====================================================================
--  PASO 2 - ESCRIBA AQUÍ LOS ID A BORRAR
--  Reemplace 0 por los id reales, separados por comas:  (101),(102),(103)
-- =====================================================================

DROP TABLE IF EXISTS tmp_borrar_estudiantes;
CREATE TABLE tmp_borrar_estudiantes (id INT NOT NULL PRIMARY KEY);

INSERT INTO tmp_borrar_estudiantes (id) VALUES
    (0);


-- =====================================================================
--  PASO 3 - REVISE EXACTAMENTE QUÉ SE VA A BORRAR
--  Una fila por estudiante. Si algún nombre no es de prueba, PARE y
--  corrija el PASO 2.
-- =====================================================================

SELECT e.id, e.apellidos, e.nombres, e.curso_ingreso,
       (SELECT COUNT(*) FROM citas_dece c              WHERE c.estudiante_id = e.id) AS citas,
       (SELECT COUNT(*) FROM entrevistas_dece d        WHERE d.estudiante_id = e.id) AS entrevistas,
       (SELECT COUNT(*) FROM evaluaciones_academicas a WHERE a.estudiante_id = e.id) AS notas,
       (SELECT COUNT(*) FROM ficha_acumulativa f       WHERE f.estudiante_id = e.id) AS ficha,
       e.usuario_moodle,
       (SELECT p.codigo FROM preinscripcion_estudiantes pe
          JOIN preinscripciones p ON p.id = pe.preinscripcion_id
         WHERE pe.estudiante_id = e.id LIMIT 1) AS codigo_preinscripcion
  FROM estudiantes e
  JOIN tmp_borrar_estudiantes t ON t.id = e.id
 ORDER BY e.id;

-- Archivos en el servidor (foto y PDF de la ficha) que deberá borrar a
-- mano de la carpeta uploads/ después del PASO 4:
SELECT f.estudiante_id, f.foto_estudiante, f.archivo_pdf
  FROM ficha_acumulativa f
  JOIN tmp_borrar_estudiantes t ON t.id = f.estudiante_id
 WHERE f.foto_estudiante IS NOT NULL OR f.archivo_pdf IS NOT NULL;

-- Nota: si el estudiante tiene usuario_moodle, esa cuenta sigue en
-- Moodle; bórrela allí si también era de prueba.


-- =====================================================================
--  PASO 4 - BORRADO (todo o nada)
--  Ejecute el bloque completo, desde START TRANSACTION hasta COMMIT.
--  Si algo falla a la mitad, ejecute ROLLBACK; y no se borra nada.
-- =====================================================================

START TRANSACTION;

-- 4.1 Devolver el cupo de los horarios DECE FUTUROS que ocuparon las
--     citas hechas desde "Registrar Inscripción" o "Agendar Cita DECE".
--     (La bitácora guarda: "... horario N (ocupa 1 cupo)".)
UPDATE preinscripcion_horarios h
  JOIN (SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(a.observacion, 'horario ', -1), ' ', 1) AS UNSIGNED) AS horario_id,
               COUNT(*) AS cupos
          FROM preinscripcion_auditoria a
          JOIN citas_dece c ON c.id = a.registro_id
          JOIN tmp_borrar_estudiantes t ON t.id = c.estudiante_id
         WHERE a.accion = 'cita_dece_inscripcion_directa'
           AND a.tabla_afectada = 'citas_dece'
         GROUP BY horario_id) x ON x.horario_id = h.id
   SET h.cupos_ocupados = GREATEST(h.cupos_ocupados - x.cupos, 0)
 WHERE h.fecha >= CURDATE();

-- 4.2 Ficha acumulativa y sus tablas hijas
DELETE hv FROM historia_vital hv
  JOIN ficha_acumulativa f ON f.id = hv.ficha_acumulativa_id
  JOIN tmp_borrar_estudiantes t ON t.id = f.estudiante_id;

DELETE fm FROM familiares fm
  JOIN ficha_acumulativa f ON f.id = fm.ficha_acumulativa_id
  JOIN tmp_borrar_estudiantes t ON t.id = f.estudiante_id;

DELETE f FROM ficha_acumulativa f
  JOIN tmp_borrar_estudiantes t ON t.id = f.estudiante_id;

-- 4.3 Proceso de admisión
DELETE a FROM evaluaciones_academicas a JOIN tmp_borrar_estudiantes t ON t.id = a.estudiante_id;
DELETE d FROM entrevistas_dece d        JOIN tmp_borrar_estudiantes t ON t.id = d.estudiante_id;
DELETE c FROM citas_dece c              JOIN tmp_borrar_estudiantes t ON t.id = c.estudiante_id;

-- 4.4 Si vino de la pre-inscripción en línea, se desvincula (la
--     solicitud se borra aparte con preinscripcion_borrar_prueba.sql)
UPDATE preinscripcion_estudiantes pe
  JOIN tmp_borrar_estudiantes t ON t.id = pe.estudiante_id
   SET pe.estudiante_id = NULL;

-- 4.5 El estudiante
DELETE e FROM estudiantes e JOIN tmp_borrar_estudiantes t ON t.id = e.id;

COMMIT;


-- =====================================================================
--  PASO 5 - VERIFIQUE Y LIMPIE
--  Debe devolver 0 en todas las columnas.
-- =====================================================================

SELECT
  (SELECT COUNT(*) FROM estudiantes e            JOIN tmp_borrar_estudiantes t ON t.id = e.id)             AS estudiantes,
  (SELECT COUNT(*) FROM citas_dece c             JOIN tmp_borrar_estudiantes t ON t.id = c.estudiante_id)  AS citas,
  (SELECT COUNT(*) FROM entrevistas_dece d       JOIN tmp_borrar_estudiantes t ON t.id = d.estudiante_id)  AS entrevistas,
  (SELECT COUNT(*) FROM evaluaciones_academicas a JOIN tmp_borrar_estudiantes t ON t.id = a.estudiante_id) AS notas,
  (SELECT COUNT(*) FROM ficha_acumulativa f      JOIN tmp_borrar_estudiantes t ON t.id = f.estudiante_id)  AS fichas;

DROP TABLE IF EXISTS tmp_borrar_estudiantes;

-- =====================================================================
--  PASO 6 - SI EL ESTUDIANTE VENÍA DE UNA PRE-INSCRIPCIÓN DE PRUEBA
--  Borre también la solicitud con sql/preinscripcion_borrar_prueba.sql
--  (usando el código que mostró el PASO 3). Ese script devuelve el cupo
--  del horario reservado y limpia la bitácora de la solicitud.
-- =====================================================================
