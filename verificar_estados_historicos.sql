-- =====================================================================
--  InscripcionesUEE - verificar_estados_historicos.sql   (solo lectura)
--  Revisión previa del "Análisis histórico de inscripciones"
--  (informes_directivo.php). No muestra datos personales: solo conteos.
-- =====================================================================

-- 1. Registros por período y estado. El análisis cuenta:
--      "Definitiva" = estado 'aprobadofinal'
--      "Aceptada"   = estado 'aprobado' o 'aprobadofinal'
--    Si aparece otro valor de estado en períodos antiguos, avíseme antes
--    de usar el análisis para ese período.
SELECT IFNULL(pl.nombre, '(sin período)') AS periodo,
       e.estado,
       COUNT(*) AS registros
  FROM estudiantes e
  LEFT JOIN periodos_lectivos pl ON pl.id = e.periodo_id
 GROUP BY pl.anio_inicio, pl.nombre, e.estado
 ORDER BY pl.anio_inicio, e.estado;

-- 2. Cursos registrados (de aquí sale el nivel educativo). Un curso que
--    no sea INICIAL, PREPARATORIA, "... EGB" o "... BGU" aparecerá en el
--    gráfico como "Sin clasificar".
SELECT UPPER(TRIM(curso_ingreso)) AS curso, COUNT(*) AS registros
  FROM estudiantes
 GROUP BY UPPER(TRIM(curso_ingreso))
 ORDER BY registros DESC;

-- 3. Períodos y su orden cronológico (anio_inicio).
SELECT id, nombre, anio_inicio, activo FROM periodos_lectivos ORDER BY anio_inicio, id;
