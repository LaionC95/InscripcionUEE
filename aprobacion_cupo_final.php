<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es un directivo
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'directivo') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$directivo = new Directivo($db);

$mensaje = '';
$estudiantes = [];

// Función para obtener estudiantes con estado "aprobado"
function obtenerEstudiantesAprobados($directivo, $busqueda = '') {
    return $directivo->obtenerEstudiantesParaAprobacionFinal($busqueda);
}

// Si es una solicitud AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
    $estudiantes = obtenerEstudiantesAprobados($directivo, $busqueda);
    echo json_encode($estudiantes);
    exit;
}

// Manejar la aprobación final
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['estudiante_id']) && isset($_POST['accion'])) {
    $estudiante_id = $_POST['estudiante_id'];
    $accion = $_POST['accion'];
    
    if ($accion === 'aprobar_final') {
        $resultado = $directivo->aprobarCupoFinal($estudiante_id);
        $mensaje = $resultado ? "Cupo aprobado definitivamente con éxito." : "Error al aprobar el cupo.";
    }
}

// Obtener estudiantes iniciales
$estudiantes = obtenerEstudiantesAprobados($directivo);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aprobación de Cupo Final - Sistema de Inscripción Estudiantil</title>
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
        .card-header {
            background-color: #28a745;
            color: white;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="directivo_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="directivo_dashboard.php">Dashboard</a>
                <a class="nav-link active" href="aprobacion_cupo_final.php">Aprobación de cupo</a>
                <a class="nav-link" href="informes_directivo.php">Informes</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Aprobación de Cupo Final - Rectorado</h2>
        <p class="text-muted">Estudiantes que han completado el proceso de admisión y están listos para aprobación final</p>
        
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

    <!-- Modal de confirmación -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmModalLabel">Confirmar Aprobación Final</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>¿Está seguro/a de que desea aprobar definitivamente el cupo para este estudiante?</p>
                    <p class="text-muted">Esta acción confirma que se ha reunido con el representante y que el estudiante está aprobado para ingresar a la institución.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success" id="confirmarAprobacion">Aprobar Definitivamente</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    let estudianteIdActual = null;

    $(document).ready(function() {
        function cargarEstudiantes(busqueda = '') {
            $.ajax({
                url: 'aprobacion_cupo_final.php',
                method: 'GET',
                data: { ajax: 1, busqueda: busqueda },
                dataType: 'json',
                success: function(estudiantes) {
                    var html = '';
                    if (estudiantes.length === 0) {
                        html = '<p class="alert alert-info">No hay estudiantes pendientes para aprobación final de cupo.</p>';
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
                                                <span class="badge bg-success">Aprobado - Pendiente Aprobación Final</span>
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
                                        
                                        <div class="mt-3">
                                            <button type="button" class="btn btn-success btn-lg" onclick="abrirModalConfirmacion(${estudiante.id})">
                                                <i class="bi bi-check-circle"></i> Aprobar Cupo Definitivamente
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            `;
                        });
                    }
                    $('#estudiantes-container').html(html);
                },
                error: function() {
                    $('#estudiantes-container').html('<p class="alert alert-danger">Error al cargar los estudiantes.</p>');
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

        // Manejar confirmación de aprobación
        $('#confirmarAprobacion').on('click', function() {
            if (estudianteIdActual) {
                $.ajax({
                    url: 'aprobacion_cupo_final.php',
                    method: 'POST',
                    data: {
                        estudiante_id: estudianteIdActual,
                        accion: 'aprobar_final'
                    },
                    success: function(response) {
                        $('#confirmModal').modal('hide');
                        location.reload();
                    },
                    error: function() {
                        alert('Error al procesar la aprobación');
                    }
                });
            }
        });
    });

    function abrirModalConfirmacion(estudianteId) {
        estudianteIdActual = estudianteId;
        new bootstrap.Modal(document.getElementById('confirmModal')).show();
    }
    </script>
</body>
</html>