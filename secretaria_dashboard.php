<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesiÃ³n y es una secretaria
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);
$periodoLectivo = new PeriodoLectivo($db);
$periodo_actual = $periodoLectivo->obtenerPeriodoPorId($_SESSION['periodo_id']);
$todos_periodos = $periodoLectivo->obtenerTodosPeriodos();

// Obtener estadÃ­sticas
$estadisticasCursos = $secretaria->obtenerEstadisticasInscripciones();
$estadisticasSemanas = $secretaria->obtenerEstadisticasPorSemana(4); // Ãšltimas 4 semanas
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard de Secretaría - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Sistema de Inscripción</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="registrar_inscripcion.php">Registrar Inscripción</a>
                    </li>
                    <li class="nav-item">
                        <a href="editar_estudiantes.php" class="nav-link">Editar Estudiantes</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="agendar_cita_dece.php">Agendar Cita DECE</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="asignar_cupos.php">Asignar Cupos</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="informes.php">Informes</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="enviar_aprobados.php">Enviar Aprobados</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="secretaria_preinscripcion.php">Pre-Inscripción</a>
                    </li>
                </ul>
            </div>

            <div class="navbar-text me-3">
                <select class="form-select form-select-sm" id="cambiar_periodo" onchange="cambiarPeriodo(this.value)">
                    <?php foreach ($todos_periodos as $p): ?>
                        <option value="<?php echo $p['id']; ?>" 
                                <?php echo ($p['id'] == $_SESSION['periodo_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($p['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Dashboard de Secretaría</h2>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3>Resumen Estadístico</h3>
        </div>
        
        <div class="row mt-4">
            <div class="col-md-6">
                <h3>Estadísticas por Curso</h3>
                <canvas id="chartCursos"></canvas>
            </div>
            <div class="col-md-6">
                <h3>Estadísticas por Semana</h3>
                <canvas id="chartSemanas"></canvas>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-md-12">
                <h3>Detalles por Curso</h3>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Curso</th>
                            <th>Total Inscritos</th>
                            <th>Aprobados</th>
                            <th>Reprobados</th>
                            <th>Pendientes</th>
                            <th>Pend. Rectorado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalInscritos = 0;
                        $totalAprobados = 0;
                        $totalReprobados = 0;
                        $totalPendientes = 0;
                        $totalPendienteRectorado = 0;
                        
                        foreach ($estadisticasCursos as $curso): 
                            $totalInscritos += $curso['total'];
                            $totalAprobados += $curso['aprobados'];
                            $totalReprobados += $curso['rechazados'];
                            $totalPendientes += $curso['pendientes'];
                            $totalPendienteRectorado += $curso['pendiente_rectorado'] ?? 0;
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($curso['curso_ingreso']); ?></td>
                                <td><?php echo $curso['total']; ?></td>
                                <td><?php echo $curso['aprobados']; ?></td>
                                <td><?php echo $curso['rechazados']; ?></td>
                                <td><?php echo $curso['pendientes']; ?></td>
                                <td><?php echo $curso['pendiente_rectorado'] ?? 0; ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" onclick="mostrarEstudiantes('<?php echo $curso['curso_ingreso']; ?>')">
                                        Ver Estudiantes
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-info fw-bold">
                            <td>Total</td>
                            <td><?php echo $totalInscritos; ?></td>
                            <td><?php echo $totalAprobados; ?></td>
                            <td><?php echo $totalReprobados; ?></td>
                            <td><?php echo $totalPendientes; ?></td>
                            <td><?php echo $totalPendienteRectorado; ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="estudiantesModal" tabindex="-1" aria-labelledby="estudiantesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="estudiantesModalLabel">Estudiantes del Curso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Cita DECE</th>
                                <th>Evaluación Académica</th>
                                <th>Pend. Rectorado</th>
                            </tr>
                        </thead>
                        <tbody id="estudiantesTableBody">
                            <!-- Los datos de los estudiantes se cargarán aquí dinámicamente -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function cambiarPeriodo(periodo_id) {
            if (confirm('Â¿Desea cambiar al periodo seleccionado? Esto recargarÃ¡ la pÃ¡gina.')) {
                fetch('cambiar_periodo.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'periodo_id=' + periodo_id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error al cambiar periodo');
                    }
                });
            } else {
                // Restaurar selecciÃ³n anterior
                document.getElementById('cambiar_periodo').value = <?php echo $_SESSION['periodo_id']; ?>;
            }
        }
        // GrÃ¡fico de estadÃ­sticas por curso
        var ctxCursos = document.getElementById('chartCursos').getContext('2d');
        var chartCursos = new Chart(ctxCursos, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($estadisticasCursos, 'curso_ingreso')); ?>,
                datasets: [{
                    label: 'Aprobados',
                    data: <?php echo json_encode(array_column($estadisticasCursos, 'aprobados')); ?>,
                    backgroundColor: 'rgba(75, 192, 192, 0.6)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 1
                },
                {
                    label: 'Reprobados',
                    data: <?php echo json_encode(array_column($estadisticasCursos, 'rechazados')); ?>,
                    backgroundColor: 'rgba(255, 99, 132, 0.6)',
                    borderColor: 'rgba(255, 99, 132, 1)',
                    borderWidth: 1
                },
                {
                    label: 'Pendientes',
                    data: <?php echo json_encode(array_column($estadisticasCursos, 'pendientes')); ?>,
                    backgroundColor: 'rgba(255, 206, 86, 0.6)',
                    borderColor: 'rgba(255, 206, 86, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: true,
                        text: 'EstadÃ­sticas por Curso'
                    }
                }
            }
        });

        // GrÃ¡fico de estadÃ­sticas por semana
        var ctxSemanas = document.getElementById('chartSemanas').getContext('2d');
        var chartSemanas = new Chart(ctxSemanas, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($estadisticasSemanas, 'semana')); ?>,
                datasets: [{
                    label: 'Total Inscritos',
                    data: <?php echo json_encode(array_column($estadisticasSemanas, 'total')); ?>,
                    borderColor: 'rgba(75, 192, 192, 1)',
                    fill: false
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: true,
                        text: 'Inscripciones por Semana'
                    }
                }
            }
        });

        function mostrarEstudiantes(curso) {
            fetch(`obtener_estudiantes_curso.php?curso=${encodeURIComponent(curso)}`)
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('estudiantesTableBody');
                    tbody.innerHTML = '';
                    data.forEach(estudiante => {
                        const row = `
                            <tr>
                                <td>${estudiante.nombre}</td>
                                <td>${estudiante.cita_dece ? 'Sí' : 'No'}</td>
                                <td>${estudiante.evaluacion_academica ? 'Sí' : 'No'}</td>
                                <td>${estudiante.pendiente_rectorado ? 'Sí' : 'No'}</td>
                            </tr>
                        `;
                        tbody.innerHTML += row;
                    });
                    new bootstrap.Modal(document.getElementById('estudiantesModal')).show();
                })
                .catch(error => console.error('Error:', error));
        }
    </script>
</body>
</html>