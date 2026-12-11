<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  secretaria_preinscripcion_detalle.php  -  FASE 10
 *  Expediente completo, aceptacion y rechazo
 *  (v3: el grupo lo asigna Academico, ya no Secretaria)
 * =====================================================================
 *
 *  Aceptar una solicitud crea los registros definitivos en la tabla
 *  `estudiantes`. Toda esa operacion vive en PreinscripcionPromotor y
 *  ocurre dentro de una unica transaccion: se crean todos los
 *  estudiantes de la solicitud o no se crea ninguno.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';
require_once __DIR__ . '/preinscripcion_correo.php';

preinsc_requiere_perfil(array('secretaria'));

$preinscripcion = new Preinscripcion();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: secretaria_preinscripcion.php');
    exit();
}

$mensaje = '';
$tipo_mensaje = 'info';
$ids_creados = array();
$mensajes_moodle = array();

// Se lee antes de procesar el POST: la accion de agendar depende del
// metodo de pago de la solicitud.
$solicitud_metodo_pago = null;
try {
    $stmt_mp = preinsc_db()->prepare('SELECT metodo_pago FROM preinscripciones WHERE id = :id');
    $stmt_mp->execute(array(':id' => $id));
    $solicitud_metodo_pago = $stmt_mp->fetchColumn();
} catch (Exception $e) {
    preinsc_log('detalle metodo_pago: ' . $e->getMessage());
}

/* ---------------------------------------------------------------------
 *  Acciones
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
        $mensaje = 'La sesión expiró. Vuelva a intentarlo.';
        $tipo_mensaje = 'danger';
    } else {
        $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

        try {
            if ($accion === 'aceptar') {

                // v3: Secretaria ya no asigna grupo (lo hace Academico).
                $grupos = array();

                $observacion = preinsc_limpiar_texto(
                    isset($_POST['observacion']) ? $_POST['observacion'] : '', 500
                );

                $promotor    = new PreinscripcionPromotor();
                $ids_creados = $promotor->aceptarYPromover($id, $grupos, $observacion);

                $mensaje = 'Solicitud aceptada. Se crearon ' . count($ids_creados)
                         . ' registro(s) en la lista de estudiantes.';
                $tipo_mensaje = 'success';

                // Cuenta Moodle de cada estudiante (misma integracion que
                // registrar_inscripcion.php). Un fallo no revierte nada.
                $mensajes_moodle = $promotor->crearCuentasMoodle($id, $ids_creados);

                // El correo va despues del COMMIT: si falla, la aceptacion
                // y los estudiantes creados se mantienen.
                if (!PreinscripcionCorreo::decisionSecretaria($id, true, $observacion)) {
                    $mensaje .= ' No se pudo enviar el correo de aviso al representante.';
                }

            } elseif ($accion === 'rechazar') {

                $motivo = preinsc_limpiar_texto(isset($_POST['motivo']) ? $_POST['motivo'] : '', 500);
                $preinscripcion->rechazar($id, $motivo);

                $mensaje = 'Solicitud rechazada.';
                $tipo_mensaje = 'warning';

                if (!PreinscripcionCorreo::decisionSecretaria($id, false, $motivo)) {
                    $mensaje .= ' No se pudo enviar el correo de aviso: comuníquese con la familia.';
                }

            } elseif ($accion === 'agendar_visita') {

                // Solo para solicitudes que pagan presencialmente: el resto
                // agenda su propia visita desde el formulario publico.
                if (!preinsc_pago_presencial($solicitud_metodo_pago)) {
                    throw new RuntimeException(
                        'Esta solicitud no corresponde a pago en ventanilla de la institución.'
                    );
                }

                $horario_id = isset($_POST['horario_id']) ? (int)$_POST['horario_id'] : 0;
                if ($horario_id <= 0) {
                    throw new InvalidArgumentException('Seleccione un horario disponible.');
                }

                // Se reutiliza la MISMA reserva atomica del flujo publico.
                // No existe una segunda logica de cupos.
                $horarios  = new PreinscripcionHorario();
                $resultado = $horarios->reservar($id, $horario_id);

                if (!$resultado['ok']) {
                    $motivos = array(
                        'sin_cupo'           => 'Ese horario acaba de ocuparse. Elija otro.',
                        'ya_agendada'        => 'Esta solicitud ya tiene una visita agendada.',
                        'solicitud_invalida' => 'Solicitud no encontrada.',
                    );
                    throw new RuntimeException(
                        isset($motivos[$resultado['motivo']])
                            ? $motivos[$resultado['motivo']]
                            : 'No se pudo agendar la visita. Intente nuevamente.'
                    );
                }

                $mensaje = 'Visita agendada correctamente.';
                $tipo_mensaje = 'success';

                if (!PreinscripcionCorreo::visitaAgendadaPorInstitucion($id)) {
                    $mensaje .= ' No se pudo enviar el correo de aviso al representante.';
                    $tipo_mensaje = 'warning';
                }

            } else {
                $mensaje = 'Acción no reconocida.';
                $tipo_mensaje = 'warning';
            }

        } catch (Exception $e) {
            $mensaje = $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

/* ---------------------------------------------------------------------
 *  Datos del expediente
 * ------------------------------------------------------------------- */
$solicitud = $preinscripcion->obtenerCompleta($id);

if (!$solicitud || $solicitud['estado_general'] === 'borrador') {
    header('Location: secretaria_preinscripcion.php');
    exit();
}

$historial   = PreinscripcionAuditoria::historial($id, 50);
$comprobante = $solicitud['comprobante'];

$puede_decidir = ($solicitud['estado_general'] === 'registrada'
                  && $solicitud['estado_pago'] === 'aprobado'
                  && !$solicitud['promovida']);

$puede_rechazar = ($solicitud['estado_general'] === 'registrada' && !$solicitud['promovida']);

// Secretaria solo agenda cuando el pago es presencial y no hay reserva:
// el resto de familias elige su propio horario en el formulario publico.
$puede_agendar = (preinsc_pago_presencial($solicitud['metodo_pago'])
                  && empty($solicitud['visita'])
                  && $solicitud['estado_general'] === 'registrada');

$horarios_disponibles = array();
if ($puede_agendar) {
    try {
        $gestor_horarios = new PreinscripcionHorario();
        $horarios_disponibles = $gestor_horarios->disponibles(
            null, null, $solicitud['periodo_id']
        );
    } catch (Exception $e) {
        preinsc_log('detalle horarios: ' . $e->getMessage());
    }
}

$etiqueta = preinsc_etiqueta_estado(
    $solicitud['estado_general'], $solicitud['estado_pago'],
    $solicitud['estado_visita'], $solicitud['metodo_pago']
);
$color = preinsc_color_estado(
    $solicitud['estado_general'], $solicitud['estado_pago'],
    $solicitud['estado_visita'], $solicitud['metodo_pago']
);

function curso_legible($curso)
{
    return ucwords(strtolower($curso));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo preinsc_e($solicitud['codigo']); ?> - Secretaría</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="secretaria_preinscripcion.php">Volver al listado</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h4 class="mb-0"><?php echo preinsc_e($solicitud['codigo']); ?></h4>
            <small class="text-muted">
                Registrada el <?php echo preinsc_e(preinsc_fecha_larga($solicitud['fecha_registro'])); ?>
            </small>
        </div>
        <span class="badge bg-<?php echo preinsc_e($color); ?> fs-6"><?php echo preinsc_e($etiqueta); ?></span>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?>">
            <?php echo preinsc_e($mensaje); ?>
            <?php if (!empty($mensajes_moodle)): ?>
                <ul class="mt-2 mb-0 small">
                    <?php foreach ($mensajes_moodle as $mm): ?>
                        <li><?php echo preinsc_e($mm); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (!empty($ids_creados)): ?>
                <div class="mt-2 small">
                    Los estudiantes ya aparecen en los modulos existentes del sistema
                    (asignación de cupos, citas DECE, informes).
                    <a href="secretaria_dashboard.php" class="alert-link">Ir al dashboard</a>.
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($solicitud['estado_pago'] !== 'aprobado' && $solicitud['estado_general'] === 'registrada'): ?>
        <div class="alert alert-warning">
            <strong>Esta solicitud aún no puede aceptarse.</strong>
            El pago debe ser aprobado por el Departamento Financiero antes de continuar.
            Estado actual del pago:
            <em><?php echo preinsc_e(str_replace('_', ' ', $solicitud['estado_pago'])); ?></em>.
        </div>
    <?php endif; ?>

    <?php if ($solicitud['promovida']): ?>
        <div class="alert alert-success">
            Solicitud aceptada y promovida el
            <?php echo preinsc_e(preinsc_fecha_larga($solicitud['fecha_promocion'])); ?>.
            Los estudiantes ya forman parte del registro oficial. Cualquier correccion se realiza
            desde <a href="editar_estudiantes.php" class="alert-link">Editar Estudiantes</a>.
        </div>
    <?php endif; ?>

    <div class="row g-3">

        <!-- ============ Columna izquierda: expediente ============ -->
        <div class="col-lg-8">

            <!-- Familia -->
            <div class="card mb-3">
                <div class="card-header fw-bold">Informacion familiar</div>
                <div class="card-body">
                    <?php
                    $rotulos_persona = array(
                        'representante' => 'Representante Legal',
                        'madre'         => 'Mamá',
                        'padre'         => 'Papá',
                    );
                    foreach ($rotulos_persona as $tipo => $rotulo):
                        if (!isset($solicitud['personas'][$tipo])):
                            // v3: datos de mama o papa no proporcionados.
                            if ($tipo !== 'representante' && !empty($solicitud[$tipo . '_sin_datos'])):
                    ?>
                    <h6 class="text-primary"><?php echo preinsc_e($rotulo); ?></h6>
                    <div class="alert alert-light border small py-2 mb-3">
                        <strong>Datos no proporcionados.</strong>
                        Motivo: <?php echo preinsc_e($solicitud[$tipo . '_sin_datos_motivo']); ?>
                    </div>
                    <?php
                            endif;
                            continue;
                        endif;
                        $p = $solicitud['personas'][$tipo];
                    ?>
                    <h6 class="text-primary"><?php echo preinsc_e($rotulo); ?></h6>
                    <dl class="row small mb-3">
                        <dt class="col-sm-3">Nombre</dt>
                        <dd class="col-sm-9"><?php echo preinsc_e($p['nombres'] . ' ' . $p['apellidos']); ?></dd>

                        <?php if (!empty($p['cedula'])): ?>
                            <dt class="col-sm-3">Cédula</dt>
                            <dd class="col-sm-9"><?php echo preinsc_e($p['cedula']); ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($p['fecha_nacimiento'])): ?>
                            <dt class="col-sm-3">Nacimiento</dt>
                            <dd class="col-sm-9">
                                <?php echo preinsc_e(preinsc_fecha_corta($p['fecha_nacimiento'])); ?>
                                <span class="text-muted">
                                    (<?php echo (int)preinsc_edad($p['fecha_nacimiento']); ?> años)
                                </span>
                            </dd>
                        <?php endif; ?>

                        <?php if (!empty($p['telefono'])): ?>
                            <dt class="col-sm-3">Teléfono</dt>
                            <dd class="col-sm-9"><?php echo preinsc_e($p['telefono']); ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($p['email'])): ?>
                            <dt class="col-sm-3">Correo</dt>
                            <dd class="col-sm-9"><?php echo preinsc_e($p['email']); ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($p['parentesco'])): ?>
                            <dt class="col-sm-3">Parentesco</dt>
                            <dd class="col-sm-9"><?php echo preinsc_e($p['parentesco']); ?></dd>
                        <?php endif; ?>
                    </dl>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Estudiantes y grupos -->
            <div class="card mb-3">
                <div class="card-header fw-bold">
                    Estudiantes
                    <span class="fw-normal small text-muted">
                        &middot; el grupo lo asigna el Departamento Académico
                    </span>
                </div>
                <div class="card-body">
                <form method="POST" id="form-decision">
                    <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

                    <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>#</th><th>Nombre</th><th>Nacimiento</th>
                                <th>Procedencia</th><th>Curso</th><th style="width:140px">Grupo</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($solicitud['estudiantes'] as $n => $e): ?>
                            <tr>
                                <td><?php echo $n + 1; ?></td>
                                <td>
                                    <?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?>
                                    <?php if (!empty($e['cedula'])): ?>
                                        <div class="text-muted small">C.I. <?php echo preinsc_e($e['cedula']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($e['observacion'])): ?>
                                        <div class="text-muted small">
                                            <?php echo preinsc_e($e['observacion']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($e['estudiante_id'])): ?>
                                        <div class="badge bg-success mt-1">
                                            Estudiante #<?php echo (int)$e['estudiante_id']; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php echo preinsc_e(preinsc_fecha_corta($e['fecha_nacimiento'])); ?>
                                    <div class="text-muted">
                                        <?php echo (int)preinsc_edad($e['fecha_nacimiento']); ?> años
                                    </div>
                                </td>
                                <td class="small">
                                    <?php echo preinsc_e($e['escuela_procedencia'] ? $e['escuela_procedencia'] : '-'); ?>
                                </td>
                                <td class="small fw-bold">
                                    <?php echo preinsc_e(curso_legible($e['curso_ingreso'])); ?>
                                </td>
                                <td>
                                    <?php if (!empty($e['grupo_asignado'])): ?>
                                        <span class="badge bg-secondary">
                                            Grupo <?php echo preinsc_e($e['grupo_asignado']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Pendiente (Académico)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>

                    <?php if (!$solicitud['promovida']): ?>
                    <div class="mb-3">
                        <label class="form-label small">Observación de Secretaría (opcional)</label>
                        <textarea class="form-control form-control-sm" name="observacion" rows="2"
                                  maxlength="500"><?php echo preinsc_e($solicitud['observacion_secretaria']); ?></textarea>
                    </div>

                    <div class="d-flex flex-wrap gap-2 justify-content-end">
                        <?php if ($puede_rechazar): ?>
                        <button type="button" class="btn btn-danger btn-sm"
                                data-bs-toggle="modal" data-bs-target="#modal-rechazo">
                            No aceptar
                        </button>
                        <?php endif; ?>

                        <button type="submit" name="accion" value="aceptar" class="btn btn-success"
                                <?php echo $puede_decidir ? '' : 'disabled'; ?>
                                onclick="return confirm('Al aceptar se crearan <?php echo count($solicitud['estudiantes']); ?> registro(s) definitivo(s) en la lista de estudiantes. Esta accion no se puede deshacer desde este modulo. Continuar?');">
                            Aceptar y registrar estudiantes
                        </button>
                    </div>
                    <?php endif; ?>
                </form>
                </div>
            </div>

            <!-- Historial -->
            <div class="card mb-3">
                <div class="card-header fw-bold">Trazabilidad</div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                    <table class="table table-sm small mb-0">
                        <thead class="table-light">
                            <tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Cambio</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($historial as $h): ?>
                            <tr>
                                <td class="text-nowrap">
                                    <?php echo preinsc_e(date('d/m/Y H:i', strtotime($h['fecha_hora']))); ?>
                                </td>
                                <td>
                                    <?php echo preinsc_e($h['usuario_nombre'] ? $h['usuario_nombre'] : 'Representante'); ?>
                                    <div class="text-muted"><?php echo preinsc_e($h['usuario_tipo']); ?></div>
                                </td>
                                <td><?php echo preinsc_e(str_replace('_', ' ', $h['accion'])); ?></td>
                                <td>
                                    <?php if ($h['estado_anterior'] || $h['estado_nuevo']): ?>
                                        <?php echo preinsc_e($h['estado_anterior']); ?>
                                        &rarr; <?php echo preinsc_e($h['estado_nuevo']); ?>
                                    <?php endif; ?>
                                    <?php if (!empty($h['observacion'])): ?>
                                        <div class="text-muted"><?php echo preinsc_e($h['observacion']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ Columna derecha: pago y visita ============ -->
        <div class="col-lg-4">

            <div class="card mb-3">
                <div class="card-header fw-bold">Pago</div>
                <div class="card-body small">
                    <dl class="row mb-0">
                        <dt class="col-6">Valor total</dt>
                        <dd class="col-6"><?php echo preinsc_e(preinsc_moneda($solicitud['valor_total'])); ?></dd>

                        <dt class="col-6">Estado</dt>
                        <dd class="col-6"><?php echo preinsc_e(str_replace('_', ' ', $solicitud['estado_pago'])); ?></dd>

                        <?php if ($comprobante): ?>
                            <dt class="col-6">Cuenta</dt>
                            <dd class="col-6"><?php echo preinsc_e($comprobante['banco_destino']); ?></dd>

                            <dt class="col-6">Documento</dt>
                            <dd class="col-6"><?php echo preinsc_e($comprobante['numero_documento']); ?></dd>

                            <dt class="col-6">Fecha</dt>
                            <dd class="col-6">
                                <?php echo preinsc_e(preinsc_fecha_corta($comprobante['fecha_transferencia'])); ?>
                            </dd>
                        <?php endif; ?>
                    </dl>

                    <?php if ($comprobante && !empty($comprobante['motivo_rechazo'])): ?>
                        <div class="alert alert-danger small py-2 mt-2 mb-0">
                            Rechazado: <?php echo preinsc_e($comprobante['motivo_rechazo']); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($comprobante): ?>
                        <a class="btn btn-sm btn-outline-primary mt-3 w-100"
                           href="preinscripcion_descargar.php?id=<?php echo (int)$comprobante['id']; ?>"
                           target="_blank" rel="noopener">
                            Ver comprobante
                        </a>
                        <div class="form-text">
                            La aprobación del pago corresponde al Departamento Financiero.
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-0 mt-2">No hay comprobante cargado.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-bold">Visita</div>
                <div class="card-body small">
                    <?php if (!empty($solicitud['visita'])): $v = $solicitud['visita']; ?>
                        <dl class="row mb-0">
                            <dt class="col-5">Fecha</dt>
                            <dd class="col-7"><?php echo preinsc_e(preinsc_fecha_corta($v['fecha'])); ?></dd>

                            <dt class="col-5">Hora</dt>
                            <dd class="col-7">
                                <?php echo preinsc_e(preinsc_hora($v['hora_inicio'])); ?> &ndash;
                                <?php echo preinsc_e(preinsc_hora($v['hora_fin'])); ?>
                            </dd>

                            <dt class="col-5">Estado</dt>
                            <dd class="col-7"><?php echo preinsc_e($v['estado']); ?></dd>
                        </dl>
                        <?php if (!empty($v['observacion_dece'])): ?>
                            <div class="mt-2">
                                <div class="text-muted">Observación del DECE</div>
                                <?php echo preinsc_e($v['observacion_dece']); ?>
                            </div>
                        <?php endif; ?>
                    <?php elseif ($puede_agendar): ?>

                        <dl class="row mb-2">
                            <dt class="col-5">Método de pago</dt>
                            <dd class="col-7">
                                <?php echo preinsc_e(preinsc_etiqueta_metodo_pago($solicitud['metodo_pago'])); ?>
                            </dd>
                            <dt class="col-5">Estado de visita</dt>
                            <dd class="col-7">Pendiente de agendamiento</dd>
                        </dl>

                        <?php if (empty($horarios_disponibles)): ?>
                            <div class="alert alert-warning small py-2 mb-0">
                                No hay horarios disponibles. El DECE debe publicarlos desde
                                su modulo de <em>Horarios de Pre-Inscripción</em>.
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
                                <input type="hidden" name="accion" value="agendar_visita">

                                <label class="form-label small mb-1">Horario</label>
                                <select class="form-select form-select-sm mb-2" name="horario_id" required>
                                    <option value="">Seleccionar horario</option>
                                    <?php foreach ($horarios_disponibles as $h): ?>
                                        <option value="<?php echo (int)$h['id']; ?>">
                                            <?php
                                            echo preinsc_e(
                                                preinsc_fecha_corta($h['fecha']) . '  ' .
                                                preinsc_hora($h['hora_inicio']) . '-' .
                                                preinsc_hora($h['hora_fin']) .
                                                '  (' . (int)$h['cupos_libres'] . ' cupo(s))'
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <button type="submit" class="btn btn-primary btn-sm w-100">
                                    Agendar visita
                                </button>
                                <div class="form-text">
                                    Solo aparecen los horarios activos, con cupo y desde el día siguiente, publicados por el DECE.
                                    El representante recibirá la fecha por correo.
                                </div>
                            </form>
                        <?php endif; ?>

                    <?php else: ?>
                        <p class="text-muted mb-0">Sin visita agendada.</p>
                        <?php if (!preinsc_pago_presencial($solicitud['metodo_pago'])): ?>
                            <div class="form-text">
                                La agenda la elige el representante desde el formulario público.
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">Origen</div>
                <div class="card-body small text-muted">
                    Solicitud creada el
                    <?php echo preinsc_e(preinsc_fecha_corta($solicitud['fecha_creacion'])); ?><br>
                    Método de pago declarado:
                    <?php echo preinsc_e(preinsc_etiqueta_metodo_pago($solicitud['metodo_pago'])); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ---------------- Modal de rechazo ---------------- -->
<?php if ($puede_rechazar): ?>
<div class="modal fade" id="modal-rechazo" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
        <input type="hidden" name="accion" value="rechazar">

        <div class="modal-header">
            <h6 class="modal-title">No aceptar la solicitud</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
            <p class="small text-muted">
                Esta acción cierra la solicitud. El representante podrá consultar el resultado
                desde su enlace de seguimiento.
            </p>
            <label class="form-label small">Motivo (obligatorio)</label>
            <textarea class="form-control" name="motivo" rows="3" maxlength="500" required></textarea>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-danger">Confirmar rechazo</button>
        </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
