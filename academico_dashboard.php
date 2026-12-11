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

// Obtener estadísticas
$estadisticasCursos = $academico->obtenerEstadisticasInscripciones();
$estadisticasSemanas = $academico->obtenerEstadisticasPorSemana(4);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Académico - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Dashboard Académico</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="asignar_calificacion.php">Asignar Calificaciones</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#actaCompromisoModal">Acta de Compromiso</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="academico_preinscripciones.php">Preinscripciones</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="academico_reportes.php">Reportes</a>
                    </li>
                </ul>
            </div>
            <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Dashboard Académico</h2>
        
        <div class="row mt-4">
            <div class="col-md-12">
                <h3>Detalles por Curso</h3>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Curso</th>
                            <th>Total Inscritos</th>
                            <th>Evaluados</th>
                            <th>Pendientes</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalInscritos = 0;
                        $totalEvaluados = 0;
                        $totalPendientes = 0;
                        
                        foreach ($estadisticasCursos as $curso): 
                            $totalInscritos += $curso['total'];
                            $totalEvaluados += $curso['evaluados'];
                            $totalPendientes += $curso['pendientes'];
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($curso['curso_ingreso']); ?></td>
                                <td><?php echo $curso['total']; ?></td>
                                <td><?php echo $curso['evaluados']; ?></td>
                                <td><?php echo $curso['pendientes']; ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" 
                                            onclick="mostrarEstudiantes('<?php echo $curso['curso_ingreso']; ?>')">
                                        Ver Estudiantes
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-info fw-bold">
                            <td>Total</td>
                            <td><?php echo $totalInscritos; ?></td>
                            <td><?php echo $totalEvaluados; ?></td>
                            <td><?php echo $totalPendientes; ?></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal para mostrar detalles de estudiantes -->
    <div class="modal fade" id="estudiantesModal" tabindex="-1" aria-labelledby="estudiantesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="estudiantesModalLabel">Estudiantes del Curso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Estado Evaluación</th>
                                <th>Última Calificación</th>
                            </tr>
                        </thead>
                        <tbody id="estudiantesTableBody">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para Acta de Compromiso -->
    <div class="modal fade" id="actaCompromisoModal" tabindex="-1" aria-labelledby="actaCompromisoModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="actaCompromisoModalLabel">Generar Acta de Compromiso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formActaCompromiso">
                        <div class="mb-3">
                            <label for="curso_acta" class="form-label">Seleccione el Curso</label>
                            <select class="form-select" id="curso_acta" name="curso" required>
                                <option value="">-- Seleccione un curso --</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="estudiante_acta" class="form-label">Seleccione el Estudiante</label>
                            <select class="form-select" id="estudiante_acta" name="estudiante_id" required disabled>
                                <option value="">-- Primero seleccione un curso --</option>
                            </select>
                        </div>
                        <div class="alert alert-info" role="alert">
                            <small>Solo se muestran estudiantes con al menos una calificación registrada.</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btnGenerarActa" disabled>Generar Acta</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Función para mostrar estudiantes de un curso
        function mostrarEstudiantes(curso) {
            fetch(`obtener_estudiantes_curso_academico.php?curso=${encodeURIComponent(curso)}`)
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('estudiantesTableBody');
                    tbody.innerHTML = '';
                    data.forEach(estudiante => {
                        const row = `
                            <tr>
                                <td>${estudiante.nombre}</td>
                                <td>${estudiante.evaluado ? 'Evaluado' : 'Pendiente'}</td>
                                <td>${estudiante.ultima_nota || 'N/A'}</td>
                            </tr>
                        `;
                        tbody.innerHTML += row;
                    });
                    new bootstrap.Modal(document.getElementById('estudiantesModal')).show();
                })
                .catch(error => console.error('Error:', error));
        }

        // Script para funcionalidad del modal de Acta de Compromiso
        document.addEventListener('DOMContentLoaded', function() {
            const cursoSelect = document.getElementById('curso_acta');
            const estudianteSelect = document.getElementById('estudiante_acta');
            const btnGenerar = document.getElementById('btnGenerarActa');
            
            // Cargar cursos al abrir el modal
            document.getElementById('actaCompromisoModal').addEventListener('show.bs.modal', function() {
                fetch('obtener_cursos_con_notas.php')
                    .then(response => response.json())
                    .then(data => {
                        cursoSelect.innerHTML = '<option value="">-- Seleccione un curso --</option>';
                        data.forEach(curso => {
                            const option = document.createElement('option');
                            option.value = curso;
                            option.textContent = curso;
                            cursoSelect.appendChild(option);
                        });
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error al cargar los cursos');
                    });
            });
            
            // Cargar estudiantes al seleccionar curso
            cursoSelect.addEventListener('change', function() {
                const curso = this.value;
                if (curso) {
                    estudianteSelect.disabled = true;
                    estudianteSelect.innerHTML = '<option value="">Cargando...</option>';
                    btnGenerar.disabled = true;
                    
                    fetch(`obtener_estudiantes_con_notas.php?curso=${encodeURIComponent(curso)}`)
                        .then(response => response.json())
                        .then(data => {
                            estudianteSelect.innerHTML = '<option value="">-- Seleccione un estudiante --</option>';
                            if (data.length === 0) {
                                estudianteSelect.innerHTML = '<option value="">No hay estudiantes con notas en este curso</option>';
                            } else {
                                data.forEach(estudiante => {
                                    const option = document.createElement('option');
                                    option.value = estudiante.id;
                                    option.textContent = estudiante.nombre_completo;
                                    estudianteSelect.appendChild(option);
                                });
                                estudianteSelect.disabled = false;
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('Error al cargar los estudiantes');
                            estudianteSelect.innerHTML = '<option value="">Error al cargar estudiantes</option>';
                        });
                } else {
                    estudianteSelect.disabled = true;
                    estudianteSelect.innerHTML = '<option value="">-- Primero seleccione un curso --</option>';
                    btnGenerar.disabled = true;
                }
            });
            
            // Habilitar botón generar al seleccionar estudiante
            estudianteSelect.addEventListener('change', function() {
                btnGenerar.disabled = !this.value;
            });
            
            // Generar acta
            btnGenerar.addEventListener('click', function() {
                const estudianteId = estudianteSelect.value;
                if (estudianteId) {
                    // Abrir en nueva ventana para descargar PDF
                    window.open(`generar_acta_compromiso.php?estudiante_id=${estudianteId}`, '_blank');
                    // Cerrar modal después de un breve delay
                    setTimeout(function() {
                        bootstrap.Modal.getInstance(document.getElementById('actaCompromisoModal')).hide();
                        // Limpiar formulario
                        cursoSelect.value = '';
                        estudianteSelect.innerHTML = '<option value="">-- Primero seleccione un curso --</option>';
                        estudianteSelect.disabled = true;
                        btnGenerar.disabled = true;
                    }, 500);
                }
            });
        });
    </script>
</body>
</html>