<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_probar_correo.php
 *  Comprobacion de la configuracion SMTP y de los parametros del modulo
 * =====================================================================
 *
 *  Herramienta de diagnostico para Secretaria. Permite verificar que las
 *  notificaciones funcionan ANTES de abrir el formulario al publico, en
 *  lugar de descubrirlo cuando una familia no recibe su codigo.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_correo.php';

preinsc_requiere_perfil(array('secretaria'));

$mensaje = '';
$tipo_mensaje = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
        $mensaje = 'La sesión expiró. Vuelva a intentarlo.';
        $tipo_mensaje = 'danger';
    } else {
        $destino = preinsc_limpiar(isset($_POST['destino']) ? $_POST['destino'] : '', 120);

        if (!preinsc_validar_email($destino)) {
            $mensaje = 'Ingrese una dirección de correo valida.';
            $tipo_mensaje = 'warning';
        } elseif (PreinscripcionCorreo::prueba($destino)) {
            $mensaje = 'Mensaje enviado a ' . $destino
                     . '. Revise la bandeja de entrada y la carpeta de correo no deseado.';
            $tipo_mensaje = 'success';
        } else {
            $mensaje = 'No se pudo enviar el mensaje. Revise el archivo '
                     . 'error_preinscripcion.log para ver el detalle del fallo.';
            $tipo_mensaje = 'danger';
        }
    }
}

/* ---------------------------------------------------------------------
 *  Diagnostico del entorno
 * ------------------------------------------------------------------- */
$config = preinsc_correo_config();

$phpmailer_ok = class_exists('\\PHPMailer\\PHPMailer\\PHPMailer');
if (!$phpmailer_ok && is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    $phpmailer_ok = class_exists('\\PHPMailer\\PHPMailer\\PHPMailer');
}

$url_base = trim((string)PreinscripcionConfig::obtener('url_base', ''));

$comprobaciones = array(
    array(
        'PHPMailer disponible',
        $phpmailer_ok,
        $phpmailer_ok ? 'Cargado desde vendor/' : 'No se encontro vendor/autoload.php',
    ),
    array(
        'Notificaciones habilitadas',
        PreinscripcionConfig::booleano('correo_notificaciones_activo', true),
        'Parametro correo_notificaciones_activo',
    ),
    array(
        'Configuracion fuera del docroot',
        is_file(PREINSC_CORREO_EXTERNO),
        is_file(PREINSC_CORREO_EXTERNO)
            ? 'Se esta usando ' . PREINSC_CORREO_EXTERNO
            : 'Recomendado, no obligatorio. Se usan los valores del archivo local.',
    ),
    array(
        'Dirección base configurada',
        ($url_base !== ''),
        $url_base !== ''
            ? $url_base
            : 'Sin url_base los enlaces del correo pueden salir incompletos.',
    ),
    array(
        'Directorio de archivos protegido',
        is_file(PREINSC_DIR_BASE . '/.htaccess'),
        is_file(PREINSC_DIR_BASE . '/.htaccess')
            ? 'uploads/preinscripcion/.htaccess presente'
            : 'Falta el .htaccess de protección',
    ),
    array(
        'Formulario público abierto',
        PreinscripcionConfig::abierta(),
        'Parametro preinscripcion_abierta',
    ),
);

$cuentas = PreinscripcionConfig::cuentasBancarias();
$cursos  = PreinscripcionConfig::cursosHabilitados();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnostico de Pre-Inscripción</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="secretaria_preinscripcion.php">Pre-Inscripción</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <h4>Diagnostico del modulo de Pre-Inscripción</h4>
            <p class="text-muted small">
                Verifique estos puntos antes de publicar el formulario a los representantes.
            </p>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?>">
                    <?php echo preinsc_e($mensaje); ?>
                </div>
            <?php endif; ?>

            <!-- Comprobaciones -->
            <div class="card mb-3">
                <div class="card-header fw-bold">Estado del entorno</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <tbody>
                        <?php foreach ($comprobaciones as $c): ?>
                            <tr>
                                <td style="width:40px" class="text-center">
                                    <?php if ($c[1]): ?>
                                        <span class="badge bg-success">&check;</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">!</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo preinsc_e($c[0]); ?>
                                    <div class="small text-muted"><?php echo preinsc_e($c[2]); ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Prueba de envio -->
            <div class="card mb-3">
                <div class="card-header fw-bold">Enviar correo de prueba</div>
                <div class="card-body">
                    <p class="small text-muted">
                        Servidor: <?php echo preinsc_e($config['host']); ?>:<?php echo (int)$config['puerto']; ?>
                        &middot; Cuenta: <?php echo preinsc_e($config['usuario']); ?>
                    </p>
                    <form method="POST" class="row g-2">
                        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
                        <div class="col-md-8">
                            <input type="email" class="form-control" name="destino"
                                   placeholder="correo@ejemplo.com" required>
                        </div>
                        <div class="col-md-4 d-grid">
                            <button type="submit" class="btn btn-primary">Enviar prueba</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Parametros -->
            <div class="card mb-3">
                <div class="card-header fw-bold">Cuentas bancarias publicadas</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr><th>Banco</th><th>Tipo</th><th>Número</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($cuentas as $c): ?>
                            <tr>
                                <td><?php echo preinsc_e($c['banco']); ?></td>
                                <td><?php echo preinsc_e($c['tipo']); ?></td>
                                <td><?php echo preinsc_e($c['numero']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-bold">
                    Cursos ofertados
                    <span class="badge bg-secondary"><?php echo count($cursos); ?></span>
                </div>
                <div class="card-body">
                    <?php foreach ($cursos as $curso): ?>
                        <span class="badge bg-light text-dark border me-1 mb-1">
                            <?php echo preinsc_e($curso); ?>
                        </span>
                    <?php endforeach; ?>
                    <div class="form-text mt-2">
                        Estos valores deben coincidir exactamente con los de
                        <code>estudiantes.curso_ingreso</code>. Se administran desde el
                        parametro <code>cursos_habilitados</code>.
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">Enlace público</div>
                <div class="card-body">
                    <?php
                    $enlace = $url_base !== ''
                        ? $url_base . '/preinscripcion.php'
                        : 'preinscripcion.php';
                    ?>
                    <p class="small text-muted mb-2">
                        Esta es la dirección que se comparte con los representantes:
                    </p>
                    <code><?php echo preinsc_e($enlace); ?></code>
                    <div class="mt-2">
                        <a href="preinscripcion.php" class="btn btn-sm btn-outline-primary"
                           target="_blank" rel="noopener">Abrir el formulario</a>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
</body>
</html>
