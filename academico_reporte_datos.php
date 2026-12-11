<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Reportes del perfil Académico (datos)
 *  academico_reporte_datos.php
 * =====================================================================
 *
 *  Datos del reporte "REGISTRO" (proceso de admisión). Los usan:
 *    - academico_reportes.php          (pantalla con vista previa)
 *    - academico_reporte_registro.php  (descarga Excel / PDF)
 *
 *  Estudiantes: los mismos de academico_preinscripciones.php (período
 *  de la sesión con cita DECE), ordenados por grupo y fecha de cita.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

if (!function_exists('reporte_registro_filas')) {

    /**
     * Filas del reporte.
     * @return array  ni, estudiante, curso, curso_sistema, representante, telefono, grupo
     */
    function reporte_registro_filas($periodo_id, $curso = '', $grupo = '')
    {
        $sql = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo,
                       e.nombre_responsable, e.telefono
                  FROM estudiantes e
                  JOIN citas_dece c       ON c.id = (SELECT c2.id FROM citas_dece c2
                                                      WHERE c2.estudiante_id = e.id
                                                        AND c2.estado <> 'cancelada'
                                                      ORDER BY c2.id DESC LIMIT 1)
                  LEFT JOIN preinscripcion_estudiantes pe ON pe.estudiante_id = e.id
                  LEFT JOIN preinscripciones p            ON p.id = pe.preinscripcion_id
                 WHERE (pe.id IS NULL OR p.promovida = 1)
                   AND e.periodo_id = :periodo";
        $params = array(':periodo' => (int)$periodo_id);

        if ($curso !== '') {
            $sql .= ' AND e.curso_ingreso = :curso';
            $params[':curso'] = $curso;
        }
        if ($grupo !== '') {
            if ($grupo === 'sin') {
                $sql .= " AND (e.grupo IS NULL OR e.grupo = '')";
            } else {
                $sql .= ' AND e.grupo = :grupo';
                $params[':grupo'] = $grupo;
            }
        }
        // Por grupo (los que aún no tienen grupo al final) y fecha de cita.
        $sql .= " ORDER BY (e.grupo IS NULL OR e.grupo = ''), CAST(e.grupo AS UNSIGNED),
                          c.fecha_hora ASC, e.apellidos ASC, e.nombres ASC";

        $stmt = preinsc_db()->prepare($sql);
        $stmt->execute($params);

        $filas = array();
        $n = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $filas[] = array(
                'ni'            => ++$n,
                'estudiante'    => trim($e['apellidos'] . ' ' . $e['nombres']),
                'curso'         => reporte_curso_corto($e['curso_ingreso']),
                'curso_sistema' => $e['curso_ingreso'],
                'representante' => (string)$e['nombre_responsable'],
                'telefono'      => (string)$e['telefono'],
                'grupo'         => (string)$e['grupo'],
            );
        }
        return $filas;
    }

    /** Cursos del período con estudiantes en el reporte (para el filtro). */
    function reporte_registro_cursos($periodo_id)
    {
        $orden = array('INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', '5TO EGB', '6TO EGB',
                       '7MO EGB', '8VO EGB', '9NO EGB', '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU');
        $cursos = array_unique(array_column(reporte_registro_filas($periodo_id), 'curso_sistema'));
        usort($cursos, function ($a, $b) use ($orden) {
            $ia = array_search($a, $orden, true);
            $ib = array_search($b, $orden, true);
            return ($ia === false ? 99 : $ia) - ($ib === false ? 99 : $ib);
        });
        return $cursos;
    }

    /** Curso en el formato corto del registro: 8VO EGB -> 8 EGB, 2DO BGU -> 2 BG. */
    function reporte_curso_corto($curso)
    {
        $curso = strtoupper(trim((string)$curso));
        if ($curso === 'INICIAL') {
            return 'INICIAL 2';
        }
        if ($curso === 'PREPARATORIA') {
            return '1 EGB';
        }
        if (preg_match('/^(\d{1,2})\D*\s+(EGB|BGU)$/', $curso, $m)) {
            return $m[1] . ($m[2] === 'BGU' ? ' BG' : ' EGB');
        }
        return $curso;
    }

    /** "2027 - 2028" según el período de la sesión. */
    function reporte_anio_lectivo($periodo_id)
    {
        $stmt = preinsc_db()->prepare('SELECT nombre, anio_inicio FROM periodos_lectivos WHERE id = :id');
        $stmt->execute(array(':id' => (int)$periodo_id));
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($p && !empty($p['anio_inicio'])) {
            return (int)$p['anio_inicio'] . ' - ' . ((int)$p['anio_inicio'] + 1);
        }
        if ($p && preg_match('/(\d{4})\s*-\s*(\d{4})/', (string)$p['nombre'], $m)) {
            return $m[1] . ' - ' . $m[2];
        }
        return $p ? (string)$p['nombre'] : '';
    }
}
