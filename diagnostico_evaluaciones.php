<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Solo accesible por secretaria o DECE
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_type'], ['secretaria', 'dece', 'directivo'])) {
    die("Acceso denegado");
}

$database = new Database();
$db = $database->getConnection();

// Consulta para ver estudiantes de Inicial y Preparatoria
$query = "SELECT 
            e.id,
            e.nombres,
            e.apellidos,
            e.curso_ingreso,
            e.estado,
            ed.realizada AS entrevista_dece,
            COUNT(ea.id) AS num_evaluaciones,
            GROUP_CONCAT(CONCAT(ea.materia, ': ', COALESCE(ea.nota, 'NULL')) SEPARATOR ', ') AS evaluaciones
          FROM estudiantes e
          LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
          LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
          WHERE e.curso_ingreso IN ('INICIAL', 'PREPARATORIA', 'Inicial', 'Preparatoria')
          GROUP BY e.id
          ORDER BY e.curso_ingreso, e.apellidos, e.nombres";

$stmt = $db->prepare($query);
$stmt->execute();
$estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico de Evaluaciones</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h2>Diagnóstico de Evaluaciones - Inicial y Preparatoria</h2>
        
        <div class="alert alert-info">
            <strong>Nota:</strong> Este archivo es para diagnóstico. Los estudiantes aparecerán en "Asignar Cupos" solo si:
            <ul>
                <li>Tienen entrevista DECE realizada (Sí)</li>
                <li>Tienen al menos una evaluación con nota válida (no vacía ni NULL)</li>
                <li>Están en estado "pendiente"</li>
            </ul>
        </div>

        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Apellidos y Nombres</th>
                    <th>Curso</th>
                    <th>Estado</th>
                    <th>Entrevista DECE</th>
                    <th>Núm. Evaluaciones</th>
                    <th>Evaluaciones</th>
                    <th>¿Aparecerá en Cupos?</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($estudiantes as $est): 
                    // Verificar si aparecerá en asignación de cupos
                    $aparecera = ($est['estado'] == 'pendiente' && 
                                  $est['entrevista_dece'] == 1 && 
                                  $est['num_evaluaciones'] > 0 &&
                                  $est['evaluaciones'] && 
                                  !strpos($est['evaluaciones'], 'NULL'));
                ?>
                <tr class="<?php echo $aparecera ? 'table-success' : 'table-warning'; ?>">
                    <td><?php echo $est['id']; ?></td>
                    <td><?php echo htmlspecialchars($est['apellidos'] . ', ' . $est['nombres']); ?></td>
                    <td><?php echo htmlspecialchars($est['curso_ingreso']); ?></td>
                    <td><?php echo htmlspecialchars($est['estado']); ?></td>
                    <td><?php echo $est['entrevista_dece'] ? 'Sí' : 'No'; ?></td>
                    <td><?php echo $est['num_evaluaciones']; ?></td>
                    <td><?php echo htmlspecialchars($est['evaluaciones'] ?: 'Sin evaluaciones'); ?></td>
                    <td>
                        <?php if ($aparecera): ?>
                            <span class="badge bg-success">SÍ</span>
                        <?php else: ?>
                            <span class="badge bg-warning">NO</span>
                            <?php if ($est['estado'] != 'pendiente'): ?>
                                <br><small>Estado no es pendiente</small>
                            <?php endif; ?>
                            <?php if (!$est['entrevista_dece']): ?>
                                <br><small>Falta entrevista DECE</small>
                            <?php endif; ?>
                            <?php if ($est['num_evaluaciones'] == 0): ?>
                                <br><small>Sin evaluaciones</small>
                            <?php endif; ?>
                            <?php if (strpos($est['evaluaciones'], 'NULL') !== false): ?>
                                <br><small>Evaluación con nota NULL/vacía</small>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="mt-4">
            <a href="<?php echo $_SESSION['user_type']; ?>_dashboard.php" class="btn btn-primary">Volver al Dashboard</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
