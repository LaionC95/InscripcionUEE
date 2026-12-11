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

// [PRE-INSCRIPCION] Citas agendadas por el padre de familia desde la
// Pre-Inscripcion en linea que aun no son estudiantes oficiales.
$citas_preinscripcion = array();
if (is_file(__DIR__ . '/dece_citas_preinscripcion.php')) {
    require_once __DIR__ . '/dece_citas_preinscripcion.php';
    $citas_preinscripcion = dece_obtener_citas_preinscripcion($db, isset($_SESSION['periodo_id']) ? $_SESSION['periodo_id'] : null);
}
$citas_dashboard = array_merge(is_array($citas_pendientes) ? $citas_pendientes : array(), $citas_preinscripcion);
if (!empty($citas_preinscripcion)) {
    foreach ($citas_dashboard as $i => &$c) { $c['_orden'] = $i; }
    unset($c);
    usort($citas_dashboard, function ($a, $b) {
        $cmp = strcmp((string)$a['fecha_hora'], (string)$b['fecha_hora']);
        return ($cmp !== 0) ? $cmp : ($a['_orden'] - $b['_orden']);
    });
}
// [/PRE-INSCRIPCION]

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
    <title>DECE - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">DECE</a>
            <div class="navbar-nav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <button class="btn btn-success me-2" data-bs-toggle="modal" data-bs-target="#agendarCitaModal">
                            <i class="bi bi-calendar-plus"></i> Agendar Cita
                        </button>
                    </li>
                    <li class="nav-item">
                        <a href="editar_citas_atendidas.php" class="btn btn-primary me-2">Editar Citas Atendidas</a>
                    </li>
                    <li class="nav-item">
                        <a href="informes_dece.php" class="btn btn-info me-2">Informes</a>
                    </li>
                    <li class="nav-item">
                        <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
                    </li>
                    <li class="nav-item">
                        <a href="dece_preinscripcion_horarios.php" class="btn btn-warning me-2">Horarios de Pre-Inscripción</a>
                    </li>
                    <li class="nav-item">
                        <a href="dece_preinscripciones.php" class="btn btn-info me-2">Pre-Inscritos</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Citas Pendientes</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?php echo $mensaje; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (empty($citas_dashboard)): ?>
            <div class="alert alert-warning">
                <i class="bi bi-info-circle"></i> No hay citas pendientes.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>Estudiante</th>
                            <th>Curso</th>
                            <th>Fecha y Hora</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($citas_dashboard as $cita): ?>
                            <?php if (!empty($cita['es_preinscripcion'])): ?>
                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($cita['nombre_estudiante']); ?>
                                    <span class="badge bg-warning text-dark">Pre-inscripción</span>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($cita['codigo']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($cita['curso_ingreso']); ?></td>
                                <td><?php echo htmlspecialchars($cita['fecha_hora']); ?></td>
                                <td>
                                    <a href="dece_preinscripciones.php?vista=agenda&amp;fecha=<?php echo urlencode($cita['fecha']); ?>" class="btn btn-primary btn-sm">
                                        <i class="bi bi-clipboard-check"></i> Atender en Pre-Inscritos
                                    </a>
                                    <br><small class="text-muted">Pendiente de aceptación en Secretaría</small>
                                </td>
                            </tr>
                            <?php else: ?>
                            <tr>
                                <td><?php echo htmlspecialchars($cita['nombre_estudiante']); ?></td>
                                <td><?php echo htmlspecialchars($cita['curso_ingreso']); ?></td>
                                <td><?php echo htmlspecialchars($cita['fecha_hora']); ?></td>
                                <td>
                                    <a href="registrar_entrevista.php?id=<?php echo $cita['id']; ?>" class="btn btn-primary btn-sm">
                                        <i class="bi bi-clipboard-check"></i> Registrar Entrevista
                                    </a>
                                    <button onclick="abrirModalFicha(<?php echo $cita['estudiante_id']; ?>, '<?php echo htmlspecialchars($cita['nombre_estudiante']); ?>')" class="btn btn-info btn-sm">
                                        <i class="bi bi-file-earmark-pdf"></i> Subir Ficha
                                    </button>
                                    <button onclick="confirmarCancelacion(<?php echo $cita['id']; ?>)" class="btn btn-danger btn-sm">
                                        <i class="bi bi-x-circle"></i> Cancelar
                                    </button>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal para Agendar Cita -->
    <div class="modal fade" id="agendarCitaModal" tabindex="-1" aria-labelledby="agendarCitaModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="agendarCitaModalLabel">
                        <i class="bi bi-calendar-plus"></i> Agendar Nueva Cita
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formAgendarCita">
                                                
                        <div class="mb-3">
                            <label for="estudiante_select" class="form-label">
                                <i class="bi bi-person"></i> Seleccionar Estudiante *
                            </label>
                            <select class="form-select" id="estudiante_select" name="estudiante_id" required>
                                <option value="">Cargando estudiantes...</option>
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="fecha_cita" class="form-label">
                                    <i class="bi bi-calendar"></i> Fecha de la Cita *
                                </label>
                                <input type="date" class="form-control" id="fecha_cita" name="fecha_cita" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="hora_cita" class="form-label">
                                    <i class="bi bi-clock"></i> Hora de la Cita *
                                </label>
                                <input type="time" class="form-control" id="hora_cita" name="hora_cita" required>
                            </div>
                        </div>

                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> Los campos marcados con * son obligatorios
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x"></i> Cancelar
                    </button>
                    <button type="button" class="btn btn-success" id="btnGuardarCita" onclick="guardarCita()">
                        <i class="bi bi-check-circle"></i> Guardar Cita
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para Subir Ficha -->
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
    let estudiantesDisponibles = [];

    // Cargar estudiantes cuando se abre el modal
    document.getElementById('agendarCitaModal').addEventListener('show.bs.modal', function () {
        cargarEstudiantesSinCita();
    });

    function cargarEstudiantesSinCita() {
        fetch('obtener_estudiantes_sin_cita.php')
            .then(response => response.json())
            .then(data => {
                estudiantesDisponibles = data;
                mostrarEstudiantes(data);
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al cargar los estudiantes');
            });
    }

    function mostrarEstudiantes(estudiantes) {
        const select = document.getElementById('estudiante_select');
        select.innerHTML = '<option value="">Seleccione un estudiante</option>';
        
        estudiantes.forEach(estudiante => {
            const option = document.createElement('option');
            option.value = estudiante.id;
            option.textContent = `${estudiante.apellidos}, ${estudiante.nombres} - ${estudiante.curso_ingreso}`;
            select.appendChild(option);
        });
    }

    // Búsqueda de estudiantes
    document.getElementById('buscar_estudiante').addEventListener('input', function() {
        const busqueda = this.value.toLowerCase();
        const filtrados = estudiantesDisponibles.filter(est => 
            est.nombres.toLowerCase().includes(busqueda) || 
            est.apellidos.toLowerCase().includes(busqueda)
        );
        mostrarEstudiantes(filtrados);
    });

    // Establecer fecha mínima (hoy)
    document.getElementById('fecha_cita').min = new Date().toISOString().split('T')[0];

    function guardarCita() {
        const form = document.getElementById('formAgendarCita');
        const btnGuardar = document.getElementById('btnGuardarCita');
        
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const estudiante_id = document.getElementById('estudiante_select').value;
        const fecha = document.getElementById('fecha_cita').value;
        const hora = document.getElementById('hora_cita').value;

        if (!estudiante_id || !fecha || !hora) {
            alert('Por favor complete todos los campos');
            return;
        }

        // Deshabilitar el botón y mostrar indicador de carga
        btnGuardar.disabled = true;
        btnGuardar.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Guardando...';

        const formData = new FormData();
        formData.append('estudiante_id', estudiante_id);
        formData.append('fecha_cita', fecha);
        formData.append('hora_cita', hora);

        fetch('guardar_cita_dece.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                btnGuardar.innerHTML = '<i class="bi bi-check-circle-fill"></i> ¡Guardado!';
                alert(data.message);
                setTimeout(() => {
                    location.reload();
                }, 500);
            } else {
                btnGuardar.disabled = false;
                btnGuardar.innerHTML = '<i class="bi bi-check-circle"></i> Guardar Cita';
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            btnGuardar.disabled = false;
            btnGuardar.innerHTML = '<i class="bi bi-check-circle"></i> Guardar Cita';
            alert('Error al guardar la cita');
        });
    }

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
                location.reload();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al subir el archivo. Por favor, intente nuevamente.');
        });
    }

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