<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_comprobante.php  -  Subida del comprobante de pago
 * =====================================================================
 *
 *  El archivo NUNCA se guarda con el nombre que envio el navegador ni
 *  dentro de una carpeta accesible por URL. Se valida por contenido
 *  real (finfo_file), no por lo que declare el cliente.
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

// Limite mas estricto que el resto de pasos: subir archivos es caro.
if (!preinsc_limite_ok('comprobante', 10, 3600)) {
    preinsc_json_error(
        'Ha realizado demasiados intentos de carga. Espere una hora e intente nuevamente.',
        array(), 429
    );
}

if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
    preinsc_json_error('Su sesión expiró. Recargue la página e intente de nuevo.', array(), 419);
}

if (!empty($_POST['sitio_web'])) {
    preinsc_json_error('No se pudo procesar el formulario.', array(), 400);
}


/* ---------------------------------------------------------------------
 *  Solicitud en curso
 * ------------------------------------------------------------------- */

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

if (!$solicitud) {
    preinsc_json_error('No encontramos su solicitud. Inicie el proceso nuevamente.', array(), 404);
}

// Se admite subir comprobante mientras la solicitud sigue en borrador
// y tambien despues de registrada, si Economato lo rechazo.
$puede_subir =
    ($solicitud['estado_general'] === 'borrador')
    || ($solicitud['estado_general'] === 'registrada' && $solicitud['estado_pago'] === 'rechazado');

if (!$puede_subir) {
    if ($solicitud['estado_pago'] === 'aprobado') {
        preinsc_json_error('Su pago ya fue aprobado. No es necesario subir otro comprobante.', array(), 409);
    }
    preinsc_json_error('Esta solicitud no admite la carga de comprobantes en este momento.', array(), 409);
}

if (empty($solicitud['codigo'])) {
    preinsc_json_error('Debe confirmar primero el resumen de su solicitud.', array(), 409);
}


/* ---------------------------------------------------------------------
 *  Datos declarados del pago
 * ------------------------------------------------------------------- */

$errores = array();

$banco = preinsc_limpiar(isset($_POST['banco_destino']) ? $_POST['banco_destino'] : '', 60);
if ($banco === '') {
    $errores['banco_destino'] = 'Seleccione la cuenta a la que realizo el pago.';
} else {
    // Lista blanca contra las cuentas configuradas.
    $valido = false;
    foreach (PreinscripcionConfig::cuentasBancarias() as $cuenta) {
        if (isset($cuenta['banco']) && $cuenta['banco'] === $banco) {
            $valido = true;
            break;
        }
    }
    if (!$valido) {
        $errores['banco_destino'] = 'La cuenta seleccionada no es valida.';
    }
}

$numero_documento = preinsc_limpiar(isset($_POST['numero_documento']) ? $_POST['numero_documento'] : '', 50);
// v3: el numero de comprobante es opcional; si se escribe, se valida.
if ($numero_documento !== '' && !preg_match('/^[A-Za-z0-9\-\.\/ ]{3,50}$/', $numero_documento)) {
    $errores['numero_documento'] = 'El número de comprobante contiene caracteres no permitidos.';
}

$fecha_transferencia = preinsc_limpiar(isset($_POST['fecha_transferencia']) ? $_POST['fecha_transferencia'] : '', 10);
if ($fecha_transferencia === '') {
    $errores['fecha_transferencia'] = 'Ingrese la fecha en que realizo el pago.';
} elseif (!preinsc_validar_fecha($fecha_transferencia)) {
    $errores['fecha_transferencia'] = 'Fecha inválida.';
} elseif (strtotime($fecha_transferencia) > strtotime('today')) {
    $errores['fecha_transferencia'] = 'La fecha del pago no puede ser futura.';
} elseif (strtotime($fecha_transferencia) < strtotime('-1 year')) {
    $errores['fecha_transferencia'] = 'Verifique la fecha del pago.';
}

$valor_declarado = isset($_POST['valor_declarado']) ? str_replace(',', '.', trim($_POST['valor_declarado'])) : '';
if ($valor_declarado === '' || !is_numeric($valor_declarado)) {
    $errores['valor_declarado'] = 'Ingrese el valor depositado.';
    $valor_declarado = null;
} else {
    $valor_declarado = round((float)$valor_declarado, 2);
    if ($valor_declarado <= 0) {
        $errores['valor_declarado'] = 'El valor debe ser mayor a cero.';
    }
}

$metodo = isset($_POST['metodo_pago']) ? $_POST['metodo_pago'] : 'transferencia';
if (!in_array($metodo, array('transferencia', 'deposito'), true)) {
    $metodo = 'transferencia';
}


/* ---------------------------------------------------------------------
 *  Validacion del archivo
 * ------------------------------------------------------------------- */

$archivo = isset($_FILES['comprobante']) ? $_FILES['comprobante'] : null;

$validacion = preinsc_validar_archivo(
    $archivo,
    PreinscripcionConfig::comprobanteExtensiones(),
    PreinscripcionConfig::comprobanteMimes(),
    PreinscripcionConfig::comprobanteMaxBytes()
);

if (!$validacion['ok']) {
    $errores['comprobante'] = $validacion['error'];
}

if (!empty($errores)) {
    preinsc_json_error('Revise los datos marcados.', $errores);
}


/* ---------------------------------------------------------------------
 *  Guardado
 * ------------------------------------------------------------------- */

if (!preinsc_preparar_directorios()) {
    preinsc_json_error(
        'No se pudo almacenar el archivo. Comuníquese con la institución.',
        array(), 500
    );
}

$hash = hash_file('sha256', $archivo['tmp_name']);
if ($hash === false) {
    preinsc_json_error('No se pudo procesar el archivo.', array(), 500);
}

// Un mismo comprobante usado en dos solicitudes distintas no se bloquea,
// pero queda registrado para que Economato lo revise con atencion.
$duplicado = $preinscripcion->comprobanteDuplicado($hash, $solicitud['id']);
if ($duplicado) {
    preinsc_log(
        'Comprobante duplicado: solicitud ' . $solicitud['codigo']
        . ' comparte archivo con ' . $duplicado['codigo']
    );
}

$nombre_archivo = preinsc_nombre_archivo_seguro($solicitud['codigo'], $validacion['extension']);
$destino        = PREINSC_DIR_COMPROBANTES . '/' . $nombre_archivo;

if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
    preinsc_log('No se pudo mover el archivo a ' . $destino);
    preinsc_json_error('No se pudo guardar el archivo. Intente nuevamente.', array(), 500);
}

@chmod($destino, 0640);

try {
    $comprobante_id = $preinscripcion->registrarComprobante($solicitud['id'], array(
        'metodo_pago'         => $metodo,
        'banco_destino'       => $banco,
        'numero_documento'    => ($numero_documento === '') ? null : $numero_documento,
        'fecha_transferencia' => $fecha_transferencia,
        'valor_declarado'     => $valor_declarado,
        'nombre_original'     => preinsc_limpiar($archivo['name'], 255),
        'nombre_archivo'      => $nombre_archivo,
        'ruta_relativa'       => 'uploads/preinscripcion/comprobantes/' . $nombre_archivo,
        'mime_real'           => $validacion['mime'],
        'extension'           => $validacion['extension'],
        'tamano_bytes'        => (int)$archivo['size'],
        'hash_sha256'         => $hash,
    ));
} catch (Exception $e) {
    // Si la base de datos falla, el archivo huerfano se elimina:
    // no debe quedar un comprobante en disco sin registro.
    @unlink($destino);
    preinsc_log('registrarComprobante: ' . $e->getMessage());
    preinsc_json_error('No se pudo registrar el comprobante. Intente nuevamente.', array(), 500);
}

// Avanza al paso 6 solo si la solicitud sigue en borrador. Si estaba
// registrada y Economato habia rechazado el pago, no se altera el paso.
if ($solicitud['estado_general'] === 'borrador') {
    $preinscripcion->actualizarPaso($solicitud['id'], 6);
}

$aviso_valor = null;
if ($valor_declarado !== null && abs($valor_declarado - (float)$solicitud['valor_total']) > 0.001) {
    $aviso_valor = 'El valor que declaro (' . preinsc_moneda($valor_declarado) . ') no coincide con el total de '
                 . preinsc_moneda($solicitud['valor_total']) . '. El Departamento Financiero lo verificará.';
}

preinsc_json(array(
    'ok'             => true,
    'token'          => $solicitud['token_acceso'],
    'comprobante_id' => $comprobante_id,
    'archivo'        => preinsc_limpiar($archivo['name'], 120),
    'aviso'          => $aviso_valor,
    'paso_siguiente' => ($solicitud['estado_general'] === 'borrador') ? 6 : null,
));
