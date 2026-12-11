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
$busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';

if (!empty($busqueda)) {
    $estudiantes = $secretaria->buscarEstudiantes($busqueda);
}

// Manejar la actualización de estudiantes
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['actualizar_estudiante'])) {
    $resultado = $secretaria->actualizarEstudiante($_POST);
    if ($resultado) {
        $mensaje = "Información del estudiante actualizada con éxito.";
    } else {
        $mensaje = "Error al actualizar la información del estudiante.";
    }
    $estudiantes = $secretaria->buscarEstudiantes($busqueda);
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Estudiantes - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
        <h2>Editar Estudiantes</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form action="" method="GET" class="mb-4">
            <div class="input-group">
                <input type="text" class="form-control" placeholder="Buscar estudiante" name="busqueda" value="<?php echo htmlspecialchars($busqueda); ?>">
                <button class="btn btn-outline-secondary" type="submit">Buscar</button>
            </div>
        </form>

        <?php if (!empty($estudiantes)): ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Nombres</th>
                        <th>Apellidos</th>
                        <th>Curso</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($estudiantes as $estudiante): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($estudiante['nombres']); ?></td>
                            <td><?php echo htmlspecialchars($estudiante['apellidos']); ?></td>
                            <td><?php echo htmlspecialchars($estudiante['curso_ingreso']); ?></td>
                            <td>
                                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $estudiante['id']; ?>">
                                    Editar
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php foreach ($estudiantes as $estudiante): ?>
                <!-- Modal para cada estudiante -->
                <div class="modal fade" id="editModal<?php echo $estudiante['id']; ?>" tabindex="-1" aria-labelledby="editModalLabel<?php echo $estudiante['id']; ?>" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="editModalLabel<?php echo $estudiante['id']; ?>">Editar Estudiante</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="id" value="<?php echo $estudiante['id']; ?>">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="nombres_<?php echo $estudiante['id']; ?>" class="form-label">Nombres</label>
                                            <input type="text" class="form-control" id="nombres_<?php echo $estudiante['id']; ?>" name="nombres" value="<?php echo htmlspecialchars($estudiante['nombres']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="apellidos_<?php echo $estudiante['id']; ?>" class="form-label">Apellidos</label>
                                            <input type="text" class="form-control" id="apellidos_<?php echo $estudiante['id']; ?>" name="apellidos" value="<?php echo htmlspecialchars($estudiante['apellidos']); ?>" required>
                                        </div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="curso_ingreso_<?php echo $estudiante['id']; ?>" class="form-label">Curso</label>
                                            <select class="form-select" id="curso_ingreso_<?php echo $estudiante['id']; ?>" name="curso_ingreso" required>
                                                <option value="">Seleccione un curso</option>
                                                <?php
                                                $cursos = ['INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', '5TO EGB', 
                                                          '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU'];
                                                foreach ($cursos as $curso): ?>
                                                    <option value="<?php echo $curso; ?>" <?php echo $estudiante['curso_ingreso'] == $curso ? 'selected' : ''; ?>><?php echo $curso; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="grupo_<?php echo $estudiante['id']; ?>" class="form-label">Grupo</label>
                                            <select class="form-select" id="grupo_<?php echo $estudiante['id']; ?>" name="grupo" required>
                                                <option value="">Seleccione un grupo</option>
                                                <?php for($i = 1; $i <= 25; $i++): ?>
                                                    <option value="<?php echo $i; ?>" <?php echo $estudiante['grupo'] == $i ? 'selected' : ''; ?>>
                                                        Grupo <?php echo $i; ?>
                                                    </option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="nombre_responsable_<?php echo $estudiante['id']; ?>" class="form-label">Nombre del Representante</label>
                                            <input type="text" class="form-control" id="nombre_responsable_<?php echo $estudiante['id']; ?>" name="nombre_responsable" value="<?php echo htmlspecialchars($estudiante['nombre_responsable']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="telefono_<?php echo $estudiante['id']; ?>" class="form-label">Teléfono</label>
                                            <input type="tel" class="form-control" id="telefono_<?php echo $estudiante['id']; ?>" name="telefono" value="<?php echo htmlspecialchars($estudiante['telefono']); ?>">
                                        </div>
                                        
                                    </div>
                                    <div class="row mb-3">
                                        <div class ="col-md-6">
                                            <label for="email_madre_<?php echo $estudiante['id']; ?>" class="form-label">Email de la Madre</label>
                                            <input type="email" class="form-control" id="email_madre_<?php echo $estudiante['id']; ?>" name="email_madre" value="<?php echo htmlspecialchars($estudiante['email_madre']); ?>">
                                        </div>

                                        <div class="col-md-6">
                                            <label for="email_padre_<?php echo $estudiante['id']; ?>" class="form-label">Email del Padre</label>
                                            <input type="email" class="form-control" id="email_padre_<?php echo $estudiante['id']; ?>" name="email_padre" value="<?php echo htmlspecialchars($estudiante['email_padre']); ?>">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="observaciones_<?php echo $estudiante['id']; ?>" class="form-label">Observaciones</label>
                                        <textarea class="form-control" id="observaciones_<?php echo $estudiante['id']; ?>" name="observaciones" rows="3"><?php echo htmlspecialchars($estudiante['observaciones']); ?></textarea>
                                    </div>
                                    <button type="submit" name="actualizar_estudiante" class="btn btn-primary">Guardar Cambios</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php elseif ($busqueda): ?>
            <p>No se encontraron estudiantes con ese criterio de búsqueda.</p>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>