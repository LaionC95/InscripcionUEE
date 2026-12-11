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

$estadisticasCursos = $economato->obtenerEstadisticasInscripciones();
$estadisticasSemanas = $economato->obtenerEstadisticasPorSemana(4); // Últimas 4 semanas
$estadisticasAbonos = $economato->obtenerEstadisticasAbonos();

// Crear array indexado por curso para fácil acceso a los abonos
$abonosPorCurso = [];
foreach ($estadisticasAbonos as $abono) {
    $abonosPorCurso[$abono['curso_ingreso']] = $abono;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Economato - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Dashboard Economato</a>
            <div class="navbar-nav">
                <a href="registrar_pago.php" class="btn btn-primary me-2">Registrar Pago</a>
                <a href="abonos.php" class="btn btn-success me-2">Abonos</a>
                <a href="economato_preinscripcion.php" class="btn btn-success me-2">Pre-Inscripción</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Dashboard Economato</h2>
        
        <div class="row mt-4">
            <div class="col-md-6">
                <h3>Estadísticas por Curso</h3>
                <canvas id="chartCursos"></canvas>
            </div>
            <div class="col-md-6">
                <h3>Estadísticas por Semana</h3>
                <canvas id="chartSemanas"></canvas>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-md-12">
                <h3>Detalles por Curso</h3>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Curso</th>
                            <th>Total Inscritos</th>
                            <th>Pagados</th>
                            <th>Pendientes</th>
                            <th>Total Abonos</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_inscritos = 0;
                        $total_pagados = 0;
                        $total_pendientes = 0;
                        $total_abonos_general = 0;
                        foreach ($estadisticasCursos as $curso): 
                            $total_inscritos += $curso['total'];
                            $total_pagados += $curso['pagados'];
                            $total_pendientes += $curso['pendientes'];
                            $abonoCurso = isset($abonosPorCurso[$curso['curso_ingreso']]) ? $abonosPorCurso[$curso['curso_ingreso']]['total_abonos'] : 0;
                            $total_abonos_general += $abonoCurso;
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($curso['curso_ingreso']); ?></td>
                                <td><?php echo $curso['total']; ?></td>
                                <td><?php echo $curso['pagados']; ?></td>
                                <td><?php echo $curso['pendientes']; ?></td>
                                <td>$<?php echo number_format($abonoCurso, 2); ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-info" onclick="verAbonosCurso('<?php echo htmlspecialchars($curso['curso_ingreso'], ENT_QUOTES); ?>')">Ver Abonos</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-info">
                            <td><strong>Total</strong></td>
                            <td><strong><?php echo $total_inscritos; ?></strong></td>
                            <td><strong><?php echo $total_pagados; ?></strong></td>
                            <td><strong><?php echo $total_pendientes; ?></strong></td>
                            <td><strong>$<?php echo number_format($total_abonos_general, 2); ?></strong></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Abonos -->
    <div class="modal fade" id="modalAbonos" tabindex="-1" aria-labelledby="modalAbonosLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalAbonosLabel">Gestionar Abonos de Matrícula</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="selectCursoAbono" class="form-label">Seleccionar Curso</label>
                        <select class="form-select" id="selectCursoAbono" onchange="cargarEstudiantesAbono()">
                            <option value="">-- Seleccione un curso --</option>
                        </select>
                    </div>
                    <div id="contenedorEstudiantesAbono">
                        <p class="text-muted">Seleccione un curso para ver los estudiantes aprobados.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Ver Abonos por Curso -->
    <div class="modal fade" id="modalVerAbonos" tabindex="-1" aria-labelledby="modalVerAbonosLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalVerAbonosLabel">Abonos del Curso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="contenedorVerAbonos">
                        <p class="text-muted">Cargando...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Gráfico de estadísticas por curso
        var ctxCursos = document.getElementById('chartCursos').getContext('2d');
        var chartCursos = new Chart(ctxCursos, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($estadisticasCursos, 'curso_ingreso')); ?>,
                datasets: [{
                    label: 'Pagados',
                    data: <?php echo json_encode(array_column($estadisticasCursos, 'pagados')); ?>,
                    backgroundColor: 'rgba(75, 192, 192, 0.6)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 1
                },
                {
                    label: 'Pendientes',
                    data: <?php echo json_encode(array_column($estadisticasCursos, 'pendientes')); ?>,
                    backgroundColor: 'rgba(255, 99, 132, 0.6)',
                    borderColor: 'rgba(255, 99, 132, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: true,
                        text: 'Estadísticas por Curso'
                    }
                }
            }
        });

        // Gráfico de estadísticas por semana
        var ctxSemanas = document.getElementById('chartSemanas').getContext('2d');
        var chartSemanas = new Chart(ctxSemanas, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($estadisticasSemanas, 'semana')); ?>,
                datasets: [{
                    label: 'Total Inscritos',
                    data: <?php echo json_encode(array_column($estadisticasSemanas, 'total')); ?>,
                    borderColor: 'rgba(75, 192, 192, 1)',
                    fill: false
                },
                {
                    label: 'Pagados',
                    data: <?php echo json_encode(array_column($estadisticasSemanas, 'pagados')); ?>,
                    borderColor: 'rgba(54, 162, 235, 1)',
                    fill: false
                },
                {
                    label: 'Pendientes',
                    data: <?php echo json_encode(array_column($estadisticasSemanas, 'pendientes')); ?>,
                    borderColor: 'rgba(255, 99, 132, 1)',
                    fill: false
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: true,
                        text: 'Inscripciones y Pagos por Semana'
                    }
                }
            }
        });

        // Cargar cursos cuando se abre el modal de Abonos
        document.getElementById('modalAbonos').addEventListener('show.bs.modal', function () {
            cargarCursosAbono();
        });

        function cargarCursosAbono() {
            fetch('obtener_cursos_abonos.php')
                .then(response => response.json())
                .then(cursos => {
                    const select = document.getElementById('selectCursoAbono');
                    select.innerHTML = '<option value="">-- Seleccione un curso --</option>';
                    cursos.forEach(curso => {
                        const option = document.createElement('option');
                        option.value = curso;
                        option.textContent = curso;
                        select.appendChild(option);
                    });
                })
                .catch(error => {
                    console.error('Error al cargar cursos:', error);
                });
        }

        function cargarEstudiantesAbono() {
            const curso = document.getElementById('selectCursoAbono').value;
            const contenedor = document.getElementById('contenedorEstudiantesAbono');

            if (!curso) {
                contenedor.innerHTML = '<p class="text-muted">Seleccione un curso para ver los estudiantes aprobados.</p>';
                return;
            }

            contenedor.innerHTML = '<p class="text-muted">Cargando estudiantes...</p>';

            fetch('obtener_estudiantes_abonos.php?curso=' + encodeURIComponent(curso))
                .then(response => response.json())
                .then(estudiantes => {
                    if (estudiantes.length === 0) {
                        contenedor.innerHTML = '<p class="text-muted">No hay estudiantes con aprobación final en este curso.</p>';
                        return;
                    }

                    let html = '<table class="table table-striped">';
                    html += '<thead><tr><th>Apellidos</th><th>Nombres</th><th>Abono ($)</th><th>Observación</th><th>Acción</th></tr></thead>';
                    html += '<tbody>';
                    estudiantes.forEach(est => {
                        const montoActual = est.monto_abono ? parseFloat(est.monto_abono).toFixed(2) : '';
                        const obsActual = est.observacion_abono || '';
                        html += `<tr>
                            <td>${escapeHtml(est.apellidos)}</td>
                            <td>${escapeHtml(est.nombres)}</td>
                            <td><input type="number" class="form-control form-control-sm" id="monto_${est.id}" value="${montoActual}" min="0" step="0.01" style="width: 100px;"></td>
                            <td><input type="text" class="form-control form-control-sm" id="obs_${est.id}" value="${escapeHtml(obsActual)}" placeholder="Opcional" style="width: 150px;"></td>
                            <td><button type="button" class="btn btn-sm btn-primary" onclick="guardarAbono(${est.id})">Guardar</button></td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                    contenedor.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error al cargar estudiantes:', error);
                    contenedor.innerHTML = '<p class="text-danger">Error al cargar estudiantes.</p>';
                });
        }

        function guardarAbono(estudianteId) {
            const monto = document.getElementById('monto_' + estudianteId).value;
            const observacion = document.getElementById('obs_' + estudianteId).value;

            if (monto === '' || parseFloat(monto) < 0) {
                alert('Por favor, ingrese un monto válido.');
                return;
            }

            fetch('guardar_abono.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    estudiante_id: estudianteId,
                    monto: parseFloat(monto),
                    observacion: observacion
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Abono registrado correctamente.');
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error al guardar abono:', error);
                alert('Error al guardar el abono.');
            });
        }

        function verAbonosCurso(curso) {
            const contenedor = document.getElementById('contenedorVerAbonos');
            document.getElementById('modalVerAbonosLabel').textContent = 'Abonos del Curso: ' + curso;
            contenedor.innerHTML = '<p class="text-muted">Cargando...</p>';

            const modal = new bootstrap.Modal(document.getElementById('modalVerAbonos'));
            modal.show();

            fetch('obtener_abonos_curso.php?curso=' + encodeURIComponent(curso))
                .then(response => response.json())
                .then(estudiantes => {
                    if (estudiantes.length === 0) {
                        contenedor.innerHTML = '<p class="text-muted">No hay estudiantes aprobados en este curso.</p>';
                        return;
                    }

                    let totalAbonos = 0;
                    let html = '<table class="table table-striped">';
                    html += '<thead><tr><th>Apellidos</th><th>Nombres</th><th>Abono</th><th>Observación</th></tr></thead>';
                    html += '<tbody>';
                    estudiantes.forEach(est => {
                        const monto = est.monto_abono ? parseFloat(est.monto_abono) : 0;
                        totalAbonos += monto;
                        const tieneAbono = monto > 0;
                        const claseRow = tieneAbono ? 'table-success' : '';
                        html += `<tr class="${claseRow}">
                            <td>${escapeHtml(est.apellidos)}</td>
                            <td>${escapeHtml(est.nombres)}</td>
                            <td>${tieneAbono ? '$' + monto.toFixed(2) : '<span class="text-muted">Sin abono</span>'}</td>
                            <td>${est.observacion_abono ? escapeHtml(est.observacion_abono) : '<span class="text-muted">-</span>'}</td>
                        </tr>`;
                    });
                    html += '</tbody>';
                    html += '<tfoot><tr class="table-info"><td colspan="2"><strong>Total</strong></td><td colspan="2"><strong>$' + totalAbonos.toFixed(2) + '</strong></td></tr></tfoot>';
                    html += '</table>';
                    contenedor.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error al cargar abonos:', error);
                    contenedor.innerHTML = '<p class="text-danger">Error al cargar los abonos.</p>';
                });
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    </script>
</body>
</html>
