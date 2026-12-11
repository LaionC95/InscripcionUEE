<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_descargar.php  -  Entrega controlada de archivos
 * =====================================================================
 *
 *  Sustituye por completo el patron `?ruta=/carpeta/archivo` del sistema
 *  antiguo. Aqui el parametro es un ID: el cliente no elige ninguna ruta,
 *  y la ruta real solo la conoce la base de datos.
 *
 *  Control de acceso (minima exposicion):
 *      ECONOMATO   descarga y visualiza comprobantes  (los revisa)
 *      SECRETARIA  visualiza comprobantes            (decide la admision)
 *      DECE        NO accede                         (no lo necesita)
 *      Publico     NO accede
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

/* --- Solo perfiles internos autorizados --- */
if (!isset($_SESSION['user_id'])
    || !in_array(isset($_SESSION['user_type']) ? $_SESSION['user_type'] : '',
                 array('economato', 'secretaria'), true)) {
    header('HTTP/1.1 403 Forbidden');
    exit('Acceso denegado.');
}

$comprobante_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($comprobante_id <= 0) {
    header('HTTP/1.1 400 Bad Request');
    exit('Solicitud inválida.');
}

$preinscripcion = new Preinscripcion();
$comprobante    = $preinscripcion->obtenerComprobantePorId($comprobante_id);

if (!$comprobante) {
    header('HTTP/1.1 404 Not Found');
    exit('Archivo no encontrado.');
}

/* ---------------------------------------------------------------------
 *  Resolucion de la ruta real
 *
 *  Aunque la ruta viene de la base de datos y no del usuario, se
 *  comprueba igualmente que el archivo resuelto este dentro del
 *  directorio de comprobantes. Defensa en profundidad: si alguna vez se
 *  corrompiera un registro, no se convierte en una lectura arbitraria
 *  del sistema de archivos.
 * ------------------------------------------------------------------- */
$ruta      = PREINSC_DIR_COMPROBANTES . '/' . basename($comprobante['nombre_archivo']);
$ruta_real = realpath($ruta);
$base_real = realpath(PREINSC_DIR_COMPROBANTES);

if ($ruta_real === false || $base_real === false
    || strpos($ruta_real, $base_real . DIRECTORY_SEPARATOR) !== 0) {
    preinsc_log('Comprobante ' . $comprobante_id . ': archivo ausente o fuera del directorio permitido.');
    header('HTTP/1.1 404 Not Found');
    exit('El archivo no se encuentra disponible.');
}

/* ---------------------------------------------------------------------
 *  Entrega
 *  inline  = ver en el navegador (revision de Economato)
 *  adjunto = descargar
 * ------------------------------------------------------------------- */
$descargar = !empty($_GET['descargar']);

$nombre_visible = preg_replace(
    '/[^A-Za-z0-9._-]/', '_',
    'comprobante_' . $comprobante['codigo'] . '.' . $comprobante['extension']
);

// Se registra el acceso: los comprobantes contienen datos financieros.
try {
    PreinscripcionAuditoria::registrar(preinsc_db(), array(
        'preinscripcion_id' => (int)$comprobante['preinscripcion_id'],
        'accion'            => $descargar ? 'descargar_comprobante' : 'ver_comprobante',
        'tabla_afectada'    => 'preinscripcion_comprobantes',
        'registro_id'       => $comprobante_id,
    ));
} catch (Exception $e) {
    preinsc_log('auditoria descarga: ' . $e->getMessage());
}

while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: ' . $comprobante['mime_real']);
header('Content-Disposition: ' . ($descargar ? 'attachment' : 'inline')
       . '; filename="' . $nombre_visible . '"');
header('Content-Length: ' . filesize($ruta_real));
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'; img-src \'self\'; object-src \'none\'');
header('Cache-Control: private, no-store, must-revalidate');
header('Pragma: no-cache');

readfile($ruta_real);
exit;
