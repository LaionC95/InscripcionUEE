<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

$mensaje = '';

// [CITA DECE] Asignacion de la cita con el DECE al registrar la inscripcion
// presencial. Usa los horarios que el DECE publica para la pre-inscripcion.
$cita_dece_disponible = is_file(__DIR__ . '/secretaria_cita_dece_inscripcion.php');
if ($cita_dece_disponible) {
    require_once __DIR__ . '/secretaria_cita_dece_inscripcion.php';
}
// [/CITA DECE]

// ============================================================================
// INTEGRACIÓN MOODLE
// La configuración y las funciones están en moodle_integracion.php, sin
// cambios, para compartirlas con la aceptación de pre-inscripciones.
// ============================================================================
require_once __DIR__ . '/moodle_integracion.php';
$MOODLE_CURSOS = moodle_cursos_mapeo();
// ============================================================================
// FIN INTEGRACIÓN MOODLE
// ============================================================================

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $datos = array(
        'nombres' => strtoupper($_POST['nombres']),
        'apellidos' => strtoupper($_POST['apellidos']),
        'curso_ingreso' => strtoupper($_POST['curso_ingreso']),
        // El grupo lo asigna el Departamento Académico (Preinscripciones).
        'grupo' => null,
        'fecha_inscripcion' => $_POST['fecha_inscripcion'],
        'nombre_responsable' => strtoupper($_POST['nombre_responsable']),
        'telefono' => $_POST['telefono'],
        'email_padre' => $_POST['email_padre'],
        'email_madre' => $_POST['email_madre'],
        'observaciones' => strtoupper($_POST['observaciones'])
    );

    $usuario = $_SESSION['username'];
    $resultado = $secretaria->registrarInscripcion($datos, $usuario);

    if ($resultado) {
        $mensaje = "Inscripción registrada con éxito.";

        // [CITA DECE] $resultado es el id del estudiante recien creado.
        $horario_dece_id = isset($_POST['horario_dece_id']) ? (int)$_POST['horario_dece_id'] : 0;
        if ($cita_dece_disponible && $horario_dece_id > 0) {
            $cita = sci_asignar_cita($db, $resultado, $horario_dece_id);
            if ($cita['ok']) {
                $mensaje .= " Cita con el DECE agendada para el " . date('d/m/Y', strtotime($cita['fecha']))
                          . " a las " . $cita['hora'] . ".";
                if (sci_enviar_correo($db, $resultado, $cita['fecha'], $cita['hora'])) {
                    $mensaje .= " Se ha enviado un correo electrónico a los padres.";
                }
            } else {
                $mensaje .= " <strong>ATENCIÓN:</strong> la inscripción se guardó, pero no se pudo agendar la cita con el DECE ("
                          . sci_mensaje_error($cita['motivo']) . "). Agéndela desde <a href=\"agendar_cita_dece.php\">Agendar Cita DECE</a>.";
            }
        }
        // [/CITA DECE]

        // Integración con Moodle (no interrumpe el flujo si falla)
        $moodleResultado = integrarConMoodle(
            $_POST['nombres'],
            $_POST['apellidos'],
            $datos['curso_ingreso'],
            $MOODLE_CURSOS
        );

        // Se guarda el usuario creado (lleva numeros aleatorios).
        if (!empty($moodleResultado['username'])) {
            moodle_guardar_usuario($db, $resultado, $moodleResultado['username']);
        }

        if ($moodleResultado['procesado']) {
            if ($moodleResultado['error']) {
                $mensaje .= " (Moodle: " . $moodleResultado['error'] . ")";
            } else {
                $mensaje .= " " . $moodleResultado['mensaje'] . ".";
            }
        }
    } else {
        $mensaje = "Error al registrar la inscripción.";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Inscripción - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
                <a class="nav-link" href="agendar_cita_dece.php">Agendar Cita DECE</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Registrar Inscripción</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="mb-3">
                <label for="nombres" class="form-label">Nombres</label>
                <input type="text" class="form-control" id="nombres" name="nombres" required>
            </div>
            <div class="mb-3">
                <label for="apellidos" class="form-label">Apellidos</label>
                <input type="text" class="form-control" id="apellidos" name="apellidos" required>
            </div>
            <div class="mb-3">
                <label for="curso_ingreso" class="form-label">Curso de Ingreso</label>
                <select class="form-control" id="curso_ingreso" name="curso_ingreso" required>
                    <option value="">Seleccione un curso</option>
                    <option value="INICIAL">Inicial</option>
                    <option value="PREPARATORIA">Preparatoria</option>
                    <option value="2DO EGB">2do EGB</option>
                    <option value="3ERO EGB">3ero EGB</option>
                    <option value="4TO EGB">4to EGB</option>
                    <option value="5TO EGB">5to EGB</option>
                    <option value="6TO EGB">6to EGB</option>
                    <option value="7MO EGB">7mo EGB</option>
                    <option value="8VO EGB">8vo EGB</option>
                    <option value="9NO EGB">9no EGB</option>
                    <option value="10MO EGB">10mo EGB</option>
                    <option value="1ERO BGU">1ero BGU</option>
                    <option value="2DO BGU">2do BGU</option>
                    <option value="3ERO BGU">3ero BGU</option>
                </select>
            </div>
            <div class="mb-3">
                <label for="fecha_inscripcion" class="form-label">Fecha de Inscripción</label>
                <input type="date" class="form-control" id="fecha_inscripcion" name="fecha_inscripcion" required>
            </div>
            <div class="mb-3">
                <label for="nombre_responsable" class="form-label">Nombre del Representante</label>
                <input type="text" class="form-control" id="nombre_responsable" name="nombre_responsable" required>
            </div>
            <div class="mb-3">
                <label for="telefono" class="form-label">Teléfono de contacto</label>
                <input type="tel" class="form-control" id="telefono" name="telefono" required>
            </div>
            <div class="mb-3">
                <label for="email_padre" class="form-label">Email del Padre</label>
                <input type="email" class="form-control" id="email_padre" name="email_padre">
            </div>
            <div class="mb-3">
                <label for="email_madre" class="form-label">Email de la Madre</label>
                <input type="email" class="form-control" id="email_madre" name="email_madre">
            </div>
            <div class="mb-3">
                <label for="observaciones" class="form-label">Observaciones</label>
                <textarea class="form-control" id="observaciones" name="observaciones" rows="3"></textarea>
            </div>
            <?php // [CITA DECE] ?>
            <?php if ($cita_dece_disponible): ?>
                <?php $horarios_dece = sci_horarios_disponibles($db, isset($_SESSION['periodo_id']) ? $_SESSION['periodo_id'] : null); ?>
                <div class="mb-3">
                    <label for="horario_dece_id" class="form-label">Cita con el DECE</label>
                    <select class="form-select" id="horario_dece_id" name="horario_dece_id">
                        <option value="">Sin cita por ahora (agendar después)</option>
                        <?php foreach ($horarios_dece as $h): ?>
                            <option value="<?php echo (int)$h['id']; ?>"><?php echo htmlspecialchars(sci_etiqueta_horario($h)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        <?php if (empty($horarios_dece)): ?>
                            No hay horarios del DECE con cupo disponible. Puede agendar la cita después desde "Agendar Cita DECE".
                        <?php else: ?>
                            Solo aparecen los horarios activos con cupo publicados por el DECE. La cita aparecerá en el panel del DECE.
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php // [/CITA DECE] ?>
            <button type="submit" class="btn btn-primary">Registrar Inscripción</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>