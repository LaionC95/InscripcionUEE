<?php
/*
 * =====================================================================
 *  InscripcionesUEE - abonos.php   (ARCHIVO NUEVO, perfil economato)
 *
 *  Reúne en una sola página todo lo de abonos de matrícula:
 *    1. Resumen por curso (abonos y mensajes enviados).
 *    2. Lista de estudiantes con aprobación final del período:
 *       - registrar / editar el abono (usa guardar_abono.php),
 *       - enviar el mensaje de prematrícula por correo,
 *       - ver si ya se le envió el mensaje.
 *    3. Descargar el reporte de abonos (exportar_reporte_abonos.php).
 *    4. Registro de envíos (tabla envios_prematricula).
 *
 *  Requiere: sql/envios_prematricula.sql (crear la tabla una vez).
 *  Sin la tabla la página funciona, pero no guarda el registro.
 * =====================================================================
 */
session_start();
require_once 'conexion.php';
require_once 'clases.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'economato') {
    header("Location: login.php");
    exit();
}

/* =====================================================================
 *  CONFIGURACIÓN DEL MENSAJE DE PREMATRÍCULA
 *  Cambie aquí el valor, las cuentas o los datos de contacto.
 * =================================================================== */
$PREMATRICULA = array(
    'asunto'             => '¡Bienvenidos a la familia Institucional! - Pago de prematrícula UEE',
    'valor'              => '$100,66',
    'plazo'              => 'dentro de los 8 días posteriores a la recepción de este comunicado',
    'titular'            => 'Unidad Educativa Fiscomisional Ejemplo',
    'ruc'                => '9999999999001',
    'cuentas'            => array(
        array('banco' => 'Banco del Pacífico', 'tipo' => 'Cuenta corriente',   'numero' => '0000000000'),
        array('banco' => 'Banco Pichincha',    'tipo' => 'Cuenta de ahorros',  'numero' => '0000000000'),
    ),
    'correo_comprobante' => 'correo@ejemplo.edu.ec',
    'whatsapp'           => '0990000000',
    'horario'            => 'de lunes a viernes, de 07:00 a 15:00',
    // Remitente: misma cuenta SMTP que usa Secretaría; las respuestas van a Economato
    'smtp_usuario'       => 'correo@ejemplo.edu.ec',
    'smtp_clave'         => 'CAMBIAR_CLAVE',
    'remitente_nombre'   => 'Departamento Financiero UEE',
    'responder_a'        => 'correo@ejemplo.edu.ec',
    'responder_a_nombre' => 'Departamento Financiero UEE',
);

$database = new Database();
$db = $database->getConnection();

$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;

function ab_h($t)
{
    return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
}

/** Cuerpo HTML del correo de prematrícula. */
function ab_cuerpo_correo(array $cfg, $estudiante, $curso)
{
    $cuentas = '';
    foreach ($cfg['cuentas'] as $c) {
        $cuentas .= '<li style="margin:4px 0;"><strong>' . ab_h($c['banco']) . ':</strong> '
                  . ab_h($c['tipo']) . ': <strong>' . ab_h($c['numero']) . '</strong></li>';
    }
    return "
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #222; line-height: 1.5;'>
        <h2 style='color: #b71c1c; margin: 0 0 12px 0;'>¡Bienvenidos a la familia Institucional!</h2>
        <p>Estimado/a padre, madre de familia o representante:</p>
        <p>Reciba un cordial saludo. Nos complace darle la bienvenida a nuestra institución y agradecerle por confiar en nosotros la formación de su representado.</p>

        <table style='border: 1px solid #c8c8c8; background-color: #f5f5f5; margin: 12px 0;' width='100%' cellpadding='10'>
            <tr><td>
                <strong>Estudiante:</strong> " . ab_h($estudiante) . "<br>
                <strong>Curso:</strong> " . ab_h($curso) . "
            </td></tr>
        </table>

        <p>Para finalizar con el proceso de admisión y garantizar la reserva del cupo solicitado de su representado para el próximo año lectivo, le invitamos cordialmente a realizar el pago de la prematrícula por un valor de <strong>" . ab_h($cfg['valor']) . "</strong>, " . ab_h($cfg['plazo']) . ".</p>
        <p>Puede efectuar el pago mediante transferencia bancaria o depósito a cualquiera de las siguientes cuentas:</p>

        <table style='border: 2px solid #0f5132; background-color: #d1e7dd; margin: 12px 0;' width='100%' cellpadding='12'>
            <tr><td>
                <p style='margin: 0 0 8px 0;'><strong>DATOS PARA TRANSFERENCIA BANCARIA</strong></p>
                <p style='margin: 0;'><strong>Titular:</strong> " . ab_h($cfg['titular']) . "<br>
                <strong>RUC:</strong> " . ab_h($cfg['ruc']) . "</p>
                <ul style='margin: 8px 0 0 0; padding-left: 20px;'>{$cuentas}</ul>
            </td></tr>
        </table>

        <p><strong>Envío del comprobante:</strong> Una vez realizado el pago, puede enviar el comprobante al correo <a href='mailto:" . ab_h($cfg['correo_comprobante']) . "'>" . ab_h($cfg['correo_comprobante']) . "</a> o al WhatsApp <strong>" . ab_h($cfg['whatsapp']) . "</strong>.</p>
        <p>También puede acercarse a nuestra institución para realizar el pago, " . ab_h($cfg['horario']) . ".</p>
        <p>Agradecemos su confianza y esperamos que esta nueva etapa esté llena de experiencias y aprendizajes junto a nuestra comunidad educativa.</p>

        <p style='margin-top: 20px;'>Atentamente,<br>
        <strong>Departamento Financiero</strong><br>
        Unidad Educativa Fiscomisional \"Ejemplo\"</p>
    </body>
    </html>";
}

/* ---------------------------------------------------------------------
 *  Registro de envíos (tabla envios_prematricula)
 * ------------------------------------------------------------------- */
$registro_disponible = false;
$chk = $db->query("SHOW TABLES LIKE 'envios_prematricula'");
if ($chk !== false && $chk->fetch()) {
    $registro_disponible = true;
}

function ab_registrar_envio($db, $disponible, array $d)
{
    if (!$disponible) {
        return;
    }
    try {
        $stmt = $db->prepare("INSERT INTO envios_prematricula
            (estudiante_id, periodo_id, destinatarios, resultado, detalle, usuario_id, usuario_nombre, fecha_envio)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        if ($stmt) {
            $stmt->execute(array(
                $d['estudiante_id'],
                $d['periodo_id'],
                $d['destinatarios'] !== '' ? mb_substr($d['destinatarios'], 0, 255) : null,
                $d['resultado'],
                $d['detalle'] !== '' ? mb_substr($d['detalle'], 0, 500) : null,
                isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                isset($_SESSION['username']) ? mb_substr((string)$_SESSION['username'], 0, 150) : null,
            ));
        }
    } catch (Throwable $e) {
        error_log('abonos.php: no se pudo registrar el envío: ' . $e->getMessage());
    }
}

/* ---------------------------------------------------------------------
 *  Envío de correos (POST) - patrón Post/Redirect/Get
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['estudiantes_seleccionados'])) {
    @set_time_limit(0);
    $ids = array_unique(array_map('intval', (array)$_POST['estudiantes_seleccionados']));

    $enviados = 0;
    $errores = 0;

    $stmt = $db->prepare("SELECT id, nombres, apellidos, curso_ingreso, email_padre, email_madre
                            FROM estudiantes
                           WHERE id = ? AND periodo_id = ? AND estado = 'aprobadofinal'");

    foreach ($ids as $estudiante_id) {
        if ($estudiante_id <= 0) {
            continue;
        }
        $stmt->execute(array($estudiante_id, $periodo_id));
        $est = $stmt->fetch(PDO::FETCH_ASSOC);

        $registro = array(
            'estudiante_id' => $estudiante_id,
            'periodo_id'    => $periodo_id > 0 ? $periodo_id : null,
            'destinatarios' => '',
            'resultado'     => 'error',
            'detalle'       => '',
        );

        if (!$est) {
            $errores++;
            $registro['detalle'] = 'Estudiante no encontrado o sin aprobación final en este período.';
            ab_registrar_envio($db, $registro_disponible, $registro);
            continue;
        }

        $correos = array();
        foreach (array($est['email_padre'], $est['email_madre']) as $c) {
            $c = trim((string)$c);
            if ($c !== '' && !in_array(strtolower($c), array_map('strtolower', $correos), true)) {
                $correos[] = $c;
            }
        }

        if (!$correos) {
            $errores++;
            $registro['resultado'] = 'sin_correo';
            $registro['detalle'] = 'El estudiante no tiene correo del padre ni de la madre registrado.';
            ab_registrar_envio($db, $registro_disponible, $registro);
            continue;
        }

        $registro['destinatarios'] = implode(', ', $correos);
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.office365.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = $PREMATRICULA['smtp_usuario'];
            $mail->Password   = $PREMATRICULA['smtp_clave'];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->CharSet    = 'UTF-8';
            $mail->Encoding   = 'base64';

            $mail->setFrom($PREMATRICULA['smtp_usuario'], $PREMATRICULA['remitente_nombre']);
            $mail->addReplyTo($PREMATRICULA['responder_a'], $PREMATRICULA['responder_a_nombre']);
            foreach ($correos as $c) {
                $mail->addAddress($c);
            }

            $mail->isHTML(true);
            $mail->Subject = $PREMATRICULA['asunto'];
            $mail->Body    = ab_cuerpo_correo($PREMATRICULA, $est['nombres'] . ' ' . $est['apellidos'], $est['curso_ingreso']);

            $mail->send();
            $enviados++;
            $registro['resultado'] = 'enviado';
        } catch (Exception $e) {
            $errores++;
            $registro['detalle'] = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        }

        ab_registrar_envio($db, $registro_disponible, $registro);
    }

    $texto = '';
    $tipo = 'success';
    if ($enviados > 0) {
        $texto = "Se envió el mensaje de prematrícula a $enviados estudiante(s).";
    }
    if ($errores > 0) {
        $tipo = $enviados > 0 ? 'warning' : 'danger';
        $texto .= " No se pudo enviar a $errores estudiante(s)."
                . ($registro_disponible ? ' Revise el detalle en el Registro de envíos.' : '');
    }
    $_SESSION['abonos_resultado'] = array('mensaje' => trim($texto), 'tipo' => $tipo);
    header('Location: abonos.php#registro-envios');
    exit();
}

$mensaje = '';
$tipo_mensaje = '';
if (isset($_SESSION['abonos_resultado'])) {
    $mensaje = $_SESSION['abonos_resultado']['mensaje'];
    $tipo_mensaje = $_SESSION['abonos_resultado']['tipo'];
    unset($_SESSION['abonos_resultado']);
}

/* ---------------------------------------------------------------------
 *  Estudiantes con aprobación final del período
 * ------------------------------------------------------------------- */
$ORDEN_CURSOS = array('INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', '5TO EGB', '6TO EGB',
                      '7MO EGB', '8VO EGB', '9NO EGB', '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU');

$stmt = $db->prepare("SELECT id, nombres, apellidos, curso_ingreso, email_padre, email_madre,
                             monto_abono, observacion_abono
                        FROM estudiantes
                       WHERE periodo_id = ? AND estado = 'aprobadofinal'
                       ORDER BY FIELD(curso_ingreso, 'INICIAL','PREPARATORIA','2DO EGB','3ERO EGB','4TO EGB',
                                      '5TO EGB','6TO EGB','7MO EGB','8VO EGB','9NO EGB','10MO EGB',
                                      '1ERO BGU','2DO BGU','3ERO BGU'),
                                apellidos, nombres");
$stmt->execute(array($periodo_id));
$estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Último envío y si alguna vez se le envió con éxito (período de la sesión)
$ultimo_envio = array();
$alguna_vez_enviado = array();
if ($registro_disponible) {
    $stmt_u = $db->prepare("SELECT ep.estudiante_id, ep.fecha_envio, ep.resultado, ep.detalle
                              FROM envios_prematricula ep
                              JOIN (SELECT estudiante_id, MAX(id) AS id FROM envios_prematricula
                                     WHERE periodo_id = ? GROUP BY estudiante_id) u ON u.id = ep.id");
    if ($stmt_u && $stmt_u->execute(array($periodo_id))) {
        foreach ($stmt_u->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $ultimo_envio[(int)$u['estudiante_id']] = $u;
        }
    }
    $stmt_ok = $db->prepare("SELECT estudiante_id, MAX(fecha_envio) AS fecha FROM envios_prematricula
                              WHERE periodo_id = ? AND resultado = 'enviado' GROUP BY estudiante_id");
    if ($stmt_ok && $stmt_ok->execute(array($periodo_id))) {
        foreach ($stmt_ok->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $alguna_vez_enviado[(int)$u['estudiante_id']] = $u['fecha'];
        }
    }
}

// Resumen por curso
$resumen = array();
$cursos = array();
foreach ($estudiantes as $e) {
    $curso = (string)$e['curso_ingreso'];
    if (!isset($resumen[$curso])) {
        $resumen[$curso] = array('total' => 0, 'con_abono' => 0, 'abonado' => 0.0, 'enviados' => 0);
        $cursos[] = $curso;
    }
    $resumen[$curso]['total']++;
    if ($e['monto_abono'] !== null && (float)$e['monto_abono'] > 0) {
        $resumen[$curso]['con_abono']++;
        $resumen[$curso]['abonado'] += (float)$e['monto_abono'];
    }
    if (isset($alguna_vez_enviado[(int)$e['id']])) {
        $resumen[$curso]['enviados']++;
    }
}
$tot = array('total' => 0, 'con_abono' => 0, 'abonado' => 0.0, 'enviados' => 0);
foreach ($resumen as $r) {
    foreach ($tot as $k => $v) {
        $tot[$k] += $r[$k];
    }
}

/* ---------------------------------------------------------------------
 *  Registro de envíos: filtros y paginación
 * ------------------------------------------------------------------- */
$hist_q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$hist_resultado = isset($_GET['resultado']) ? (string)$_GET['resultado'] : '';
if (!in_array($hist_resultado, array('', 'enviado', 'error', 'sin_correo'), true)) {
    $hist_resultado = '';
}
$hist_pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$hist_por_pagina = 20;
$historial = array();
$hist_total = 0;
$hist_paginas = 1;

if ($registro_disponible) {
    $where = "ep.periodo_id = ?";
    $params = array($periodo_id);
    if ($hist_q !== '') {
        $where .= " AND (e.nombres LIKE ? OR e.apellidos LIKE ? OR CONCAT(e.apellidos, ' ', e.nombres) LIKE ?)";
        $like = '%' . $hist_q . '%';
        array_push($params, $like, $like, $like);
    }
    if ($hist_resultado !== '') {
        $where .= " AND ep.resultado = ?";
        $params[] = $hist_resultado;
    }
    $stmt_c = $db->prepare("SELECT COUNT(*) FROM envios_prematricula ep
                              LEFT JOIN estudiantes e ON e.id = ep.estudiante_id WHERE $where");
    if ($stmt_c && $stmt_c->execute($params)) {
        $hist_total = (int)$stmt_c->fetchColumn();
    }
    $hist_paginas = max(1, (int)ceil($hist_total / $hist_por_pagina));
    $hist_pagina = min($hist_pagina, $hist_paginas);
    $offset = ($hist_pagina - 1) * $hist_por_pagina;

    $stmt_h = $db->prepare("SELECT ep.*, e.nombres, e.apellidos, e.curso_ingreso
                              FROM envios_prematricula ep
                              LEFT JOIN estudiantes e ON e.id = ep.estudiante_id
                             WHERE $where
                             ORDER BY ep.fecha_envio DESC, ep.id DESC
                             LIMIT $hist_por_pagina OFFSET $offset");
    if ($stmt_h && $stmt_h->execute($params)) {
        $historial = $stmt_h->fetchAll(PDO::FETCH_ASSOC);
    }
}

$etiquetas_resultado = array(
    'enviado'    => array('Enviado', 'success'),
    'error'      => array('Error', 'danger'),
    'sin_correo' => array('Sin correo', 'secondary'),
);

function ab_url_historial(array $cambios)
{
    $actual = array(
        'q'         => isset($_GET['q']) ? $_GET['q'] : '',
        'resultado' => isset($_GET['resultado']) ? $_GET['resultado'] : '',
        'pagina'    => isset($_GET['pagina']) ? $_GET['pagina'] : 1,
    );
    return 'abonos.php?' . http_build_query(array_merge($actual, $cambios)) . '#registro-envios';
}

$vista_previa = ab_cuerpo_correo($PREMATRICULA, 'NOMBRES APELLIDOS DEL ESTUDIANTE', 'CURSO');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abonos de Matrícula - Economato</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <style>
        .tabla-est td, .tabla-est th, .tabla-envios td, .tabla-envios th { vertical-align: middle; }
        .tabla-est tr.seleccionado td { background-color: #d1e7dd; }
        .tabla-est .correos { font-size: .8rem; color: #6c757d; }
        .tabla-est input.monto { width: 100px; }
        .tabla-est input.obs { min-width: 140px; }
        .tabla-envios .detalle { max-width: 260px; white-space: normal; }
        .barra-acciones { position: sticky; bottom: 0; z-index: 10; background: #fff; border-top: 1px solid #dee2e6; }
        .vista-previa { max-height: 65vh; overflow: auto; border: 1px solid #dee2e6; padding: 16px; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="economato_dashboard.php">Dashboard Economato</a>
            <div class="navbar-nav">
                <a href="economato_dashboard.php" class="btn btn-outline-primary me-2"><i class="bi bi-house"></i> Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 mt-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="mb-0"><i class="bi bi-cash-coin"></i> Abonos de Matrícula</h2>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalVistaPrevia">
                    <i class="bi bi-eye"></i> Ver mensaje de prematrícula
                </button>
                <a href="exportar_reporte_abonos.php" class="btn btn-warning">
                    <i class="bi bi-file-earmark-excel"></i> Descargar reporte de abonos
                </a>
            </div>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo ab_h($tipo_mensaje); ?> alert-dismissible fade show" role="alert">
                <?php echo ab_h($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$registro_disponible): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i>
                El registro de envíos aún no está activo. Ejecute el script <code>sql/envios_prematricula.sql</code> en la base de datos.
            </div>
        <?php endif; ?>

        <!-- =============================================================
             1. RESUMEN POR CURSO
             ============================================================= -->
        <div class="card mb-4">
            <div class="card-header bg-light"><h5 class="mb-0"><i class="bi bi-bar-chart"></i> Resumen por curso</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 text-center">
                        <thead class="table-light">
                            <tr>
                                <th class="text-start ps-3">Curso</th>
                                <th>Aprobados final</th>
                                <th>Con abono</th>
                                <th>Sin abono</th>
                                <th>Total abonado</th>
                                <th>Mensaje enviado</th>
                                <th>Sin mensaje</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$resumen): ?>
                                <tr><td colspan="7" class="text-muted py-3">No hay estudiantes con aprobación final en este período.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($resumen as $curso => $r): ?>
                                <tr>
                                    <td class="text-start ps-3"><?php echo ab_h($curso); ?></td>
                                    <td><?php echo $r['total']; ?></td>
                                    <td><?php echo $r['con_abono']; ?></td>
                                    <td><?php echo $r['total'] - $r['con_abono']; ?></td>
                                    <td>$<?php echo number_format($r['abonado'], 2); ?></td>
                                    <td><?php echo $r['enviados']; ?></td>
                                    <td><?php echo $r['total'] - $r['enviados']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($resumen): ?>
                            <tfoot>
                                <tr class="table-info fw-bold">
                                    <td class="text-start ps-3">Total</td>
                                    <td><?php echo $tot['total']; ?></td>
                                    <td><?php echo $tot['con_abono']; ?></td>
                                    <td><?php echo $tot['total'] - $tot['con_abono']; ?></td>
                                    <td>$<?php echo number_format($tot['abonado'], 2); ?></td>
                                    <td><?php echo $tot['enviados']; ?></td>
                                    <td><?php echo $tot['total'] - $tot['enviados']; ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

        <!-- =============================================================
             2. ESTUDIANTES: ABONOS Y ENVÍO DEL MENSAJE
             ============================================================= -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-people"></i> Estudiantes con aprobación final</h5>
            </div>
            <div class="card-body">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="f_texto">Buscar</label>
                        <input type="text" class="form-control form-control-sm" id="f_texto" placeholder="Nombres o apellidos">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1" for="f_curso">Curso</label>
                        <select class="form-select form-select-sm" id="f_curso">
                            <option value="">Todos</option>
                            <?php foreach ($cursos as $c): ?>
                                <option value="<?php echo ab_h($c); ?>"><?php echo ab_h($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1" for="f_abono">Abono</label>
                        <select class="form-select form-select-sm" id="f_abono">
                            <option value="">Todos</option>
                            <option value="sin">Sin abono</option>
                            <option value="con">Con abono</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1" for="f_envio">Mensaje</label>
                        <select class="form-select form-select-sm" id="f_envio">
                            <option value="">Todos</option>
                            <option value="no">No enviado</option>
                            <option value="si">Enviado</option>
                        </select>
                    </div>
                    <div class="col-md-3 text-md-end">
                        <small class="text-muted" id="contadorVisibles"></small>
                    </div>
                </div>

                <?php if (!$estudiantes): ?>
                    <div class="alert alert-info mb-0"><i class="bi bi-info-circle"></i> No hay estudiantes con aprobación final en este período.</div>
                <?php else: ?>
                <form method="POST" id="formEnviar">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover tabla-est mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:36px;">
                                        <input class="form-check-input" type="checkbox" id="selVisibles" title="Seleccionar los estudiantes visibles">
                                    </th>
                                    <th>Estudiante</th>
                                    <th>Curso</th>
                                    <th>Abono ($)</th>
                                    <th>Observación del abono</th>
                                    <th></th>
                                    <th>Mensaje de prematrícula</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($estudiantes as $e):
                                $id = (int)$e['id'];
                                $tiene_correo = trim((string)$e['email_padre']) !== '' || trim((string)$e['email_madre']) !== '';
                                $monto = ($e['monto_abono'] !== null && (float)$e['monto_abono'] > 0) ? (float)$e['monto_abono'] : 0;
                                $enviado_ok = isset($alguna_vez_enviado[$id]);
                                $ue = isset($ultimo_envio[$id]) ? $ultimo_envio[$id] : null;
                            ?>
                                <tr data-id="<?php echo $id; ?>"
                                    data-curso="<?php echo ab_h($e['curso_ingreso']); ?>"
                                    data-texto="<?php echo ab_h(mb_strtolower($e['apellidos'] . ' ' . $e['nombres'], 'UTF-8')); ?>"
                                    data-abono="<?php echo $monto > 0 ? 'con' : 'sin'; ?>"
                                    data-envio="<?php echo $enviado_ok ? 'si' : 'no'; ?>">
                                    <td class="text-center">
                                        <input class="form-check-input chk-est" type="checkbox" name="estudiantes_seleccionados[]"
                                               value="<?php echo $id; ?>" <?php echo $tiene_correo ? '' : 'disabled title="Sin correo registrado"'; ?>>
                                    </td>
                                    <td>
                                        <strong><?php echo ab_h($e['apellidos'] . ' ' . $e['nombres']); ?></strong>
                                        <div class="correos">
                                            <?php if (trim((string)$e['email_padre']) !== ''): ?><i class="bi bi-envelope"></i> <?php echo ab_h($e['email_padre']); ?><br><?php endif; ?>
                                            <?php if (trim((string)$e['email_madre']) !== '' && strtolower(trim($e['email_madre'])) !== strtolower(trim((string)$e['email_padre']))): ?><i class="bi bi-envelope"></i> <?php echo ab_h($e['email_madre']); ?><?php endif; ?>
                                            <?php if (!$tiene_correo): ?><span class="text-danger"><i class="bi bi-exclamation-triangle"></i> Sin correo registrado</span><?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-nowrap"><?php echo ab_h($e['curso_ingreso']); ?></td>
                                    <td>
                                        <input type="number" class="form-control form-control-sm monto" id="monto_<?php echo $id; ?>"
                                               value="<?php echo $e['monto_abono'] !== null ? number_format((float)$e['monto_abono'], 2, '.', '') : ''; ?>"
                                               min="0" step="0.01">
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm obs" id="obs_<?php echo $id; ?>"
                                               value="<?php echo ab_h($e['observacion_abono']); ?>" placeholder="Opcional">
                                    </td>
                                    <td class="text-nowrap">
                                        <button type="button" class="btn btn-sm btn-primary" onclick="guardarAbono(<?php echo $id; ?>, this)">
                                            <i class="bi bi-save"></i> Guardar
                                        </button>
                                        <span class="estado-abono small ms-1"></span>
                                    </td>
                                    <td>
                                        <?php if ($ue):
                                            $er = isset($etiquetas_resultado[$ue['resultado']]) ? $etiquetas_resultado[$ue['resultado']] : array($ue['resultado'], 'secondary'); ?>
                                            <span class="badge bg-<?php echo $er[1]; ?>" <?php echo !empty($ue['detalle']) ? 'title="' . ab_h($ue['detalle']) . '"' : ''; ?>>
                                                <?php echo ab_h($er[0]); ?> · <?php echo date('d/m/Y H:i', strtotime($ue['fecha_envio'])); ?>
                                            </span>
                                            <?php if ($ue['resultado'] !== 'enviado' && $enviado_ok): ?>
                                                <div class="small text-success">Enviado antes el <?php echo date('d/m/Y', strtotime($alguna_vez_enviado[$id])); ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border">No enviado</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="barra-acciones d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSelPendientes">
                                <i class="bi bi-check2-square"></i> Seleccionar visibles sin mensaje
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnQuitarSel">
                                <i class="bi bi-x-square"></i> Quitar selección
                            </button>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span><strong id="contadorSel">0</strong> seleccionado(s)</span>
                            <button type="button" class="btn btn-success" id="btnAbrirConfirmar">
                                <i class="bi bi-send"></i> Enviar mensaje de prematrícula
                            </button>
                        </div>
                    </div>

                    <!-- Confirmación -->
                    <div class="modal fade" id="modalConfirmar" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-warning">
                                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle"></i> Confirmar envío</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <p>Se enviará el mensaje de prematrícula (pago de <strong><?php echo ab_h($PREMATRICULA['valor']); ?></strong>) a los representantes de <strong id="confCantidad">0</strong> estudiante(s).</p>
                                    <div class="alert alert-warning small mb-2 d-none" id="confReenvio">
                                        <span id="confReenvioN">0</span> de ellos ya recibieron el mensaje antes y lo recibirán de nuevo.
                                    </div>
                                    <div class="alert alert-info small mb-0 d-none" id="confMuchos">
                                        Son muchos correos a la vez. Office 365 permite unos 30 por minuto; si alguno falla, quedará en el registro como «Error» y podrá reenviarlo después. Se recomienda enviar por curso.
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="submit" class="btn btn-success" id="btnConfirmar"><i class="bi bi-send"></i> Confirmar y enviar</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- =============================================================
             3. REGISTRO DE ENVÍOS
             ============================================================= -->
        <div class="card mt-4 mb-5" id="registro-envios">
            <div class="card-header bg-light">
                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Registro de envíos del mensaje de prematrícula</h5>
            </div>
            <div class="card-body">
                <?php if (!$registro_disponible): ?>
                    <div class="alert alert-warning mb-0">
                        El registro de envíos aún no está activo. Ejecute el script <code>sql/envios_prematricula.sql</code> en la base de datos.
                    </div>
                <?php else: ?>
                    <form method="GET" class="row g-2 align-items-end mb-3" action="abonos.php#registro-envios">
                        <div class="col-md-5">
                            <label class="form-label small mb-1" for="hist_q">Estudiante</label>
                            <input type="text" class="form-control form-control-sm" id="hist_q" name="q"
                                   value="<?php echo ab_h($hist_q); ?>" placeholder="Nombres o apellidos">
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
                            <a href="abonos.php#registro-envios" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover tabla-envios mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th>Fecha de envío</th>
                                    <th>Estudiante</th>
                                    <th>Curso</th>
                                    <th>Enviado a</th>
                                    <th>Resultado</th>
                                    <th>Enviado por</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$historial): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-3">
                                        <?php echo ($hist_q !== '' || $hist_resultado !== '') ? 'No hay envíos que coincidan con el filtro.' : 'Aún no hay envíos registrados en este período.'; ?>
                                    </td></tr>
                                <?php endif; ?>
                                <?php foreach ($historial as $hrow):
                                    $er = isset($etiquetas_resultado[$hrow['resultado']]) ? $etiquetas_resultado[$hrow['resultado']] : array($hrow['resultado'], 'secondary'); ?>
                                    <tr>
                                        <td class="text-nowrap"><?php echo date('d/m/Y H:i', strtotime($hrow['fecha_envio'])); ?></td>
                                        <td><?php echo $hrow['apellidos'] !== null
                                                ? ab_h($hrow['apellidos'] . ' ' . $hrow['nombres'])
                                                : '<span class="text-muted">Estudiante eliminado (id ' . (int)$hrow['estudiante_id'] . ')</span>'; ?></td>
                                        <td class="text-nowrap"><?php echo ab_h($hrow['curso_ingreso']); ?></td>
                                        <td class="small"><?php echo ab_h($hrow['destinatarios']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $er[1]; ?>"><?php echo ab_h($er[0]); ?></span>
                                            <?php if (!empty($hrow['detalle'])): ?>
                                                <div class="small text-muted detalle"><?php echo ab_h($hrow['detalle']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small"><?php echo ab_h($hrow['usuario_nombre']); ?></td>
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
                                        <a class="page-link" href="<?php echo ab_h(ab_url_historial(array('pagina' => $hist_pagina - 1))); ?>">Anterior</a>
                                    </li>
                                    <li class="page-item disabled"><span class="page-link">Página <?php echo $hist_pagina; ?> de <?php echo $hist_paginas; ?></span></li>
                                    <li class="page-item <?php echo $hist_pagina >= $hist_paginas ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="<?php echo ab_h(ab_url_historial(array('pagina' => $hist_pagina + 1))); ?>">Siguiente</a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Vista previa del mensaje -->
    <div class="modal fade" id="modalVistaPrevia" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-envelope-open"></i> Mensaje de prematrícula</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        <strong>Asunto:</strong> <?php echo ab_h($PREMATRICULA['asunto']); ?><br>
                        <strong>De:</strong> <?php echo ab_h($PREMATRICULA['remitente_nombre']); ?> · <strong>Las respuestas llegan a:</strong> <?php echo ab_h($PREMATRICULA['responder_a']); ?>
                    </p>
                    <div class="vista-previa"><?php echo $vista_previa; ?></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function () {
        var filas = Array.prototype.slice.call(document.querySelectorAll('.tabla-est tbody tr'));
        var fTexto = document.getElementById('f_texto');
        var fCurso = document.getElementById('f_curso');
        var fAbono = document.getElementById('f_abono');
        var fEnvio = document.getElementById('f_envio');
        var contadorVisibles = document.getElementById('contadorVisibles');
        var contadorSel = document.getElementById('contadorSel');
        var selVisibles = document.getElementById('selVisibles');

        function visibles() {
            return filas.filter(function (tr) { return tr.style.display !== 'none'; });
        }

        function aplicarFiltros() {
            var t = (fTexto.value || '').toLowerCase().trim();
            filas.forEach(function (tr) {
                var ok = (!t || tr.dataset.texto.indexOf(t) !== -1)
                      && (!fCurso.value || tr.dataset.curso === fCurso.value)
                      && (!fAbono.value || tr.dataset.abono === fAbono.value)
                      && (!fEnvio.value || tr.dataset.envio === fEnvio.value);
                tr.style.display = ok ? '' : 'none';
            });
            contadorVisibles.textContent = 'Mostrando ' + visibles().length + ' de ' + filas.length + ' estudiante(s)';
            if (selVisibles) selVisibles.checked = false;
        }

        function actualizarSeleccion() {
            var n = 0;
            filas.forEach(function (tr) {
                var chk = tr.querySelector('.chk-est');
                tr.classList.toggle('seleccionado', chk.checked);
                if (chk.checked) n++;
            });
            if (contadorSel) contadorSel.textContent = n;
        }

        [fTexto, fCurso, fAbono, fEnvio].forEach(function (el) {
            el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', aplicarFiltros);
        });

        document.querySelectorAll('.chk-est').forEach(function (chk) {
            chk.addEventListener('change', actualizarSeleccion);
        });

        if (selVisibles) selVisibles.addEventListener('change', function () {
            var marcar = this.checked;
            visibles().forEach(function (tr) {
                var chk = tr.querySelector('.chk-est');
                if (!chk.disabled) chk.checked = marcar;
            });
            actualizarSeleccion();
        });

        var btnSelPend = document.getElementById('btnSelPendientes');
        if (btnSelPend) btnSelPend.addEventListener('click', function () {
            visibles().forEach(function (tr) {
                var chk = tr.querySelector('.chk-est');
                if (!chk.disabled && tr.dataset.envio === 'no') chk.checked = true;
            });
            actualizarSeleccion();
        });

        var btnQuitar = document.getElementById('btnQuitarSel');
        if (btnQuitar) btnQuitar.addEventListener('click', function () {
            document.querySelectorAll('.chk-est').forEach(function (c) { c.checked = false; });
            if (selVisibles) selVisibles.checked = false;
            actualizarSeleccion();
        });

        var btnAbrir = document.getElementById('btnAbrirConfirmar');
        if (btnAbrir) btnAbrir.addEventListener('click', function () {
            var sel = filas.filter(function (tr) { return tr.querySelector('.chk-est').checked; });
            if (sel.length === 0) {
                alert('Seleccione al menos un estudiante.');
                return;
            }
            var reenvios = sel.filter(function (tr) { return tr.dataset.envio === 'si'; }).length;
            document.getElementById('confCantidad').textContent = sel.length;
            document.getElementById('confReenvioN').textContent = reenvios;
            document.getElementById('confReenvio').classList.toggle('d-none', reenvios === 0);
            document.getElementById('confMuchos').classList.toggle('d-none', sel.length <= 30);
            new bootstrap.Modal(document.getElementById('modalConfirmar')).show();
        });

        var form = document.getElementById('formEnviar');
        if (form) form.addEventListener('submit', function (e) {
            if (document.querySelectorAll('.chk-est:checked').length === 0) {
                e.preventDefault();
                return;
            }
            var b = document.getElementById('btnConfirmar');
            b.disabled = true;
            b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando... no cierre la página';
        });

        aplicarFiltros();
        actualizarSeleccion();
    })();

    // Guardar abono (reutiliza guardar_abono.php)
    function guardarAbono(id, boton) {
        var monto = document.getElementById('monto_' + id).value;
        var obs = document.getElementById('obs_' + id).value;
        var estado = boton.parentNode.querySelector('.estado-abono');

        if (monto === '' || isNaN(parseFloat(monto)) || parseFloat(monto) < 0) {
            alert('Por favor, ingrese un monto válido.');
            return;
        }
        boton.disabled = true;
        estado.className = 'estado-abono small ms-1 text-muted';
        estado.textContent = 'Guardando...';

        fetch('guardar_abono.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ estudiante_id: id, monto: parseFloat(monto), observacion: obs })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.success) {
                estado.className = 'estado-abono small ms-1 text-success';
                estado.innerHTML = '<i class="bi bi-check-circle"></i> Guardado';
                var tr = boton.closest('tr');
                tr.dataset.abono = parseFloat(monto) > 0 ? 'con' : 'sin';
            } else {
                estado.className = 'estado-abono small ms-1 text-danger';
                estado.textContent = 'Error: ' + (data.error || 'no se pudo guardar');
            }
        })
        .catch(function () {
            estado.className = 'estado-abono small ms-1 text-danger';
            estado.textContent = 'Error al guardar';
        })
        .then(function () { boton.disabled = false; });
    }
    </script>
</body>
</html>
