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

$mensaje = '';
$estudiante = null;

if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['id'])) {
    $estudiante = $dece->obtenerEstudiantePorCita($_GET['id']);
    if (!$estudiante) {
        $mensaje = "La cita no existe, ha sido cancelada o ya ha sido atendida.";
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $resultado = true;
    $estudiante_id = $_POST['estudiante_id'];
    
    // Procesar la foto si se ha subido una
    if (isset($_FILES['foto_estudiante']) && $_FILES['foto_estudiante']['error'] == 0) {
        error_log("Procesando foto para estudiante_id: " . $estudiante_id);
        error_log("Información del archivo: " . print_r($_FILES['foto_estudiante'], true));
        
        $allowed = array('jpg', 'jpeg', 'png');
        $filename = $_FILES['foto_estudiante']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            $upload_dir = 'uploads';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $nuevo_nombre = uniqid() . '.' . $ext;
            $ruta_destino = $upload_dir . '/' . $nuevo_nombre;
            
            if (move_uploaded_file($_FILES['foto_estudiante']['tmp_name'], $ruta_destino)) {
                error_log("Archivo movido exitosamente a: " . $ruta_destino);
                
                // Guardar la ruta en la base de datos
                $resultado = $dece->guardarFotoEstudiante($estudiante_id, $ruta_destino);
                if (!$resultado) {
                    $mensaje = "Error al guardar la foto en la base de datos. ";
                    error_log("Error al guardar en BD. Estudiante_id: $estudiante_id, Ruta: $ruta_destino");
                }
            } else {
                $error = error_get_last();
                $mensaje = "Error al subir el archivo. ";
                error_log("Error al mover archivo: " . ($error ? $error['message'] : 'Unknown error'));
                $resultado = false;
            }
        }
    }
    
    // Registrar la entrevista
    if ($resultado) {
        $resultado = $dece->registrarEntrevista(
            $estudiante_id,
            $_POST['realizada'],
            $_POST['observaciones'],
            $_SESSION['username']
        );
        
        if ($resultado) {
            $mensaje = "Entrevista registrada con éxito.";
            $estudiante = null; // Para ocultar el formulario después de registrar
        } else {
            $mensaje .= "Error al registrar la entrevista. Por favor, contacte al administrador.";
            error_log("Error al registrar entrevista para estudiante_id: $estudiante_id");
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Entrevista DECE - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            margin-top: 10px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="dece_dashboard.php">DECE Dashboard</a>
            <div class="navbar-nav">
                <a class="nav-link" href="dece_dashboard.php">Volver al Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Registrar Entrevista DECE</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>
        
        <?php if ($estudiante): ?>
            <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="estudiante_id" value="<?php echo $estudiante['estudiante_id']; ?>">
                
                <div class="mb-3">
                    <label class="form-label">Estudiante: <?php echo htmlspecialchars($estudiante['nombre_completo']); ?></label>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Fecha y hora de la cita: <?php echo htmlspecialchars($estudiante['fecha_hora']); ?></label>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Entrevista realizada por: <?php echo htmlspecialchars($_SESSION['username']); ?></label>
                </div>
                
                <div class="mb-3">
                    <label for="foto_estudiante" class="form-label">Foto del Estudiante (Opcional)</label>
                    <input type="file" class="form-control" id="foto_estudiante" name="foto_estudiante" accept="image/*" onchange="previewImage(this);">
                    <img id="preview" class="preview-image" style="display: none;">
                </div>
                
                <div class="mb-3">
                    <label for="realizada" class="form-label">¿Se realizó la entrevista?</label>
                    <select class="form-select" id="realizada" name="realizada" required>
                        <option value="1">Sí</option>
                        <option value="0">No</option>
                    </select>
                    <div class="invalid-feedback">
                        Por favor, seleccione una opción
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="observaciones" class="form-label">Observaciones</label>
                    <textarea class="form-control" id="observaciones" name="observaciones" rows="3" required></textarea>
                    <div class="invalid-feedback">
                        Por favor, ingrese las observaciones
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">Registrar Entrevista</button>
            </form>
        <?php elseif (!$mensaje): ?>
            <p>No se ha seleccionado ninguna cita válida para la entrevista.</p>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Validación del formulario
    (function () {
        'use strict'
        var forms = document.querySelectorAll('.needs-validation')
        Array.prototype.slice.call(forms)
            .forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
    })()
    </script>
    <script>
        function previewImage(input) {
            var preview = document.getElementById('preview');
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>