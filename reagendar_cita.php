<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

$mensaje = '';
$cita_id = isset($_GET['id']) ? $_GET['id'] : null;

// Definir los horarios disponibles
$horarios_disponibles = [
    '10:00:00' => '10:00 - 11:00',
    '11:00:00' => '11:00 - 12:00',
    '12:00:00' => '12:00 - 13:00'
];

// Función para obtener las próximas fechas disponibles (Lunes a Jueves)
function obtenerProximasFechasDisponibles($cantidad = 10) {
    $fechas = [];
    $fecha = new DateTime();
    while (count($fechas) < $cantidad) {
        $fecha->modify('+1 day');
        $dia_semana = $fecha->format('N');
        if ($dia_semana >= 1 && $dia_semana <= 4) { // 1 (Lunes) a 4 (Jueves)
            $fechas[] = $fecha->format('Y-m-d');
        }
    }
    return $fechas;
}

$fechas_disponibles = obtenerProximasFechasDisponibles();

// Obtener citas ya agendadas
$citas_agendadas = $dece->obtenerCitasAgendadas();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['nueva_fecha']) && isset($_POST['nueva_hora'])) {
    $nueva_fecha = $_POST['nueva_fecha'];
    $nueva_hora = $_POST['nueva_hora'];
    
    // Combinar fecha y hora
    $nueva_fecha_hora = date('Y-m-d H:i:s', strtotime("$nueva_fecha $nueva_hora"));
    
    $resultado = $dece->reagendarCita($cita_id, $nueva_fecha_hora);
    if ($resultado) {
        $mensaje = "La cita ha sido reagendada exitosamente.";
        
        // Obtener información de la cita y el estudiante
        $info_cita = $dece->obtenerInfoCitaEstudiante($cita_id);
        
        if ($info_cita) {
            // Enviar correo electrónico
            $mail = new PHPMailer(true);
            try {
                // Configuración del servidor
                $mail->isSMTP();
                $mail->Host       = 'smtp-hve.office365.com'; // Reemplaza con tu servidor SMTP
                $mail->SMTPAuth   = true;
                $mail->Username   = 'correo@ejemplo.edu.ec'; // Reemplaza con tu usuario SMTP
                $mail->Password   = 'CAMBIAR_CLAVE'; // Reemplaza con tu contraseña SMTP
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                // Configuración de codificación
                $mail->CharSet = 'UTF-8';
                $mail->Encoding = 'base64';

                // Destinatarios
                $mail->setFrom('correo@ejemplo.edu.ec', '=?UTF-8?B?'.base64_encode('Departamento de Consejería Estudiantil (DECE) UEE').'?=');
                if ($info_cita['email_padre']) {
                    $mail->addAddress($info_cita['email_padre']);
                }
                if ($info_cita['email_madre']) {
                    $mail->addAddress($info_cita['email_madre']);
                }

                // Contenido
                $mail->isHTML(true);
                $mail->Subject = '=?UTF-8?B?'.base64_encode('Cita DECE Reagendada - UEE').'?=';
                $mail->Body    = "
                    <html>
                    <head>
                        <meta charset='UTF-8'>
                    </head>
                    <body>
                        <p>Estimado Padre de Familia.</p>
                        <p>Reciba un cordial saludo de quienes conformamos la Unidad Educativa Fiscomisional 'Ejemplo'</p>
                        <p>Por este medio se le notifica que la cita para el departamento DECE del estudiante {$info_cita['nombres']} {$info_cita['apellidos']} ha sido reagendada.</p>
                        <p><b>Nueva fecha y hora:</b> {$nueva_fecha_hora}</p>
                        <p>Por favor, asegúrese de asistir con su representado puntualmente</p>
                        <p>Este correo ha sido generado de forma automática. Por favor, NO RESPONDA a esta dirección.</p>
                        <h6><span style='color: #ff0000;'><strong>ATENCIÓN:</strong> Este mensaje no se puede responder. Si responde no llegará al remitente debido a que el centro ha deshabilitado la opción de responder a estos correos. Cualquier duda póngase en contacto con su centro.</span></h6>
                    </body>
                    </html>
                ";

                $mail->send();
                $mensaje .= " Se ha enviado un correo electrónico de notificación.";
            } catch (Exception $e) {
                $mensaje .= " No se pudo enviar el correo electrónico: {$mail->ErrorInfo}";
            }
        }
        
        header("Location: dece_dashboard.php");
        exit();
    } else {
        $mensaje = "Hubo un error al intentar reagendar la cita.";
    }
}

$cita = $cita_id ? $dece->obtenerInfoCitaEstudiante($cita_id) : null;
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reagendar Cita - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="dece_dashboard.php">DECE</a>
            <div class="navbar-nav">
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Reagendar Cita</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>
        <?php if ($cita): ?>
            <form method="POST" action="">
                <div class="mb-3">
                    <label for="estudiante" class="form-label">Estudiante</label>
                    <input type="text" class="form-control" id="estudiante" value="<?php echo htmlspecialchars($cita['nombres'] . ' ' . $cita['apellidos']); ?>" readonly>
                </div>
                <div class="mb-3">
                    <label for="fecha_actual" class="form-label">Fecha y Hora Actual</label>
                    <input type="text" class="form-control" id="fecha_actual" value="<?php echo htmlspecialchars($cita['fecha_hora']); ?>" readonly>
                </div>
                <div class="mb-3">
                    <label for="nueva_fecha" class="form-label">Nueva Fecha</label>
                    <select class="form-select" id="nueva_fecha" name="nueva_fecha" required>
                        <option value="">Seleccione una fecha</option>
                        <?php foreach ($fechas_disponibles as $fecha): ?>
                            <option value="<?php echo $fecha; ?>"><?php echo $fecha; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="nueva_hora" class="form-label">Nueva Hora</label>
                    <select class="form-select" id="nueva_hora" name="nueva_hora" required>
                        <option value="">Seleccione un horario</option>
                        <?php foreach ($horarios_disponibles as $valor => $etiqueta): ?>
                            <option value="<?php echo $valor; ?>"><?php echo $etiqueta; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Reagendar Cita</button>
            </form>
        <?php else: ?>
            <p>No se encontró la cita especificada.</p>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Convertir las citas agendadas de PHP a JavaScript
    var citasAgendadas = <?php echo json_encode($citas_agendadas); ?>;

    // Función para verificar si una fecha y hora están disponibles
    function esFechaHoraDisponible(fecha, hora) {
        var fechaHora = fecha + ' ' + hora;
        return !citasAgendadas.includes(fechaHora);
    }

    // Función para actualizar las opciones de hora disponibles
    function actualizarHorasDisponibles() {
        var fechaSeleccionada = document.getElementById('nueva_fecha').value;
        var selectHora = document.getElementById('nueva_hora');
        var opciones = selectHora.options;

        for (var i = 1; i < opciones.length; i++) {
            var horaValue = opciones[i].value;
            if (!esFechaHoraDisponible(fechaSeleccionada, horaValue)) {
                opciones[i].disabled = true;
            } else {
                opciones[i].disabled = false;
            }
        }
    }

    // Escuchar cambios en la selección de fecha
    document.getElementById('nueva_fecha').addEventListener('change', actualizarHorasDisponibles);

    // Inicializar las horas disponibles al cargar la página
    window.addEventListener('load', actualizarHorasDisponibles);
    </script>
</body>
</html>