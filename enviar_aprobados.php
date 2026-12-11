<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// Verificar si el usuario ha iniciado sesión y es una secretaria
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

$mensaje = '';
$tipo_mensaje = '';

$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;

/* ---------------------------------------------------------------------
 *  Período lectivo de la sesión (para el texto del correo)
 * ------------------------------------------------------------------- */
$anio_lectivo = '2026-2027';
if ($periodo_id > 0) {
    $stmt_p = $db->prepare("SELECT nombre, anio_inicio FROM periodos_lectivos WHERE id = ?");
    if ($stmt_p && $stmt_p->execute([$periodo_id])) {
        $p = $stmt_p->fetch(PDO::FETCH_ASSOC);
        if ($p) {
            if (!empty($p['anio_inicio'])) {
                $anio_lectivo = (int)$p['anio_inicio'] . '-' . ((int)$p['anio_inicio'] + 1);
            } elseif (!empty($p['nombre'])) {
                $anio_lectivo = $p['nombre'];
            }
        }
    }
}

/* ---------------------------------------------------------------------
 *  Registro de envíos (tabla envios_aprobados)
 * ------------------------------------------------------------------- */
$registro_disponible = false;
$chk = $db->query("SHOW TABLES LIKE 'envios_aprobados'");
if ($chk !== false && $chk->fetch()) {
    $registro_disponible = true;
}

/** Guarda un intento de envío. Nunca interrumpe el envío de correos. */
function registrar_envio($db, $disponible, array $datos)
{
    if (!$disponible) {
        return;
    }
    try {
        $stmt = $db->prepare("INSERT INTO envios_aprobados
            (estudiante_id, periodo_id, tipo_mensaje, fecha_cita, hora_cita, destinatarios,
             resultado, detalle, usuario_id, usuario_nombre, fecha_envio)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        if ($stmt) {
            $stmt->execute([
                $datos['estudiante_id'],
                $datos['periodo_id'],
                $datos['tipo_mensaje'],
                $datos['fecha_cita'],
                $datos['hora_cita'],
                $datos['destinatarios'] !== '' ? $datos['destinatarios'] : null,
                $datos['resultado'],
                $datos['detalle'] !== '' ? mb_substr($datos['detalle'], 0, 500) : null,
                isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                isset($_SESSION['username']) ? mb_substr((string)$_SESSION['username'], 0, 150) : null,
            ]);
        }
    } catch (Throwable $e) {
        error_log('enviar_aprobados: no se pudo registrar el envío: ' . $e->getMessage());
    }
}

// Mensaje del último envío (patrón Post/Redirect/Get: al recargar no se reenvía)
if (isset($_SESSION['enviar_aprobados_resultado'])) {
    $mensaje = $_SESSION['enviar_aprobados_resultado']['mensaje'];
    $tipo_mensaje = $_SESSION['enviar_aprobados_resultado']['tipo'];
    unset($_SESSION['enviar_aprobados_resultado']);
}

// Obtener estudiantes aprobados del período de la sesión
$query = "SELECT id, nombres, apellidos, curso_ingreso, email_padre, email_madre
          FROM estudiantes
          WHERE estado = 'aprobado'
            AND periodo_id = ?
          ORDER BY apellidos, nombres";
$stmt = $db->prepare($query);
$stmt->execute([$periodo_id]);
$estudiantes_aprobados = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Último envío de cada estudiante (para mostrarlo en su tarjeta)
$ultimo_envio = [];
if ($registro_disponible) {
    $stmt_u = $db->query("SELECT ea.estudiante_id, ea.fecha_envio, ea.tipo_mensaje, ea.resultado
                            FROM envios_aprobados ea
                            JOIN (SELECT estudiante_id, MAX(id) AS id
                                    FROM envios_aprobados GROUP BY estudiante_id) u ON u.id = ea.id");
    if ($stmt_u) {
        foreach ($stmt_u->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $ultimo_envio[(int)$u['estudiante_id']] = $u;
        }
    }
}

// Procesar el envío de correos
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['estudiantes_seleccionados'])) {
    $estudiantes_ids = $_POST['estudiantes_seleccionados'];
    $fecha_cita = $_POST['fecha_cita'];
    $hora_cita = $_POST['hora_cita'];
    $sin_acta = isset($_POST['sin_acta_compromiso']) ? true : false;

    // Formatear la fecha y hora para mostrar en el correo
    $fecha_formateada = date('d/m/Y', strtotime($fecha_cita));
    $hora_formateada = date('H:i', strtotime($hora_cita));
    $fecha_hora_completa = "$fecha_formateada a las $hora_formateada";

    $enviados = 0;
    $errores = 0;

    // Datos comunes del registro de este envío
    $base_registro = [
        'periodo_id'   => $periodo_id > 0 ? $periodo_id : null,
        'tipo_mensaje' => $sin_acta ? 'sin_acta' : 'con_acta',
        'fecha_cita'   => date('Y-m-d', strtotime($fecha_cita)),
        'hora_cita'    => date('H:i:s', strtotime($hora_cita)),
    ];

    foreach ($estudiantes_ids as $estudiante_id) {
        // Obtener información del estudiante
        $query = "SELECT nombres, apellidos, curso_ingreso, email_padre, email_madre
                  FROM estudiantes WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$estudiante_id]);
        $estudiante = $stmt->fetch(PDO::FETCH_ASSOC);

        $registro = $base_registro + [
            'estudiante_id' => (int)$estudiante_id,
            'destinatarios' => '',
            'resultado'     => 'error',
            'detalle'       => '',
        ];

        if ($estudiante && ($estudiante['email_padre'] || $estudiante['email_madre'])) {
            $registro['destinatarios'] = implode(', ', array_filter([$estudiante['email_padre'], $estudiante['email_madre']]));
            $mail = new PHPMailer(true);
            try {
                // Configuración del servidor SMTP
                $mail->isSMTP();
                $mail->Host       = 'smtp.office365.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'correo@ejemplo.edu.ec';
                $mail->Password   = 'CAMBIAR_CLAVE';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->CharSet = 'UTF-8';
                $mail->Encoding = 'base64';

                // Remitente
                $mail->setFrom('correo@ejemplo.edu.ec', '=?UTF-8?B?'.base64_encode('Secretaría UEE').'?=');

                // Destinatarios
                if ($estudiante['email_padre']) {
                    $mail->addAddress($estudiante['email_padre']);
                }
                if ($estudiante['email_madre']) {
                    $mail->addAddress($estudiante['email_madre']);
                }

                // Contenido del correo
                $mail->isHTML(true);
                $mail->Subject = '=?UTF-8?B?'.base64_encode('Aprobación de Cupo - UEE').'?=';

                // Determinar qué mensaje enviar según el checkbox
                if ($sin_acta) {
                    // Mensaje para estudiantes que NO firman Acta de Compromiso
                    $mail->Body = "
                        <html>
                        <head>
                            <meta charset='UTF-8'>
                        </head>
                        <body>
                            <p>Estimado/a Representante Legal:</p>
                            <p><br />Reciba un cordial saludo de parte de la Unidad Educativa Fiscomisional “Ejemplo”. Nos complace informarle que después de haber realizado el proceso correspondiente su representado/a<strong>{$estudiante['nombres']} {$estudiante['apellidos']}</strong> tiene el cupo aprobado para el periodo lectivo {$anio_lectivo}. En este sentido, le comunicamos que deberá presentarse como indica a continuación</p>

                            <p><br /><strong>IMPORTANTE - CITA</strong></p>
                            <table style='border: 2px solid #0f5132; background-color: #d1e7dd; padding: 15px; margin: 20px 0;' width='100%'>
                                <tr>
                                    <td style='padding: 15px;'>
                                        <p style='margin: 0; font-size: 16px;'><strong>Estudiante:</strong> {$estudiante['nombres']} {$estudiante['apellidos']}</p>
                                        <p style='margin: 10px 0; font-size: 16px;'><strong>Curso:</strong> {$estudiante['curso_ingreso']}</p>
                                        <p style='margin: 10px 0; font-size: 18px; color: #0f5132;'><strong>Fecha y Hora:</strong> {$fecha_hora_completa}</p>
                                    </td>
                                </tr>
                            </table>

                            <p> En la oficina de Rectorado con la Lic. Nombre Apellido. </p>
                            <p><br />La atención se realizará según el orden de llegada. </p>

                            <p>Este logro es el resultado del esfuerzo demostrado durante el proceso de admisión y refleja el potencial académico de su hijo/a. En la Unidad Educativa Fiscomisional \"Ejemplo\" nos sentimos honrados de acompañarlos en esta importante etapa de formación.</p>
                            <p><br />Nuestro equipo docente y administrativo está comprometido en brindar una educación de calidad, promoviendo valores, el desarrollo integral y la excelencia académica de cada estudiante.</p>

                            <p>Agradecemos su puntualidad y colaboración en este proceso importante.</p>

                            <p>Con afecto,</p>
                            <p><strong>Lic. Nombre Apellido, Mgtr.</strong><br />
                            <strong>RECTORA U.E.E.</strong></p>


                            <p>Este correo ha sido generado de forma automática. Por favor, NO RESPONDA a esta dirección.</p>
                            <h6><span style='color: #ff0000;'><strong>ATENCIÓN:</strong> Este mensaje no se puede responder. Si responde no llegará al remitente debido a que el centro ha deshabilitado la opción de responder a estos correos. Cualquier duda póngase en contacto con su centro.</span></h6>
                        </body>
                        </html>
                    ";
                } else {
                    // Mensaje original para estudiantes que SÍ firman Acta de Compromiso
                    $mail->Body = "
                    <html>
                    <head>
                        <meta charset='UTF-8'>
                    </head>
                    <body>
                        <p>Estimado/a Representante Legal:</p>
                        <p>Reciba un cordial saludo de parte de la Unidad Educativa Fiscomisional “Ejemplo”.</p>
                        <p><br />Nos complace informarle que después de haber realizado el proceso correspondiente su representado/a <strong>{$estudiante['nombres']} {$estudiante['apellidos']}</strong> tiene el cupo aprobado para el periodo lectivo {$anio_lectivo}.</p>

                        <p>En este sentido, le comunicamos que deberá presentarse para proceder con la firma del acta de compromiso</p>

                        <p><br /><strong>CITA PARA ACTA DE COMPROMISO:</strong></p>
                        <table style='border: 2px solid #0f5132; background-color: #d1e7dd; padding: 15px; margin: 20px 0;' width='100%'>
                            <tr>
                                <td style='padding: 15px;'>
                                    <p style='margin: 0; font-size: 16px;'><strong>Estudiante:</strong> {$estudiante['nombres']} {$estudiante['apellidos']}</p>
                                    <p style='margin: 10px 0; font-size: 16px;'><strong>Curso:</strong> {$estudiante['curso_ingreso']}</p>
                                    <p style='margin: 10px 0; font-size: 18px; color: #0f5132;'><strong>Fecha y Hora:</strong> {$fecha_hora_completa}</p>
                                </td>
                            </tr>
                        </table>

                        <p>Por favor, asegúrese de asistir puntualmente a la cita programada, el proceso se realizará en dos etapas:</p>
                        <ol>
                            <li>Firma del acta con la Lic. Nombre Apellido, Vicerrectora;</li>
                            <li>Firma posterior con la Lic. Nombre Apellido, Rectora de la institución.</li>
                        </ol>

                        <p><br />La atención se realizará según el orden de llegada.</p>

                        <p>¡Bienvenidos a la familia Ejemplo!</p>

                        <p>Con afecto,</p>
                        <p><strong>Lic. Nombre Apellido, Mgtr.</strong><br />
                        <strong>RECTORA U.E.E.</strong></p>


                        <p>Este correo ha sido generado de forma automática. Por favor, NO RESPONDA a esta dirección.</p>
                        <h6><span style='color: #ff0000;'><strong>ATENCIÓN:</strong> Este mensaje no se puede responder. Si responde no llegará al remitente debido a que el centro ha deshabilitado la opción de responder a estos correos. Cualquier duda póngase en contacto con el centro.</span></h6>
                    </body>
                    </html>
                ";
                }

                $mail->send();
                $enviados++;
                $registro['resultado'] = 'enviado';

            } catch (Exception $e) {
                $errores++;
                $registro['resultado'] = 'error';
                $registro['detalle'] = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
            }
        } else {
            $errores++;
            if ($estudiante) {
                $registro['resultado'] = 'sin_correo';
                $registro['detalle'] = 'El estudiante no tiene correo del padre ni de la madre registrado.';
            } else {
                $registro['detalle'] = 'Estudiante no encontrado.';
            }
        }

        registrar_envio($db, $registro_disponible, $registro);
    }

    if ($enviados > 0) {
        $tipo_mensaje = 'success';
        $tipo_mensaje_texto = $sin_acta ? 'sin Acta de Compromiso' : 'con Acta de Compromiso';
        $mensaje = "Se enviaron correctamente $enviados correo(s) de aprobación ($tipo_mensaje_texto) con la cita programada para el $fecha_hora_completa.";
    }
    if ($errores > 0) {
        $tipo_mensaje = 'warning';
        $mensaje .= " No se pudieron enviar $errores correo(s)."
                  . ($registro_disponible ? " Revise el detalle en el Registro de envíos." : "");
    }

    // Redirigir: si se recarga la página, el navegador no vuelve a enviar los correos
    $_SESSION['enviar_aprobados_resultado'] = ['mensaje' => trim($mensaje), 'tipo' => $tipo_mensaje];
    header('Location: enviar_aprobados.php#registro-envios');
    exit();
}

/* ---------------------------------------------------------------------
 *  Registro de envíos: filtros y paginación (período de la sesión)
 * ------------------------------------------------------------------- */
$hist_q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$hist_resultado = isset($_GET['resultado']) ? (string)$_GET['resultado'] : '';
if (!in_array($hist_resultado, ['', 'enviado', 'error', 'sin_correo'], true)) {
    $hist_resultado = '';
}
$hist_pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$hist_por_pagina = 20;
$historial = [];
$hist_total = 0;

if ($registro_disponible) {
    $where = "ea.periodo_id = ?";
    $params = [$periodo_id];
    if ($hist_q !== '') {
        $where .= " AND (e.nombres LIKE ? OR e.apellidos LIKE ? OR CONCAT(e.apellidos, ' ', e.nombres) LIKE ?)";
        $like = '%' . $hist_q . '%';
        array_push($params, $like, $like, $like);
    }
    if ($hist_resultado !== '') {
        $where .= " AND ea.resultado = ?";
        $params[] = $hist_resultado;
    }

    $stmt_c = $db->prepare("SELECT COUNT(*) FROM envios_aprobados ea
                              LEFT JOIN estudiantes e ON e.id = ea.estudiante_id
                             WHERE $where");
    if ($stmt_c && $stmt_c->execute($params)) {
        $hist_total = (int)$stmt_c->fetchColumn();
    }
    $hist_paginas = max(1, (int)ceil($hist_total / $hist_por_pagina));
    $hist_pagina = min($hist_pagina, $hist_paginas);
    $offset = ($hist_pagina - 1) * $hist_por_pagina;

    $stmt_h = $db->prepare("SELECT ea.*, e.nombres, e.apellidos, e.curso_ingreso
                              FROM envios_aprobados ea
                              LEFT JOIN estudiantes e ON e.id = ea.estudiante_id
                             WHERE $where
                             ORDER BY ea.fecha_envio DESC, ea.id DESC
                             LIMIT $hist_por_pagina OFFSET $offset");
    if ($stmt_h && $stmt_h->execute($params)) {
        $historial = $stmt_h->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    $hist_paginas = 1;
}

$etiquetas_resultado = [
    'enviado'    => ['Enviado', 'success'],
    'error'      => ['Error', 'danger'],
    'sin_correo' => ['Sin correo', 'secondary'],
];
$etiquetas_tipo = ['con_acta' => 'Con acta', 'sin_acta' => 'Sin acta'];

function url_historial(array $cambios)
{
    $actual = [
        'q'         => isset($_GET['q']) ? $_GET['q'] : '',
        'resultado' => isset($_GET['resultado']) ? $_GET['resultado'] : '',
        'pagina'    => isset($_GET['pagina']) ? $_GET['pagina'] : 1,
    ];
    return 'enviar_aprobados.php?' . http_build_query(array_merge($actual, $cambios)) . '#registro-envios';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enviar Correos a Aprobados - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <style>
        .student-card {
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 10px;
            margin-bottom: 10px;
            transition: background-color 0.3s;
        }
        .student-card:hover {
            background-color: #f8f9fa;
        }
        .student-card.selected {
            background-color: #d1e7dd;
            border-color: #0f5132;
        }
        .fecha-cita-section {
            background-color: #fff3cd;
            border: 2px solid #ffc107;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        .tabla-envios td, .tabla-envios th { vertical-align: middle; }
        .tabla-envios .detalle { max-width: 260px; white-space: normal; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-envelope-check"></i> Enviar Correos a Estudiantes Aprobados</h2>
            <button type="button" class="btn btn-secondary" onclick="window.history.back()">
                <i class="bi bi-arrow-left"></i> Volver
            </button>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (empty($estudiantes_aprobados)): ?>
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i> No hay estudiantes con estado "aprobado" en este momento.
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-list-check"></i> Configurar Envío de Notificaciones</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="formEnviarCorreos">

                        <!-- Sección para seleccionar fecha y hora de la cita -->
                        <div class="fecha-cita-section">
                            <h5 class="mb-3"><i class="bi bi-calendar-event"></i> Programar Cita de Matrícula</h5>
                            <p class="text-muted">Seleccione la fecha y hora en la que los representantes deben acercarse a la institución para completar el proceso de matrícula.</p>

                            <div class="row">
                                <div class="col-md-6">
                                    <label for="fecha_cita" class="form-label fw-bold">
                                        <i class="bi bi-calendar3"></i> Fecha de la Cita <span class="text-danger">*</span>
                                    </label>
                                    <input type="date"
                                           class="form-control form-control-lg"
                                           id="fecha_cita"
                                           name="fecha_cita"
                                           required
                                           min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="hora_cita" class="form-label fw-bold">
                                        <i class="bi bi-clock"></i> Hora de la Cita <span class="text-danger">*</span>
                                    </label>
                                    <input type="time"
                                           class="form-control form-control-lg"
                                           id="hora_cita"
                                           name="hora_cita"
                                           required>
                                </div>
                            </div>

                            <!-- Checkbox para Acta de Compromiso -->
                            <div class="mt-4 p-3 border border-info rounded bg-light">
                                <div class="form-check form-switch">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           id="sin_acta_compromiso"
                                           name="sin_acta_compromiso"
                                           style="width: 3em; height: 1.5em;">
                                    <label class="form-check-label fw-bold ms-2" for="sin_acta_compromiso" style="font-size: 1.1em;">
                                        <i class="bi bi-file-earmark-text"></i> Sin Acta de Compromiso
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">
                                    <i class="bi bi-info-circle"></i>
                                    <strong>Desactivado (por defecto):</strong> Se enviará el mensaje para estudiantes que <strong>SÍ</strong> deben firmar el Acta de Compromiso.<br>
                                    <strong>Activado:</strong> Se enviará el mensaje para estudiantes que <strong>NO</strong> requieren firmar el Acta de Compromiso.
                                </small>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Sección para seleccionar estudiantes -->
                        <h5 class="mb-3"><i class="bi bi-people"></i> Seleccionar Estudiantes</h5>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="selectAll">
                                <label class="form-check-label fw-bold" for="selectAll">
                                    Seleccionar todos los estudiantes
                                </label>
                            </div>
                        </div>

                        <div class="row">
                            <?php foreach ($estudiantes_aprobados as $estudiante): ?>
                                <div class="col-md-6">
                                    <div class="student-card">
                                        <div class="form-check">
                                            <input class="form-check-input estudiante-checkbox"
                                                   type="checkbox"
                                                   name="estudiantes_seleccionados[]"
                                                   value="<?php echo $estudiante['id']; ?>"
                                                   id="est_<?php echo $estudiante['id']; ?>">
                                            <label class="form-check-label w-100" for="est_<?php echo $estudiante['id']; ?>">
                                                <strong><?php echo htmlspecialchars($estudiante['apellidos'] . ', ' . $estudiante['nombres']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <i class="bi bi-book"></i> <?php echo htmlspecialchars($estudiante['curso_ingreso']); ?>
                                                </small>
                                                <br>
                                                <small class="text-muted">
                                                    <?php if ($estudiante['email_padre']): ?>
                                                        <i class="bi bi-envelope"></i> Padre: <?php echo htmlspecialchars($estudiante['email_padre']); ?><br>
                                                    <?php endif; ?>
                                                    <?php if ($estudiante['email_madre']): ?>
                                                        <i class="bi bi-envelope"></i> Madre: <?php echo htmlspecialchars($estudiante['email_madre']); ?>
                                                    <?php endif; ?>
                                                    <?php if (!$estudiante['email_padre'] && !$estudiante['email_madre']): ?>
                                                        <span class="text-danger"><i class="bi bi-exclamation-triangle"></i> Sin correo registrado</span>
                                                    <?php endif; ?>
                                                </small>
                                                <?php $ue = isset($ultimo_envio[(int)$estudiante['id']]) ? $ultimo_envio[(int)$estudiante['id']] : null; ?>
                                                <?php if ($ue): ?>
                                                    <?php $er = isset($etiquetas_resultado[$ue['resultado']]) ? $etiquetas_resultado[$ue['resultado']] : [$ue['resultado'], 'secondary']; ?>
                                                    <br>
                                                    <span class="badge bg-<?php echo $er[1]; ?> mt-1">
                                                        <i class="bi bi-clock-history"></i>
                                                        Último envío: <?php echo date('d/m/Y H:i', strtotime($ue['fecha_envio'])); ?>
                                                        · <?php echo htmlspecialchars(isset($etiquetas_tipo[$ue['tipo_mensaje']]) ? $etiquetas_tipo[$ue['tipo_mensaje']] : $ue['tipo_mensaje']); ?>
                                                        · <?php echo htmlspecialchars($er[0]); ?>
                                                    </span>
                                                <?php elseif ($registro_disponible): ?>
                                                    <br><span class="badge bg-light text-muted border mt-1">Sin envíos registrados</span>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-4 text-center">
                            <button type="button" class="btn btn-success btn-lg" id="btnAbrirModal">
                                <i class="bi bi-send"></i> Enviar Correos a Seleccionados
                            </button>
                        </div>

                        <!-- Modal de Confirmación -->
                        <div class="modal fade" id="confirmModal" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header bg-warning">
                                        <h5 class="modal-title"><i class="bi bi-exclamation-triangle"></i> Confirmar Envío</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p>¿Está seguro de enviar los correos de aprobación con la siguiente información?</p>
                                        <div class="alert alert-info">
                                            <p class="mb-2"><strong>Estudiantes seleccionados:</strong> <span id="modalCantidadSeleccionados">0</span></p>
                                            <p class="mb-2"><strong>Fecha de cita:</strong> <span id="modalFechaCita">-</span></p>
                                            <p class="mb-2"><strong>Hora de cita:</strong> <span id="modalHoraCita">-</span></p>
                                            <p class="mb-0"><strong>Tipo de mensaje:</strong> <span id="modalTipoMensaje">Con Acta de Compromiso</span></p>
                                        </div>
                                        <p class="text-muted"><small>Esta acción enviará correos electrónicos a los representantes informándoles sobre la aprobación del estudiante y la fecha para acercarse a completar la matrícula.</small></p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                        <button type="submit" class="btn btn-success">
                                            <i class="bi bi-send"></i> Confirmar y Enviar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <!-- =============================================================
             REGISTRO DE ENVÍOS (período de la sesión)
             ============================================================= -->
        <div class="card mt-4 mb-5" id="registro-envios">
            <div class="card-header bg-light">
                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Registro de envíos</h5>
            </div>
            <div class="card-body">
                <?php if (!$registro_disponible): ?>
                    <div class="alert alert-warning mb-0">
                        El registro de envíos aún no está activo. Ejecute el script <code>sql/envios_aprobados.sql</code> en la base de datos.
                    </div>
                <?php else: ?>
                    <form method="GET" class="row g-2 align-items-end mb-3" action="enviar_aprobados.php#registro-envios">
                        <div class="col-md-5">
                            <label class="form-label small mb-1" for="hist_q">Estudiante</label>
                            <input type="text" class="form-control form-control-sm" id="hist_q" name="q"
                                   value="<?php echo htmlspecialchars($hist_q); ?>" placeholder="Nombres o apellidos">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="hist_resultado">Resultado</label>
                            <select class="form-select form-select-sm" id="hist_resultado" name="resultado">
                                <option value="">Todos</option>
                                <?php foreach ($etiquetas_resultado as $clave => $et): ?>
                                    <option value="<?php echo $clave; ?>" <?php echo $hist_resultado === $clave ? 'selected' : ''; ?>><?php echo $et[0]; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filtrar</button>
                            <a href="enviar_aprobados.php#registro-envios" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover tabla-envios mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th>Fecha de envío</th>
                                    <th>Estudiante</th>
                                    <th>Curso</th>
                                    <th>Mensaje</th>
                                    <th>Cita</th>
                                    <th>Enviado a</th>
                                    <th>Resultado</th>
                                    <th>Enviado por</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($historial)): ?>
                                    <tr><td colspan="8" class="text-center text-muted py-3">
                                        <?php echo ($hist_q !== '' || $hist_resultado !== '') ? 'No hay envíos que coincidan con el filtro.' : 'Aún no hay envíos registrados en este período.'; ?>
                                    </td></tr>
                                <?php endif; ?>
                                <?php foreach ($historial as $h): ?>
                                    <?php $er = isset($etiquetas_resultado[$h['resultado']]) ? $etiquetas_resultado[$h['resultado']] : [$h['resultado'], 'secondary']; ?>
                                    <tr>
                                        <td class="text-nowrap"><?php echo date('d/m/Y H:i', strtotime($h['fecha_envio'])); ?></td>
                                        <td><?php echo $h['apellidos'] !== null
                                                ? htmlspecialchars($h['apellidos'] . ' ' . $h['nombres'])
                                                : '<span class="text-muted">Estudiante eliminado (id ' . (int)$h['estudiante_id'] . ')</span>'; ?></td>
                                        <td class="text-nowrap"><?php echo htmlspecialchars((string)$h['curso_ingreso']); ?></td>
                                        <td class="text-nowrap"><?php echo htmlspecialchars(isset($etiquetas_tipo[$h['tipo_mensaje']]) ? $etiquetas_tipo[$h['tipo_mensaje']] : $h['tipo_mensaje']); ?></td>
                                        <td class="text-nowrap"><?php echo $h['fecha_cita'] ? date('d/m/Y', strtotime($h['fecha_cita'])) . ' ' . substr((string)$h['hora_cita'], 0, 5) : '—'; ?></td>
                                        <td class="small"><?php echo htmlspecialchars((string)$h['destinatarios']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $er[1]; ?>"><?php echo htmlspecialchars($er[0]); ?></span>
                                            <?php if (!empty($h['detalle'])): ?>
                                                <div class="small text-muted detalle"><?php echo htmlspecialchars($h['detalle']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small"><?php echo htmlspecialchars((string)$h['usuario_nombre']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <small class="text-muted"><?php echo $hist_total; ?> envío(s) registrado(s) en este período.</small>
                        <?php if ($hist_paginas > 1): ?>
                            <nav aria-label="Páginas del registro de envíos">
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item <?php echo $hist_pagina <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="<?php echo htmlspecialchars(url_historial(['pagina' => $hist_pagina - 1])); ?>">Anterior</a>
                                    </li>
                                    <li class="page-item disabled"><span class="page-link">Página <?php echo $hist_pagina; ?> de <?php echo $hist_paginas; ?></span></li>
                                    <li class="page-item <?php echo $hist_pagina >= $hist_paginas ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="<?php echo htmlspecialchars(url_historial(['pagina' => $hist_pagina + 1])); ?>">Siguiente</a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Seleccionar/deseleccionar todos
        var selectAll = document.getElementById('selectAll');
        if (selectAll) selectAll.addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.estudiante-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
                updateCardStyle(checkbox);
            });
            updateCount();
        });

        // Actualizar estilo visual de las tarjetas
        document.querySelectorAll('.estudiante-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                updateCardStyle(this);
                updateCount();
            });
        });

        function updateCardStyle(checkbox) {
            const card = checkbox.closest('.student-card');
            if (checkbox.checked) {
                card.classList.add('selected');
            } else {
                card.classList.remove('selected');
            }
        }

        function updateCount() {
            const contador = document.getElementById('modalCantidadSeleccionados');
            if (!contador) return;
            const count = document.querySelectorAll('.estudiante-checkbox:checked').length;
            contador.textContent = count;
        }

        // Botón para abrir modal con validaciones
        var btnAbrirModal = document.getElementById('btnAbrirModal');
        if (btnAbrirModal) btnAbrirModal.addEventListener('click', function() {
            const count = document.querySelectorAll('.estudiante-checkbox:checked').length;
            const fecha = document.getElementById('fecha_cita').value;
            const hora = document.getElementById('hora_cita').value;
            const sinActa = document.getElementById('sin_acta_compromiso').checked;

            // Validaciones
            if (count === 0) {
                alert('Por favor, seleccione al menos un estudiante para enviar los correos.');
                return;
            }

            if (!fecha) {
                alert('Por favor, seleccione la fecha de la cita.');
                document.getElementById('fecha_cita').focus();
                return;
            }

            if (!hora) {
                alert('Por favor, seleccione la hora de la cita.');
                document.getElementById('hora_cita').focus();
                return;
            }

            // Formatear fecha y hora para mostrar en el modal
            const fechaObj = new Date(fecha + 'T00:00:00');
            const fechaFormateada = fechaObj.toLocaleDateString('es-EC', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            });

            document.getElementById('modalFechaCita').textContent = fechaFormateada;
            document.getElementById('modalHoraCita').textContent = hora;

            // Actualizar el tipo de mensaje en el modal
            const tipoMensaje = sinActa ? 'Sin Acta de Compromiso' : 'Con Acta de Compromiso';
            document.getElementById('modalTipoMensaje').textContent = tipoMensaje;

            // Abrir modal
            new bootstrap.Modal(document.getElementById('confirmModal')).show();
        });

        // Validar formulario antes de enviar
        var formEnviar = document.getElementById('formEnviarCorreos');
        if (formEnviar) formEnviar.addEventListener('submit', function(e) {
            const count = document.querySelectorAll('.estudiante-checkbox:checked').length;
            const fecha = document.getElementById('fecha_cita').value;
            const hora = document.getElementById('hora_cita').value;

            if (count === 0 || !fecha || !hora) {
                e.preventDefault();
                alert('Por favor, complete todos los campos requeridos.');
                return;
            }
            // Evitar doble clic mientras se envían los correos
            const botones = formEnviar.querySelectorAll('button[type="submit"]');
            botones.forEach(b => { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando...'; });
        });

        // Actualizar contador al cargar la página
        updateCount();
    </script>
</body>
</html>
