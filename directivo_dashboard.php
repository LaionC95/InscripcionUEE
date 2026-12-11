<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesiÃ³n y es un directivo
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'directivo') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$directivo = new Directivo($db);

// Obtener estadísticas
$estadisticasCursos = $directivo->obtenerEstadisticasInscripciones();
$estadisticasSemanas = $directivo->obtenerEstadisticasPorSemana(4);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Directivo - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Sistema de Inscripción</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link active" href="directivo_dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="aprobacion_cupo_final.php">Aprobación de cupo</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="informes_directivo.php">Informes</a>
                    </li>
                </ul>
            </div>
            <span class="navbar-text me-3">
                Bienvenido/a <?php echo $_SESSION['username']; ?>
            </span>
            <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Dashboard Directivo</h2>
        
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
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-info fw-bold">
                            <td>Total</td>
                            <td><?php echo $totalInscritos; ?></td>
                            <td><?php echo $totalAprobados; ?></td>
                            <td><?php echo $totalReprobados; ?></td>
                            <td><?php echo $totalPendientes; ?></td>
                            <td><?php echo $totalPendienteRectorado; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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
    </script>
</body>
</html>