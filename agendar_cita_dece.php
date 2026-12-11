<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// Horarios publicados por el DECE (mismos cupos y regla de 48 horas que
// registrar_inscripcion.php y la pre-inscripcion en linea).
require_once __DIR__ . '/secretaria_cita_dece_inscripcion.php';

// Verificar si el usuario ha iniciado sesión y es una secretaria
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

$mensaje = '';

// Obtener la lista de estudiantes sin cita y sin entrevista
$estudiantes = $secretaria->obtenerEstudiantesSinCitaYEntrevista();

// Obtener las citas pendientes del DECE
$citas_pendientes = $secretaria->obtenerCitasPendientesDECE();

// Obtener las citas ya agendadas
$citas_agendadas = $secretaria->obtenerCitasAgendadas();


// Manejar el envío del formulario para agendar cita
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $estudiante_id = isset($_POST['estudiante_id']) ? (int)$_POST['estudiante_id'] : 0;
    $horario_dece_id = isset($_POST['horario_dece_id']) ? (int)$_POST['horario_dece_id'] : 0;

    // La cita solo puede caer en un horario publicado por el DECE: se ocupa
    // el cupo y se crea la cita en una sola operacion (sci_asignar_cita).
    $cita = sci_asignar_cita($db, $estudiante_id, $horario_dece_id);
    $resultado = $cita['ok'];
    $fecha = $resultado ? $cita['fecha'] : '';
    $hora  = $resultado ? $cita['hora'] : '';

    if ($resultado) {
        $mensaje = "Cita agendada con éxito.";

        // Obtener información del estudiante
        $estudiante = $secretaria->obtenerEstudiantePorId($estudiante_id);

        // Enviar correo electrónico a los padres
        if ($estudiante && ($estudiante['email_padre'] || $estudiante['email_madre'])) {
            $mail = new PHPMailer(true);
            try {
                // Configuración del servidor
                $mail->isSMTP();
                $mail->Host       = 'smtp.office365.com'; // Reemplaza con tu servidor SMTP
                $mail->SMTPAuth   = true;
                $mail->Username   = 'correo@ejemplo.edu.ec'; // Reemplaza con tu usuario SMTP
                $mail->Password   = 'CAMBIAR_CLAVE'; // Reemplaza con tu contraseña SMTP
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->CharSet = 'UTF-8';
                $mail->Encoding = 'base64';

                // Destinatarios
                $mail->setFrom('correo@ejemplo.edu.ec', '=?UTF-8?B?'.base64_encode('Secretaría UEE').'?=');
                if ($estudiante['email_padre']) {
                    $mail->addAddress($estudiante['email_padre']);
                }
                if ($estudiante['email_madre']) {
                    $mail->addAddress($estudiante['email_madre']);
                }

                // Temario de la evaluación de conocimiento y avisos (temario_evaluacion.php)
                $t_ini = '';
                $t_eval = '';
                $t_fin = '';
                if (is_file(__DIR__ . '/temario_evaluacion.php')) {
                    require_once __DIR__ . '/temario_evaluacion.php';
                    $con_temario = temario_adjuntar($mail, $estudiante['curso_ingreso'] ?? null);
                    $t_ini  = temario_html_aviso_inicio();
                    $t_eval = temario_aplica($estudiante['curso_ingreso'] ?? null) ? temario_html_evaluacion($con_temario) : '';
                    $t_fin  = temario_html_aviso_final();
                }

                // Contenido
                $mail->isHTML(true);
                $mail->Subject = '=?UTF-8?B?'.base64_encode('UNIDAD EDUCATIVA FISCOMISIONAL EJEMPLO - Cita DECE Agendada').'?=';
                $mail->Body    = "<html>
                                    <head>
                                        <meta charset='UTF-8'>
                                    </head>
                                    <body>
                                    {$t_ini}
                                    <p>Estimado Padre de Familia.</p>
                                    <p><br />Nos complace mucho recibir la inscripci&oacute;n de su representado en la Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;. Sabemos lo importante que es para ustedes el proceso de educaci&oacute;n de sus hijos, y estamos emocionados de que nos hayan elegido como una opci&oacute;n para acompa&ntilde;arlos en esta etapa.<br />Continuando con nuestro proceso de admisi&oacute;n se ha agendado su cita para la Entrevista con el DECE.</p>
                                    <p><br /><strong>DETALLE DE FECHA Y HORA.</strong></p>
                                    <table style='height: 69px;' width='528' border='1'>
                                    <tbody>
                                    <tr>
                                    <td style='width: 200px; text-align: center;'><strong>Alumno</strong></td>
                                    <td style='width: 200px; text-align: center;'><strong>Fecha</strong></td>
                                    <td style='width: 200px; text-align: center;'><strong>Hora</strong></td>
                                    </tr>
                                    <tr>
                                    <td style='width: 200px; text-align: center;'>{$estudiante['nombres']} {$estudiante['apellidos']}</td>
                                    <td style='width: 200px; text-align: center;'>{$fecha}</td>
                                    <td style='width: 200px; text-align: center;'>{$hora}</td>
                                    </tr>
                                    </tbody>
                                    </table>
                                    {$t_eval}
                                    <p><br />Nuestro equipo est&aacute; comprometido en ofrecer un ambiente acad&eacute;mico que promueve el crecimiento, el aprendizaje y el desarrollo integral de cada estudiante.</p>
                                    <p>A medida que avanza el proceso de admisi&oacute;n, estaremos atentos para brindarles toda la informaci&oacute;n y asistencia que necesiten.</p>
                                    {$t_fin}
                                    <p>Con afecto,</p>
                                    <p><strong>Dpto. de Secretar&iacute;a</strong><br /><strong>Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;</strong></p>
                                    <p><strong>CONTACTO:</strong><br /><strong>Wsp:</strong> 0990000000<br /><strong>Email:</strong> correo@ejemplo.edu.ec &ndash; correo@ejemplo.edu.ec<br /></p>
                                    <p>Este correo ha sido generado de forma autom&aacute;tica. Por favor, NO RESPONDA a esta direcci&oacute;n.</p>
                                    <h6><span style='color: #ff0000;'><strong>ATENCI&Oacute;N:</strong> Este mensaje no se puede responder. Si responde no llegar&aacute; al remitente debido a que el centro ha deshabilitado la opci&oacute;n de responder a estos correos. Cualquier duda p&oacute;ngase en contacto&nbsp;con&nbsp;su&nbsp;centro.</span></h6>
                                    </body>
                                    </html>";

                $mail->send();
                $mensaje .= " Se ha enviado un correo electrónico a los padres.";
                header("Refresh:2");
            } catch (Exception $e) {
                $mensaje .= " No se pudo enviar el correo electrónico: {$mail->ErrorInfo}";
            }
        }
    } else {
        $mensaje = "No se pudo agendar la cita: " . sci_mensaje_error($cita['motivo']) . ".";
    }

}

// Horarios del DECE con cupo, desde 48 horas en adelante. Se consultan
// despues de procesar el formulario para reflejar el cupo recien ocupado.
$horarios_dece = sci_horarios_disponibles($db, isset($_SESSION['periodo_id']) ? $_SESSION['periodo_id'] : null);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agendar Cita DECE - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
                <a class="nav-link" href="registrar_inscripcion.php">Registrar Inscripción</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Agendar Cita DECE</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <h3 class="mt-4">Citas Pendientes del DECE</h3>
        <?php if (empty($citas_pendientes)): ?>
            <p>No hay citas pendientes en el DECE.</p>
        <?php else: ?>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Estudiante</th>
                        <th>Fecha y Hora</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($citas_pendientes as $cita): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cita['nombre_estudiante']); ?></td>
                            <td><?php echo htmlspecialchars($cita['fecha_hora']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Agendar Nueva Cita</h2>
        <form method="POST" action="">
            <div class="mb-3">
                <label for="estudiante_id" class="form-label">Estudiante</label>
                <select class="form-select" id="estudiante_id" name="estudiante_id" required>
                    <option value="">Seleccione un estudiante</option>
                    <?php foreach ($estudiantes as $estudiante): ?>
                        <option value="<?php echo $estudiante['id']; ?>">
                            <?php echo htmlspecialchars($estudiante['nombre_completo']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="horario_dece_id" class="form-label">Cita con el DECE</label>
                <?php if (empty($horarios_dece)): ?>
                    <div class="alert alert-warning mb-0">
                        El DECE no tiene horarios disponibles con cupo a partir de 48 horas.
                        Solicite al DECE que publique horarios en &laquo;Horarios de Pre-Inscripción&raquo;.
                    </div>
                <?php else: ?>
                    <select class="form-select" id="horario_dece_id" name="horario_dece_id" required>
                        <option value="">Seleccione un horario</option>
                        <?php foreach ($horarios_dece as $h): ?>
                            <option value="<?php echo (int)$h['id']; ?>"><?php echo htmlspecialchars(sci_etiqueta_horario($h)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        Solo se muestran los horarios publicados por el DECE que tienen cupo,
                        con un mínimo de 48 horas de anticipación.
                    </div>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary" <?php echo empty($horarios_dece) ? 'disabled' : ''; ?>>Agendar Cita</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>