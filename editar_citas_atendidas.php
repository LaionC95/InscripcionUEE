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
$filtro = isset($_GET['filtro']) ? $_GET['filtro'] : '';

// Obtener citas atendidas
$citas_atendidas = $dece->obtenerCitasAtendidas($filtro);

// Manejar la actualización de observaciones
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['actualizar_observacion'])) {
    $entrevista_id = $_POST['entrevista_id'];
    $nueva_observacion = $_POST['nueva_observacion'];
    if ($dece->actualizarObservacionEntrevista($entrevista_id, $nueva_observacion)) {
        $mensaje = "Observación actualizada con éxito.";
        header('Refresh:0');
    } else {
        $mensaje = "Error al actualizar la observación.";
    }
}

// ============================================================
// NUEVA FUNCIONALIDAD: Procesar subida/edición de foto
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['foto_estudiante']) && isset($_POST['estudiante_id_foto'])) {
    $estudiante_id = $_POST['estudiante_id_foto'];
    $resultado = true;
    $mensaje_foto = '';

    if ($_FILES['foto_estudiante']['error'] == 0) {
        $allowed = array('jpg', 'jpeg', 'png', 'gif');
        $filename = $_FILES['foto_estudiante']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $upload_dir = 'uploads';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            // Obtener foto actual para eliminarla si existe
            $query_foto_actual = "SELECT fa.foto_estudiante 
                                  FROM ficha_acumulativa fa 
                                  WHERE fa.estudiante_id = ?";
            $stmt = $db->prepare($query_foto_actual);
            $stmt->execute([$estudiante_id]);
            $foto_actual = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($foto_actual && !empty($foto_actual['foto_estudiante']) && file_exists($foto_actual['foto_estudiante'])) {
                unlink($foto_actual['foto_estudiante']);
            }

            $nuevo_nombre = uniqid() . '_foto.' . $ext;
            $ruta_destino = $upload_dir . '/' . $nuevo_nombre;

            if (move_uploaded_file($_FILES['foto_estudiante']['tmp_name'], $ruta_destino)) {
                $resultado = $dece->guardarFotoEstudiante($estudiante_id, $ruta_destino);
                if ($resultado) {
                    echo json_encode(['success' => true, 'message' => 'Foto actualizada exitosamente.']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Error al guardar la foto en la base de datos.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Error al subir el archivo.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Solo se permiten imágenes (jpg, jpeg, png, gif).']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al procesar el archivo.']);
    }
    exit;
}
// ============================================================
// FIN NUEVA FUNCIONALIDAD
// ============================================================

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Citas Atendidas - DECE</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <!-- ============================================================ -->
    <!-- NUEVOS ESTILOS: Para miniaturas de fotos -->
    <!-- ============================================================ -->
    <style>
        .foto-miniatura {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
            border: 2px solid #ddd;
        }
        .sin-foto {
            width: 60px;
            height: 60px;
            background-color: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 5px;
            border: 2px solid #ddd;
            font-size: 12px;
            color: #999;
        }
        .preview-image-modal {
            max-width: 300px;
            max-height: 300px;
            margin-top: 10px;
        }
    </style>
    <!-- ============================================================ -->
    <!-- FIN NUEVOS ESTILOS -->
    <!-- ============================================================ -->
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="dece_dashboard.php">DECE</a>
            <div class="navbar-nav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a href="dece_dashboard.php" class="btn btn-primary">Citas pendientes</a>
                    </li>
                    <li class="nav-item">
                        <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container mt-4">
        <h2>Editar Citas Atendidas</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form action="" method="GET" class="mb-3">
            <div class="input-group">
                <input type="text" class="form-control" placeholder="Buscar por nombre" name="filtro" value="<?php echo htmlspecialchars($filtro); ?>">
                <button class="btn btn-outline-secondary" type="submit">Buscar</button>
            </div>
        </form>

        <!-- ============================================================ -->
        <!-- TABLA MODIFICADA: Nueva columna "Foto" agregada -->
        <!-- ============================================================ -->
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Estudiante</th>
                    <th>Fecha de Cita</th>
                    <th>Usuario</th>
                    <th>Observaciones</th>
                    <th>Ficha</th>
                    <th>Foto</th> <!-- NUEVA COLUMNA -->
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($citas_atendidas as $cita): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($cita['nombre_estudiante']); ?></td>
                        <td><?php echo htmlspecialchars($cita['fecha_hora']); ?></td>
                        <td><?php echo htmlspecialchars($cita['usuario']); ?></td>
                        <td>
                            <form action="" method="POST">
                                <input type="hidden" name="entrevista_id" value="<?php echo $cita['entrevista_id']; ?>">
                                <textarea name="nueva_observacion" class="form-control"><?php echo htmlspecialchars($cita['observaciones']); ?></textarea>
                        </td>
                        <td>
                            <?php if (!empty($cita['archivo_pdf'])): ?>
                                <div class="btn-group">
                                    <a href="descargar_ficha.php?ruta=<?php echo urlencode($cita['archivo_pdf']); ?>" 
                                       class="btn btn-primary btn-sm" 
                                       title="Descargar Ficha">
                                        <i class="bi bi-file-earmark-pdf"></i> Descargar
                                    </a>
                                    <button type="button" 
                                            class="btn btn-warning btn-sm"
                                            onclick="abrirModalEditarFicha(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars(addslashes($cita['nombre_estudiante'])); ?>')"
                                            title="Editar Ficha">
                                        <i class="bi bi-pencil-square"></i> Editar
                                    </button>
                                </div>
                            <?php else: ?>
                                <button type="button" 
                                        class="btn btn-success btn-sm"
                                        onclick="abrirModalEditarFicha(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars(addslashes($cita['nombre_estudiante'])); ?>')"
                                        title="Subir Ficha">
                                    <i class="bi bi-cloud-upload"></i> Subir Ficha
                                </button>
                            <?php endif; ?>
                        </td>
                        <!-- ============================================================ -->
                        <!-- NUEVA COLUMNA: Gestión de fotos -->
                        <!-- ============================================================ -->
                        <td>
                            <?php if (!empty($cita['foto_estudiante']) && file_exists($cita['foto_estudiante'])): ?>
                                <!-- Mostrar miniatura si existe foto -->
                                <img src="<?php echo htmlspecialchars($cita['foto_estudiante']); ?>" 
                                     alt="Foto" 
                                     class="foto-miniatura"
                                     title="Click para editar">
                                <button type="button" 
                                        class="btn btn-warning btn-sm mt-1"
                                        onclick="abrirModalFoto(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars(addslashes($cita['nombre_estudiante'])); ?>', true)"
                                        title="Editar Foto">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                            <?php else: ?>
                                <!-- Mostrar indicador sin foto -->
                                <div class="sin-foto">Sin foto</div>
                                <button type="button" 
                                        class="btn btn-success btn-sm mt-1"
                                        onclick="abrirModalFoto(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars(addslashes($cita['nombre_estudiante'])); ?>', false)"
                                        title="Subir Foto">
                                    <i class="bi bi-cloud-upload"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                        <!-- ============================================================ -->
                        <!-- FIN NUEVA COLUMNA -->
                        <!-- ============================================================ -->
                        <td>
                                <button type="submit" name="actualizar_observacion" class="btn btn-primary btn-sm">Actualizar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Modal para editar/subir ficha PDF (EXISTENTE - SIN CAMBIOS) -->
    <div class="modal fade" id="editarFichaModal" tabindex="-1" aria-labelledby="editarFichaModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editarFichaModalLabel">Ficha Acumulativa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formEditarFicha" enctype="multipart/form-data">
                        <input type="hidden" id="estudiante_id_editar" name="estudiante_id">
                        <p>Estudiante: <span id="nombre_estudiante_editar"></span></p>
                        <div class="mb-3">
                            <label for="ficha_pdf_editar" class="form-label">Archivo PDF de la Ficha</label>
                            <input type="file" class="form-control" id="ficha_pdf_editar" name="ficha_pdf" accept="application/pdf" required>
                        </div>
                        <div id="advertencia_edicion" class="alert alert-warning" style="display: none;">
                            <i class="bi bi-exclamation-triangle"></i> 
                            Esta acción reemplazará el archivo existente.
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btnAccionFicha">Subir Ficha</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================ -->
    <!-- NUEVO MODAL: Para gestionar fotos de estudiantes -->
    <!-- ============================================================ -->
    <div class="modal fade" id="fotoModal" tabindex="-1" aria-labelledby="fotoModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="fotoModalLabel">Foto del Estudiante</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formFoto" enctype="multipart/form-data">
                        <input type="hidden" id="estudiante_id_foto" name="estudiante_id_foto">
                        <p>Estudiante: <span id="nombre_estudiante_foto"></span></p>
                        <div class="mb-3">
                            <label for="foto_estudiante" class="form-label">Seleccionar Foto</label>
                            <input type="file" 
                                   class="form-control" 
                                   id="foto_estudiante" 
                                   name="foto_estudiante" 
                                   accept="image/jpeg,image/jpg,image/png,image/gif" 
                                   required
                                   onchange="previewFoto(this)">
                            <small class="text-muted">Formatos permitidos: JPG, JPEG, PNG, GIF</small>
                        </div>
                        <div id="preview_container" style="display: none;">
                            <img id="preview_foto" class="preview-image-modal" alt="Vista previa">
                        </div>
                        <div id="advertencia_foto" class="alert alert-warning" style="display: none;">
                            <i class="bi bi-exclamation-triangle"></i> 
                            Esta acción reemplazará la foto existente.
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btnAccionFoto">Subir Foto</button>
                </div>
            </div>
        </div>
    </div>
    <!-- ============================================================ -->
    <!-- FIN NUEVO MODAL -->
    <!-- ============================================================ -->
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- SCRIPTS EXISTENTES (SIN CAMBIOS) -->
    <script>
    function abrirModalEditarFicha(estudianteId, nombreEstudiante) {
        const modal = document.getElementById('editarFichaModal');
        const form = document.getElementById('formEditarFicha');
        const advertencia = document.getElementById('advertencia_edicion');
        const btnAccion = document.getElementById('btnAccionFicha');
        const titulo = modal.querySelector('.modal-title');
        
        // Limpiar el formulario
        form.reset();
        
        // Establecer valores
        document.getElementById('estudiante_id_editar').value = estudianteId;
        document.getElementById('nombre_estudiante_editar').textContent = nombreEstudiante;
        
        // Verificar si hay ficha existente
        const tieneFicha = event.target.closest('td').querySelector('.btn-primary') !== null;
        
        if (tieneFicha) {
            titulo.textContent = 'Actualizar Ficha Acumulativa';
            btnAccion.textContent = 'Actualizar Ficha';
            advertencia.style.display = 'block';
        } else {
            titulo.textContent = 'Subir Ficha Acumulativa';
            btnAccion.textContent = 'Subir Ficha';
            advertencia.style.display = 'none';
        }
        
        // Mostrar modal
        new bootstrap.Modal(modal).show();
    }

    function actualizarFicha() {
        const formData = new FormData(document.getElementById('formEditarFicha'));
        const fichaPdf = document.getElementById('ficha_pdf_editar').files[0];

        if (!fichaPdf) {
            alert('Por favor, seleccione un archivo PDF.');
            return;
        }

        fetch('actualizar_ficha.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            alert(data.message);
            if (data.success) {
                const modalElement = document.getElementById('editarFichaModal');
                const modal = bootstrap.Modal.getInstance(modalElement);
                modal.hide();
                location.reload();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al procesar el archivo. Por favor, intente nuevamente.');
        });
    }

    // Asignar el evento al botón
    document.getElementById('btnAccionFicha').addEventListener('click', actualizarFicha);
    </script>

    <!-- ============================================================ -->
    <!-- NUEVOS SCRIPTS: Para gestión de fotos -->
    <!-- ============================================================ -->
    <script>
    /**
     * Abre el modal para subir o editar foto del estudiante
     * @param {number} estudianteId - ID del estudiante
     * @param {string} nombreEstudiante - Nombre completo del estudiante
     * @param {boolean} tieneFoto - Si el estudiante ya tiene foto
     */
    function abrirModalFoto(estudianteId, nombreEstudiante, tieneFoto) {
        const modal = document.getElementById('fotoModal');
        const form = document.getElementById('formFoto');
        const advertencia = document.getElementById('advertencia_foto');
        const btnAccion = document.getElementById('btnAccionFoto');
        const titulo = modal.querySelector('.modal-title');
        const previewContainer = document.getElementById('preview_container');
        
        // Limpiar el formulario y preview
        form.reset();
        previewContainer.style.display = 'none';
        
        // Establecer valores
        document.getElementById('estudiante_id_foto').value = estudianteId;
        document.getElementById('nombre_estudiante_foto').textContent = nombreEstudiante;
        
        // Configurar según si tiene foto o no
        if (tieneFoto) {
            titulo.textContent = 'Editar Foto del Estudiante';
            btnAccion.textContent = 'Actualizar Foto';
            advertencia.style.display = 'block';
        } else {
            titulo.textContent = 'Subir Foto del Estudiante';
            btnAccion.textContent = 'Subir Foto';
            advertencia.style.display = 'none';
        }
        
        // Mostrar modal
        new bootstrap.Modal(modal).show();
    }

    /**
     * Muestra vista previa de la imagen seleccionada
     * @param {HTMLInputElement} input - Input file de la foto
     */
    function previewFoto(input) {
        const preview = document.getElementById('preview_foto');
        const previewContainer = document.getElementById('preview_container');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.src = e.target.result;
                previewContainer.style.display = 'block';
            }
            
            reader.readAsDataURL(input.files[0]);
        } else {
            previewContainer.style.display = 'none';
        }
    }

    /**
     * Procesa y envía la foto al servidor mediante AJAX
     */
    function subirFoto() {
        const formData = new FormData(document.getElementById('formFoto'));
        const fotoEstudiante = document.getElementById('foto_estudiante').files[0];

        if (!fotoEstudiante) {
            alert('Por favor, seleccione una imagen.');
            return;
        }

        // Validar tipo de archivo
        const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        if (!allowedTypes.includes(fotoEstudiante.type)) {
            alert('Solo se permiten imágenes en formato JPG, JPEG, PNG o GIF.');
            return;
        }

        // Validar tamaño (máximo 5MB)
        if (fotoEstudiante.size > 5 * 1024 * 1024) {
            alert('La imagen no debe superar los 5MB.');
            return;
        }

        // Deshabilitar botón mientras se procesa
        const btnAccion = document.getElementById('btnAccionFoto');
        btnAccion.disabled = true;
        btnAccion.textContent = 'Procesando...';

        fetch('editar_citas_atendidas.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            alert(data.message);
            if (data.success) {
                const modalElement = document.getElementById('fotoModal');
                const modal = bootstrap.Modal.getInstance(modalElement);
                modal.hide();
                location.reload();
            } else {
                btnAccion.disabled = false;
                btnAccion.textContent = 'Subir Foto';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al procesar la imagen. Por favor, intente nuevamente.');
            btnAccion.disabled = false;
            btnAccion.textContent = 'Subir Foto';
        });
    }

    // Asignar el evento al botón de subir foto
    document.getElementById('btnAccionFoto').addEventListener('click', subirFoto);
    </script>
    <!-- ============================================================ -->
    <!-- FIN NUEVOS SCRIPTS -->
    <!-- ============================================================ -->
</body>
</html>