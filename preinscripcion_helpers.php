<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_helpers.php  -  Utilidades sin estado
 * =====================================================================
 *
 *  Este archivo NO modifica nada del sistema existente.
 *  Abre su propia conexion PDO (instancia independiente) para poder
 *  activar ERRMODE_EXCEPTION sin alterar el comportamiento de
 *  conexion.php ni de ninguna pagina actual.
 *
 *  Requiere: conexion.php (solo para la clase Database)
 * =====================================================================
 */

if (!defined('PREINSCRIPCION_HELPERS')) {
    define('PREINSCRIPCION_HELPERS', true);

// ---------------------------------------------------------------------
// Configuracion de errores propia del modulo.
// El modulo es publico: nunca debe mostrar trazas al visitante.
// ---------------------------------------------------------------------
@ini_set('display_errors', '0');
@ini_set('display_startup_errors', '0');
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/error_preinscripcion.log');

/**
 * Directorio de almacenamiento de comprobantes y consentimientos.
 *
 * Por omision se usa uploads/preinscripcion dentro del sitio, protegido
 * con .htaccess (Apache) y web.config (IIS).
 *
 * PERO la proteccion mas solida no es una regla del servidor web, sino
 * guardar los archivos FUERA del directorio publicado. Si existe el
 * archivo preinscripcion_ruta_archivos.php y devuelve una ruta valida,
 * se usa esa. Es la opcion recomendada, sobre todo en IIS, donde el
 * .htaccess se ignora por completo.
 */
$preinsc_base_archivos = __DIR__ . '/uploads/preinscripcion';

if (is_file(__DIR__ . '/preinscripcion_ruta_archivos.php')) {
    $preinsc_ruta_externa = include __DIR__ . '/preinscripcion_ruta_archivos.php';
    if (is_string($preinsc_ruta_externa) && $preinsc_ruta_externa !== '') {
        $preinsc_ruta_externa = rtrim($preinsc_ruta_externa, "/\\");
        if (is_dir($preinsc_ruta_externa) || @mkdir($preinsc_ruta_externa, 0755, true)) {
            $preinsc_base_archivos = $preinsc_ruta_externa;
        } else {
            error_log('[preinscripcion] No se pudo usar la ruta externa de archivos: '
                      . $preinsc_ruta_externa . '. Se usa la ruta interna.');
        }
    }
    unset($preinsc_ruta_externa);
}

define('PREINSC_DIR_BASE',            $preinsc_base_archivos);
define('PREINSC_DIR_COMPROBANTES',    PREINSC_DIR_BASE . '/comprobantes');
define('PREINSC_DIR_CONSENTIMIENTOS', PREINSC_DIR_BASE . '/consentimientos');
define('PREINSC_DIR_PLANTILLAS',      __DIR__ . '/plantillas');

unset($preinsc_base_archivos);

/** true si los archivos quedan dentro del directorio publicado. */
function preinsc_archivos_expuestos()
{
    return (strpos(PREINSC_DIR_BASE, __DIR__) === 0);
}


/* =====================================================================
 *  CONEXION
 * ===================================================================== */

/**
 * Conexion PDO exclusiva del modulo.
 *
 * Se crea una instancia nueva de Database: el objeto PDO resultante es
 * independiente del que usa el resto del sistema, por lo que activar
 * excepciones y desactivar la emulacion de prepared statements no afecta
 * a ninguna pagina existente.
 *
 * @return PDO
 */
function preinsc_db()
{
    static $conn = null;

    if ($conn === null) {
        if (!class_exists('Database')) {
            require_once __DIR__ . '/conexion.php';
        }
        $database = new Database();
        $conn = $database->getConnection();

        if (!$conn instanceof PDO) {
            preinsc_log('No se pudo establecer la conexión a la base de datos.');
            throw new RuntimeException('Servicio no disponible.');
        }

        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    return $conn;
}


/* =====================================================================
 *  SESION, CSRF Y CONTEXTO
 * ===================================================================== */

/** Inicia sesion solo si aun no hay una activa. */
function preinsc_sesion()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/** Devuelve (creando si hace falta) el token CSRF del modulo. */
function preinsc_csrf_token()
{
    preinsc_sesion();
    if (empty($_SESSION['preinsc_csrf'])) {
        $_SESSION['preinsc_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['preinsc_csrf'];
}

/** Campo oculto listo para insertar en un formulario. */
function preinsc_csrf_input()
{
    return '<input type="hidden" name="csrf" value="' . preinsc_e(preinsc_csrf_token()) . '">';
}

/**
 * Verifica el token CSRF recibido.
 * Usa hash_equals para evitar ataques de temporizacion.
 */
function preinsc_csrf_valido($recibido)
{
    preinsc_sesion();
    if (empty($_SESSION['preinsc_csrf']) || !is_string($recibido) || $recibido === '') {
        return false;
    }
    return hash_equals($_SESSION['preinsc_csrf'], $recibido);
}

/** IP real del visitante, contemplando proxy inverso local. */
function preinsc_ip()
{
    $candidatos = array('HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR');
    foreach ($candidatos as $clave) {
        if (!empty($_SERVER[$clave])) {
            $partes = explode(',', $_SERVER[$clave]);
            $ip = trim($partes[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

/** User agent recortado a la longitud de la columna. */
function preinsc_user_agent()
{
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    return substr($ua, 0, 255);
}

/** true si la peticion llega por HTTPS. */
function preinsc_es_https()
{
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}


/* =====================================================================
 *  SALIDA Y RESPUESTAS
 * ===================================================================== */

/** Escape para HTML. Usar SIEMPRE al imprimir datos del usuario. */
function preinsc_e($texto)
{
    return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
}

/** Respuesta JSON y fin de la ejecucion. */
function preinsc_json($datos, $codigo_http = 200)
{
    if (!headers_sent()) {
        http_response_code($codigo_http);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Respuesta de error uniforme. */
function preinsc_json_error($mensaje, $errores = array(), $codigo_http = 400)
{
    preinsc_json(array(
        'ok'      => false,
        'mensaje' => $mensaje,
        'errores' => $errores,
    ), $codigo_http);
}

/** Escribe en el log del modulo. Nunca registra tokens ni cedulas. */
function preinsc_log($mensaje)
{
    error_log('[preinscripcion] ' . $mensaje);
}


/* =====================================================================
 *  SANITIZACION
 * ===================================================================== */

/** Texto plano: recorta, colapsa espacios y elimina caracteres de control. */
function preinsc_limpiar($valor, $max = 255)
{
    if (!is_scalar($valor)) {
        return '';
    }
    $valor = (string)$valor;
    $valor = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $valor);
    $valor = preg_replace('/\s+/u', ' ', $valor);
    $valor = trim($valor);
    return preinsc_substr($valor, $max);
}

/** Texto multilinea: conserva saltos de linea. */
function preinsc_limpiar_texto($valor, $max = 500)
{
    if (!is_scalar($valor)) {
        return '';
    }
    $valor = (string)$valor;
    $valor = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $valor);
    $valor = preg_replace('/\r\n?/', "\n", $valor);
    $valor = preg_replace('/\n{3,}/', "\n\n", $valor);
    $valor = trim($valor);
    return preinsc_substr($valor, $max);
}

/** Corte seguro con soporte multibyte cuando esta disponible. */
function preinsc_substr($valor, $max)
{
    if (function_exists('mb_substr')) {
        return mb_substr($valor, 0, $max, 'UTF-8');
    }
    return substr($valor, 0, $max);
}

/** Mayusculas respetando acentos (convencion del sistema actual). */
function preinsc_mayusculas($valor)
{
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($valor, 'UTF-8');
    }
    return strtoupper($valor);
}

/** Deja solo digitos. Se usa para cedula y telefono. */
function preinsc_solo_digitos($valor)
{
    return preg_replace('/\D+/', '', (string)$valor);
}


/* =====================================================================
 *  VALIDACIONES
 * ===================================================================== */

/**
 * Valida una cedula ecuatoriana (algoritmo modulo 10).
 *
 * Reglas:
 *   - 10 digitos exactos, sin guiones ni espacios.
 *   - Codigo de provincia (2 primeros digitos): 01-24, o 30 (exterior).
 *   - Tercer digito menor que 6 (persona natural).
 *   - Digito verificador con coeficientes 2,1,2,1,2,1,2,1,2.
 *
 * @param  string $cedula
 * @return bool
 */
function preinsc_validar_cedula($cedula)
{
    $cedula = preinsc_solo_digitos($cedula);

    if (strlen($cedula) !== 10) {
        return false;
    }
    // Rechaza secuencias triviales como 0000000000 o 1111111111.
    if (preg_match('/^(\d)\1{9}$/', $cedula)) {
        return false;
    }

    $provincia = (int)substr($cedula, 0, 2);
    if (($provincia < 1 || $provincia > 24) && $provincia !== 30) {
        return false;
    }

    $tercer = (int)$cedula[2];
    if ($tercer > 5) {
        return false;
    }

    $coeficientes = array(2, 1, 2, 1, 2, 1, 2, 1, 2);
    $suma = 0;
    for ($i = 0; $i < 9; $i++) {
        $producto = ((int)$cedula[$i]) * $coeficientes[$i];
        if ($producto >= 10) {
            $producto -= 9;
        }
        $suma += $producto;
    }

    $verificador = (10 - ($suma % 10)) % 10;

    return $verificador === (int)$cedula[9];
}

/** Valida correo electronico. */
function preinsc_validar_email($email)
{
    $email = trim((string)$email);
    if ($email === '' || strlen($email) > 120) {
        return false;
    }
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

/** Valida telefono: entre 7 y 15 digitos tras limpiar separadores. */
function preinsc_validar_telefono($telefono)
{
    $digitos = preinsc_solo_digitos($telefono);
    $largo = strlen($digitos);
    return ($largo >= 7 && $largo <= 15);
}

/** Valida nombres y apellidos. */
function preinsc_validar_nombre($nombre)
{
    $nombre = trim((string)$nombre);
    $largo = function_exists('mb_strlen') ? mb_strlen($nombre, 'UTF-8') : strlen($nombre);
    if ($largo < 2 || $largo > 100) {
        return false;
    }
    return (bool)preg_match("/^[\p{L}\p{M}\s'’.-]+$/u", $nombre);
}

/** Valida fecha en formato Y-m-d y que exista realmente en el calendario. */
function preinsc_validar_fecha($fecha)
{
    if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return false;
    }
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    return ($d && $d->format('Y-m-d') === $fecha);
}

/** Edad en anios cumplidos a partir de una fecha Y-m-d. Null si invalida. */
function preinsc_edad($fecha_nacimiento)
{
    if (!preinsc_validar_fecha($fecha_nacimiento)) {
        return null;
    }
    $nacimiento = new DateTime($fecha_nacimiento);
    $hoy = new DateTime('today');
    if ($nacimiento > $hoy) {
        return null;
    }
    return (int)$nacimiento->diff($hoy)->y;
}


/* =====================================================================
 *  TOKENS Y CODIGOS
 * ===================================================================== */

/** Token de acceso de 64 caracteres hexadecimales (256 bits). */
function preinsc_generar_token()
{
    return bin2hex(random_bytes(32));
}

/** Comprueba el formato de un token antes de tocar la base de datos. */
function preinsc_token_valido($token)
{
    return (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1);
}

/** Nombre de la cookie donde se recuerda el borrador en curso. */
function preinsc_cookie_nombre()
{
    return 'preinsc_token';
}

/** Guarda el token en cookie (30 dias) para poder retomar el borrador. */
function preinsc_recordar_token($token)
{
    if (!preinsc_token_valido($token) || headers_sent()) {
        return;
    }
    $expira = time() + (30 * 24 * 60 * 60);
    $ruta = dirname($_SERVER['PHP_SELF']);
    if ($ruta === '\\' || $ruta === '.') {
        $ruta = '/';
    }

    if (PHP_VERSION_ID >= 70300) {
        setcookie(preinsc_cookie_nombre(), $token, array(
            'expires'  => $expira,
            'path'     => $ruta,
            'secure'   => preinsc_es_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    } else {
        setcookie(preinsc_cookie_nombre(), $token, $expira, $ruta, '', preinsc_es_https(), true);
    }
}

/** Elimina la cookie del borrador. */
function preinsc_olvidar_token()
{
    if (headers_sent()) {
        return;
    }
    setcookie(preinsc_cookie_nombre(), '', time() - 3600, '/');
}

/**
 * Recupera el token de la peticion actual.
 * Orden de prioridad: POST > GET > cookie.
 */
function preinsc_token_actual()
{
    $candidatos = array();
    if (isset($_POST['token'])) { $candidatos[] = $_POST['token']; }
    if (isset($_GET['token']))  { $candidatos[] = $_GET['token']; }
    if (isset($_GET['t']))      { $candidatos[] = $_GET['t']; }
    if (isset($_COOKIE[preinsc_cookie_nombre()])) {
        $candidatos[] = $_COOKIE[preinsc_cookie_nombre()];
    }
    foreach ($candidatos as $c) {
        if (preinsc_token_valido($c)) {
            return $c;
        }
    }
    return null;
}


/* =====================================================================
 *  LIMITE DE PETICIONES
 * ===================================================================== */

/**
 * Limitador simple por IP basado en archivos temporales.
 * No requiere Redis ni tablas adicionales.
 *
 * @param  string $accion    Identificador de la operacion
 * @param  int    $maximo    Peticiones permitidas
 * @param  int    $ventana   Segundos de la ventana
 * @return bool              true si la peticion esta permitida
 */
function preinsc_limite_ok($accion, $maximo = 30, $ventana = 60)
{
    $dir = sys_get_temp_dir() . '/preinsc_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        // Si no se puede aplicar el limite, no se bloquea el servicio;
        // queda constancia en el log.
        preinsc_log('No se pudo aplicar el limite de peticiones (directorio no escribible).');
        return true;
    }

    $clave = $dir . '/' . sha1($accion . '|' . preinsc_ip()) . '.json';
    $ahora = time();
    $marcas = array();

    if (is_file($clave)) {
        $contenido = @file_get_contents($clave);
        $decodificado = json_decode((string)$contenido, true);
        if (is_array($decodificado)) {
            $marcas = $decodificado;
        }
    }

    // Descarta las marcas fuera de la ventana.
    $vigentes = array();
    foreach ($marcas as $marca) {
        if (is_int($marca) && ($ahora - $marca) < $ventana) {
            $vigentes[] = $marca;
        }
    }

    if (count($vigentes) >= $maximo) {
        return false;
    }

    $vigentes[] = $ahora;
    @file_put_contents($clave, json_encode($vigentes), LOCK_EX);

    // Limpieza oportunista: 1 de cada 100 peticiones.
    if (random_int(1, 100) === 1) {
        preinsc_limpiar_limites($dir, $ventana);
    }

    return true;
}

/** Borra archivos de limite antiguos. */
function preinsc_limpiar_limites($dir, $ventana)
{
    $archivos = @glob($dir . '/*.json');
    if (!is_array($archivos)) {
        return;
    }
    $corte = time() - max($ventana * 4, 3600);
    foreach ($archivos as $archivo) {
        if (@filemtime($archivo) < $corte) {
            @unlink($archivo);
        }
    }
}


/* =====================================================================
 *  ARCHIVOS
 * ===================================================================== */

/**
 * Crea la estructura de carpetas del modulo y la protege del acceso web.
 * Idempotente: se puede llamar en cada peticion sin coste apreciable.
 */
function preinsc_preparar_directorios()
{
    $directorios = array(
        PREINSC_DIR_BASE,
        PREINSC_DIR_COMPROBANTES,
        PREINSC_DIR_CONSENTIMIENTOS,
    );

    foreach ($directorios as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            preinsc_log('No se pudo crear el directorio: ' . $dir);
            return false;
        }
    }

    // Bloqueo del acceso directo por navegador.
    // Se escriben las dos reglas porque el servidor puede ser Apache
    // (.htaccess) o IIS (web.config), y cada uno ignora la del otro.
    $htaccess = PREINSC_DIR_BASE . '/.htaccess';
    if (!is_file($htaccess)) {
        $reglas = "# Los archivos de pre-inscripción contienen datos personales\n"
                . "# y financieros. Se sirven únicamente por PHP, con control de rol.\n"
                . "<IfModule mod_authz_core.c>\n"
                . "    Require all denied\n"
                . "</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n"
                . "    Order allow,deny\n"
                . "    Deny from all\n"
                . "</IfModule>\n"
                . "php_flag engine off\n";
        @file_put_contents($htaccess, $reglas);
    }

    $webconfig = PREINSC_DIR_BASE . '/web.config';
    if (!is_file($webconfig)) {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . "<!-- Los archivos de pre-inscripción contienen datos personales y\n"
             . "     financieros. Se sirven únicamente por PHP, con control de rol.\n"
             . "     allowUnlisted=\"false\" sin extensiones listadas = denegar todo. -->\n"
             . "<configuration>\n"
             . "  <system.webServer>\n"
             . "    <security>\n"
             . "      <requestFiltering>\n"
             . "        <fileExtensions allowUnlisted=\"false\" />\n"
             . "      </requestFiltering>\n"
             . "    </security>\n"
             . "  </system.webServer>\n"
             . "</configuration>\n";
        @file_put_contents($webconfig, $xml);
    }

    // Indices vacios por si el servidor no respeta .htaccess (Nginx, IIS).
    foreach ($directorios as $dir) {
        $indice = $dir . '/index.html';
        if (!is_file($indice)) {
            @file_put_contents($indice, '');
        }
    }

    return true;
}

/**
 * Valida un archivo subido: extension, MIME real, tamano y contenido.
 *
 * NO usa $_FILES['type'], que lo envia el navegador y es falsificable.
 *
 * @param  array $archivo    Elemento de $_FILES
 * @param  array $permitidas Extensiones permitidas
 * @param  array $mimes      Tipos MIME reales permitidos
 * @param  int   $max_bytes  Tamano maximo
 * @return array             array('ok'=>bool, 'error'=>string, 'extension'=>..., 'mime'=>...)
 */
function preinsc_validar_archivo($archivo, array $permitidas, array $mimes, $max_bytes)
{
    $fallo = function ($mensaje) {
        return array('ok' => false, 'error' => $mensaje);
    };

    if (!is_array($archivo) || !isset($archivo['error'])) {
        return $fallo('No se recibió ningún archivo.');
    }

    switch ($archivo['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return $fallo('El archivo supera el tamaño máximo permitido.');
        case UPLOAD_ERR_NO_FILE:
            return $fallo('Debe seleccionar un archivo.');
        case UPLOAD_ERR_PARTIAL:
            return $fallo('La carga se interrumpio. Intente nuevamente.');
        default:
            return $fallo('No se pudo procesar el archivo.');
    }

    if (!is_uploaded_file($archivo['tmp_name'])) {
        preinsc_log('Intento de carga con archivo no subido por HTTP.');
        return $fallo('Archivo no válido.');
    }

    if ($archivo['size'] <= 0) {
        return $fallo('El archivo está vacío.');
    }
    if ($archivo['size'] > $max_bytes) {
        $mb = round($max_bytes / 1048576, 1);
        return $fallo('El archivo supera el máximo de ' . $mb . ' MB.');
    }

    $extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    if ($extension === '' || !in_array($extension, $permitidas, true)) {
        return $fallo('Formato no permitido. Use: ' . implode(', ', $permitidas) . '.');
    }

    // MIME real leido del contenido del archivo.
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string)finfo_file($finfo, $archivo['tmp_name']);
            finfo_close($finfo);
        }
    }
    if ($mime === '' && function_exists('mime_content_type')) {
        $mime = (string)mime_content_type($archivo['tmp_name']);
    }
    if ($mime === '') {
        return $fallo('No se pudo verificar el tipo de archivo.');
    }
    if (!in_array($mime, $mimes, true)) {
        return $fallo('El contenido del archivo no coincide con un PDF o una imagen valida.');
    }

    // Coherencia entre extension y contenido real.
    $equivalencias = array(
        'pdf'  => array('application/pdf'),
        'jpg'  => array('image/jpeg'),
        'jpeg' => array('image/jpeg'),
        'png'  => array('image/png'),
    );
    if (isset($equivalencias[$extension])
        && !in_array($mime, $equivalencias[$extension], true)) {
        return $fallo('La extensión del archivo no corresponde con su contenido.');
    }

    // Verificacion adicional del contenido.
    if ($mime === 'application/pdf') {
        $cabecera = (string)@file_get_contents($archivo['tmp_name'], false, null, 0, 5);
        if (strpos($cabecera, '%PDF-') !== 0) {
            return $fallo('El archivo no es un PDF válido.');
        }
    } else {
        $info = @getimagesize($archivo['tmp_name']);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            return $fallo('La imagen no es valida o esta danada.');
        }
    }

    return array(
        'ok'        => true,
        'error'     => '',
        'extension' => $extension,
        'mime'      => $mime,
    );
}

/**
 * Genera un nombre de archivo seguro creado por el servidor.
 * Nunca se conserva el nombre original en disco.
 */
function preinsc_nombre_archivo_seguro($codigo, $extension)
{
    $base = preg_replace('/[^A-Za-z0-9\-]/', '', (string)$codigo);
    if ($base === '') {
        $base = 'PRE';
    }
    return $base . '_' . bin2hex(random_bytes(6)) . '.' . strtolower($extension);
}


/* =====================================================================
 *  FORMATO
 * ===================================================================== */

/** Formato de moneda usado en pantallas y PDFs. */
function preinsc_moneda($valor)
{
    return '$' . number_format((float)$valor, 2, '.', ',');
}

/** Fecha en formato d/m/Y. */
function preinsc_fecha_corta($fecha)
{
    if (empty($fecha)) {
        return '';
    }
    $ts = strtotime($fecha);
    return $ts ? date('d/m/Y', $ts) : '';
}

/** Fecha en texto largo en espanol, sin depender de setlocale(). */
function preinsc_fecha_larga($fecha = null)
{
    $ts = ($fecha === null) ? time() : strtotime($fecha);
    if (!$ts) {
        return '';
    }
    $meses = array(
        1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'
    );
    return date('j', $ts) . ' de ' . $meses[(int)date('n', $ts)] . ' de ' . date('Y', $ts);
}

/** Hora en formato HH:MM. */
function preinsc_hora($hora)
{
    if (empty($hora)) {
        return '';
    }
    $ts = strtotime($hora);
    return $ts ? date('H:i', $ts) : substr((string)$hora, 0, 5);
}

/**
 * Convierte UTF-8 a ISO-8859-1 para FPDF.
 * FPDF no admite UTF-8; el sistema actual usa utf8_decode(), que esta
 * obsoleto desde PHP 8.2. Se prefiere iconv con transliteracion.
 */
function preinsc_pdf_texto($texto)
{
    $texto = (string)$texto;
    if (function_exists('iconv')) {
        $convertido = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $texto);
        if ($convertido !== false) {
            return $convertido;
        }
    }
    if (function_exists('mb_convert_encoding')) {
        return mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
    }
    return $texto;
}

/**
 * Ruta de la plantilla oficial del consentimiento para un periodo.
 *
 * Se busca primero la del periodo (el titulo del documento lleva el
 * periodo impreso) y si no existe se usa la general. Devuelve null si
 * no hay ninguna.
 */
function preinsc_plantilla_consentimiento($periodo_id = null)
{
    $candidatas = array();
    if (!empty($periodo_id)) {
        $candidatas[] = PREINSC_DIR_PLANTILLAS
                      . '/consentimiento_lopdp_' . (int)$periodo_id . '.pdf';
    }
    $candidatas[] = PREINSC_DIR_PLANTILLAS . '/consentimiento_lopdp.pdf';

    foreach ($candidatas as $ruta) {
        if (is_file($ruta) && is_readable($ruta)) {
            return $ruta;
        }
    }
    return null;
}

/**
 * Identificador de la version del consentimiento que se esta mostrando:
 * nombre del archivo y los 16 primeros caracteres de su SHA-256.
 *
 * Sirve para que una aceptacion registrada hoy siga senalando el
 * documento exacto que el representante leyo, aunque la institucion
 * actualice el PDF mas adelante.
 */
function preinsc_version_consentimiento($periodo_id = null)
{
    $ruta = preinsc_plantilla_consentimiento($periodo_id);
    if ($ruta === null) {
        return 'sin-plantilla';
    }
    $hash = @hash_file('sha256', $ruta);
    return substr(basename($ruta) . ' · ' . ($hash ? substr($hash, 0, 16) : 'sin-hash'), 0, 100);
}

/**
 * ¿Es obligatoria la escuela de procedencia para este curso?
 *
 * Es opcional solo donde el aspirante no viene de ninguna institucion:
 * INICIAL y PREPARATORIA. Atencion: el catalogo del sistema NO tiene
 * "1ERO EGB"; el primer grado de EGB se llama PREPARATORIA, y ese es el
 * valor real de estudiantes.curso_ingreso.
 *
 * La lista se lee de preinscripcion_config.cursos_sin_procedencia, con
 * este valor por defecto si el parametro no existiera.
 *
 * @param  string $curso
 * @param  array  $exentos  lista de cursos exentos (opcional)
 * @return bool
 */
function preinsc_escuela_obligatoria($curso, array $exentos = null)
{
    if ($exentos === null) {
        $exentos = array('INICIAL', 'PREPARATORIA');
    }
    $curso = preinsc_mayusculas(trim((string)$curso));
    if ($curso === '') {
        return false;
    }
    return !in_array($curso, $exentos, true);
}

/** Etiqueta del metodo de pago tal como la ve el representante. */
function preinsc_etiqueta_metodo_pago($metodo)
{
    $etiquetas = array(
        'transferencia'          => 'Transferencia bancaria',
        'deposito'               => 'Depósito bancario',
        'ventanilla_institucion' => 'Depósito en ventanilla de la institución',
        'tarjeta'                => 'Tarjeta',
    );
    return isset($etiquetas[$metodo]) ? $etiquetas[$metodo] : '-';
}

/** true si el pago se realiza presencialmente en la institucion. */
function preinsc_pago_presencial($metodo)
{
    return ($metodo === 'ventanilla_institucion');
}

/**
 * Minutos de antelacion con que debe presentarse el representante.
 * Un solo lugar para el dato: lo usan el formulario, la pantalla de
 * confirmacion y los correos.
 */
function preinsc_minutos_antes_visita()
{
    return 15;
}

/** Aviso de llegada anticipada, en texto plano. */
function preinsc_aviso_llegada()
{
    return 'Por favor, preséntese en la institución '
         . preinsc_minutos_antes_visita()
         . ' minutos antes de la hora de su cita para realizar el proceso correspondiente.';
}

/** Etiqueta legible del estado que ve el representante. */
function preinsc_etiqueta_estado($general, $pago, $visita, $metodo = null)
{
    if ($general === 'borrador')  { return 'Solicitud incompleta'; }
    if ($general === 'expirada')  { return 'Solicitud expirada'; }
    if ($general === 'cancelada') { return 'Solicitud cancelada'; }
    if ($general === 'aceptada')  { return 'Aceptada'; }
    if ($general === 'rechazada') { return 'No aceptada'; }

    // estado_general = 'registrada': la etiqueta la determina el pago,
    // y despues la visita.
    if ($pago === 'rechazado')           { return 'Comprobante rechazado'; }
    if ($pago === 'pendiente') {
        // El pago presencial no es lo mismo que "no ha pagado todavia":
        // la familia debe acercarse a Economato a realizarlo.
        return preinsc_pago_presencial($metodo)
            ? 'Pago presencial pendiente'
            : 'Pendiente de pago';
    }
    if ($pago === 'comprobante_enviado') { return 'Pago en revisión'; }

    if ($visita === 'atendida')   { return 'Visita atendida'; }
    if ($visita === 'no_asistio') { return 'No asistio a la visita'; }
    if ($visita === 'agendada')   { return 'Pago aprobado - visita agendada'; }

    return 'Pago aprobado';
}

/** Clase de Bootstrap asociada a la etiqueta de estado. */
function preinsc_color_estado($general, $pago, $visita, $metodo = null)
{
    if ($general === 'aceptada')  { return 'success'; }
    if ($general === 'rechazada' || $general === 'cancelada' || $general === 'expirada') {
        return 'danger';
    }
    if ($general === 'borrador')  { return 'secondary'; }
    if ($pago === 'rechazado')    { return 'danger'; }
    if ($pago === 'aprobado')     { return 'info'; }
    return 'warning';
}


/* =====================================================================
 *  CONTROL DE ACCESO INTERNO
 * ===================================================================== */

/**
 * Guard para las pantallas internas.
 * Replica exactamente el patron usado por el sistema actual, ampliado
 * para aceptar varios perfiles.
 *
 * @param array $perfiles Perfiles autorizados, p. ej. array('secretaria')
 */
function preinsc_requiere_perfil(array $perfiles)
{
    preinsc_sesion();
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])
        || !in_array($_SESSION['user_type'], $perfiles, true)) {
        header('Location: login.php');
        exit();
    }
}

/** Misma comprobacion, pero para endpoints que responden JSON. */
function preinsc_requiere_perfil_json(array $perfiles)
{
    preinsc_sesion();
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])
        || !in_array($_SESSION['user_type'], $perfiles, true)) {
        preinsc_json_error('Acceso denegado.', array(), 403);
    }
}

/** Datos del usuario interno en sesion, para la auditoria. */
function preinsc_usuario_actual()
{
    preinsc_sesion();
    return array(
        'id'     => isset($_SESSION['user_id'])   ? (int)$_SESSION['user_id'] : null,
        'tipo'   => isset($_SESSION['user_type']) ? $_SESSION['user_type']    : 'publico',
        'nombre' => isset($_SESSION['username'])  ? $_SESSION['username']     : null,
    );
}


/* =====================================================================
 *  CAMBIOS V3 - Reunion institucional
 * ===================================================================== */

/**
 * Motivos por los que el representante no puede proporcionar los datos
 * de la madre o del padre. La clave viaja en el formulario; en la base
 * se guarda el texto legible (Secretaria y DECE lo leen tal cual).
 */
function preinsc_motivos_sin_datos()
{
    return array(
        'SIN_INFORMACION' => 'No existe información del progenitor',
        'FALLECIDO'       => 'Progenitor fallecido',
        'SIN_CONTACTO'    => 'No existe relación/contacto',
    );
}

/**
 * Descompone un motivo guardado para volver a pintar el formulario.
 * @return array array('clave' => ..., 'detalle' => ...)
 */
function preinsc_descomponer_motivo($guardado)
{
    $guardado = (string)$guardado;
    if ($guardado === '') {
        return array('clave' => '', 'detalle' => '');
    }
    foreach (preinsc_motivos_sin_datos() as $clave => $texto) {
        if ($clave !== 'OTRA' && $guardado === $texto) {
            return array('clave' => $clave, 'detalle' => '');
        }
    }
    $prefijo = 'Otra situación: ';
    if (strpos($guardado, $prefijo) === 0) {
        return array('clave' => 'OTRA', 'detalle' => substr($guardado, strlen($prefijo)));
    }
    return array('clave' => 'OTRA', 'detalle' => $guardado);
}

/**
 * Primera fecha en que se puede agendar la cita DECE (Y-m-d).
 * Margen minimo de 48 horas (2 dias). El domingo no hay labores: si la
 * fecha resultante cae en domingo pasa al lunes. Asi, una solicitud
 * hecha el sabado tiene como primera fecha el lunes siguiente.
 */
function preinsc_fecha_minima_cita($hoy = null)
{
    $base = $hoy ? strtotime($hoy) : strtotime(date('Y-m-d'));
    $min  = strtotime('+2 days', $base);
    if (date('N', $base) == 6 || date('N', $min) == 7) {
        // sabado -> lunes; viernes (+2 = domingo) -> lunes
        $min = strtotime('next monday', $base);
    }
    return date('Y-m-d', $min);
}

/** Recordatorio para el representante al final de cada ruta del proceso. */
function preinsc_aviso_correo()
{
    return 'Manténgase pendiente del correo electrónico proporcionado durante la '
         . 'preinscripción, ya que allí recibirá las notificaciones y actualizaciones sobre '
         . 'el avance de su proceso. Revise también la carpeta de spam o correo no deseado.';
}

/** Parentescos ofrecidos cuando el representante legal es OTRA persona. */
function preinsc_parentescos_representante()
{
    return array('ABUELO/A', 'TÍO/A', 'HERMANO/A', 'TUTOR LEGAL');
}

/** Documentos que la familia entrega en Secretaria (un solo requisito de cedulas). */
function preinsc_documentos_requeridos()
{
    return array(
        'Último reporte de notas del estudiante.',
        'Copia de cédula de mamá, papá y estudiante.',
    );
}

/**
 * Ruta del proceso despues de la pre-inscripcion. Una sola fuente para
 * la pantalla final y los correos.
 *
 * @param string $modo  transferencia | presencial | posterior_pago | visita | aceptada
 * @return array  lista de array(titulo, texto, duracion|null, documentos bool)
 */
function preinsc_ruta_proceso($modo = 'transferencia')
{
    $pasos = array(
        'validacion' => array(
            'titulo' => 'Validación del pago',
            'texto'  => 'El Departamento Financiero valida su comprobante desde el sistema. '
                      . 'No necesita acercarse a validar el pago.',
            'duracion' => null, 'documentos' => false,
        ),
        'pago_presencial' => array(
            'titulo' => 'Pago presencial',
            'texto'  => 'Debe acercarse al Departamento Financiero de la institución para realizar '
                      . 'el pago de forma presencial.',
            'duracion' => null, 'documentos' => false,
        ),
        'temario' => array(
            'titulo' => 'Temario de la evaluación de conocimiento',
            'texto'  => 'Cuando el Departamento Financiero apruebe el pago, recibirá por correo el '
                      . 'temario correspondiente al curso, para preparar la evaluación de conocimiento '
                      . 'del Departamento Académico.',
            'duracion' => null, 'documentos' => false,
        ),
        'secretaria' => array(
            'titulo' => 'Secretaría',
            'texto'  => 'Secretaría continúa con la revisión de su solicitud y el proceso '
                      . 'correspondiente. Documentos que debe entregar:',
            'duracion' => null, 'documentos' => true,
        ),
        'secretaria_agenda' => array(
            'titulo' => 'Secretaría',
            'texto'  => 'Secretaría revisa su solicitud y le asigna la fecha y hora de su cita '
                      . 'con el DECE, que recibirá por correo. Documentos que debe entregar:',
            'duracion' => null, 'documentos' => true,
        ),
        'dece' => array(
            'titulo' => 'DECE',
            'texto'  => 'El estudiante y su representante deben acudir a la cita con el DECE '
                      . '(Departamento de Consejería Estudiantil), donde se realiza la '
                      . 'entrevista/evaluación psicosocial del estudiante y su representante.',
            'duracion' => '1 hora', 'documentos' => false,
        ),
        'academico' => array(
            'titulo' => 'Departamento Académico',
            'texto'  => 'Después de la cita con el DECE, el estudiante debe acudir al '
                      . 'Departamento Académico para rendir la evaluación de conocimiento.',
            'duracion' => '1 hora', 'documentos' => false,
        ),
    );

    $orden = array(
        'transferencia'  => array('validacion', 'temario', 'secretaria', 'dece', 'academico'),
        'presencial'     => array('pago_presencial', 'temario', 'secretaria_agenda', 'dece', 'academico'),
        'posterior_pago' => array('secretaria_agenda', 'dece', 'academico'),
        'visita'         => array('dece', 'academico'),
        'aceptada'       => array('dece', 'academico'),
    );
    $claves = isset($orden[$modo]) ? $orden[$modo] : $orden['transferencia'];

    $ruta = array();
    foreach ($claves as $c) {
        $ruta[] = $pasos[$c];
    }
    return $ruta;
}

/**
 * Credenciales Moodle de un estudiante.
 *
 * v8: el usuario lleva numeros aleatorios, por eso ya no se recalcula:
 * se muestra el que quedo guardado en estudiantes.usuario_moodle al
 * crear la cuenta. Si esta vacio, la cuenta aun no existe (pendiente).
 *
 * @return array  aplica(bool), creada(bool), usuario, password (null si no hay cuenta)
 */
function preinsc_moodle_credenciales($nombres, $apellidos, $curso, $usuario_guardado = null)
{
    $archivo = __DIR__ . '/moodle_integracion.php';
    if (!function_exists('generarCredencialesMoodle') && is_file($archivo)) {
        require_once $archivo;
    }
    if (!function_exists('generarCredencialesMoodle') || !defined('MOODLE_PASSWORD')) {
        return array('aplica' => false, 'usuario' => '', 'password' => null);
    }

    $cursos  = moodle_cursos_mapeo();
    $usuario = trim((string)$usuario_guardado);
    $creada  = ($usuario !== '');
    // Tambien se muestra una cuenta guardada de un curso que ya no esta en
    // el mapeo (por ejemplo, creada con los IDs del periodo anterior).
    $aplica  = isset($cursos[$curso]) || $creada;

    return array(
        'aplica'   => $aplica,
        'creada'   => $creada,
        'usuario'  => $usuario,
        'password' => $creada ? MOODLE_PASSWORD : null,
    );
}

} // fin PREINSCRIPCION_HELPERS
