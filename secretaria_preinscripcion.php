<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  secretaria_preinscripcion.php  -  FASE 10
 *  Perfil SECRETARIA: consulta y filtrado de solicitudes
 * =====================================================================
 *
 *  Secretaria es quien decide la admision, por lo que si accede al
 *  expediente completo. El detalle y las acciones estan en
 *  secretaria_preinscripcion_detalle.php.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_requiere_perfil(array('secretaria'));

$preinscripcion = new Preinscripcion();

/* ---------------------------------------------------------------------
 *  Filtros
 * ------------------------------------------------------------------- */
$filtros = array(
    'busqueda'       => preinsc_limpiar(isset($_GET['busqueda']) ? $_GET['busqueda'] : '', 60),
    'estado_general' => isset($_GET['estado_general']) ? $_GET['estado_general'] : '',
    'estado_pago'    => isset($_GET['estado_pago']) ? $_GET['estado_pago'] : '',
    'estado_visita'  => isset($_GET['estado_visita']) ? $_GET['estado_visita'] : '',
    'desde'          => (isset($_GET['desde']) && preinsc_validar_fecha($_GET['desde'])) ? $_GET['desde'] : '',
    'hasta'          => (isset($_GET['hasta']) && preinsc_validar_fecha($_GET['hasta'])) ? $_GET['hasta'] : '',
);

// Lista blanca de valores admitidos en cada filtro.
$catalogo = array(
    'estado_general' => array('registrada', 'aceptada', 'rechazada', 'cancelada'),
    'estado_pago'    => array('pendiente', 'comprobante_enviado', 'aprobado', 'rechazado'),
    'estado_visita'  => array('sin_agendar', 'agendada', 'atendida', 'no_asistio'),
);
foreach ($catalogo as $campo => $valores) {
    if (!in_array($filtros[$campo], $valores, true)) {
        $filtros[$campo] = '';
    }
}

// Vista rapida: solo lo que Secretaria puede resolver ahora mismo.
$listas_para_decidir = isset($_GET['listas']);
if ($listas_para_decidir) {
    $filtros['estado_general'] = 'registrada';
    $filtros['estado_pago']    = 'aprobado';
}

$por_pagina = 20;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina - 1) * $por_pagina;

$solicitudes = $preinscripcion->listar($filtros, $por_pagina, $offset);
$total       = $preinscripcion->contar($filtros);
$paginas     = max(1, (int)ceil($total / $por_pagina));

$resumen = $preinscripcion->resumenEstados();

// Cuantas estan realmente listas para decidir.
$listas = $preinscripcion->contar(array(
    'estado_general' => 'registrada',
    'estado_pago'    => 'aprobado',
));

function url_pagina_sec($n)
{
    $parametros = $_GET;
    $parametros['pagina'] = $n;
    return 'secretaria_preinscripcion.php?' . http_build_query($parametros);
}

$rotulos_general = array(
    'registrada' => array('primary', 'Registrada'),
    'aceptada'   => array('success', 'Aceptada'),
    'rechazada'  => array('danger',  'Rechazada'),
    'cancelada'  => array('secondary', 'Cancelada'),
    'expirada'   => array('secondary', 'Expirada'),
    'borrador'   => array('secondary', 'Borrador'),
);
$rotulos_pago = array(
    'pendiente'           => array('secondary', 'Sin pago'),
    'comprobante_enviado' => array('warning',   'En revisión'),
    'aprobado'            => array('success',   'Aprobado'),
    'rechazado'           => array('danger',    'Rechazado'),
);
$rotulos_visita = array(
    'sin_agendar' => array('secondary', 'Sin agendar'),
    'agendada'    => array('info',      'Agendada'),
    'atendida'    => array('success',   'Atendida'),
    'no_asistio'  => array('danger',    'No asistio'),
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pre-Inscripción - Secretaría</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .fila-lista { background-color: #e8f5e9; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="secretaria_dashboard.php">Sistema de Inscripción</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="secretaria_dashboard.php">Dashboard</a>
            <a class="nav-link" href="registrar_inscripcion.php">Registrar Inscripción</a>
            <a class="nav-link active" href="secretaria_preinscripcion.php">Pre-Inscripción</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container-fluid my-4 px-4">

    <h4>Pre-Inscripción en Línea</h4>
    <p class="text-muted small">
        Solicitudes recibidas desde el formulario público. Una solicitud solo puede aceptarse
        cuando el Departamento Financiero ha aprobado su pago.
    </p>

    <!-- ---------------- Indicadores ---------------- -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <a href="secretaria_preinscripcion.php?listas=1" class="text-decoration-none">
                <div class="card border-success">
                    <div class="card-body py-2 text-center">
                        <div class="fs-4 fw-bold text-success"><?php echo (int)$listas; ?></div>
                        <div class="small text-muted">Listas para decidir</div>
                    </div>
                </div>
            </a>
        </div>
        <?php
        $tarjetas = array(
            array('Pago en revisión', $resumen['por_revisar'], 'warning'),
            array('Aceptadas',        $resumen['aceptadas'],   'primary'),
            array('Total recibidas',  $resumen['total'],       'secondary'),
        );
        foreach ($tarjetas as $t): ?>
            <div class="col-6 col-md-3">
                <div class="card border-<?php echo $t[2]; ?>">
                    <div class="card-body py-2 text-center">
                        <div class="fs-4 fw-bold text-<?php echo $t[2]; ?>"><?php echo (int)$t[1]; ?></div>
                        <div class="small text-muted"><?php echo preinsc_e($t[0]); ?></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- ---------------- Filtros ---------------- -->
    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-0">Buscar</label>
                    <input type="text" class="form-control form-control-sm" name="busqueda"
                           placeholder="Código, cédula, representante o estudiante"
                           value="<?php echo preinsc_e($filtros['busqueda']); ?>">
                </div>
                <?php
                $selects = array(
                    'estado_general' => array('Estado', $rotulos_general),
                    'estado_pago'    => array('Pago',   $rotulos_pago),
                    'estado_visita'  => array('Visita', $rotulos_visita),
                );
                foreach ($selects as $campo => $config): ?>
                <div class="col-md-2">
                    <label class="form-label small mb-0"><?php echo preinsc_e($config[0]); ?></label>
                    <select class="form-select form-select-sm" name="<?php echo $campo; ?>">
                        <option value="">Todos</option>
                        <?php foreach ($catalogo[$campo] as $valor): ?>
                            <option value="<?php echo preinsc_e($valor); ?>"
                                <?php echo ($filtros[$campo] === $valor) ? 'selected' : ''; ?>>
                                <?php echo preinsc_e($config[1][$valor][1]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
                <div class="col-md-2">
                    <label class="form-label small mb-0">Desde</label>
                    <input type="date" class="form-control form-control-sm" name="desde"
                           value="<?php echo preinsc_e($filtros['desde']); ?>">
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-sm btn-primary">Filtrar</button>
                </div>
            </form>
            <?php if ($listas_para_decidir): ?>
                <div class="small text-muted mt-2">
                    Mostrando solo solicitudes con pago aprobado, pendientes de decision.
                    <a href="secretaria_preinscripcion.php">Ver todas</a>.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ---------------- Listado ---------------- -->
    <div class="card">
        <div class="card-body p-0">
        <?php if (empty($solicitudes)): ?>
            <div class="p-4 text-center text-muted">No hay solicitudes que coincidan con el filtro.</div>
        <?php else: ?>
            <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Representante</th>
                        <th class="text-center">Est.</th>
                        <th>Registro</th>
                        <th>Visita</th>
                        <th class="text-center">Pago</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($solicitudes as $s):
                    $decidible = ($s['estado_general'] === 'registrada' && $s['estado_pago'] === 'aprobado');
                ?>
                    <tr class="<?php echo $decidible ? 'fila-lista' : ''; ?>">
                        <td class="fw-bold"><?php echo preinsc_e($s['codigo']); ?></td>
                        <td>
                            <?php echo preinsc_e($s['representante']); ?>
                            <div class="text-muted small">C.I. <?php echo preinsc_e($s['representante_cedula']); ?></div>
                        </td>
                        <td class="text-center"><?php echo (int)$s['num_estudiantes']; ?></td>
                        <td class="small"><?php echo preinsc_e(preinsc_fecha_corta($s['fecha_registro'])); ?></td>
                        <td class="small">
                            <?php if (!empty($s['visita_fecha'])): ?>
                                <?php echo preinsc_e(preinsc_fecha_corta($s['visita_fecha'])); ?>
                                <?php echo preinsc_e(preinsc_hora($s['visita_hora'])); ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?php echo $rotulos_pago[$s['estado_pago']][0]; ?>">
                                <?php echo preinsc_e($rotulos_pago[$s['estado_pago']][1]); ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?php echo $rotulos_general[$s['estado_general']][0]; ?>">
                                <?php echo preinsc_e($rotulos_general[$s['estado_general']][1]); ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm <?php echo $decidible ? 'btn-primary' : 'btn-outline-secondary'; ?>"
                               href="secretaria_preinscripcion_detalle.php?id=<?php echo (int)$s['id']; ?>">
                                <?php echo $decidible ? 'Revisar' : 'Ver detalle'; ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <?php if ($paginas > 1): ?>
    <nav class="mt-3">
        <ul class="pagination pagination-sm justify-content-center">
            <?php for ($i = 1; $i <= $paginas; $i++): ?>
                <li class="page-item <?php echo ($i === $pagina) ? 'active' : ''; ?>">
                    <a class="page-link" href="<?php echo preinsc_e(url_pagina_sec($i)); ?>"><?php echo $i; ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>

    <p class="text-muted small text-center"><?php echo (int)$total; ?> solicitud(es) encontradas.</p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
