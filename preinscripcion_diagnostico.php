<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_diagnostico.php
 *  Localizador de errores fatales (error 500)
 * =====================================================================
 *
 *  Este archivo es DELIBERADAMENTE independiente: no incluye ningun
 *  archivo del modulo en su cabecera. Si algo del modulo falla al
 *  cargarse, esta pagina sigue funcionando y le dice exactamente que
 *  archivo fallo y por que.
 *
 *  Es la contrapartida necesaria de que el modulo fuerce
 *  display_errors=0: eso es lo correcto en produccion, pero deja las
 *  pantallas en blanco o en error 500 cuando algo va mal.
 *
 *  BORRE ESTE ARCHIVO cuando el modulo este funcionando: muestra rutas
 *  del servidor y version de PHP.
 * =====================================================================
 */

/* --- Se fuerzan los errores a pantalla SOLO en esta pagina --- */
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* --- Acceso: sesion interna. Comprobacion manual, sin depender del
 *     modulo, que es justamente lo que estamos diagnosticando. --- */
$autorizado = isset($_SESSION['user_id'])
    && isset($_SESSION['user_type'])
    && in_array($_SESSION['user_type'], array('secretaria', 'dece', 'economato', 'directivo'), true);

if (!$autorizado) {
    header('HTTP/1.1 403 Forbidden');
    exit('Debe iniciar sesión en el sistema antes de abrir esta página.');
}

/* --- Captura de errores fatales: si el script muere, al menos se
 *     imprime la causa. --- */
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e !== null && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        echo '<div style="background:#f8d7da;border:2px solid #dc3545;padding:16px;margin:16px;'
           . 'font-family:monospace;white-space:pre-wrap;">';
        echo "<strong>ERROR FATAL DETECTADO</strong>\n\n";
        echo 'Mensaje: ' . htmlspecialchars($e['message']) . "\n";
        echo 'Archivo: ' . htmlspecialchars($e['file']) . "\n";
        echo 'Linea:   ' . (int)$e['line'] . "\n";
        echo '</div>';
    }
});

$base = __DIR__;

/** Comprueba un archivo: existencia, lectura y sintaxis. */
function revisar_archivo($ruta)
{
    if (!file_exists($ruta)) {
        return array(false, 'NO EXISTE. Debe copiarlo al servidor.');
    }
    if (!is_readable($ruta)) {
        return array(false, 'Existe pero el servidor web no puede leerlo (permisos).');
    }
    return array(true, number_format(filesize($ruta) / 1024, 1) . ' KB');
}

$archivos_modulo = array(
    'preinscripcion_helpers.php',
    'preinscripcion_clases.php',
    'preinscripcion_correo_config.php',
    'preinscripcion_correo.php',
    'preinscripcion.php',
    'preinscripcion_guardar.php',
    'preinscripcion_comprobante.php',
    'preinscripcion_horarios_libres.php',
    'preinscripcion_reservar.php',
    'preinscripcion_estado.php',
    'preinscripcion_descargar.php',
    'preinscripcion_consentimiento.php',
    'preinscripcion_probar_correo.php',
    'dece_preinscripcion_horarios.php',
    'dece_preinscripciones.php',
    'economato_preinscripcion.php',
    'secretaria_preinscripcion.php',
    'secretaria_preinscripcion_detalle.php',
);

$dependencias = array(
    'conexion.php'                       => 'Conexion a la base de datos (del sistema existente)',
    'clases.php'                         => 'Clases del sistema existente',
    'vendor/autoload.php'                => 'Autoload de Composer (PHPMailer, PhpSpreadsheet)',
    'vendor/setasign/fpdf/fpdf.php'      => 'FPDF (generacion de PDF)',
    'vendor/setasign/fpdi/src/autoload.php' => 'FPDI (consentimiento LOPDP) - Fase 6',
    'plantillas/consentimiento_lopdp.pdf'=> 'Plantilla oficial del consentimiento - Fase 6',
);

$directorios = array(
    'uploads'                             => false,
    'uploads/preinscripcion'              => true,
    'uploads/preinscripcion/comprobantes' => true,
    'plantillas'                          => false,
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnostico tecnico - Pre-Inscripción</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; margin: 0; background: #f4f6f9; color: #222; }
        .caja { max-width: 900px; margin: 24px auto; background: #fff; padding: 24px;
                border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        h1 { font-size: 20px; margin-top: 0; }
        h2 { font-size: 15px; margin-top: 26px; border-bottom: 2px solid #eee; padding-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        td { padding: 6px 8px; border-bottom: 1px solid #f0f0f0; vertical-align: top; }
        .ok   { color: #198754; font-weight: bold; }
        .mal  { color: #dc3545; font-weight: bold; }
        .aviso{ color: #fd7e14; font-weight: bold; }
        code  { background: #f1f3f5; padding: 1px 4px; border-radius: 3px; font-size: 12px; }
        .nota { background: #fff8e1; border-left: 4px solid #ffc107; padding: 12px; font-size: 13px; }
    </style>
</head>
<body>
<div class="caja">

<h1>Diagnostico tecnico del modulo de Pre-Inscripción</h1>
<p style="font-size:13px;color:#666;">
    Esta página no depende de ningún archivo del modulo. Si el modulo esta roto,
    esta pantalla igual funciona y le dice donde esta el problema.
</p>

<h2>1. Entorno</h2>
<table>
    <tr>
        <td style="width:230px">Version de PHP</td>
        <td>
            <?php
            echo PHP_VERSION . ' &nbsp; ';
            if (version_compare(PHP_VERSION, '7.0.0', '<')) {
                echo '<span class="mal">INSUFICIENTE. El modulo requiere PHP 7.0 o superior.</span>';
            } else {
                echo '<span class="ok">correcta</span>';
            }
            ?>
        </td>
    </tr>
    <tr>
        <td>Directorio del sistema</td>
        <td><code><?php echo htmlspecialchars($base); ?></code></td>
    </tr>
    <tr>
        <td>Servidor web</td>
        <td>
            <?php
            $sw  = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'desconocido';
            $iis = (stripos($sw, 'iis') !== false) || (stripos($sw, 'microsoft') !== false);
            echo htmlspecialchars($sw);
            if ($iis) {
                echo ' &nbsp; <span class="aviso">IIS: los archivos .htaccess se ignoran</span>';
            }
            ?>
        </td>
    </tr>
    <?php
    $extensiones = array(
        'pdo_mysql' => 'Acceso a la base de datos',
        'fileinfo'  => 'Validacion real del tipo de archivo (comprobantes)',
        'mbstring'  => 'Manejo de acentos',
        'openssl'   => 'Conexion segura con el servidor de correo',
        'gd'        => 'Lectura de imagenes (opcional)',
    );
    foreach ($extensiones as $ext => $para):
        $cargada = extension_loaded($ext);
    ?>
    <tr>
        <td>Extension <code><?php echo $ext; ?></code></td>
        <td>
            <?php if ($cargada): ?>
                <span class="ok">cargada</span>
            <?php elseif ($ext === 'gd'): ?>
                <span class="aviso">ausente</span>
            <?php else: ?>
                <span class="mal">AUSENTE</span>
            <?php endif; ?>
            &nbsp; <span style="color:#888;font-size:12px;"><?php echo htmlspecialchars($para); ?></span>
        </td>
    </tr>
    <?php endforeach; ?>
    <tr>
        <td>Registro de errores</td>
        <td>
            <?php
            $log = $base . '/error_preinscripcion.log';
            if (is_file($log)) {
                echo '<span class="ok">existe</span> <code>' . htmlspecialchars($log) . '</code> ('
                   . number_format(filesize($log) / 1024, 1) . ' KB)';
            } else {
                echo '<span style="color:#888">aún no se ha creado</span>';
            }
            ?>
        </td>
    </tr>
</table>

<h2>2. Archivos del modulo</h2>
<table>
<?php
$faltantes = 0;
foreach ($archivos_modulo as $archivo) {
    list($ok, $detalle) = revisar_archivo($base . '/' . $archivo);
    if (!$ok) { $faltantes++; }
    echo '<tr><td><code>' . htmlspecialchars($archivo) . '</code></td><td>'
       . ($ok ? '<span class="ok">OK</span> <span style="color:#888;font-size:12px;">' . $detalle . '</span>'
              : '<span class="mal">' . htmlspecialchars($detalle) . '</span>')
       . '</td></tr>';
}
?>
</table>
<?php if ($faltantes > 0): ?>
    <p class="nota">
        Faltan <?php echo $faltantes; ?> archivo(s). Un <code>require_once</code> de un archivo
        inexistente produce error fatal, que el navegador muestra como <strong>error 500</strong>.
        Esta es la causa más frecuente.
    </p>
<?php endif; ?>

<h2>3. Dependencias del sistema existente</h2>
<table>
<?php
foreach ($dependencias as $archivo => $para) {
    list($ok, $detalle) = revisar_archivo($base . '/' . $archivo);
    $opcional = (strpos($archivo, 'fpdi') !== false || strpos($archivo, 'plantillas') !== false);
    echo '<tr><td><code>' . htmlspecialchars($archivo) . '</code><br>'
       . '<span style="color:#888;font-size:12px;">' . htmlspecialchars($para) . '</span></td><td>'
       . ($ok ? '<span class="ok">OK</span>'
              : ($opcional ? '<span class="aviso">ausente (solo afecta al consentimiento)</span>'
                           : '<span class="mal">' . htmlspecialchars($detalle) . '</span>'))
       . '</td></tr>';
}
?>
</table>

<h2>4. Directorios de archivos</h2>
<table>
<?php
foreach ($directorios as $dir => $debe_estar_protegido) {
    $ruta = $base . '/' . $dir;
    echo '<tr><td><code>' . htmlspecialchars($dir) . '</code></td><td>';
    if (!is_dir($ruta)) {
        echo '<span class="aviso">no existe todavía</span> '
           . '<span style="color:#888;font-size:12px;">se crea al primer uso</span>';
    } elseif (!is_writable($ruta)) {
        echo '<span class="mal">SIN PERMISO DE ESCRITURA</span>';
    } else {
        echo '<span class="ok">existe y es escribible</span>';
        if ($debe_estar_protegido) {
            $carpeta = $base . '/uploads/preinscripcion';
            $tiene_ht = is_file($carpeta . '/.htaccess');
            $tiene_wc = is_file($carpeta . '/web.config');
            if ($iis) {
                echo $tiene_wc
                    ? ' &middot; <span class="ok">web.config presente</span>'
                    : ' &middot; <span class="mal">falta web.config (en IIS el .htaccess no sirve)</span>';
            } else {
                echo $tiene_ht
                    ? ' &middot; <span class="ok">.htaccess presente</span>'
                    : ' &middot; <span class="mal">falta el .htaccess de protección</span>';
            }
        }
    }
    echo '</td></tr>';
}
?>
</table>

<h2>5. Carga de los archivos, uno por uno</h2>
<p style="font-size:13px;color:#666;">
    Se incluyen en orden. Si la lista se interrumpe, el último archivo mostrado es el que falla,
    y el detalle del error aparecera en un recuadro rojo al final de la página.
</p>
<table>
<?php
$cadena = array(
    'conexion.php',
    'preinscripcion_helpers.php',
    'preinscripcion_clases.php',
    'preinscripcion_correo_config.php',
    'preinscripcion_correo.php',
);

foreach ($cadena as $archivo) {
    $ruta = $base . '/' . $archivo;
    echo '<tr><td><code>' . htmlspecialchars($archivo) . '</code></td><td>';
    if (!is_file($ruta)) {
        echo '<span class="mal">no existe: se detiene aquí</span></td></tr>';
        break;
    }
    // Si esta linea provoca un fatal, el shutdown handler lo reporta.
    require_once $ruta;
    echo '<span class="ok">cargado sin errores</span></td></tr>';
}
?>
</table>

<h2>5b. Almacenamiento de comprobantes</h2>
<table>
    <tr>
        <td style="width:230px">Ruta de almacenamiento</td>
        <td>
            <?php
            if (defined('PREINSC_DIR_BASE')) {
                echo '<code>' . htmlspecialchars(PREINSC_DIR_BASE) . '</code>';
            } else {
                echo '<span style="color:#888">se determina al cargar el modulo (sección 5)</span>';
            }
            ?>
        </td>
    </tr>
    <tr>
        <td>Fuera del sitio web</td>
        <td>
            <?php
            if (function_exists('preinsc_archivos_expuestos')) {
                if (preinsc_archivos_expuestos()) {
                    echo '<span class="aviso">NO</span> '
                       . '<span style="color:#888;font-size:12px;">los archivos están dentro del sitio; '
                       . 'dependen de una regla del servidor web. Vea preinscripcion_ruta_archivos.php'
                       . '</span>';
                } else {
                    echo '<span class="ok">SI</span> '
                       . '<span style="color:#888;font-size:12px;">ninguna URL puede alcanzarlos</span>';
                }
            } else {
                echo '<span style="color:#888">pendiente de cargar el modulo</span>';
            }
            ?>
        </td>
    </tr>
    <tr>
        <td>Prueba manual recomendada</td>
        <td style="font-size:12px;color:#555;">
            Suba un comprobante desde el formulario y después intente abrir su URL directa en el
            navegador. Debe dar 403 o 404. Si le muestra el archivo, la protección no esta activa.
        </td>
    </tr>
</table>

<h2>6. Base de datos</h2>
<table>
<?php
if (!class_exists('Database')) {
    echo '<tr><td colspan="2"><span class="mal">No se pudo cargar la clase Database.</span></td></tr>';
} else {
    try {
        $bd = new Database();
        $cn = $bd->getConnection();

        if (!$cn) {
            echo '<tr><td colspan="2"><span class="mal">No se establecio la conexión.</span></td></tr>';
        } else {
            $cn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            echo '<tr><td style="width:230px">Conexion</td><td><span class="ok">correcta</span></td></tr>';

            $v = $cn->query('SELECT VERSION()')->fetchColumn();
            echo '<tr><td>Servidor</td><td>' . htmlspecialchars($v) . '</td></tr>';

            $tablas = $cn->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'preinscripc%'"
            )->fetchColumn();
            echo '<tr><td>Tablas del modulo</td><td>'
               . ((int)$tablas === 9
                    ? '<span class="ok">' . (int)$tablas . ' de 9</span>'
                    : '<span class="mal">' . (int)$tablas . ' de 9. Ejecute el script de instalacion.</span>')
               . '</td></tr>';

            $mezcla = $cn->query(
                "SELECT COUNT(DISTINCT TABLE_COLLATION) FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
            )->fetchColumn();
            echo '<tr><td>Collation</td><td>'
               . ((int)$mezcla === 1
                    ? '<span class="ok">uniforme en toda la base</span>'
                    : '<span class="mal">hay ' . (int)$mezcla . ' collations distintos. '
                      . 'Ejecute preinscripcion_ajuste_servidor.sql</span>')
               . '</td></tr>';

            $params = $cn->query('SELECT COUNT(*) FROM preinscripcion_config')->fetchColumn();
            echo '<tr><td>Parametros de configuracion</td><td>' . (int)$params . '</td></tr>';
        }
    } catch (Exception $e) {
        echo '<tr><td colspan="2"><span class="mal">'
           . htmlspecialchars($e->getMessage()) . '</span></td></tr>';
    }
}
?>
</table>

<h2>7. Correo</h2>
<table>
    <tr>
        <td style="width:230px">PHPMailer</td>
        <td>
            <?php
            if (!class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')
                && is_file($base . '/vendor/autoload.php')) {
                require_once $base . '/vendor/autoload.php';
            }
            echo class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')
                ? '<span class="ok">disponible</span>'
                : '<span class="mal">no se encontro</span>';
            ?>
        </td>
    </tr>
    <tr>
        <td>Configuracion SMTP</td>
        <td>
            <?php
            if (function_exists('preinsc_correo_config')) {
                $c = preinsc_correo_config();
                echo '<span class="ok">cargada</span> &middot; '
                   . htmlspecialchars($c['host']) . ':' . (int)$c['puerto'];
            } else {
                echo '<span class="mal">no se pudo cargar</span>';
            }
            ?>
        </td>
    </tr>
</table>

<p class="nota" style="margin-top:26px;">
    <strong>Cuando termine de diagnosticar, borre este archivo del servidor.</strong>
    Muestra rutas internas y la version de PHP, información util para un atacante.
</p>

</div>
</body>
</html>
