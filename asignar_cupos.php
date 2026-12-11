<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es una secretaria
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

$mensaje = '';
$estudiantes = [];

// Función para obtener estudiantes (ahora acepta un parámetro de búsqueda)
function obtenerEstudiantes($secretaria, $busqueda = '') {
    return $secretaria->obtenerEstudiantesParaAsignacionCupos($busqueda);
}

// Si es una solicitud AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
    $estudiantes = obtenerEstudiantes($secretaria, $busqueda);
    echo json_encode($estudiantes);
    exit;
}

// Manejar la asignación de cupo
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['estudiante_id']) && isset($_POST['accion'])) {
    $estudiante_id = $_POST['estudiante_id'];
    $accion = $_POST['accion'];
    
    if ($accion === 'aprobar') {
        $resultado = $secretaria->asignarCupo($estudiante_id, 'aprobado');
        $mensaje = $resultado ? "Estudiante aprobado con éxito." : "Error al aprobar al estudiante.";
    } elseif ($accion === 'rechazar') {
        $resultado = $secretaria->asignarCupo($estudiante_id, 'negado');
        $mensaje = $resultado ? "Estudiante negado con éxito." : "Error al rechazar al estudiante.";
    } elseif ($accion === 'pendiente' && isset($_POST['observacion_estado'])) {
        $resultado = $secretaria->asignarCupo($estudiante_id, 'pendiente', $_POST['observacion_estado']);
        $mensaje = $resultado ? "Estudiante marcado como pendiente con éxito." : "Error al marcar como pendiente al estudiante.";
    }
}

// Obtener estudiantes iniciales
$estudiantes = obtenerEstudiantes($secretaria);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asignación de Cupos - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        .student-photo {
            max-width: 150px;
            max-height: 150px;
            object-fit: cover;
            border-radius: 5px;
        }
        .no-photo {
            width: 150px;
            height: 150px;
            background-color: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
                <a class="nav-link" href="registrar_inscripcion.php">Registrar Inscripción</a>
                <a class="nav-link" href="agendar_cita_dece.php">Agendar Cita DECE</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Asignación de Cupos</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <div class="mb-3">
            <input type="text" id="busqueda" class="form-control" placeholder="Buscar estudiante...">
        </div>

        <div id="estudiantes-container">
            <!-- Los estudiantes se cargarán aquí dinámicamente -->
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    $(document).ready(function() {
        function cargarEstudiantes(busqueda = '') {
            $.ajax({
                url: 'asignar_cupos.php',
                method: 'GET',
                data: { ajax: 1, busqueda: busqueda },
                dataType: 'json',
                success: function(estudiantes) {
                    var html = '';
                    if (estudiantes.length === 0) {
                        html = '<p>No hay estudiantes pendientes para asignación de cupos.</p>';
                    } else {
                        estudiantes.forEach(function(estudiante) {
                            html += `
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <div class="row align-items-center">
                                            <div class="col-md-2">
                                                ${estudiante.foto_estudiante ? 
                                                    `<img src="${estudiante.foto_estudiante}" class="student-photo" alt="Foto de ${estudiante.nombres}">` :
                                                    `<div class="no-photo">Sin foto</div>`
                                                }
                                            </div>
                                            <div class="col-md-10">
                                                <h5>${estudiante.nombres} ${estudiante.apellidos}</h5>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <p><strong>Curso:</strong> ${estudiante.curso_ingreso}</p>
                                        <p><strong>Entrevista DECE:</strong> ${estudiante.entrevista_realizada ? 'Realizada' : 'No realizada'}</p>
                                        <p><strong>Observaciones DECE:</strong> ${estudiante.observaciones_dece || 'Sin observaciones'}</p>
                                        <p><strong>Observaciones Secretaría:</strong> ${estudiante.observaciones || 'Sin observaciones'}</p>
                                        
                                        <h6>Evaluaciones Académicas:</h6>
                                        ${estudiante.evaluaciones.length === 0 ? '<p>No hay evaluaciones registradas.</p>' :
                                            `<table class="table table-sm">
                                                <thead>
                                                    <tr>
                                                        <th>Materia</th>
                                                        <th>Nota</th>
                                                        <th>Observación</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    ${estudiante.evaluaciones.map(evaluacion => `
                                                        <tr>
                                                            <td>${evaluacion.materia}</td>
                                                            <td>${evaluacion.nota}</td>
                                                            <td>${evaluacion.observacion}</td>
                                                        </tr>
                                                    `).join('')}
                                                </tbody>
                                            </table>`
                                        }
                                        ${estudiante.observacion_estado ? `<p><strong>Observación de Estado:</strong> ${estudiante.observacion_estado}</p>` : ''}
                                        
                                        <form method="POST" action="" class="mt-3">
                                            <input type="hidden" name="estudiante_id" value="${estudiante.id}">
                                            <button type="submit" name="accion" value="aprobar" class="btn btn-success">Aprobar</button>
                                            <button type="submit" name="accion" value="rechazar" class="btn btn-danger">Reprobar</button>
                                            <button type="button" class="btn btn-warning" onclick="abrirModalObservacion(${estudiante.id})">Pendiente</button>
                                        </form>
                                    </div>
                                </div>
                            `;
                        });
                    }
                    $('#estudiantes-container').html(html);
                },
                error: function() {
                    $('#estudiantes-container').html('<p>Error al cargar los estudiantes.</p>');
                }
            });
        }

        // Cargar estudiantes inicialmente
        cargarEstudiantes();

        // Manejar la búsqueda
        var timeoutId;
        $('#busqueda').on('input', function() {
            clearTimeout(timeoutId);
            var busqueda = $(this).val();
            timeoutId = setTimeout(function() {
                cargarEstudiantes(busqueda);
            }, 300);
        });
    });
    </script>
<!-- Modal para observación de estado pendiente -->
<div class="modal fade" id="observacionModal" tabindex="-1" aria-labelledby="observacionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="observacionModalLabel">Observación de Estado Pendiente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formObservacion" method="POST">
                    <input type="hidden" name="estudiante_id" id="modal_estudiante_id">
                    <input type="hidden" name="accion" value="pendiente">
                    <div class="mb-3">
                        <label for="observacion_estado" class="form-label">¿Por qué el estudiante continúa en estado pendiente?</label>
                        <textarea class="form-control" id="observacion_estado" name="observacion_estado" rows="3" required></textarea>
                    </div>
                    <div class="text-end">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
function abrirModalObservacion(estudianteId) {
    // Limpiar la observación anterior
    document.getElementById('observacion_estado').value = '';
    // Establecer el ID del estudiante en el formulario del modal
    document.getElementById('modal_estudiante_id').value = estudianteId;
    // Mostrar el modal
    new bootstrap.Modal(document.getElementById('observacionModal')).show();
}

// Validación del formulario
document.getElementById('formObservacion').addEventListener('submit', function(e) {
    const observacion = document.getElementById('observacion_estado').value.trim();
    if (!observacion) {
        e.preventDefault();
        alert('Por favor, ingrese una observación antes de continuar.');
    }
});
</script>
</body>
</html>