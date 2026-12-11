<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  dece_preinscripciones.php  -  FASE 8
 *  Perfil DECE: agenda de visitas y registro de atencion
 * =====================================================================
 *
 *  Minima exposicion: el DECE ve a quien va a atender y a que hora, con
 *  los datos de los estudiantes que necesita para la entrevista.
 *  NO accede al comprobante de pago ni a los datos financieros: no le
 *  hacen falta para su proceso.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_requiere_perfil(array('dece'));

$preinscripcion = new Preinscripcion();
$horarios       = new PreinscripcionHorario();

$mensaje = '';
$tipo_mensaje = 'info';

/* ---------------------------------------------------------------------
 *  Registro de la atencion
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
        $mensaje = 'La sesion expiro. Vuelva a intentarlo.';
        $tipo_mensaje = 'danger';
    } else {
        try {
            $preinscripcion_id = isset($_POST['preinscripcion_id']) ? (int)$_POST['preinscripcion_id'] : 0;
            $accion = isset($_POST['accion']) ? $_POST['accion'] : '';
            $observacion = preinsc_limpiar_texto(
                isset($_POST['observacion']) ? $_POST['observacion'] : '', 500
            );

            if ($accion === 'atendida' || $accion === 'no_asistio') {
                $horarios->marcarAtencion($preinscripcion_id, ($accion === 'atendida'), $observacion);
                $mensaje = ($accion === 'atendida')
                    ? 'Visita registrada como atendida.'
                    : 'Se registro la inasistencia.';
                $tipo_mensaje = 'success';

            } elseif ($accion === 'cancelar') {
                $horarios->cancelarReserva($preinscripcion_id, $observacion);
                $mensaje = 'Reserva cancelada. El cupo vuelve a estar disponible.';
                $tipo_mensaje = 'warning';

            } else {
                $mensaje = 'Accion no reconocida.';
                $tipo_mensaje = 'warning';
            }

        } catch (Exception $e) {
            $mensaje = $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

/* ---------------------------------------------------------------------
 *  Filtros
 * ------------------------------------------------------------------- */
$vista = isset($_GET['vista']) ? $_GET['vista'] : 'agenda';
if (!in_array($vista, array('agenda', 'todas'), true)) {
    $vista = 'agenda';
}

$fecha_agenda = (isset($_GET['fecha']) && preinsc_validar_fecha($_GET['fecha']))
    ? $_GET['fecha'] : date('Y-m-d');

$filtros = array(
    'busqueda' => preinsc_limpiar(isset($_GET['busqueda']) ? $_GET['busqueda'] : '', 60),
);

if ($vista === 'agenda') {
    // Solo las visitas de un dia concreto.
    $filtros['visita_fecha']    = $fecha_agenda;
    $filtros['solo_con_visita'] = true;
} else {
    $filtros['solo_con_visita'] = true;
}

$por_pagina = 30;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina - 1) * $por_pagina;

$solicitudes = $preinscripcion->listar($filtros, $por_pagina, $offset);
$total       = $preinscripcion->contar($filtros);
$paginas     = max(1, (int)ceil($total / $por_pagina));

// En la vista de agenda se ordena por hora, que es como se atiende.
if ($vista === 'agenda') {
    usort($solicitudes, function ($a, $b) {
        return strcmp((string)$a['visita_hora'], (string)$b['visita_hora']);
    });
}

$rotulos_visita = array(
    'reservada'  => array('info',      'Pendiente'),
    'atendida'   => array('success',   'Atendida'),
    'no_asistio' => array('danger',    'No asistio'),
    'cancelada'  => array('secondary', 'Cancelada'),
);

function curso_dece($curso)
{
    return ucwords(strtolower($curso));
}

function url_dece($n)
{
    $parametros = $_GET;
    $parametros['pagina'] = $n;
    return 'dece_preinscripciones.php?' . http_build_query($parametros);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pre-Inscritos - DECE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .hora { font-size: 1.05rem; font-weight: 700; color: #0d6efd; }
        .fila-atendida { background-color: #f1f8f2; }
        @media print {
            .no-imprimir { display: none !important; }
            body { background: #fff; }
        }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm no-imprimir">
    <div class="container-fluid">
        <a class="navbar-brand" href="dece_dashboard.php">Sistema de Inscripcion - DECE</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="dece_dashboard.php">Dashboard</a>
            <a class="nav-link" href="dece_preinscripcion_horarios.php">Horarios</a>
            <a class="nav-link active" href="dece_preinscripciones.php">Pre-Inscritos</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesion</a>
        </div>
    </div>
</nav>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h4 class="mb-0">Visitas de pre-inscripcion</h4>
            <small class="text-muted">
                Familias que agendaron una visita a la institucion.
            </small>
        </div>
        <button class="btn btn-sm btn-outline-secondary no-imprimir" onclick="window.print();">
            Imprimir agenda
        </button>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?> alert-dismissible no-imprimir">
            <?php echo preinsc_e($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ---------------- Filtros ---------------- -->
    <div class="card mb-3 no-imprimir">
        <div class="card-body py-3">
            <ul class="nav nav-pills mb-3">
                <li class="nav-item">
                    <a class="nav-link <?php echo ($vista === 'agenda') ? 'active' : ''; ?>"
                       href="dece_preinscripciones.php?vista=agenda&fecha=<?php echo preinsc_e($fecha_agenda); ?>">
                        Agenda del dia
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($vista === 'todas') ? 'active' : ''; ?>"
                       href="dece_preinscripciones.php?vista=todas">
                        Todas las visitas
                    </a>
                </li>
            </ul>

            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="vista" value="<?php echo preinsc_e($vista); ?>">

                <?php if ($vista === 'agenda'): ?>
                <div class="col-auto">
                    <label class="form-label small mb-0">Fecha</label>
                    <input type="date" class="form-control form-control-sm" name="fecha"
                           value="<?php echo preinsc_e($fecha_agenda); ?>">
                </div>
                <?php endif; ?>

                <div class="col-md-4">
                    <label class="form-label small mb-0">Buscar</label>
                    <input type="text" class="form-control form-control-sm" name="busqueda"
                           placeholder="Codigo, representante o estudiante"
                           value="<?php echo preinsc_e($filtros['busqueda']); ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-primary">Filtrar</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($vista === 'agenda'): ?>
        <h6 class="text-muted">
            <?php echo preinsc_e(preinsc_fecha_larga($fecha_agenda)); ?>
            &middot; <?php echo (int)$total; ?> visita(s)
        </h6>
    <?php endif; ?>

    <!-- ---------------- Listado ---------------- -->
    <?php if (empty($solicitudes)): ?>
        <div class="card">
            <div class="card-body text-center text-muted py-5">
                <?php if ($vista === 'agenda'): ?>
                    No hay visitas agendadas para esta fecha.
                <?php else: ?>
                    No hay visitas registradas.
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>

        <?php foreach ($solicitudes as $s):
            $estudiantes = $preinscripcion->obtenerEstudiantes($s['id']);
            $estado = isset($s['visita_estado']) ? $s['visita_estado'] : 'reservada';
            $r = isset($rotulos_visita[$estado]) ? $rotulos_visita[$estado] : $rotulos_visita['reservada'];
            $pendiente = ($estado === 'reservada');
        ?>
        <div class="card mb-2 <?php echo $pendiente ? '' : 'fila-atendida'; ?>">
            <div class="card-body py-3">
                <div class="row align-items-center">

                    <div class="col-md-2">
                        <div class="hora"><?php echo preinsc_e(preinsc_hora($s['visita_hora'])); ?></div>
                        <?php if ($vista === 'todas'): ?>
                            <div class="small text-muted">
                                <?php echo preinsc_e(preinsc_fecha_corta($s['visita_fecha'])); ?>
                            </div>
                        <?php endif; ?>
                        <span class="badge bg-<?php echo $r[0]; ?> mt-1"><?php echo preinsc_e($r[1]); ?></span>
                    </div>

                    <div class="col-md-4">
                        <div class="fw-bold"><?php echo preinsc_e($s['representante']); ?></div>
                        <?php
                        // Util para la entrevista: quien acompania al estudiante.
                        $rep = $preinscripcion->obtenerRepresentante($s['id']);
                        ?>
                        <?php if ($rep && !empty($rep['parentesco'])): ?>
                            <span class="badge bg-light text-dark border">
                                <?php echo preinsc_e($rep['parentesco']); ?>
                            </span>
                        <?php endif; ?>
                        <div class="small text-muted">
                            <?php echo preinsc_e($s['codigo']); ?>
                            <?php if (!empty($s['representante_telefono'])): ?>
                                &middot; <?php echo preinsc_e($s['representante_telefono']); ?>
                            <?php endif; ?>
                        </div>
                        <?php foreach (array('madre' => 'mamá', 'padre' => 'papá') as $t_sd => $r_sd): ?>
                            <?php if (!empty($s[$t_sd . '_sin_datos'])): ?>
                                <div class="small text-danger">
                                    Sin datos de <?php echo $r_sd; ?>:
                                    <?php echo preinsc_e($s[$t_sd . '_sin_datos_motivo']); ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                    <div class="col-md-4">
                        <?php foreach ($estudiantes as $e): ?>
                            <div class="small">
                                <?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?>
                                <span class="text-muted">
                                    &middot; <?php echo preinsc_e(curso_dece($e['curso_ingreso'])); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="col-md-2 text-end no-imprimir">
                        <?php if ($pendiente): ?>
                            <button class="btn btn-sm btn-primary" data-bs-toggle="modal"
                                    data-bs-target="#at-<?php echo (int)$s['id']; ?>">
                                Registrar
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

    <?php endif; ?>

    <?php if ($paginas > 1): ?>
    <nav class="mt-3 no-imprimir">
        <ul class="pagination pagination-sm justify-content-center">
            <?php for ($i = 1; $i <= $paginas; $i++): ?>
                <li class="page-item <?php echo ($i === $pagina) ? 'active' : ''; ?>">
                    <a class="page-link" href="<?php echo preinsc_e(url_dece($i)); ?>"><?php echo $i; ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>

<!-- ---------------- Modales de atencion ---------------- -->
<?php foreach ($solicitudes as $s):
    $estado = isset($s['visita_estado']) ? $s['visita_estado'] : 'reservada';
    if ($estado !== 'reservada') { continue; }
?>
<div class="modal fade" id="at-<?php echo (int)$s['id']; ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
        <input type="hidden" name="preinscripcion_id" value="<?php echo (int)$s['id']; ?>">

        <div class="modal-header">
            <h6 class="modal-title">
                <?php echo preinsc_e($s['codigo']); ?> &middot;
                <?php echo preinsc_e($s['representante']); ?>
            </h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
            <label class="form-label small">Observacion de la visita (opcional)</label>
            <textarea class="form-control" name="observacion" rows="3" maxlength="500"></textarea>
            <div class="form-text">
                Si cancela la reserva, el cupo vuelve a quedar disponible para otra familia.
            </div>
        </div>

        <div class="modal-footer d-flex justify-content-between">
            <button type="submit" name="accion" value="cancelar" class="btn btn-outline-secondary btn-sm"
                    onclick="return confirm('Cancelar la reserva y liberar el cupo?');">
                Cancelar reserva
            </button>
            <div class="d-flex gap-2">
                <button type="submit" name="accion" value="no_asistio" class="btn btn-danger btn-sm">
                    No asistio
                </button>
                <button type="submit" name="accion" value="atendida" class="btn btn-success btn-sm">
                    Atendida
                </button>
            </div>
        </div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
