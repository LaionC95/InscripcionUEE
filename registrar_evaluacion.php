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

$mensaje = '';

// Obtener la lista de estudiantes
$estudiantes = $academico->obtenerEstudiantesInscritos(); // Asumimos que este método existe

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $resultado = $academico->registrarEvaluacion(
        $_POST['estudiante_id'],
        $_POST['materia'],
        $_POST['nota'],
        $_POST['observacion']
    );
    if ($resultado) {
        $mensaje = "Evaluación registrada con éxito.";
    } else {
        $mensaje = "Error al registrar la evaluación.";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Evaluación Académica - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="academico_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="academico_dashboard.php">Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Registrar Evaluación Académica</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-3">
                <label for="estudiante_id" class="form-label">Estudiante</label>
                <select class="form-select" id="estudiante_id" name="estudiante_id" required>
                    <option value="">Seleccione un estudiante</option>
                    <?php foreach ($estudiantes as $estudiante): ?>
                        <option value="<?php echo $estudiante['id']; ?>">
                            <?php echo htmlspecialchars($estudiante['nombre_completo']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label for="materia" class="form-label">Materia</label>
                <input type="text" class="form-control" id="materia" name="materia" required>
            </div>
            <div class="mb-3">
                <label for="nota" class="form-label">Nota</label>
                <input type="number" step="0.01" class="form-control" id="nota" name="nota" required>
            </div>
            <div class="mb-3">
                <label for="observacion" class="form-label">Observación</label>
                <textarea class="form-control" id="observacion" name="observacion" rows="3"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Registrar Evaluación</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>