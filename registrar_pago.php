<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es de economato
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'economato') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$economato = new Economato($db);

$mensaje = '';
$filtro = isset($_GET['filtro']) ? $_GET['filtro'] : '';

// Paginación
$pagina_actual = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
$registros_por_pagina = 10;
$offset = ($pagina_actual - 1) * $registros_por_pagina;

$estudiantes = $economato->obtenerEstudiantes($filtro, $registros_por_pagina, $offset);
$total_estudiantes = $economato->contarEstudiantes($filtro);
$total_paginas = ceil($total_estudiantes / $registros_por_pagina);

// Manejar la actualización del estado de pago
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['guardar_pagos'])) {
    $actualizaciones = $_POST['pago_estado'] ?? [];
    $actualizaciones_exitosas = 0;

    foreach ($actualizaciones as $estudiante_id => $estado) {
        if ($economato->actualizarPagoInscripcion($estudiante_id, $estado)) {
            $actualizaciones_exitosas++;
        }
    }

    if ($actualizaciones_exitosas > 0) {
        $mensaje = "Se actualizaron $actualizaciones_exitosas estados de pago con éxito.";
    } else {
        $mensaje = "No se realizaron actualizaciones o hubo un error al actualizar.";
    }

    // Recargar la lista de estudiantes para reflejar los cambios
    $estudiantes = $economato->obtenerEstudiantes($filtro, $registros_por_pagina, $offset);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Pago - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="economato_dashboard.php">Dashboard Economato</a>
            <div class="navbar-nav">
                <a href="economato_dashboard.php" class="btn btn-outline-primary me-2">Volver al Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Registrar Pago</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form action="" method="GET" class="mb-4">
            <div class="input-group">
                <input type="text" class="form-control" placeholder="Buscar por nombre o apellido" name="filtro" value="<?php echo htmlspecialchars($filtro); ?>">
                <button class="btn btn-outline-secondary" type="submit">Buscar</button>
            </div>
        </form>

        <form method="POST" action="">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Apellidos</th>
                        <th>Nombres</th>
                        <th>Curso</th>
                        <th>Estado de Pago</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($estudiantes as $estudiante): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($estudiante['apellidos']); ?></td>
                            <td><?php echo htmlspecialchars($estudiante['nombres']); ?></td>
                            <td><?php echo htmlspecialchars($estudiante['curso_ingreso']); ?></td>
                            <td>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="pago_estado[<?php echo $estudiante['id']; ?>]" id="pagado_<?php echo $estudiante['id']; ?>" value="1" <?php echo $estudiante['pago_inscripcion'] === '1' ? 'checked' : ''; ?> <?php echo $estudiante['pago_inscripcion'] !== null ? 'disabled' : ''; ?>>
                                    <label class="form-check-label" for="pagado_<?php echo $estudiante['id']; ?>">Pagado</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="pago_estado[<?php echo $estudiante['id']; ?>]" id="pendiente_<?php echo $estudiante['id']; ?>" value="0" <?php echo $estudiante['pago_inscripcion'] === '0' ? 'checked' : ''; ?> <?php echo $estudiante['pago_inscripcion'] !== null ? 'disabled' : ''; ?>>
                                    <label class="form-check-label" for="pendiente_<?php echo $estudiante['id']; ?>">Pendiente</label>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <button type="submit" name="guardar_pagos" class="btn btn-primary">Guardar Cambios</button>
            </div>
        </form>

        <!-- Paginación -->
        <nav aria-label="Navegación de páginas" class="mt-4">
            <ul class="pagination justify-content-center">
                <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                    <li class="page-item <?php echo ($i == $pagina_actual) ? 'active' : ''; ?>">
                        <a class="page-link" href="?pagina=<?php echo $i; ?>&filtro=<?php echo urlencode($filtro); ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>