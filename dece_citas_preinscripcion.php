<?php
/**
 * dece_citas_preinscripcion.php
 *
 * Citas DECE agendadas por el padre de familia desde la Pre-Inscripcion
 * en linea (preinscripcion.php) y que todavia NO son estudiantes
 * oficiales (Secretaria aun no acepta la solicitud).
 *
 * Lo usa unicamente dece_dashboard.php para mostrarlas junto a las
 * citas pendientes de `citas_dece`. Es solo lectura: no modifica nada.
 *
 * Cuando Secretaria acepta la solicitud, PreinscripcionPromotor crea la
 * cita en `citas_dece` para cada estudiante y la fila deja de salir aqui
 * (promovida = 1), por lo que nunca aparece duplicada.
 *
 * No incluye ningun archivo del modulo: trabaja con la conexion $db del
 * dashboard. Si las tablas de pre-inscripcion no existen o la consulta
 * falla, devuelve un arreglo vacio y el dashboard sigue como siempre.
 */

if (!function_exists('dece_obtener_citas_preinscripcion')) {

    /**
     * @param  PDO      $db          Conexion existente del dashboard.
     * @param  int|null $periodo_id  Periodo de la sesion (mismo filtro que
     *                               DECE::obtenerCitasPendientes()).
     * @return array    Filas con las mismas claves que obtenerCitasPendientes()
     *                  (id, estudiante_id, nombre_estudiante, curso_ingreso,
     *                  fecha_hora) mas las propias de la pre-inscripcion.
     */
    function dece_obtener_citas_preinscripcion($db, $periodo_id)
    {
        if (!($db instanceof PDO)) {
            return array();
        }

        try {
            $sql = "SELECT pe.id                                   AS preinscripcion_estudiante_id,
                           p.id                                    AS preinscripcion_id,
                           p.codigo                                AS codigo,
                           CONCAT(pe.nombres, ' ', pe.apellidos)   AS nombre_estudiante,
                           pe.curso_ingreso                        AS curso_ingreso,
                           h.fecha                                 AS fecha,
                           CONCAT(h.fecha, ' ', h.hora_inicio)     AS fecha_hora
                      FROM preinscripcion_reservas r
                      JOIN preinscripcion_horarios h    ON h.id = r.horario_id
                      JOIN preinscripciones p           ON p.id = r.preinscripcion_id
                      JOIN preinscripcion_estudiantes pe ON pe.preinscripcion_id = p.id
                     WHERE r.estado = 'reservada'
                       AND p.estado_general = 'registrada'
                       AND p.promovida = 0
                       AND pe.estudiante_id IS NULL
                       AND (p.periodo_id = :periodo_id OR p.periodo_id IS NULL)
                     ORDER BY h.fecha, h.hora_inicio, p.id, pe.orden";

            $stmt = $db->prepare($sql);
            if ($stmt === false) {
                return array();
            }
            $stmt->bindValue(':periodo_id', ($periodo_id === null ? null : (int)$periodo_id),
                             ($periodo_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT));
            if ($stmt->execute() === false) {
                return array();
            }

            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($filas)) {
                return array();
            }

            foreach ($filas as &$f) {
                // Las citas de pre-inscripcion no tienen fila en citas_dece
                // ni en estudiantes todavia.
                $f['id']                = null;
                $f['estudiante_id']     = null;
                $f['es_preinscripcion'] = true;
            }
            unset($f);

            return $filas;

        } catch (Throwable $e) {
            return array();
        }
    }
}
