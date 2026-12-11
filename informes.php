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
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informes - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Informes del Sistema</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Lista General de Estudiantes</h5>
                        <p class="card-text">Exporta un listado completo de todos los estudiantes inscritos con sus datos y estado actual.</p>
                        <a href="exportar_excel.php" class="btn btn-primary">
                            <i class="bi bi-file-excel"></i> Exportar a Excel
                        </a>
                    </div>
                </div>
            </div>

            <!-- Espacio para futuros informes -->
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Reporte de Estado por Curso</h5>
                        <p class="card-text">Exporta un listado de estudiantes ordenado por curso, mostrando su estado (Aprobados, Reprobados, Pendientes).</p>
                        <a href="exportar_estado_estudiantes.php" class="btn btn-primary">
                            <i class="bi bi-file-excel"></i> Exportar a Excel
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Reporte de Evaluaciones</h5>
                        <p class="card-text">Genera un informe detallado de las evaluaciones académicas realizadas.</p>
                        <button class="btn btn-primary" disabled>
                            <i class="bi bi-file-pdf"></i> Próximamente
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Estadísticas por Curso</h5>
                        <p class="card-text">Genera un reporte estadístico detallado por curso y estado de inscripción.</p>
                        <button class="btn btn-primary" disabled>
                            <i class="bi bi-bar-chart"></i> Próximamente
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Reporte de Pagos</h5>
                        <p class="card-text">Genera un informe del estado de pagos de inscripción.</p>
                        <button class="btn btn-primary" disabled>
                            <i class="bi bi-cash"></i> Próximamente
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Reporte de Documentación</h5>
                        <p class="card-text">Estado de la documentación entregada por los estudiantes.</p>
                        <button class="btn btn-primary" disabled>
                            <i class="bi bi-file-text"></i> Próximamente
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>