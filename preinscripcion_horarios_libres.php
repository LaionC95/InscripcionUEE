<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_horarios_libres.php
 *  Devuelve las franjas de visita con cupo, agrupadas por fecha.
 * =====================================================================
 *
 *  Solo expone fecha, hora y cupos restantes. Nunca revela quien reservo
 *  ni cuantas solicitudes existen.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

if (!preinsc_limite_ok('horarios', 60, 60)) {
    preinsc_json_error('Demasiadas consultas. Espere un momento.', array(), 429);
}

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

// Solo quien tiene una solicitud en curso puede ver la disponibilidad.
if (!$solicitud) {
    preinsc_json_error('No encontramos su solicitud.', array(), 404);
}

$horarios = new PreinscripcionHorario();

$desde = isset($_GET['desde']) && preinsc_validar_fecha($_GET['desde']) ? $_GET['desde'] : date('Y-m-d');
$hasta = isset($_GET['hasta']) && preinsc_validar_fecha($_GET['hasta']) ? $_GET['hasta'] : null;

try {
    $franjas = $horarios->disponibles($desde, $hasta, $solicitud['periodo_id']);
} catch (Exception $e) {
    preinsc_log('horarios_libres: ' . $e->getMessage());
    preinsc_json_error('No se pudo consultar la disponibilidad.', array(), 500);
}

/* Agrupacion por fecha para que el formulario pinte un dia por bloque. */
$dias = array();
foreach ($franjas as $f) {
    $fecha = $f['fecha'];
    if (!isset($dias[$fecha])) {
        $dias[$fecha] = array(
            'fecha'         => $fecha,
            'fecha_legible' => preinsc_fecha_larga($fecha),
            'franjas'       => array(),
        );
    }
    $dias[$fecha]['franjas'][] = array(
        'id'           => (int)$f['id'],
        'hora'         => preinsc_hora($f['hora_inicio']),
        'hora_fin'     => preinsc_hora($f['hora_fin']),
        'cupos_libres' => (int)$f['cupos_libres'],
        'observacion'  => $f['observacion'],
    );
}

preinsc_json(array(
    'ok'   => true,
    'dias' => array_values($dias),
));
