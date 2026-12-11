<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    echo json_encode(['success' => false, 'message' => 'Acceso denegado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$database = new Database();
$db = $database->getConnection();

$estudiante_id = $_POST['estudiante_id'] ?? null;
$fecha_cita = $_POST['fecha_cita'] ?? null;
$hora_cita = $_POST['hora_cita'] ?? null;

if (!$estudiante_id || !$fecha_cita || !$hora_cita) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

// Combinar fecha y hora
$fecha_hora = date('Y-m-d H:i:s', strtotime("$fecha_cita $hora_cita"));

// Verificar que el estudiante no tenga ya una cita
$query_verificar = "SELECT COUNT(*) FROM citas_dece WHERE estudiante_id = :estudiante_id";
$stmt_verificar = $db->prepare($query_verificar);
$stmt_verificar->execute(['estudiante_id' => $estudiante_id]);
$tiene_cita = $stmt_verificar->fetchColumn();

if ($tiene_cita > 0) {
    echo json_encode(['success' => false, 'message' => 'El estudiante ya tiene una cita registrada']);
    exit;
}

// Insertar la cita
$query = "INSERT INTO citas_dece (estudiante_id, fecha_hora, estado) VALUES (:estudiante_id, :fecha_hora, 'pendiente')";
$stmt = $db->prepare($query);

try {
    $resultado = $stmt->execute([
        'estudiante_id' => $estudiante_id,
        'fecha_hora' => $fecha_hora
    ]);

    if ($resultado) {
        // Obtener información del estudiante para el correo
        $query_estudiante = "SELECT nombres, apellidos, email_padre, email_madre FROM estudiantes WHERE id = :id";
        $stmt_estudiante = $db->prepare($query_estudiante);
        $stmt_estudiante->execute(['id' => $estudiante_id]);
        $estudiante = $stmt_estudiante->fetch(PDO::FETCH_ASSOC);

        // Intentar enviar correo electrónico
        $correo_enviado = false;
        if ($estudiante && ($estudiante['email_padre'] || $estudiante['email_madre'])) {
            $mail = new PHPMailer(true);
            try {
                // Configuración del servidor
                $mail->isSMTP();
                $mail->Host       = 'smtp.office365.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'correo@ejemplo.edu.ec';
                $mail->Password   = 'CAMBIAR_CLAVE';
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
                    $con_temario = temario_adjuntar($mail, $_SESSION['periodo_id'] ?? null);
                    $t_ini  = temario_html_aviso_inicio();
                    $t_eval = temario_html_evaluacion($con_temario);
                    $t_fin  = temario_html_aviso_final();
                }

                // Contenido
                $mail->isHTML(true);
                $mail->Subject = '=?UTF-8?B?'.base64_encode('UNIDAD EDUCATIVA FISCOMISIONAL EJEMPLO - Cita DECE Agendada').'?=';
                $mail->Body = "<html>
                    <head>
                        <meta charset='UTF-8'>
                    </head>
                    <body>
                        {$t_ini}
                        <p>Estimado Padre de Familia.</p>
                        <p><br />Nos complace mucho recibir la inscripción de su representado en la Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;. Sabemos lo importante que es para ustedes el proceso de educación de sus hijos, y estamos emocionados de que nos hayan elegido como una opción para acompañarlos en esta etapa.<br />Continuando con nuestro proceso de admisión se ha agendado su cita para la Entrevista con el DECE.</p>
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
                                    <td style='width: 200px; text-align: center;'>{$fecha_cita}</td>
                                    <td style='width: 200px; text-align: center;'>{$hora_cita}</td>
                                </tr>
                            </tbody>
                        </table>
                        {$t_eval}
                        <p><br />Nuestro equipo está comprometido en ofrecer un ambiente académico que promueve el crecimiento, el aprendizaje y el desarrollo integral de cada estudiante.</p>
                        <p>A medida que avanza el proceso de admisión, estaremos atentos para brindarles toda la información y asistencia que necesiten.</p>
                        {$t_fin}
                        <p>Con afecto,</p>
                        <p><strong>Dpto. de Secretaría</strong><br /><strong>Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;</strong></p>
                        <p><strong>CONTACTO:</strong><br /><strong>Wsp:</strong> 0990000000<br /><strong>Email:</strong> correo@ejemplo.edu.ec – correo@ejemplo.edu.ec<br /></p>
                        <p>Este correo ha sido generado de forma automática. Por favor, NO RESPONDA a esta dirección.</p>
                        <h6><span style='color: #ff0000;'><strong>ATENCIÓN:</strong> Este mensaje no se puede responder. Si responde no llegará al remitente debido a que el centro ha deshabilitado la opción de responder a estos correos. Cualquier duda póngase en contacto&nbsp;con&nbsp;su&nbsp;centro.</span></h6>
                    </body>
                </html>";

                $mail->send();
                $correo_enviado = true;
            } catch (Exception $e) {
                // No detener el proceso si falla el correo
                error_log("Error al enviar correo: " . $mail->ErrorInfo);
            }
        }

        $mensaje_final = "Cita agendada con éxito.";
        if ($correo_enviado) {
            $mensaje_final .= " Se ha enviado un correo electrónico de notificación.";
        }

        echo json_encode(['success' => true, 'message' => $mensaje_final]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al guardar la cita']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error en la base de datos: ' . $e->getMessage()]);
}