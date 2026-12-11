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
$subnivel = isset($_GET['subnivel']) ? $_GET['subnivel'] : '';
$curso = isset($_GET['curso']) ? $_GET['curso'] : '';

$subniveles = [
    'inicial_preparatoria' => 'Inicial y Preparatoria',
    '2egb' => '2do EGB',
    'egb_bgu' => '3ero EGB a Bachillerato'
];

$cursos = [
    'inicial_preparatoria' => ['Inicial', 'Preparatoria'],
    '2egb' => ['2do EGB'],
    'egb_bgu' => ['3ero EGB', '4to EGB', '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU']
];

$estudiantes = [];
if ($subnivel && $curso) {
    $estudiantes = $academico->obtenerEstudiantes($curso);
}

// Manejar el envío del formulario para registrar notas
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $todoBien = true;
    foreach ($_POST['notas'] as $estudiante_id => $materias) {
        foreach ($materias as $materia => $datos) {
            if (!empty($datos['nota'])) {
                $nota = $datos['nota'];
                $observacion = $datos['observacion'] ?? '';
                $resultado = $academico->registrarNota($estudiante_id, $materia, $nota, $observacion, $subnivel);
                if (!$resultado) {
                    $todoBien = false;
                    break 2; // Salir de ambos bucles si hay un error
                }
            }
        }
    }
    if ($todoBien) {
        $mensaje = "Notas registradas o actualizadas con éxito.";
    } else {
        $mensaje = "Error al registrar o actualizar las notas.";
    }
    // Actualizar la lista de estudiantes después de registrar notas
    $estudiantes = $academico->obtenerEstudiantes($curso);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Académico - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="academico_dashboard.php">Dashboard Académico</a>
            <div class="navbar-nav">
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Asignar calificaciones</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form method="GET" action="">
            <div class="mb-3">
                <label for="subnivel" class="form-label">Seleccione el Subnivel</label>
                <select class="form-select" id="subnivel" name="subnivel" onchange="this.form.submit()">
                    <option value="">Seleccione un subnivel</option>
                    <?php foreach ($subniveles as $key => $value): ?>
                        <option value="<?php echo $key; ?>" <?php echo $subnivel == $key ? 'selected' : ''; ?>><?php echo $value; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($subnivel): ?>
                <div class="mb-3">
                    <label for="curso" class="form-label">Seleccione el Curso</label>
                    <select class="form-select" id="curso" name="curso" onchange="this.form.submit()">
                        <option value="">Seleccione un curso</option>
                        <?php foreach ($cursos[$subnivel] as $c): ?>
                            <option value="<?php echo $c; ?>" <?php echo $curso == $c ? 'selected' : ''; ?>><?php echo $c; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        </form>

        <?php if ($subnivel && $curso && !empty($estudiantes)): ?>
            <form method="POST" action="">
                <table class="table" border="1">
                    <thead>
                        <tr>
                            <th>Estudiante</th>
                            <?php if ($subnivel == 'egb_bgu'): ?>
                                <th>Inglés</th>
                                <th>Matemáticas</th>
                                <th>Lenguaje</th>
                            <?php endif; ?>

                            <?php if ($subnivel == 'inicial_preparatoria'): ?>
                                <th>Evaluación</th>
                            <?php endif; ?>
                            <?php if ($subnivel == '2egb'): ?>
                                <th>Ámbitos de aprendizaje</th>
                                <th>Inglés</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($estudiantes as $estudiante): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($estudiante['nombre_completo']); ?></td>
                                <?php if ($subnivel == 'egb_bgu'): ?>
                                    <?php foreach (['ingles', 'matematicas', 'lenguaje'] as $materia): ?>
                                        <td>
                                            <input type="number" step="0.01" min="0" max="10" class="form-control mb-2" 
                                                   name="notas[<?php echo $estudiante['id']; ?>][<?php echo $materia; ?>][nota]" 
                                                   value="<?php echo htmlspecialchars($estudiante[$materia.'_nota'] ?? ''); ?>">
                                            <textarea class="form-control" 
                                                      name="notas[<?php echo $estudiante['id']; ?>][<?php echo $materia; ?>][observacion]" 
                                                      placeholder="Observación"><?php echo htmlspecialchars($estudiante[$materia.'_observacion'] ?? ''); ?></textarea>
                                        </td>
                                    <?php endforeach; ?>
                                
                                <?php endif; ?>
                                <?php if ($subnivel == 'inicial_preparatoria'): ?>
                                    <td>
                                        <select class="form-select mb-2" name="notas[<?php echo $estudiante['id']; ?>][evaluacion][nota]">
                                            <option value="">Seleccione</option>
                                            <option value="Iniciado" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'Iniciado' ? 'selected' : ''; ?>>Iniciado</option>
                                            <option value="En proceso" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'En proceso' ? 'selected' : ''; ?>>En proceso</option>
                                            <option value="Adquirido" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'Adquirido' ? 'selected' : ''; ?>>Adquirido</option>
                                        </select>
                                        <textarea class="form-control" 
                                                  name="notas[<?php echo $estudiante['id']; ?>][evaluacion][observacion]" 
                                                  placeholder="Observación"><?php echo htmlspecialchars($estudiante['evaluacion_observacion'] ?? ''); ?></textarea>
                                    </td>
                                <?php endif; ?>
                                <?php if ($subnivel == '2egb'): ?>
                                    <?php $materia = 'ingles' ?>
                                        <td>
                                            <select class="form-select mb-2" name="notas[<?php echo $estudiante['id']; ?>][evaluacion][nota]">
                                                <option value="">Seleccione</option>
                                                <option value="Iniciado" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'Iniciado' ? 'selected' : ''; ?>>Iniciado</option>
                                                <option value="En proceso" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'En proceso' ? 'selected' : ''; ?>>En proceso</option>
                                                <option value="Adquirido" <?php echo ($estudiante['evaluacion_nota'] ?? '') == 'Adquirido' ? 'selected' : ''; ?>>Adquirido</option>
                                            </select>
                                            <textarea class="form-control" 
                                                      name="notas[<?php echo $estudiante['id']; ?>][evaluacion][observacion]" 
                                                      placeholder="Observación"><?php echo htmlspecialchars($estudiante['evaluacion_observacion'] ?? ''); ?></textarea>
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" min="0" max="10" class="form-control mb-2" 
                                                   name="notas[<?php echo $estudiante['id']; ?>][<?php echo $materia; ?>][nota]" 
                                                   value="<?php echo htmlspecialchars($estudiante[$materia.'_nota'] ?? ''); ?>">
                                            <textarea class="form-control" 
                                                      name="notas[<?php echo $estudiante['id']; ?>][<?php echo $materia; ?>][observacion]" 
                                                      placeholder="Observación"><?php echo htmlspecialchars($estudiante[$materia.'_observacion'] ?? ''); ?></textarea>
                                        </td>

                                        
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </form>
        <?php elseif ($subnivel && $curso): ?>
            <p>No hay estudiantes registrados para este curso.</p>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>