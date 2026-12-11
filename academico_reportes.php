<?php
/**
 * =====================================================================
 *  InscripcionesUEE - academico_reportes.php  (perfil Académico)
 *  Módulo de Reportes
 * =====================================================================
 *
 *  Reporte "Registro del proceso de admisión" (formato REGISTRO.xlsx):
 *  vista previa con filtros y descarga en Excel o PDF.
 * =====================================================================
 */

require_once __DIR__ . '/academico_reporte_datos.php';

preinsc_requiere_perfil(array('academico'));

$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;
$curso = isset($_GET['curso']) ? trim((string)$_GET['curso']) : '';
$grupo = isset($_GET['grupo']) ? trim((string)$_GET['grupo']) : '';

$error = '';
$filas = array();
$cursos = array();
$anio = '';
try {
    if ($periodo_id > 0) {
        $cursos = reporte_registro_cursos($periodo_id);
        $filas  = reporte_registro_filas($periodo_id, $curso, $grupo);
        $anio   = reporte_anio_lectivo($periodo_id);
    } else {
        $error = 'No hay un período lectivo seleccionado en la sesión.';
    }
} catch (Exception $ex) {
    preinsc_log('academico_reportes: ' . $ex->getMessage());
    $error = 'No se pudo consultar la información del reporte.';
}

$grupos_max = PreinscripcionConfig::gruposMax();
$filtros = http_build_query(array('curso' => $curso, 'grupo' => $grupo));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes - Académico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .tabla-registro thead th { background: #C00000; color: #fff; text-align: center; white-space: nowrap; }
        .tabla-registro td.c { text-align: center; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="academico_dashboard.php">Dashboard Académico</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="academico_dashboard.php">Dashboard</a>
            <a class="nav-link" href="academico_preinscripciones.php">Preinscripciones</a>
            <a class="nav-link active" href="academico_reportes.php">Reportes</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container-fluid my-4 px-4">

    <h4>Reportes &middot; Registro del proceso de admisión</h4>
    <p class="text-muted small">
        Estudiantes del período <?php echo preinsc_e($anio); ?> que ya tienen cita con el DECE
        (los mismos de Preinscripciones), ordenados por grupo y fecha de cita.
        La columna «Curso de inglés» se deja en blanco para llenarla a mano.
    </p>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo preinsc_e($error); ?></div>
    <?php endif; ?>

    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-3">
            <label class="form-label small mb-1">Curso</label>
            <select name="curso" class="form-select">
                <option value="">Todos</option>
                <?php foreach ($cursos as $c): ?>
                    <option value="<?php echo preinsc_e($c); ?>" <?php echo $curso === $c ? 'selected' : ''; ?>>
                        <?php echo preinsc_e($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Grupo</label>
            <select name="grupo" class="form-select">
                <option value="">Todos</option>
                <?php for ($g = 1; $g <= $grupos_max; $g++): ?>
                    <option value="<?php echo $g; ?>" <?php echo $grupo === (string)$g ? 'selected' : ''; ?>>Grupo <?php echo $g; ?></option>
                <?php endfor; ?>
                <option value="sin" <?php echo $grupo === 'sin' ? 'selected' : ''; ?>>Sin grupo</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary w-100">Filtrar</button>
        </div>
        <div class="col-md-5 text-md-end">
            <a class="btn btn-success <?php echo $filas ? '' : 'disabled'; ?>"
               href="academico_reporte_registro.php?formato=excel&amp;<?php echo preinsc_e($filtros); ?>">Descargar Excel</a>
            <a class="btn btn-danger <?php echo $filas ? '' : 'disabled'; ?>"
               href="academico_reporte_registro.php?formato=pdf&amp;<?php echo preinsc_e($filtros); ?>">Descargar PDF</a>
        </div>
    </form>

    <div class="table-responsive bg-white border rounded">
        <table class="table table-sm table-bordered mb-0 tabla-registro">
            <thead>
                <tr>
                    <th>Nº</th>
                    <th>NOMBRES DEL/LA ESTUDIANTE</th>
                    <th>CURSO</th>
                    <th>NOMBRE DEL/LA REPRESENTANTE</th>
                    <th>TELÉFONO</th>
                    <th>GRUPO</th>
                    <th>CURSO DE INGLÉS</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$filas): ?>
                <tr><td colspan="7" class="text-center text-muted py-3">No hay estudiantes para este reporte.</td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $f): ?>
                <tr>
                    <td class="c"><?php echo (int)$f['ni']; ?></td>
                    <td><?php echo preinsc_e($f['estudiante']); ?></td>
                    <td class="c"><?php echo preinsc_e($f['curso']); ?></td>
                    <td><?php echo preinsc_e($f['representante']); ?></td>
                    <td><?php echo preinsc_e($f['telefono']); ?></td>
                    <td class="c"><?php echo preinsc_e($f['grupo']); ?></td>
                    <td></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="text-muted small text-center mt-2 mb-0"><?php echo count($filas); ?> estudiante(s).</p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
