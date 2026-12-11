<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  academico_preinscripciones.php  -  Perfil ACADEMICO (v3)
 * =====================================================================
 *
 *  Estudiantes aceptados por Secretaria (por pre-inscripcion o por
 *  inscripcion directa) que ya tienen cita DECE: son los que deben pasar
 *  a la evaluacion academica despues de su cita con el DECE.
 *
 *  Academico puede:
 *    - ver la cita DECE (fecha y hora) y el estado de cada estudiante,
 *    - consultar las credenciales Moodle (la contrasena se pide aparte),
 *    - asignar o cambiar el grupo (antes lo hacia Secretaria).
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

$preinscripcion = new Preinscripcion();

/* ---------------------------------------------------------------------
 *  Consulta de la contrasena Moodle (AJAX). No viaja en el HTML: solo
 *  se entrega al pulsar "Mostrar" y queda registrado en la bitacora.
 * ------------------------------------------------------------------- */
if (isset($_GET['credencial'])) {
    preinsc_requiere_perfil_json(array('academico'));

    $estudiante_id = (int)$_GET['credencial'];
    try {
        $stmt = preinsc_db()->prepare(
            'SELECT e.nombres, e.apellidos, e.curso_ingreso, e.usuario_moodle
               FROM estudiantes e
              WHERE e.id = :id'
        );
        $stmt->execute(array(':id' => $estudiante_id));
        $e = $stmt->fetch();
        if (!$e) {
            preinsc_json_error('Estudiante no encontrado.', array(), 404);
        }
        $cred = preinsc_moodle_credenciales($e['nombres'], $e['apellidos'], $e['curso_ingreso'], $e['usuario_moodle']);
        if (!$cred['creada']) {
            preinsc_json_error('Este estudiante no tiene cuenta Moodle creada.', array(), 404);
        }
        $preinscripcion->registrarConsultaMoodle($estudiante_id);
        preinsc_json(array('ok' => true, 'usuario' => $cred['usuario'], 'password' => $cred['password']));
    } catch (Exception $ex) {
        preinsc_log('credencial moodle: ' . $ex->getMessage());
        preinsc_json_error('No se pudo consultar la credencial.', array(), 500);
    }
}

preinsc_requiere_perfil(array('academico'));

$mensaje = '';
$tipo_mensaje = 'info';

/* ---------------------------------------------------------------------
 *  Asignacion de grupo
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
        $mensaje = 'La sesión expiró. Vuelva a intentarlo.';
        $tipo_mensaje = 'danger';
    } else {
        try {
            $estudiante_id = isset($_POST['estudiante_id']) ? (int)$_POST['estudiante_id'] : 0;
            $grupo = isset($_POST['grupo']) ? $_POST['grupo'] : '';
            $preinscripcion->asignarGrupoAcademico($estudiante_id, $grupo);
            $mensaje = 'Grupo guardado correctamente.';
            $tipo_mensaje = 'success';
        } catch (Exception $ex) {
            $mensaje = $ex->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

$busqueda   = preinsc_limpiar(isset($_GET['busqueda']) ? $_GET['busqueda'] : '', 60);
$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : null;

$estudiantes = array();
try {
    $estudiantes = $preinscripcion->listarParaAcademico($periodo_id, $busqueda);
} catch (Exception $ex) {
    preinsc_log('académico listado: ' . $ex->getMessage());
    $mensaje = 'No se pudo cargar el listado.';
    $tipo_mensaje = 'danger';
}

$grupos_max = PreinscripcionConfig::gruposMax();
$csrf = preinsc_csrf_token();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preinscripciones - Académico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .clave { font-family: monospace; letter-spacing: 1px; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="academico_dashboard.php">Dashboard Académico</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="academico_dashboard.php">Dashboard</a>
            <a class="nav-link active" href="academico_preinscripciones.php">Preinscripciones</a>
            <a class="nav-link" href="academico_reportes.php">Reportes</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container-fluid my-4 px-4">

    <h4>Preinscripciones &middot; Estudiantes para evaluación</h4>
    <p class="text-muted small">
        Estudiantes aceptados por Secretaría (pre-inscripción en línea o inscripción directa)
        que ya tienen cita con el DECE. Después de su cita
        con el DECE, cada estudiante debe acudir a este departamento para la evaluación
        (DECE &rarr; Académico).
    </p>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?> alert-dismissible">
            <?php echo preinsc_e($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="text" class="form-control form-control-sm" name="busqueda"
                   placeholder="Estudiante, cédula, curso o código"
                   value="<?php echo preinsc_e($busqueda); ?>">
        </div>
        <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-sm btn-primary">Buscar</button>
        </div>
    </form>

    <div class="card">
        <div class="card-body p-0">
        <?php if (empty($estudiantes)): ?>
            <div class="p-4 text-center text-muted">
                No hay estudiantes aceptados con cita DECE en este periodo.
            </div>
        <?php else: ?>
            <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Estudiante</th>
                        <th>Cédula</th>
                        <th>Curso</th>
                        <th>Cita DECE</th>
                        <th>Hora</th>
                        <th>Estado</th>
                        <th style="width:130px">Grupo</th>
                        <th>Usuario Moodle</th>
                        <th>Contraseña Moodle</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($estudiantes as $e):
                    $id   = (int)$e['estudiante_id'];
                    $cred = preinsc_moodle_credenciales($e['nombres'], $e['apellidos'], $e['curso_ingreso'], $e['usuario_moodle']);
                    $ts   = strtotime($e['cita_fecha_hora']);

                    if ($e['evaluado']) {
                        $estado = array('success', 'Evaluado');
                    } elseif ($e['cita_estado'] === 'atendida') {
                        $estado = array('primary', 'Listo para evaluación');
                    } else {
                        $estado = array('warning', 'Pendiente cita DECE');
                    }
                ?>
                    <tr>
                        <td>
                            <strong><?php echo preinsc_e($e['apellidos'] . ' ' . $e['nombres']); ?></strong>
                            <div class="text-muted small">
                                <?php echo $e['codigo'] ? preinsc_e($e['codigo']) : 'Inscripción directa'; ?>
                            </div>
                        </td>
                        <td class="small"><?php echo $e['cedula'] ? preinsc_e($e['cedula']) : '<span class="text-muted">-</span>'; ?></td>
                        <td class="small"><?php echo preinsc_e(ucwords(strtolower($e['curso_ingreso']))); ?></td>
                        <td class="small text-nowrap"><?php echo preinsc_e(date('d/m/Y', $ts)); ?></td>
                        <td class="small"><?php echo preinsc_e(date('H:i', $ts)); ?></td>
                        <td><span class="badge bg-<?php echo $estado[0]; ?>"><?php echo preinsc_e($estado[1]); ?></span></td>
                        <td>
                            <select class="form-select form-select-sm" name="grupo" form="g-<?php echo $id; ?>" required>
                                <option value="">Sin grupo</option>
                                <?php for ($g = 1; $g <= $grupos_max; $g++): ?>
                                    <option value="<?php echo $g; ?>"
                                        <?php echo ((string)$e['grupo'] === (string)$g) ? 'selected' : ''; ?>>
                                        Grupo <?php echo $g; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </td>
                        <td class="small">
                            <?php if ($cred['creada']): ?>
                                <?php echo preinsc_e($cred['usuario']); ?>
                            <?php elseif ($cred['aplica']): ?>
                                <span class="badge bg-warning text-dark">Cuenta pendiente</span>
                            <?php else: ?>
                                <span class="text-muted">No aplica</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap">
                            <?php if ($cred['creada']): ?>
                                <span class="clave" id="clave-<?php echo $id; ?>">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                                <button type="button" class="btn btn-sm btn-link p-0 ms-1 ver-clave"
                                        data-id="<?php echo $id; ?>" title="Mostrar contraseña">&#128065; Mostrar</button>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <form method="POST" id="g-<?php echo $id; ?>"
                                  action="academico_preinscripciones.php<?php echo $busqueda !== '' ? '?busqueda=' . urlencode($busqueda) : ''; ?>">
                                <input type="hidden" name="csrf" value="<?php echo preinsc_e($csrf); ?>">
                                <input type="hidden" name="estudiante_id" value="<?php echo $id; ?>">
                                <button type="submit" class="btn btn-sm btn-success">Guardar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <p class="text-muted small text-center mt-2">
        <?php echo count($estudiantes); ?> estudiante(s).
        Usuario y contraseña Moodle se muestran solo para los cursos con aula virtual.
    </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.ver-clave').forEach(function (boton) {
    boton.addEventListener('click', function () {
        var id = this.dataset.id;
        var destino = document.getElementById('clave-' + id);
        var self = this;

        if (self.dataset.visible === '1') {
            destino.textContent = '••••••••';
            self.dataset.visible = '0';
            self.innerHTML = '&#128065; Mostrar';
            return;
        }

        fetch('academico_preinscripciones.php?credencial=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (datos) {
                if (!datos.ok) { alert(datos.mensaje || 'No se pudo consultar la contraseña.'); return; }
                destino.textContent = datos.password;
                self.dataset.visible = '1';
                self.innerHTML = '&#128065; Ocultar';
            })
            .catch(function () { alert('No se pudo consultar la contraseña.'); });
    });
});
</script>
</body>
</html>
