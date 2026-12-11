<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_estado.php
 *  Paso 7 (confirmacion) y panel publico de seguimiento
 * =====================================================================
 *
 *  Una sola pantalla cubre las dos necesidades:
 *    - Recien terminado el proceso  -> ?nueva=1  (mensaje de exito)
 *    - Consulta posterior           -> ?t=<token> desde el correo
 *
 *  El acceso es SIEMPRE por token de 64 caracteres. No existe busqueda
 *  por codigo + cedula: seria enumerable y expondria datos de menores.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

if (!preinsc_limite_ok('estado', 30, 60)) {
    http_response_code(429);
    exit('Demasiadas consultas. Espere un momento.');
}

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

$recien_registrada = !empty($_GET['nueva']);

/* ---------------------------------------------------------------------
 *  Sin token valido: no se revela si existe o no. Mensaje unico.
 * ------------------------------------------------------------------- */
if (!$solicitud || empty($solicitud['codigo'])) {
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow">
        <title>Consulta de pre-inscripción</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light">
        <div class="container py-5">
            <div class="row justify-content-center">
                <div class="col-md-6 text-center">
                    <img src="logo.png" alt="Logo" style="max-width:110px" class="mb-3">
                    <div class="alert alert-warning">
                        <h5>No pudimos encontrar la solicitud</h5>
                        <p class="mb-0 small">
                            El enlace puede haber caducado o no ser válido. Utilice el enlace
                            que recibió en su correo electrónico, o comuníquese con la
                            Secretaría de la institución indicando su código de pre-inscripción.
                        </p>
                    </div>
                    <a href="preinscripcion.php" class="btn btn-primary">Iniciar una nueva pre-inscripción</a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

/* ---------------------------------------------------------------------
 *  Datos de la solicitud
 * ------------------------------------------------------------------- */
$personas    = $preinscripcion->obtenerPersonas($solicitud['id']);
$estudiantes = $preinscripcion->obtenerEstudiantes($solicitud['id']);
$comprobante = $preinscripcion->obtenerComprobanteVigente($solicitud['id']);
$visita      = $preinscripcion->obtenerVisita($solicitud['id']);

$representante = isset($personas['representante']) ? $personas['representante'] : null;

$etiqueta = preinsc_etiqueta_estado(
    $solicitud['estado_general'], $solicitud['estado_pago'],
    $solicitud['estado_visita'], $solicitud['metodo_pago']
);
$color = preinsc_color_estado(
    $solicitud['estado_general'], $solicitud['estado_pago'],
    $solicitud['estado_visita'], $solicitud['metodo_pago']
);

$pago_presencial = preinsc_pago_presencial($solicitud['metodo_pago']);

// El representante puede volver a subir comprobante si Economato lo rechazo.
$puede_corregir_pago = ($solicitud['estado_pago'] === 'rechazado');

function etiqueta_curso_estado($curso)
{
    return ucwords(strtolower($curso));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Pre-Inscripción <?php echo preinsc_e($solicitud['codigo']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; padding-bottom: 3rem; }
        .panel {
            background: #fff; border-radius: 10px;
            box-shadow: 0 2px 12px rgba(0,0,0,.08); padding: 26px;
        }
        .codigo {
            font-size: 1.8rem; font-weight: 700; letter-spacing: 1px; color: #0d6efd;
        }
        .logo { max-width: 110px; }

        /* Version para impresion: solo el contenido util */
        @media print {
            body { background: #fff; }
            .no-imprimir { display: none !important; }
            .panel { box-shadow: none; padding: 0; }
        }
    </style>
</head>
<body>
<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <div class="panel">

        <div class="text-center mb-4">
            <img src="logo.png" alt="Logo" class="logo mb-2">
            <div class="text-muted small">Unidad Educativa Fiscomisional &laquo;Ejemplo&raquo;</div>
        </div>

        <?php if ($recien_registrada): ?>
        <div class="alert alert-success text-center">
            <h5 class="alert-heading mb-1">Pre-inscripción registrada correctamente</h5>
            <p class="mb-0 small">
                Guarde este código. Le enviamos también una copia a su correo electrónico.
            </p>
        </div>
        <?php endif; ?>

        <div class="text-center mb-4">
            <div class="text-muted small">Código de pre-inscripción</div>
            <div class="codigo"><?php echo preinsc_e($solicitud['codigo']); ?></div>
            <span class="badge bg-<?php echo preinsc_e($color); ?> mt-2"><?php echo preinsc_e($etiqueta); ?></span>
        </div>

        <?php if ($puede_corregir_pago): ?>
        <div class="alert alert-danger no-imprimir">
            <h6 class="alert-heading">Su comprobante fue rechazado</h6>
            <?php if ($comprobante && !empty($comprobante['motivo_rechazo'])): ?>
                <p class="small mb-2">
                    <strong>Motivo:</strong> <?php echo preinsc_e($comprobante['motivo_rechazo']); ?>
                </p>
            <?php endif; ?>
            <a href="preinscripcion.php?paso=5" class="btn btn-sm btn-danger">
                Subir un nuevo comprobante
            </a>
        </div>
        <?php endif; ?>

        <!-- ---------------- Datos generales ---------------- -->
        <h6 class="border-bottom pb-2">Datos de la solicitud</h6>
        <dl class="row small">
            <dt class="col-sm-4">Representante</dt>
            <dd class="col-sm-8">
                <?php echo $representante ? preinsc_e($representante['nombres'] . ' ' . $representante['apellidos']) : '-'; ?>
            </dd>

            <?php if ($representante && !empty($representante['parentesco'])): ?>
                <dt class="col-sm-4">Parentesco</dt>
                <dd class="col-sm-8"><?php echo preinsc_e($representante['parentesco']); ?></dd>
            <?php endif; ?>

            <dt class="col-sm-4">Estudiantes</dt>
            <dd class="col-sm-8"><?php echo (int)$solicitud['num_estudiantes']; ?></dd>

            <dt class="col-sm-4">Valor declarado</dt>
            <dd class="col-sm-8"><?php echo preinsc_e(preinsc_moneda($solicitud['valor_total'])); ?></dd>

            <dt class="col-sm-4">Fecha de registro</dt>
            <dd class="col-sm-8">
                <?php echo preinsc_e(preinsc_fecha_larga($solicitud['fecha_registro'] ? $solicitud['fecha_registro'] : $solicitud['fecha_creacion'])); ?>
            </dd>
        </dl>

        <?php if ($pago_presencial && $solicitud['estado_pago'] === 'pendiente'): ?>
        <div class="alert alert-warning mt-3">
            <h6 class="alert-heading mb-1">Debe acercarse a la institución</h6>
            <p class="mb-0 small">
                Usted eligió <strong>depósito en ventanilla de la institución</strong>.
                Debe acercarse a realizar el respectivo proceso de pago de forma presencial,
                por <?php echo preinsc_e(preinsc_moneda($solicitud['valor_total'])); ?>.
                Con este método no debe subir comprobante ni agendar la cita: una vez
                validado el pago, Secretaría le asignará la fecha y hora de su cita con el DECE.
            </p>
        </div>
        <?php endif; ?>

        <!-- ---------------- Visita ---------------- -->
        <h6 class="border-bottom pb-2 mt-4">Cita con el DECE</h6>
        <?php if ($visita && $visita['estado'] !== 'cancelada'): ?>
            <div class="alert alert-light border">
                <div class="row">
                    <div class="col-sm-6">
                        <div class="text-muted small">Fecha</div>
                        <strong><?php echo preinsc_e(preinsc_fecha_larga($visita['fecha'])); ?></strong>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted small">Hora</div>
                        <strong>
                            <?php echo preinsc_e(preinsc_hora($visita['hora_inicio'])); ?>
                        </strong>
                    </div>
                </div>
                <?php if (!empty($visita['observacion_horario'])): ?>
                    <div class="small text-muted mt-2"><?php echo preinsc_e($visita['observacion_horario']); ?></div>
                <?php endif; ?>
                <div class="small mt-2">Entrevista/evaluación psicosocial con el estudiante y su representante.</div>
            </div>

            <div class="alert alert-warning">
                <h6 class="alert-heading mb-1">&#128337; IMPORTANTE</h6>
                <p class="mb-0"><?php echo preinsc_e(preinsc_aviso_llegada()); ?></p>
            </div>
        <?php else: ?>
            <p class="text-muted small">
                <?php if ($pago_presencial): ?>
                    La institución le asignará la fecha y hora de su cita con el DECE una vez
                    validado el pago, y se la enviará por correo.
                <?php else: ?>
                    Aún no tiene una cita con el DECE agendada.
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <!-- ---------------- Estudiantes ---------------- -->
        <h6 class="border-bottom pb-2 mt-4">Estudiantes pre-inscritos</h6>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead class="table-light">
                    <tr><th>#</th><th>Nombre</th><th>Curso</th></tr>
                </thead>
                <tbody>
                <?php foreach ($estudiantes as $n => $e): ?>
                    <tr>
                        <td><?php echo $n + 1; ?></td>
                        <td><?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?></td>
                        <td><?php echo preinsc_e(etiqueta_curso_estado($e['curso_ingreso'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- ---------------- Recordatorio ---------------- -->
        <?php if (!empty($solicitud['consentimiento_aceptado'])): ?>
        <div class="alert alert-success small mt-3">
            <strong>Consentimiento de protección de datos aceptado</strong>
            el <?php echo preinsc_e(preinsc_fecha_larga($solicitud['consentimiento_fecha'])); ?>.
            No necesita imprimirlo ni traerlo firmado.
        </div>
        <?php endif; ?>

        <!-- ---------------- Ruta del proceso (v3) ---------------- -->
        <h6 class="border-bottom pb-2 mt-4">Ruta después de la preinscripción</h6>
        <ol class="small ps-3 mb-2">
            <?php foreach (preinsc_ruta_proceso($pago_presencial ? 'presencial' : 'transferencia') as $paso): ?>
            <li class="mb-2">
                <strong><?php echo preinsc_e($paso['titulo']); ?>.</strong>
                <?php echo preinsc_e($paso['texto']); ?>
                <?php if ($paso['documentos']): ?>
                    <ul class="mt-1">
                        <?php foreach (preinsc_documentos_requeridos() as $doc): ?>
                            <li><?php echo preinsc_e($doc); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($paso['duracion']): ?>
                    <div class="text-muted">Duración aproximada: <?php echo preinsc_e($paso['duracion']); ?>.</div>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
        <p class="small mb-3">
            <strong>Orden:</strong> primero la cita con el DECE (entrevista/evaluación psicosocial)
            y, al terminar, la evaluación de conocimiento en el Departamento Académico
            (DECE &rarr; Académico). No son actividades simultáneas.
        </p>

        <div class="alert alert-danger small">
            <strong>IMPORTANTE:</strong> <?php echo preinsc_e(preinsc_aviso_correo()); ?>
        </div>

        <div class="alert alert-secondary small">
            La pre-inscripción registra su solicitud e inicia el proceso de admisión.
            No constituye por si sola la admisión definitiva del estudiante, que depende
            de la revisión de la institución.
        </div>

        <!-- ---------------- Acciones ---------------- -->
        <div class="d-flex flex-wrap gap-2 justify-content-center mt-4 no-imprimir">
            <button class="btn btn-outline-primary" onclick="window.print();">Imprimir</button>
            <?php foreach ($estudiantes as $e): ?>
                <a class="btn btn-outline-secondary btn-sm"
                   href="preinscripcion_consentimiento.php?estudiante=<?php echo (int)$e['id']; ?>"
                   target="_blank" rel="noopener">
                    Consentimiento: <?php echo preinsc_e($e['nombres']); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <p class="text-center text-muted small mt-4 no-imprimir mb-0">
            Guarde este enlace para consultar el estado de su solicitud en cualquier momento.
        </p>

      </div>
    </div>
  </div>
</div>
</body>
</html>
