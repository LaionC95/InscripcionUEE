<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Integracion con Moodle (compartida)
 *  moodle_integracion.php
 * =====================================================================
 *
 *  Es el MISMO codigo que estaba dentro de registrar_inscripcion.php,
 *  movido sin cambios a este archivo para que lo usen:
 *    - registrar_inscripcion.php          (inscripcion directa)
 *    - la aceptacion de pre-inscripciones (Secretaria)
 *    - la consulta de credenciales        (Academico)
 *
 *  v8: el usuario lleva 3 numeros aleatorios (kmzambrano576@...) y se
 *  guarda en estudiantes.usuario_moodle. La contrasena no cambia. Si
 *  cambia la contrasena o el mapeo de cursos, se modifica solo aqui.
 * =====================================================================
 */

if (!defined('MOODLE_INTEGRACION')) {
    define('MOODLE_INTEGRACION', true);

// ============================================================================
// INTEGRACIÓN MOODLE - CONFIGURACIÓN
// ============================================================================
define('MOODLE_URL', 'http://192.0.2.10/moodle');
define('MOODLE_TOKEN', 'CAMBIAR_TOKEN');
define('MOODLE_PASSWORD', 'CAMBIAR_CLAVE');
define('MOODLE_ROLE_STUDENT', 5);

// Mapeo de cursos del sistema a cursos de Moodle
// Cursos con evaluacion en Moodle este periodo (5to EGB a 2do BGU).
// Antes: 9NO EGB 167, 10MO EGB 168, 1ERO BGU 169, 2DO BGU 170.
function moodle_cursos_mapeo() {
    return array(
    '5TO EGB'   => '173',
    '6TO EGB'   => '174',
    '7MO EGB'   => '175',
    '8VO EGB'   => '176',
    '9NO EGB'   => '177',
    '10MO EGB'  => '178',
    '1ERO BGU'  => '179',
    '2DO BGU'   => '180'
    );
}

/**
 * Cursos que tenian aula virtual con el mapeo anterior. Sus cuentas se
 * crearon con el usuario SIN numeros (ej. kmzambrano@...). Solo lo usa
 * moodle_crear_pendientes.php para registrar esas cuentas existentes.
 */
function moodle_cursos_mapeo_anterior() {
    return array('9NO EGB', '10MO EGB', '1ERO BGU', '2DO BGU');
}

/**
 * Guarda en estudiantes.usuario_moodle el usuario realmente creado.
 * Nunca lanza excepciones: si falla, la cuenta en Moodle sigue valida.
 */
function moodle_guardar_usuario($db, $estudiante_id, $username) {
    if (!($db instanceof PDO) || (int)$estudiante_id <= 0 || $username === '') {
        return false;
    }
    try {
        $stmt = $db->prepare('UPDATE estudiantes SET usuario_moodle = :u WHERE id = :id');
        if ($stmt === false) {
            error_log('moodle_guardar_usuario: falta la columna estudiantes.usuario_moodle');
            return false;
        }
        return (bool)$stmt->execute(array(':u' => $username, ':id' => (int)$estudiante_id));
    } catch (Throwable $e) {
        error_log('moodle_guardar_usuario: ' . $e->getMessage());
        return false;
    }
}

// ============================================================================
// INTEGRACIÓN MOODLE - FUNCIONES
// ============================================================================

/**
 * Elimina tildes y caracteres especiales de un string
 */
function quitarTildes($texto) {
    $buscar = array('á','é','í','ó','ú','Á','É','Í','Ó','Ú','ñ','Ñ','ü','Ü');
    $reemplazar = array('a','e','i','o','u','a','e','i','o','u','n','n','u','u');
    return str_replace($buscar, $reemplazar, $texto);
}

/**
 * Genera el username/email para Moodle basado en nombres y apellidos
 * Formato: primera_letra_nombre + primera_letra_segundo_nombre + primer_apellido
 *          + sufijo (3 numeros, opcional) + @ejemplo.edu.ec
 * Sin $sufijo devuelve el formato anterior (cuentas ya existentes).
 */
function generarCredencialesMoodle($nombres, $apellidos, $sufijo = '') {
    // Limpiar y convertir a minúsculas
    $nombres = strtolower(trim(quitarTildes($nombres)));
    $apellidos = strtolower(trim(quitarTildes($apellidos)));

    // Separar nombres y obtener iniciales
    $partesNombres = preg_split('/\s+/', $nombres);
    $iniciales = '';

    // Primera letra del primer nombre
    if (isset($partesNombres[0]) && strlen($partesNombres[0]) > 0) {
        $iniciales .= substr($partesNombres[0], 0, 1);
    }

    // Primera letra del segundo nombre (si existe)
    if (isset($partesNombres[1]) && strlen($partesNombres[1]) > 0) {
        $iniciales .= substr($partesNombres[1], 0, 1);
    }

    // Obtener solo el primer apellido
    $partesApellidos = preg_split('/\s+/', $apellidos);
    $primerApellido = isset($partesApellidos[0]) ? $partesApellidos[0] : '';

    // Eliminar cualquier caracter especial restante
    $primerApellido = preg_replace('/[^a-z]/', '', $primerApellido);
    $iniciales = preg_replace('/[^a-z]/', '', $iniciales);

    // Construir username y email
    $sufijo = preg_replace('/[^0-9]/', '', (string)$sufijo);
    $username = $iniciales . $primerApellido . $sufijo . '@ejemplo.edu.ec';
    $email = $username;

    return array(
        'username' => $username,
        'email' => $email
    );
}

/**
 * Realiza una llamada al Web Service de Moodle
 */
function llamarMoodleWS($funcion, $params) {
    $url = MOODLE_URL . '/webservice/rest/server.php';

    $params['wstoken'] = MOODLE_TOKEN;
    $params['wsfunction'] = $funcion;
    $params['moodlewsrestformat'] = 'json';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        return array('error' => 'Error de conexión: ' . $error);
    }

    $resultado = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        // Moodle no devolvio JSON (pagina HTML, redireccion, error del
        // servidor...). Se informa el codigo HTTP y el inicio de la
        // respuesta para poder diagnosticar.
        $inicio = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]*>/', ' ', (string)$response)));
        error_log('llamarMoodleWS ' . $funcion . ' HTTP ' . $http . ': ' . substr((string)$response, 0, 1000));
        return array('error' => 'Error al decodificar respuesta de Moodle (HTTP ' . $http . ($inicio !== '' ? ': ' . substr($inicio, 0, 160) : ', respuesta vacía') . ')');
    }

    // Error informado por el propio Moodle (token, permisos, parametros).
    if (is_array($resultado) && isset($resultado['exception'])) {
        return array('error' => 'Moodle: ' . (isset($resultado['message']) ? $resultado['message'] : $resultado['exception'])
                              . (isset($resultado['errorcode']) ? ' [' . $resultado['errorcode'] . ']' : ''));
    }

    return $resultado;
}

/**
 * Verifica si un usuario ya existe en Moodle por username
 */
function usuarioExisteEnMoodle($username) {
    $params = array(
        'criteria[0][key]' => 'username',
        'criteria[0][value]' => $username
    );

    $resultado = llamarMoodleWS('core_user_get_users', $params);

    if (isset($resultado['error'])) {
        return array('existe' => false, 'error' => $resultado['error']);
    }

    if (isset($resultado['users']) && count($resultado['users']) > 0) {
        return array('existe' => true, 'userid' => $resultado['users'][0]['id']);
    }

    return array('existe' => false);
}

/**
 * Crea un usuario en Moodle
 */
function crearUsuarioMoodle($username, $email, $nombres, $apellidos) {
    // Separar primer nombre y primer apellido para Moodle
    $partesNombres = preg_split('/\s+/', trim($nombres));
    $partesApellidos = preg_split('/\s+/', trim($apellidos));

    $primerNombre = isset($partesNombres[0]) ? $partesNombres[0] : $nombres;
    $primerApellido = isset($partesApellidos[0]) ? $partesApellidos[0] : $apellidos;

    $params = array(
        'users[0][username]' => $username,
        'users[0][password]' => MOODLE_PASSWORD,
        'users[0][firstname]' => $primerNombre,
        'users[0][lastname]' => $primerApellido,
        'users[0][email]' => $email,
        'users[0][auth]' => 'manual'
    );

    $resultado = llamarMoodleWS('core_user_create_users', $params);

    if (isset($resultado['error'])) {
        return array('exito' => false, 'error' => $resultado['error']);
    }

    if (isset($resultado['exception'])) {
        return array('exito' => false, 'error' => $resultado['message']);
    }

    if (isset($resultado[0]['id'])) {
        return array('exito' => true, 'userid' => $resultado[0]['id']);
    }

    return array('exito' => false, 'error' => 'Respuesta inesperada de Moodle');
}

/**
 * Matricula un usuario en un curso de Moodle
 */
function matricularUsuarioMoodle($userid, $courseid) {
    $params = array(
        'enrolments[0][roleid]' => MOODLE_ROLE_STUDENT,
        'enrolments[0][userid]' => $userid,
        'enrolments[0][courseid]' => $courseid
    );

    $resultado = llamarMoodleWS('enrol_manual_enrol_users', $params);

    if (isset($resultado['error'])) {
        return array('exito' => false, 'error' => $resultado['error']);
    }

    if (isset($resultado['exception'])) {
        return array('exito' => false, 'error' => $resultado['message']);
    }

    // Si no hay error, la matrícula fue exitosa (esta función no retorna nada en éxito)
    return array('exito' => true);
}

/**
 * Función principal: Crea usuario y lo matricula en Moodle
 * Solo para cursos específicos: 9NO EGB, 10MO EGB, 1ERO BGU, 2DO BGU
 */
function integrarConMoodle($nombres, $apellidos, $curso, $moodleCursos) {
    $resultado = array(
        'procesado' => false,
        'mensaje' => '',
        'error' => null,
        'username' => ''
    );

    // Verificar si el curso requiere integración con Moodle
    if (!isset($moodleCursos[$curso])) {
        $resultado['mensaje'] = 'Curso no requiere integración con Moodle';
        return $resultado;
    }

    $resultado['procesado'] = true;
    $courseid = $moodleCursos[$curso];

    // Generar credenciales con 3 numeros aleatorios. Si el usuario ya
    // existe en Moodle se prueba con otros numeros: nunca se reutiliza
    // la cuenta de otra persona.
    $username = '';
    $email = '';
    for ($intento = 0; $intento < 10 && $username === ''; $intento++) {
        $sufijo = str_pad((string)mt_rand(0, 999), 3, '0', STR_PAD_LEFT);
        $credenciales = generarCredencialesMoodle($nombres, $apellidos, $sufijo);

        $verificacion = usuarioExisteEnMoodle($credenciales['username']);
        if (isset($verificacion['error'])) {
            $resultado['error'] = 'Error al verificar usuario: ' . $verificacion['error'];
            return $resultado;
        }
        if (!$verificacion['existe']) {
            $username = $credenciales['username'];
            $email = $credenciales['email'];
        }
    }

    if ($username === '') {
        $resultado['error'] = 'No se pudo generar un usuario disponible en Moodle';
        return $resultado;
    }

    // Crear el usuario en Moodle
    $creacion = crearUsuarioMoodle($username, $email, $nombres, $apellidos);

    if (!$creacion['exito']) {
        $resultado['error'] = 'Error al crear usuario: ' . $creacion['error'];
        return $resultado;
    }

    $userid = $creacion['userid'];
    // La cuenta ya existe: se informa el usuario aunque falle la matricula.
    $resultado['username'] = $username;

    // Matricular al usuario en el curso
    $matricula = matricularUsuarioMoodle($userid, $courseid);

    if (!$matricula['exito']) {
        $resultado['error'] = 'Usuario creado pero error al matricular: ' . $matricula['error'];
        return $resultado;
    }

    $resultado['mensaje'] = 'Usuario ' . $username . ' creado y matriculado exitosamente en Moodle';
    return $resultado;
}

} // fin MOODLE_INTEGRACION
