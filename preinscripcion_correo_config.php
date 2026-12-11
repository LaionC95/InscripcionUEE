<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_correo_config.php
 *  Configuracion SMTP - UNICO lugar del modulo donde vive la credencial
 * =====================================================================
 *
 *  El sistema actual repite la contrasena SMTP en cuatro archivos
 *  (guardar_cita_dece.php, agendar_cita_dece.php, enviar_aprobados.php).
 *  Esos archivos NO se tocan: siguen funcionando igual. Pero el modulo
 *  nuevo no repite el patron. Si manana cambia la clave, aqui se cambia
 *  una vez.
 *
 *  -------------------------------------------------------------------
 *  RECOMENDACION DE SEGURIDAD
 *  -------------------------------------------------------------------
 *  Lo ideal es que este archivo NO viva dentro del directorio publico.
 *  Si puede, cree una copia en un directorio superior, por ejemplo:
 *
 *      /home/usuario/config_uee/correo.php
 *
 *  y declare la ruta en la constante siguiente. Si el archivo externo
 *  existe, tiene prioridad y los valores de abajo se ignoran.
 *
 *  Mientras tanto, restrinja los permisos:  chmod 640
 * =====================================================================
 */

if (!defined('PREINSCRIPCION_CORREO_CONFIG')) {
    define('PREINSCRIPCION_CORREO_CONFIG', true);

/** Ruta opcional a la configuracion fuera del directorio publico. */
define('PREINSC_CORREO_EXTERNO', dirname(__DIR__) . '/config_uee/correo.php');

/**
 * Devuelve la configuracion SMTP.
 *
 * @return array
 */
function preinsc_correo_config()
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    // Prioridad 1: archivo fuera del docroot.
    if (is_file(PREINSC_CORREO_EXTERNO)) {
        $externo = include PREINSC_CORREO_EXTERNO;
        if (is_array($externo)) {
            $config = $externo;
            return $config;
        }
    }

    // Prioridad 2: valores locales (los mismos que ya usa el sistema).
    $config = array(
        'host'       => 'smtp.office365.com',
        'puerto'     => 587,
        'usuario'    => 'correo@ejemplo.edu.ec',
        'password'   => 'CAMBIAR_CLAVE',
        'seguridad'  => 'tls',   // tls | ssl | ''
        'timeout'    => 12,      // segundos; evita que el padre espere de mas
        'depuracion' => 0,       // 0 = silencioso, 2 = traza completa al log
    );

    return $config;
}

} // fin PREINSCRIPCION_CORREO_CONFIG
