<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

// Obtener citas pendientes
$citas_pendientes = $dece->obtenerCitasPendientes();

$mensaje = '';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    unset($_SESSION['mensaje']);
}

// Agregar procesamiento de archivo PDF
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['ficha_pdf'])) {
    $estudiante_id = $_POST['estudiante_id'];
    $resultado = true;
    $mensaje = '';

    if ($_FILES['ficha_pdf']['error'] == 0) {
        if ($_FILES['ficha_pdf']['type'] == 'application/pdf') {
            $upload_dir = 'uploads/fichas';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            $nuevo_nombre = uniqid() . '_ficha.pdf';
            $ruta_destino = $upload_dir . '/' . $nuevo_nombre;

            if (move_uploaded_file($_FILES['ficha_pdf']['tmp_name'], $ruta_destino)) {
                $resultado = $dece->guardarFichaPDF($estudiante_id, $ruta_destino);
                if ($resultado) {
                    $mensaje = "Ficha PDF guardada exitosamente.";
                } else {
                    $mensaje = "Error al guardar la ficha en la base de datos.";
                }
            } else {
                $mensaje = "Error al subir el archivo.";
            }
        } else {
            $mensaje = "Solo se permiten archivos PDF.";
        }
    }

    // Retornar respuesta JSON para la petición AJAX
    echo json_encode(['success' => $resultado, 'message' => $mensaje]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title> DECE - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">DECE </a>
            <div class="navbar-nav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a href="editar_citas_atendidas.php" class="btn btn-primary">Editar Citas Atendidas</a>
                    </li>
                    <li class="nav-item">
                        <a href="informes_dece.php" class="btn btn-success me-2">Informes</a>
                    </li>
                    <li class="nav-item">
                        <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Citas Pendientes</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>
        <?php if (empty($citas_pendientes)): ?>
            <p>No hay citas pendientes.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Estudiante</th>
                        <th>Curso</th>
                        <th>Fecha y Hora</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($citas_pendientes as $cita): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cita['nombre_estudiante']); ?></td>
                            <td><?php echo htmlspecialchars($cita['curso_ingreso']); ?></td>
                            <td><?php echo htmlspecialchars($cita['fecha_hora']); ?></td>
                            <td>
                                <a href="registrar_entrevista.php?id=<?php echo $cita['id']; ?>" class="btn btn-primary btn-sm">Registrar Entrevista</a>
                                <button onclick="abrirModalFicha(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars($cita['nombre_estudiante']); ?>')" class="btn btn-info btn-sm">Subir Ficha</button>
                                <button onclick="confirmarCancelacion(<?php echo $cita['id']; ?>)" class="btn btn-danger btn-sm">Cancelar Cita</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="modal fade" id="fichaModal" tabindex="-1" aria-labelledby="fichaModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="fichaModalLabel">Subir Ficha Acumulativa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formFicha" enctype="multipart/form-data">
                        <input type="hidden" id="estudiante_id" name="estudiante_id">
                        <p>Estudiante: <span id="nombre_estudiante"></span></p>
                        <div class="mb-3">
                            <label for="ficha_pdf" class="form-label">Archivo PDF de la Ficha</label>
                            <input type="file" class="form-control" id="ficha_pdf" name="ficha_pdf" accept="application/pdf" required>
                        </div>
                        <div class="alert alert-info">
                            Solo se permiten archivos PDF.
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="subirFicha()">Subir Ficha</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function abrirModalFicha(estudianteId, nombreEstudiante) {
        document.getElementById('estudiante_id').value = estudianteId;
        document.getElementById('nombre_estudiante').textContent = nombreEstudiante;
        new bootstrap.Modal(document.getElementById('fichaModal')).show();
    }

    function subirFicha() {
        const formData = new FormData(document.getElementById('formFicha'));
        const fichaPdf = document.getElementById('ficha_pdf').files[0];

        if (!fichaPdf) {
            alert('Por favor, seleccione un archivo PDF.');
            return;
        }

        fetch('dece_dashboard.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            alert(data.message);
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('fichaModal')).hide();
                // Recargar la página para actualizar la lista
                location.reload();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al subir el archivo. Por favor, intente nuevamente.');
        });
    }
    </script>
    <script>
    function confirmarCancelacion(citaId) {
        if (confirm("¿Desea reagendar la cita?")) {
            window.location.href = `reagendar_cita.php?id=${citaId}`;
        } else {
            if (confirm("¿Está seguro de que desea cancelar esta cita?")) {
                window.location.href = `cancelar_cita.php?id=${citaId}`;
            }
        }
    }
    </script>
</body>
</html>