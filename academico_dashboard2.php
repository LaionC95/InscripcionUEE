<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es un académico
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'academico') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$academico = new Academico($db);

// Obtener estadísticas
$estadisticasCursos = $academico->obtenerEstadisticasInscripciones();
$estadisticasSemanas = $academico->obtenerEstadisticasPorSemana(4);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Académico - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Dashboard Académico</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="asignar_calificacion.php">Asignar Calificaciones</a>
                    </li>
                </ul>
            </div>
            <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Dashboard Académico</h2>
        
        <div class="row mt-4">
            <div class="col-md-12">
                <h3>Detalles por Curso</h3>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Curso</th>
                            <th>Total Inscritos</th>
                            <th>Evaluados</th>
                            <th>Pendientes</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalInscritos = 0;
                        $totalEvaluados = 0;
                        $totalPendientes = 0;
                        
                        foreach ($estadisticasCursos as $curso): 
                            $totalInscritos += $curso['total'];
                            $totalEvaluados += $curso['evaluados'];
                            $totalPendientes += $curso['pendientes'];
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($curso['curso_ingreso']); ?></td>
                                <td><?php echo $curso['total']; ?></td>
                                <td><?php echo $curso['evaluados']; ?></td>
                                <td><?php echo $curso['pendientes']; ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" 
                                            onclick="mostrarEstudiantes('<?php echo $curso['curso_ingreso']; ?>')">
                                        Ver Estudiantes
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-info fw-bold">
                            <td>Total</td>
                            <td><?php echo $totalInscritos; ?></td>
                            <td><?php echo $totalEvaluados; ?></td>
                            <td><?php echo $totalPendientes; ?></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal para mostrar detalles de estudiantes -->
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
                                <th>Estado Evaluación</th>
                                <th>Última Calificación</th>
                            </tr>
                        </thead>
                        <tbody id="estudiantesTableBody">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function mostrarEstudiantes(curso) {
            fetch(`obtener_estudiantes_curso_academico.php?curso=${encodeURIComponent(curso)}`)
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('estudiantesTableBody');
                    tbody.innerHTML = '';
                    data.forEach(estudiante => {
                        const row = `
                            <tr>
                                <td>${estudiante.nombre}</td>
                                <td>${estudiante.evaluado ? 'Evaluado' : 'Pendiente'}</td>
                                <td>${estudiante.ultima_nota || 'N/A'}</td>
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