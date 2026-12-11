<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es un directivo
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'directivo') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$directivo = new Directivo($db);

$mensaje = '';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informes Directivo - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="directivo_dashboard.php">Sistema de Inscripción</a>
            <div class="navbar-nav">
                <a class="nav-link" href="directivo_dashboard.php">Dashboard</a>
                <span class="navbar-text me-3">
                    Bienvenido/a <?php echo $_SESSION['username']; ?>
                </span>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Informes del Sistema</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Reporte de Estado por Curso</h5>
                        <p class="card-text">Exporta un listado de estudiantes ordenado por curso, mostrando su estado (Aprobados, Reprobados, Pendientes).</p>
                        <a href="exportar_estado_estudiantes.php" class="btn btn-primary">
                            <i class="bi bi-file-excel"></i> Exportar a Excel
                        </a>
                    </div>
                </div>
            </div>

            <!-- Espacio para futuros informes -->
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Informe Detallado de Estudiantes</h5>
                        <p class="card-text">Reporte completo por grupos con resumen de proyección y estadísticas detalladas.</p>
                        <a href="exportar_informe_detallado.php" class="btn btn-primary">
                            <i class="bi bi-file-excel"></i> Exportar a Excel
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Lista General de Estudiantes</h5>
                        <p class="card-text">Exporta un listado completo de todos los estudiantes inscritos con sus datos y estado actual.</p>
                        <a href="exportar_excel.php" class="btn btn-primary">
                            <i class="bi bi-file-excel"></i> Exportar a Excel
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Estadísticas Generales</h5>
                        <p class="card-text">Reporte estadístico detallado del proceso de inscripción.</p>
                        <button class="btn btn-primary" disabled>
                            <i class="bi bi-bar-chart"></i> Próximamente
                        </button>
                    </div>
                </div>
            </div>

            <!-- Espacio para más informes futuros -->
        </div>

        <!-- =============================================================
             ANÁLISIS HISTÓRICO DE INSCRIPCIONES (v11)
             Sección independiente: datos desde informes_directivo_historico.php
             ============================================================= -->
        <style>
            #analisis-historico .kpi-valor { font-size: 2rem; font-weight: 600; line-height: 1.1; }
            #analisis-historico .kpi-card { height: 100%; }
            #analisis-historico .grafico { position: relative; height: 320px; }
            #analisis-historico .cargando { opacity: .55; pointer-events: none; }
            @media (max-width: 576px) { #analisis-historico .grafico { height: 260px; } }
        </style>

        <section id="analisis-historico" class="mt-5 mb-5">
            <h3 class="mb-1"><i class="bi bi-graph-up"></i> Análisis histórico de inscripciones</h3>
            <p class="text-muted">Compara los resultados de los períodos académicos y analiza la evolución de las inscripciones aceptadas.</p>

            <!-- Filtros -->
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="ah-criterio">Criterio de conteo</label>
                            <select id="ah-criterio" class="form-select form-select-sm">
                                <option value="definitiva">Inscripción definitiva (aprobación final)</option>
                                <option value="aceptada">Aceptadas por Secretaría (incluye pendientes de Rectorado)</option>
                                <option value="registros">Inscripciones registradas (todas, cualquier estado)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="ah-nivel">Nivel educativo</label>
                            <select id="ah-nivel" class="form-select form-select-sm">
                                <option value="todos">Todos los niveles</option>
                                <option value="inicial">Educación Inicial</option>
                                <option value="egb">Educación General Básica</option>
                                <option value="bgu">Bachillerato</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="ah-principal">Período seleccionado</label>
                            <select id="ah-principal" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="ah-comparacion">Comparar con</label>
                            <select id="ah-comparacion" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="ah-desde">Serie histórica: desde</label>
                            <select id="ah-desde" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="ah-hasta">hasta</label>
                            <select id="ah-hasta" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="ah-corte">Corte por fecha de inscripción</label>
                            <select id="ah-corte" class="form-select form-select-sm">
                                <option value="completo">Período completo</option>
                                <option value="fecha">Acumulado hasta la misma fecha</option>
                                <option value="mes">Solo un mes</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-none" id="ah-caja-fecha">
                            <label class="form-label small mb-1" for="ah-fecha">Hasta la fecha (del período seleccionado)</label>
                            <input type="date" id="ah-fecha" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3 d-none" id="ah-caja-mes">
                            <label class="form-label small mb-1" for="ah-mes">Mes (del período seleccionado)</label>
                            <select id="ah-mes" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-6">
                            <span class="form-label small mb-1 d-block">Períodos en el gráfico de barras (máx. 6)</span>
                            <div id="ah-barras" class="d-flex flex-wrap gap-2"></div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-2">
                        <div id="ah-resumen-filtros" class="small text-muted"></div>
                        <button type="button" id="ah-restablecer" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-arrow-counterclockwise"></i> Restablecer filtros
                        </button>
                    </div>
                </div>
            </div>

            <div id="ah-alerta" class="alert d-none" role="alert"></div>

            <div id="ah-contenido">
                <!-- Indicadores -->
                <div class="row g-3 mb-3">
                    <div class="col-6 col-lg-3">
                        <div class="card kpi-card"><div class="card-body">
                            <div class="small text-muted">Inscripciones del período seleccionado</div>
                            <div class="kpi-valor" id="kpi-principal">–</div>
                            <div class="small" id="kpi-principal-nombre"></div>
                        </div></div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="card kpi-card"><div class="card-body">
                            <div class="small text-muted">Inscripciones del período de comparación</div>
                            <div class="kpi-valor" id="kpi-comparacion">–</div>
                            <div class="small" id="kpi-comparacion-nombre"></div>
                        </div></div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="card kpi-card"><div class="card-body">
                            <div class="small text-muted">Diferencia absoluta (estudiantes)</div>
                            <div class="kpi-valor" id="kpi-diferencia">–</div>
                            <div class="small" id="kpi-diferencia-texto"></div>
                        </div></div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="card kpi-card"><div class="card-body">
                            <div class="small text-muted">Variación porcentual</div>
                            <div class="kpi-valor" id="kpi-variacion">–</div>
                            <div class="small" id="kpi-variacion-texto"></div>
                        </div></div>
                    </div>
                </div>
                <div id="ah-nota-abierto" class="small text-muted mb-3 d-none"></div>

                <!-- Gráfico 1 -->
                <div class="card mb-3">
                    <div class="card-body">
                        <h5 class="card-title">Evolución histórica de inscripciones</h5>
                        <div class="grafico"><canvas id="ah-grafico-evolucion" aria-label="Evolución histórica de inscripciones" role="img"></canvas></div>
                    </div>
                </div>

                <div class="row g-3">
                    <!-- Gráfico 2 -->
                    <div class="col-lg-6">
                        <div class="card h-100"><div class="card-body">
                            <h5 class="card-title">Comparación entre períodos académicos</h5>
                            <div class="grafico"><canvas id="ah-grafico-comparacion" aria-label="Comparación entre períodos" role="img"></canvas></div>
                        </div></div>
                    </div>
                    <!-- Gráfico 3 -->
                    <div class="col-lg-6">
                        <div class="card h-100"><div class="card-body">
                            <h5 class="card-title">Distribución por nivel educativo</h5>
                            <div class="grafico"><canvas id="ah-grafico-niveles" aria-label="Distribución por nivel educativo" role="img"></canvas></div>
                        </div></div>
                    </div>
                </div>

                <!-- Detalle por estado -->
                <div class="card mt-3">
                    <div class="card-body">
                        <h5 class="card-title">Detalle por período y estado</h5>
                        <p class="small text-muted mb-2">Total de registros de inscripción del rango y nivel seleccionados, según su estado actual.</p>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0 text-center">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-start">Período</th><th>Registros</th><th>Definitivas</th>
                                        <th>Pend. Rectorado</th><th>Pendientes</th><th>Negadas</th><th>Otros estados</th>
                                    </tr>
                                </thead>
                                <tbody id="ah-detalle"></tbody>
                            </table>
                        </div>
                        <div id="ah-sin-periodo" class="small text-muted mt-2"></div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <script>
    (function () {
        'use strict';
        var URL_DATOS = 'informes_directivo_historico.php';
        var fmt = new Intl.NumberFormat('es-EC');
        var fmtPct = new Intl.NumberFormat('es-EC', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        var COLORES = { inicial: '#5B8DEF', egb: '#2E9E6B', bgu: '#E0A100', otro: '#8A8F98' };
        var $ = function (id) { return document.getElementById(id); };

        var estado = { periodos: [], barras: [], controlador: null, secuencia: 0 };
        var graficos = {};

        // Muestra el valor sobre cada barra y cada punto (sin bibliotecas extra).
        var etiquetasValor = {
            id: 'ahEtiquetasValor',
            afterDatasetsDraw: function (chart) {
                var ctx = chart.ctx;
                ctx.save();
                ctx.font = '600 11px system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
                ctx.fillStyle = '#212529';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'bottom';
                var apilado = chart.options.scales && chart.options.scales.y && chart.options.scales.y.stacked;
                chart.data.datasets.forEach(function (ds, i) {
                    var meta = chart.getDatasetMeta(i);
                    if (meta.hidden) { return; }
                    meta.data.forEach(function (el, j) {
                        var v = ds.data[j];
                        if (v === null || v === undefined || (apilado && v === 0)) { return; }
                        var y = apilado ? el.y + (el.base - el.y) / 2 + 6 : el.y - 4;
                        ctx.fillStyle = apilado ? '#ffffff' : '#212529';
                        if (!apilado || Math.abs(el.base - el.y) > 14) { ctx.fillText(fmt.format(v), el.x, y); }
                    });
                });
                ctx.restore();
            }
        };

        function opcionesPeriodos(sel, valor) {
            sel.innerHTML = '';
            estado.periodos.forEach(function (p) {
                var o = document.createElement('option');
                o.value = p.id;
                o.textContent = p.nombre + (p.activo ? ' (en curso)' : '');
                if (String(p.id) === String(valor)) { o.selected = true; }
                sel.appendChild(o);
            });
        }

        function dibujarBarrasSeleccion() {
            var cont = $('ah-barras');
            cont.innerHTML = '';
            estado.periodos.forEach(function (p) {
                var id = 'ah-b-' + p.id;
                var div = document.createElement('div');
                div.className = 'form-check form-check-inline me-0';
                div.innerHTML = '<input class="form-check-input" type="checkbox" id="' + id + '" value="' + p.id + '">'
                              + '<label class="form-check-label small" for="' + id + '"></label>';
                div.querySelector('label').textContent = p.nombre;
                var chk = div.querySelector('input');
                chk.checked = estado.barras.indexOf(p.id) !== -1;
                chk.addEventListener('change', function () {
                    var marcados = Array.prototype.slice.call(cont.querySelectorAll('input:checked'));
                    if (marcados.length > 6) { chk.checked = false; aviso('warning', 'Puede comparar como máximo 6 períodos en el gráfico de barras.'); return; }
                    if (marcados.length === 0) { chk.checked = true; return; }
                    estado.barras = marcados.map(function (m) { return parseInt(m.value, 10); });
                    cargar();
                });
                cont.appendChild(div);
            });
        }

        function aviso(tipo, texto) {
            var a = $('ah-alerta');
            if (!texto) { a.className = 'alert d-none'; a.textContent = ''; return; }
            a.className = 'alert alert-' + tipo;
            a.textContent = texto;
        }

        function nombrePeriodo(id) {
            for (var i = 0; i < estado.periodos.length; i++) {
                if (estado.periodos[i].id === id) { return estado.periodos[i].nombre; }
            }
            return '';
        }

        function parametros() {
            var p = new URLSearchParams();
            p.set('criterio', $('ah-criterio').value);
            p.set('nivel', $('ah-nivel').value);
            if ($('ah-principal').value) { p.set('principal', $('ah-principal').value); }
            if ($('ah-comparacion').value) { p.set('comparacion', $('ah-comparacion').value); }
            if ($('ah-desde').value) { p.set('desde', $('ah-desde').value); }
            if ($('ah-hasta').value) { p.set('hasta', $('ah-hasta').value); }
            if (estado.barras.length) { p.set('barras', estado.barras.join(',')); }
            // En la primera carga el servidor elige el corte (período en curso: hasta hoy).
            if (estado.periodos.length && $('ah-corte').value) { p.set('corte', $('ah-corte').value); }
            if ($('ah-corte').value === 'fecha' && $('ah-fecha').value) { p.set('fecha', $('ah-fecha').value); }
            if ($('ah-corte').value === 'mes' && $('ah-mes').value) { p.set('mes', $('ah-mes').value); }
            return p;
        }

        function validarCliente() {
            if (estado.periodos.length > 1 && $('ah-principal').value === $('ah-comparacion').value) {
                aviso('warning', 'Seleccione dos períodos distintos para la comparación.');
                return false;
            }
            var idx = function (v) { for (var i = 0; i < estado.periodos.length; i++) { if (String(estado.periodos[i].id) === String(v)) { return i; } } return -1; };
            if ($('ah-desde').value && idx($('ah-desde').value) > idx($('ah-hasta').value)) {
                aviso('warning', 'En la serie histórica, el período inicial debe ser anterior o igual al final.');
                return false;
            }
            return true;
        }

        function grafico(clave, canvasId, config) {
            if (typeof Chart === 'undefined') { return; }
            if (graficos[clave]) {
                graficos[clave].data = config.data;
                graficos[clave].options = config.options;
                graficos[clave].update();
            } else {
                config.plugins = [etiquetasValor];
                graficos[clave] = new Chart($(canvasId), config);
            }
        }

        function opcionesBase(extra) {
            var o = {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 18 } },
                scales: { y: { beginAtZero: true, grace: '8%', ticks: { precision: 0, callback: function (v) { return fmt.format(v); } } } },
                plugins: { tooltip: { callbacks: { label: function (c) { return (c.dataset.label ? c.dataset.label + ': ' : '') + fmt.format(c.parsed.y); } } } }
            };
            return Object.assign(o, extra || {});
        }

        function mostrarCorte(modo) {
            $('ah-caja-fecha').classList.toggle('d-none', modo !== 'fecha');
            $('ah-caja-mes').classList.toggle('d-none', modo !== 'mes');
        }

        function sincronizarCorte(c) {
            $('ah-corte').value = c.modo;
            $('ah-fecha').value = c.fecha;
            var sel = $('ah-mes');
            sel.innerHTML = '';
            var lista = c.meses.slice();
            var existe = lista.some(function (m) { return m.valor === c.mes; });
            if (!existe) { lista.push({ valor: c.mes, nombre: c.mes + ' (sin registros)' }); }
            lista.forEach(function (m) {
                var o = document.createElement('option');
                o.value = m.valor; o.textContent = m.nombre; if (m.valor === c.mes) { o.selected = true; }
                sel.appendChild(o);
            });
            mostrarCorte(c.modo);
        }

        function num(v) { return v === null || v === undefined ? 'Sin dato' : fmt.format(v); }

        function pintar(d) {
            var criterioTxt = { definitiva: 'Inscripciones definitivas', aceptada: 'Inscripciones aceptadas',
                                registros: 'Inscripciones registradas' }[d.criterio];
            var ind = d.indicadores;
            var conCorte = d.corte.modo !== 'completo';
            sincronizarCorte(d.corte);

            // --- Indicadores
            var sufijo = function (x) {
                return conCorte ? ' · ' + x.corte : (x.activo ? ' · en curso (acumulado)' : '');
            };
            $('kpi-principal').textContent = num(ind.principal.valor);
            $('kpi-principal-nombre').textContent = ind.principal.nombre + sufijo(ind.principal);
            $('kpi-comparacion').textContent = num(ind.comparacion.valor);
            $('kpi-comparacion-nombre').textContent = ind.comparacion.nombre + sufijo(ind.comparacion);

            var dif = ind.diferencia;
            if (dif === null) {
                $('kpi-diferencia').textContent = 'N/D';
                $('kpi-diferencia-texto').textContent = 'Un período no tiene año de inicio para aplicar el corte.';
            } else {
                $('kpi-diferencia').textContent = (dif > 0 ? '+' : '') + fmt.format(dif);
                $('kpi-diferencia-texto').innerHTML = dif > 0 ? '<i class="bi bi-arrow-up"></i> Aumento'
                                                   : (dif < 0 ? '<i class="bi bi-arrow-down"></i> Disminución'
                                                              : '<i class="bi bi-dash"></i> Sin variación');
            }
            if (ind.variacion === null) {
                $('kpi-variacion').textContent = 'N/D';
                $('kpi-variacion-texto').textContent = dif === null ? 'No se puede calcular con este corte.'
                    : 'El período de comparación no tiene inscripciones' + (conCorte ? ' en ese corte.' : '.');
            } else {
                $('kpi-variacion').textContent = (ind.variacion > 0 ? '+' : '') + fmtPct.format(ind.variacion) + ' %';
                $('kpi-variacion-texto').textContent = 'Respecto a ' + ind.comparacion.nombre;
            }

            var abierto = (ind.principal.activo || ind.comparacion.activo);
            var nota = '';
            if (conCorte) {
                nota = 'Corte aplicado: cada período se cuenta por fecha de inscripción, '
                     + (d.corte.modo === 'fecha' ? 'acumulado hasta la fecha equivalente de su año' : 'solo en el mes equivalente de su año')
                     + ' (' + ind.principal.nombre + ': ' + ind.principal.corte + ' · ' + ind.comparacion.nombre + ': ' + ind.comparacion.corte + ').';
                if (d.criterio !== 'registros' && abierto) {
                    nota += ' Las inscripciones recientes pueden seguir en proceso (pendientes de aprobación); para comparar el ritmo de recepción use el criterio «Inscripciones registradas».';
                }
            } else if (abierto) {
                nota = 'Nota: el período en curso muestra cifras acumuladas a la fecha; un período anterior muestra su total final. No son cantidades equivalentes hasta que el período en curso concluya. Use el «Corte por fecha de inscripción» para compararlos a la misma fecha.';
            }
            $('ah-nota-abierto').classList.toggle('d-none', nota === '');
            $('ah-nota-abierto').textContent = nota;

            // --- Gráfico 1: evolución
            var etiquetas = d.serie.etiquetas.map(function (n, i) { return (!conCorte && d.serie.activos[i]) ? n + ' *' : n; });
            grafico('evolucion', 'ah-grafico-evolucion', {
                type: 'line',
                data: { labels: etiquetas, datasets: [{ label: criterioTxt, data: d.serie.valores,
                        borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,.12)', fill: true, tension: 0, pointRadius: 4 }] },
                options: opcionesBase({ plugins: {
                    legend: { display: true },
                    subtitle: { display: conCorte || d.serie.activos.indexOf(true) !== -1,
                                text: conCorte ? (d.corte.modo === 'fecha' ? 'Acumulado hasta la misma fecha de cada año' : 'Solo el mismo mes de cada año')
                                               : '* Período en curso: cifra acumulada a la fecha' },
                    tooltip: { callbacks: { label: function (c) { return criterioTxt + ': ' + num(c.parsed.y); },
                                            afterLabel: function (c) { return conCorte ? 'Corte: ' + d.serie.cortes[c.dataIndex] : ''; } } } } })
            });

            // --- Gráfico 2: comparación (diferencia frente al primero)
            var base = d.comparativo.valores.length ? d.comparativo.valores[0] : 0;
            grafico('comparacion', 'ah-grafico-comparacion', {
                type: 'bar',
                data: { labels: d.comparativo.etiquetas, datasets: [{ label: criterioTxt, data: d.comparativo.valores,
                        backgroundColor: d.comparativo.ids.map(function (id) { return id === ind.principal.id ? '#0d6efd' : (id === ind.comparacion.id ? '#6c757d' : '#9ec5fe'); }) }] },
                options: opcionesBase({ plugins: { legend: { display: false }, tooltip: { callbacks: {
                    label: function (c) { return criterioTxt + ': ' + num(c.parsed.y); },
                    afterLabel: function (c) {
                        var corteTxt = conCorte ? 'Corte: ' + d.comparativo.cortes[c.dataIndex] + '\n' : '';
                        if (c.dataIndex === 0) { return corteTxt + 'Referencia de la comparación'; }
                        if (c.parsed.y === null || base === null) { return corteTxt; }
                        var df = c.parsed.y - base;
                        var pct = base > 0 ? ' (' + (df > 0 ? '+' : '') + fmtPct.format(df / base * 100) + ' %)' : ' (variación N/D)';
                        return corteTxt + 'Frente a ' + d.comparativo.etiquetas[0] + ': ' + (df > 0 ? '+' : '') + fmt.format(df) + pct;
                    } } } } })
            });

            // --- Gráfico 3: niveles (barras apiladas por período)
            grafico('niveles', 'ah-grafico-niveles', {
                type: 'bar',
                data: { labels: etiquetas, datasets: d.distribucion.series.map(function (s) {
                    return { label: s.nombre, data: s.valores, backgroundColor: COLORES[s.clave] || '#adb5bd' }; }) },
                options: opcionesBase({ scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, grace: '8%', ticks: { precision: 0 } } },
                    plugins: { legend: { display: true, position: 'bottom' } } })
            });

            // --- Detalle
            var tb = $('ah-detalle');
            tb.innerHTML = '';
            d.detalle.forEach(function (r) {
                var tr = document.createElement('tr');
                [r.periodo + (r.activo ? ' (en curso)' : '') + (conCorte ? ' · ' + r.corte : ''), r.registros, r.aprobadofinal, r.aprobado, r.pendiente, r.negado, r.otros]
                    .forEach(function (v, i) {
                        var td = document.createElement('td');
                        td.textContent = i === 0 ? v : fmt.format(v);
                        if (i === 0) { td.className = 'text-start'; }
                        tr.appendChild(td);
                    });
                tb.appendChild(tr);
            });
            var avisos = [];
            if (d.sin_periodo.registros > 0) {
                avisos.push('Hay ' + fmt.format(d.sin_periodo.registros) + ' registro(s) sin período académico asignado; no se incluyen en ningún período.');
            }
            var sinFecha = d.detalle.reduce(function (a, r) { return a + (r.sin_fecha || 0); }, 0);
            if (conCorte && sinFecha > 0) {
                avisos.push(fmt.format(sinFecha) + ' registro(s) del rango no tienen fecha de inscripción y no entran en el corte por fecha.');
            }
            $('ah-sin-periodo').textContent = avisos.join(' ');

            // --- Filtros aplicados
            var nivelTxt = $('ah-nivel').options[$('ah-nivel').selectedIndex].text;
            $('ah-resumen-filtros').textContent = 'Filtros aplicados: ' + criterioTxt + ' · ' + nivelTxt + ' · '
                + ind.principal.nombre + ' frente a ' + ind.comparacion.nombre
                + (conCorte ? ' · Corte: ' + ind.principal.corte : ' · Período completo') + ' · Serie: '
                + nombrePeriodo(d.filtros.desde) + ' a ' + nombrePeriodo(d.filtros.hasta);

            var total = d.serie.valores.reduce(function (a, b) { return a + (b || 0); }, 0);
            if (total === 0) {
                aviso('info', 'No hay inscripciones que cumplan el criterio para la combinación de filtros seleccionada.');
            }
        }

        function cargar(inicial) {
            if (!inicial && !validarCliente()) { return; }
            aviso(null);
            if (estado.controlador) { estado.controlador.abort(); }
            estado.controlador = typeof AbortController !== 'undefined' ? new AbortController() : null;
            var mi = ++estado.secuencia;
            $('ah-contenido').classList.add('cargando');

            fetch(URL_DATOS + '?' + parametros().toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: estado.controlador ? estado.controlador.signal : undefined
            })
            .then(function (r) {
                return r.json().catch(function () { return { ok: false, mensaje: 'Respuesta no válida del servidor.' }; });
            })
            .then(function (d) {
                if (mi !== estado.secuencia) { return; }       // llegó una respuesta más nueva
                $('ah-contenido').classList.remove('cargando');
                if (!d.ok) { aviso('warning', d.mensaje || 'No se pudo cargar el análisis.'); return; }
                if (d.vacio) { aviso('info', d.mensaje); return; }

                if (inicial) {
                    estado.periodos = d.periodos;
                    estado.barras = d.filtros.barras.slice();
                    opcionesPeriodos($('ah-principal'), d.filtros.principal);
                    opcionesPeriodos($('ah-comparacion'), d.filtros.comparacion);
                    opcionesPeriodos($('ah-desde'), d.filtros.desde);
                    opcionesPeriodos($('ah-hasta'), d.filtros.hasta);
                    dibujarBarrasSeleccion();
                }
                if (typeof Chart === 'undefined') {
                    aviso('warning', 'No se pudo cargar la biblioteca de gráficos (Chart.js). Revise la conexión a internet; los indicadores sí se muestran.');
                }
                pintar(d);
            })
            .catch(function (e) {
                if (e && e.name === 'AbortError') { return; }
                if (mi !== estado.secuencia) { return; }
                $('ah-contenido').classList.remove('cargando');
                aviso('danger', 'No se pudo conectar con el servidor para cargar el análisis.');
            });
        }

        $('ah-corte').addEventListener('change', function () { mostrarCorte($('ah-corte').value); });
        ['ah-criterio', 'ah-nivel', 'ah-principal', 'ah-comparacion', 'ah-desde', 'ah-hasta', 'ah-corte', 'ah-fecha', 'ah-mes'].forEach(function (id) {
            $(id).addEventListener('change', function () {
                // Al cambiar los períodos comparados, las barras siguen esa comparación.
                if (id === 'ah-principal' || id === 'ah-comparacion') {
                    var a = parseInt($('ah-comparacion').value, 10), b = parseInt($('ah-principal').value, 10);
                    estado.barras = a === b ? [b] : [a, b];
                    dibujarBarrasSeleccion();
                }
                cargar();
            });
        });

        $('ah-restablecer').addEventListener('click', function () {
            estado.periodos = [];
            $('ah-criterio').value = 'definitiva';
            $('ah-nivel').value = 'todos';
            $('ah-corte').value = ''; $('ah-fecha').value = ''; $('ah-mes').innerHTML = '';
            ['ah-principal', 'ah-comparacion', 'ah-desde', 'ah-hasta'].forEach(function (id) { $(id).innerHTML = ''; });
            estado.barras = [];
            cargar(true);
        });

        cargar(true);
    })();
    </script>
</body>
</html>
