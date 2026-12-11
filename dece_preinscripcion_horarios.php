<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  dece_preinscripcion_horarios.php
 *  Modulo del perfil DECE: HORARIOS DE PRE-INSCRIPCION
 * =====================================================================
 *
 *  Sigue el patron del sistema actual: guard de sesion en cabecera,
 *  POST + redireccion, Bootstrap 5.1.3 por CDN.
 *
 *  No modifica ningun modulo existente del DECE.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_requiere_perfil(array('dece'));

$horarios = new PreinscripcionHorario();
$mensaje  = '';
$tipo_mensaje = 'info';

$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : null;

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
            switch ($accion) {

                /* ---- Franja individual ---- */
                case 'crear':
                    $horarios->crear(array(
                        'periodo_id'  => $periodo_id,
                        'fecha'       => isset($_POST['fecha']) ? $_POST['fecha'] : '',
                        'hora_inicio' => isset($_POST['hora_inicio']) ? $_POST['hora_inicio'] : '',
                        'hora_fin'    => isset($_POST['hora_fin']) ? $_POST['hora_fin'] : '',
                        'cupos_total' => isset($_POST['cupos_total']) ? $_POST['cupos_total'] : 0,
                        'activo'      => 1,
                        'observacion' => preinsc_limpiar(isset($_POST['observacion']) ? $_POST['observacion'] : '', 255),
                    ));
                    $mensaje = 'Franja creada correctamente.';
                    $tipo_mensaje = 'success';
                    break;

                /* ---- Generacion en lote ----
                 * Crea una franja por cada intervalo entre la hora de
                 * apertura y la de cierre. Evita tener que dar de alta
                 * ocho franjas a mano por cada dia de atencion.
                 */
                case 'generar':
                    $fecha_desde = isset($_POST['lote_fecha_desde']) ? $_POST['lote_fecha_desde'] : '';
                    $fecha_hasta = isset($_POST['lote_fecha_hasta']) ? $_POST['lote_fecha_hasta'] : '';
                    $apertura    = isset($_POST['lote_hora_inicio']) ? $_POST['lote_hora_inicio'] : '';
                    $cierre      = isset($_POST['lote_hora_fin']) ? $_POST['lote_hora_fin'] : '';
                    $duracion    = isset($_POST['lote_duracion']) ? (int)$_POST['lote_duracion'] : 60;
                    $cupos       = isset($_POST['lote_cupos']) ? (int)$_POST['lote_cupos'] : 1;
                    $solo_habiles = !empty($_POST['lote_solo_habiles']);

                    if (!preinsc_validar_fecha($fecha_desde) || !preinsc_validar_fecha($fecha_hasta)) {
                        throw new InvalidArgumentException('Indique un rango de fechas válido.');
                    }
                    if (strtotime($fecha_hasta) < strtotime($fecha_desde)) {
                        throw new InvalidArgumentException('La fecha final no puede ser anterior a la inicial.');
                    }
                    if (strtotime($fecha_hasta) > strtotime($fecha_desde . ' +90 days')) {
                        throw new InvalidArgumentException('El rango no puede superar los 90 días.');
                    }
                    if ($duracion < 10 || $duracion > 240) {
                        throw new InvalidArgumentException('La duracion debe estar entre 10 y 240 minutos.');
                    }

                    $creadas = 0;
                    $omitidas = 0;
                    $dia = strtotime($fecha_desde);
                    $fin_rango = strtotime($fecha_hasta);

                    while ($dia <= $fin_rango) {
                        $numero_dia = (int)date('N', $dia);   // 6 = sabado, 7 = domingo
                        if ($solo_habiles && $numero_dia >= 6) {
                            $dia = strtotime('+1 day', $dia);
                            continue;
                        }

                        $fecha_actual = date('Y-m-d', $dia);
                        $hora = strtotime($fecha_actual . ' ' . $apertura);
                        $tope = strtotime($fecha_actual . ' ' . $cierre);

                        while ($hora + ($duracion * 60) <= $tope) {
                            try {
                                $horarios->crear(array(
                                    'periodo_id'  => $periodo_id,
                                    'fecha'       => $fecha_actual,
                                    'hora_inicio' => date('H:i:s', $hora),
                                    'hora_fin'    => date('H:i:s', $hora + ($duracion * 60)),
                                    'cupos_total' => $cupos,
                                    'activo'      => 1,
                                    'observacion' => null,
                                ));
                                $creadas++;
                            } catch (RuntimeException $e) {
                                // Franja duplicada: se omite y se sigue.
                                $omitidas++;
                            }
                            $hora += ($duracion * 60);
                        }

                        $dia = strtotime('+1 day', $dia);
                    }

                    $mensaje = 'Se crearon ' . $creadas . ' franja(s).';
                    if ($omitidas > 0) {
                        $mensaje .= ' Se omitieron ' . $omitidas . ' que ya existian.';
                    }
                    $tipo_mensaje = ($creadas > 0) ? 'success' : 'warning';
                    break;

                case 'editar':
                    $horarios->editar((int)$_POST['id'], array(
                        'cupos_total' => isset($_POST['cupos_total']) ? $_POST['cupos_total'] : 0,
                        'activo'      => !empty($_POST['activo']) ? 1 : 0,
                        'observacion' => preinsc_limpiar(isset($_POST['observacion']) ? $_POST['observacion'] : '', 255),
                    ));
                    $mensaje = 'Franja actualizada.';
                    $tipo_mensaje = 'success';
                    break;

                case 'eliminar':
                    $horarios->eliminar((int)$_POST['id']);
                    $mensaje = 'Franja eliminada.';
                    $tipo_mensaje = 'success';
                    break;

                default:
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
 *  Listado
 * ------------------------------------------------------------------- */
$desde = isset($_GET['desde']) && preinsc_validar_fecha($_GET['desde']) ? $_GET['desde'] : date('Y-m-d');
$hasta = isset($_GET['hasta']) && preinsc_validar_fecha($_GET['hasta']) ? $_GET['hasta'] : date('Y-m-d', strtotime('+60 days'));

$lista = $horarios->listar($desde, $hasta);

// Agrupacion por fecha para una lectura mas comoda.
$por_fecha = array();
foreach ($lista as $h) {
    $por_fecha[$h['fecha']][] = $h;
}

$total_cupos    = 0;
$total_ocupados = 0;
foreach ($lista as $h) {
    $total_cupos    += (int)$h['cupos_total'];
    $total_ocupados += (int)$h['cupos_ocupados'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Horarios de Pre-Inscripción - DECE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .franja-llena { background-color: #f8d7da; }
        .franja-inactiva { opacity: .55; }
        .dia-cabecera { background-color: #e9ecef; font-weight: 600; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="dece_dashboard.php">Sistema de Inscripción - DECE</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="dece_dashboard.php">Dashboard</a>
            <a class="nav-link active" href="dece_preinscripcion_horarios.php">Horarios de Pre-Inscripción</a>
            <a class="nav-link" href="dece_preinscripciones.php">Pre-Inscritos</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-0">Horarios de Pre-Inscripción</h4>
            <small class="text-muted">
                Franjas de visita que veran los representantes al finalizar su pre-inscripción.
            </small>
        </div>
        <div class="text-end">
            <div class="badge bg-primary fs-6">
                <?php echo $total_ocupados; ?> / <?php echo $total_cupos; ?> cupos reservados
            </div>
        </div>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?>">
            <?php echo preinsc_e($mensaje); ?>
        </div>
    <?php endif; ?>

    <div class="row g-3">

        <!-- ---------------- Panel de creacion ---------------- -->
        <div class="col-lg-4">

            <div class="card mb-3">
                <div class="card-header fw-bold">Generar franjas en lote</div>
                <div class="card-body">
                    <p class="text-muted small">
                        Crea automáticamente una franja por cada intervalo dentro del horario
                        de atencion, en todos los días del rango.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="accion" value="generar">
                        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Desde</label>
                                <input type="date" class="form-control form-control-sm" name="lote_fecha_desde"
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Hasta</label>
                                <input type="date" class="form-control form-control-sm" name="lote_fecha_hasta"
                                       value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Apertura</label>
                                <input type="time" class="form-control form-control-sm" name="lote_hora_inicio"
                                       value="08:00" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Cierre</label>
                                <input type="time" class="form-control form-control-sm" name="lote_hora_fin"
                                       value="13:00" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Duracion (min)</label>
                                <input type="number" class="form-control form-control-sm" name="lote_duracion"
                                       value="60" min="10" max="240" step="5" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Cupos por franja</label>
                                <input type="number" class="form-control form-control-sm" name="lote_cupos"
                                       value="5" min="1" max="200" required>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="1"
                                           name="lote_solo_habiles" id="habiles" checked>
                                    <label class="form-check-label small" for="habiles">
                                        Solo días laborables (excluir sabado y domingo)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100 mt-3">Generar</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">Crear una franja</div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="accion" value="crear">
                        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

                        <div class="mb-2">
                            <label class="form-label small">Fecha</label>
                            <input type="date" class="form-control form-control-sm" name="fecha"
                                   min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Hora inicio</label>
                                <input type="time" class="form-control form-control-sm" name="hora_inicio" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Hora fin</label>
                                <input type="time" class="form-control form-control-sm" name="hora_fin" required>
                            </div>
                        </div>
                        <div class="mb-2 mt-2">
                            <label class="form-label small">Cupos</label>
                            <input type="number" class="form-control form-control-sm" name="cupos_total"
                                   value="5" min="1" max="200" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">Observación (opcional)</label>
                            <input type="text" class="form-control form-control-sm" name="observacion" maxlength="255">
                        </div>
                        <button type="submit" class="btn btn-outline-primary btn-sm w-100">Crear franja</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ---------------- Listado ---------------- -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <form method="GET" class="row g-2 align-items-end">
                        <div class="col-auto">
                            <label class="form-label small mb-0">Desde</label>
                            <input type="date" class="form-control form-control-sm" name="desde"
                                   value="<?php echo preinsc_e($desde); ?>">
                        </div>
                        <div class="col-auto">
                            <label class="form-label small mb-0">Hasta</label>
                            <input type="date" class="form-control form-control-sm" name="hasta"
                                   value="<?php echo preinsc_e($hasta); ?>">
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-sm btn-secondary">Filtrar</button>
                        </div>
                    </form>
                </div>

                <div class="card-body p-0">
                <?php if (empty($por_fecha)): ?>
                    <div class="p-4 text-center text-muted">
                        No hay franjas configuradas en este rango de fechas.
                        <br>Use el panel de la izquierda para crearlas.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Horario</th>
                                <th class="text-center">Cupos</th>
                                <th class="text-center">Estado</th>
                                <th>Observación</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($por_fecha as $fecha => $franjas): ?>
                            <tr class="dia-cabecera">
                                <td colspan="5"><?php echo preinsc_e(preinsc_fecha_larga($fecha)); ?></td>
                            </tr>
                            <?php foreach ($franjas as $h):
                                $libres = (int)$h['cupos_total'] - (int)$h['cupos_ocupados'];
                                $clase  = '';
                                if (!$h['activo'])   { $clase = 'franja-inactiva'; }
                                elseif ($libres <= 0) { $clase = 'franja-llena'; }
                            ?>
                            <tr class="<?php echo $clase; ?>">
                                <td>
                                    <?php echo preinsc_e(preinsc_hora($h['hora_inicio'])); ?>
                                    &ndash;
                                    <?php echo preinsc_e(preinsc_hora($h['hora_fin'])); ?>
                                </td>
                                <td class="text-center">
                                    <?php echo (int)$h['cupos_ocupados']; ?> / <?php echo (int)$h['cupos_total']; ?>
                                </td>
                                <td class="text-center">
                                    <?php if (!$h['activo']): ?>
                                        <span class="badge bg-secondary">Inactiva</span>
                                    <?php elseif ($libres <= 0): ?>
                                        <span class="badge bg-danger">Llena</span>
                                    <?php else: ?>
                                        <span class="badge bg-success"><?php echo $libres; ?> libre(s)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?php echo preinsc_e($h['observacion']); ?></td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                            data-bs-target="#modal-<?php echo (int)$h['id']; ?>">Editar</button>

                                    <?php if ((int)$h['cupos_ocupados'] === 0): ?>
                                    <form method="POST" class="d-inline"
                                          onsubmit="return confirm('Eliminar esta franja?');">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
                                        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
                </div>
            </div>

            <p class="text-muted small mt-2">
                Una franja con reservas no se puede eliminar: desactivela en su lugar.
                Al desactivarla deja de ofrecerse a nuevos representantes, pero las visitas
                ya agendadas se mantienen.
            </p>
        </div>
    </div>
</div>

<!-- ---------------- Modales de edicion ---------------- -->
<?php foreach ($lista as $h): ?>
<div class="modal fade" id="modal-<?php echo (int)$h['id']; ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
        <input type="hidden" name="accion" value="editar">
        <input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
        <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

        <div class="modal-header">
            <h6 class="modal-title">
                <?php echo preinsc_e(preinsc_fecha_corta($h['fecha'])); ?> &middot;
                <?php echo preinsc_e(preinsc_hora($h['hora_inicio'])); ?>
            </h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
            <div class="mb-3">
                <label class="form-label small">Cupos totales</label>
                <input type="number" class="form-control" name="cupos_total"
                       value="<?php echo (int)$h['cupos_total']; ?>"
                       min="<?php echo max(1, (int)$h['cupos_ocupados']); ?>" max="200">
                <div class="form-text">
                    Reservados actualmente: <?php echo (int)$h['cupos_ocupados']; ?>.
                    No es posible bajar de esa cifra.
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label small">Observación</label>
                <input type="text" class="form-control" name="observacion" maxlength="255"
                       value="<?php echo preinsc_e($h['observacion']); ?>">
            </div>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" value="1" name="activo"
                       id="activo-<?php echo (int)$h['id']; ?>" <?php echo $h['activo'] ? 'checked' : ''; ?>>
                <label class="form-check-label" for="activo-<?php echo (int)$h['id']; ?>">
                    Franja activa (visible para los representantes)
                </label>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
