<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_reservar.php  -  Reserva de la visita (paso 6)
 * =====================================================================
 *
 *  Este es el punto del modulo con mayor riesgo de concurrencia: dos
 *  representantes pulsando el ultimo cupo en el mismo segundo.
 *
 *  La proteccion NO esta aqui sino en PreinscripcionHorario::reservar(),
 *  que resuelve la carrera dentro de la base de datos con un UPDATE
 *  condicional. Este archivo solo valida el contexto y traduce el
 *  resultado a un mensaje comprensible.
 *
 *  Completar este paso cierra el proceso publico:
 *      estado_general: borrador -> registrada
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    preinsc_json_error('Método no permitido.', array(), 405);
}

if (!PreinscripcionConfig::abierta()) {
    preinsc_json_error('El proceso de pre-inscripción no se encuentra habilitado.', array(), 403);
}

if (!preinsc_limite_ok('reservar', 15, 300)) {
    preinsc_json_error('Demasiados intentos. Espere unos minutos.', array(), 429);
}

if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
    preinsc_json_error('Su sesión expiró. Recargue la página e intente de nuevo.', array(), 419);
}

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

if (!$solicitud) {
    preinsc_json_error('No encontramos su solicitud. Inicie el proceso nuevamente.', array(), 404);
}

if ($solicitud['estado_general'] !== 'borrador') {
    preinsc_json_error('Esta solicitud ya fue registrada.', array(), 409);
}

if ($solicitud['estado_visita'] !== 'sin_agendar') {
    preinsc_json_error('Su visita ya se encuentra agendada.', array(), 409);
}

// No se agenda una visita sin haber cargado el comprobante: la visita es
// el ultimo paso del proceso, no una reserva anticipada.
$comprobante = $preinscripcion->obtenerComprobanteVigente($solicitud['id']);
if (!$comprobante) {
    preinsc_json_error('Debe cargar primero el comprobante de pago.', array(), 409);
}

$horario_id = isset($_POST['horario_id']) ? (int)$_POST['horario_id'] : 0;
if ($horario_id <= 0) {
    preinsc_json_error('Seleccione un horario disponible.', array(), 400);
}

/* ---------------------------------------------------------------------
 *  Reserva atomica
 * ------------------------------------------------------------------- */

$horarios  = new PreinscripcionHorario();
$resultado = $horarios->reservar($solicitud['id'], $horario_id);

if (!$resultado['ok']) {
    $mensajes = array(
        'sin_cupo'          => 'Ese horario acaba de ocuparse. Por favor elija otro: la lista se ha actualizado.',
        'ya_agendada'       => 'Su visita ya se encuentra agendada.',
        'solicitud_invalida'=> 'No encontramos su solicitud.',
        'error'             => 'No se pudo completar la reserva. Intente nuevamente.',
    );
    $motivo  = $resultado['motivo'];
    $mensaje = isset($mensajes[$motivo]) ? $mensajes[$motivo] : $mensajes['error'];

    // 409 para el caso de cupo agotado: el formulario recarga la lista.
    preinsc_json(array(
        'ok'      => false,
        'motivo'  => $motivo,
        'mensaje' => $mensaje,
    ), ($motivo === 'sin_cupo') ? 409 : 400);
}

/* ---------------------------------------------------------------------
 *  Cierre del proceso publico
 * ------------------------------------------------------------------- */

try {
    $preinscripcion->marcarRegistrada($solicitud['id']);
} catch (Exception $e) {
    // La reserva ya quedo confirmada; no se revierte por esto.
    // La solicitud quedaria en borrador con visita agendada, situacion
    // recuperable y visible para Secretaria.
    preinsc_log('marcarRegistrada tras reservar: ' . $e->getMessage());
}

/*
 * NOTIFICACION POR CORREO
 * Se envia despues de confirmar la reserva y NUNCA la revierte: si el
 * SMTP falla, el representante ya tiene su codigo en pantalla y su
 * enlace de seguimiento. El resultado del envio queda en la bitacora.
 */
require_once __DIR__ . '/preinscripcion_correo.php';
$correo_enviado = PreinscripcionCorreo::registroCompletado($solicitud['id']);

$visita = $preinscripcion->obtenerVisita($solicitud['id']);

preinsc_json(array(
    'ok'             => true,
    'codigo'         => $solicitud['codigo'],
    'fecha'          => $visita ? preinsc_fecha_larga($visita['fecha']) : '',
    'hora'           => $visita ? preinsc_hora($visita['hora_inicio']) : '',
    'correo_enviado' => $correo_enviado,
    'paso_siguiente' => 7,
));
