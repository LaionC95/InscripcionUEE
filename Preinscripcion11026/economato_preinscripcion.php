<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  economato_preinscripcion.php  -  FASE 9
 *  Perfil ECONOMATO: revision de comprobantes de pago
 * =====================================================================
 *
 *  Principio de minima exposicion: Economato ve el representante, el
 *  codigo, el valor y el comprobante. NO ve los datos de los estudiantes
 *  ni de la madre o el padre, porque no los necesita para conciliar un
 *  deposito.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';
require_once __DIR__ . '/preinscripcion_correo.php';

preinsc_requiere_perfil(array('economato'));

$preinscripcion = new Preinscripcion();
$mensaje = '';
$tipo_mensaje = 'info';

/* ---------------------------------------------------------------------
 *  Aprobar / rechazar
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
        $mensaje = 'La sesión expiró. Vuelva a intentarlo.';
        $tipo_mensaje = 'danger';
    } else {
        try {
            $comprobante_id = isset($_POST['comprobante_id']) ? (int)$_POST['comprobante_id'] : 0;
            $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

            // Se necesita el id de la solicitud para notificar despues.
            $datos_comprobante = $preinscripcion->obtenerComprobantePorId($comprobante_id);
            $solicitud_id = $datos_comprobante ? (int)$datos_comprobante['preinscripcion_id'] : 0;

            if ($accion === 'aprobar') {
                $preinscripcion->revisarComprobante($comprobante_id, true);
                $mensaje = 'Pago aprobado. La solicitud pasa a revisión de Secretaría.';
                $tipo_mensaje = 'success';

                $avisado = PreinscripcionCorreo::pagoRevisado($solicitud_id, true);
                if (!$avisado) {
                    $mensaje .= ' No se pudo enviar el correo de aviso al representante.';
                    $tipo_mensaje = 'warning';
                }

            } elseif ($accion === 'ventanilla_pagado' || $accion === 'ventanilla_no_pagado') {

                // Deposito en ventanilla: no hay comprobante que revisar,
                // Economato registra el cobro que recibio en caja.
                $solicitud_id = isset($_POST['preinscripcion_id']) ? (int)$_POST['preinscripcion_id'] : 0;
                $pagado = ($accion === 'ventanilla_pagado');

                $preinscripcion->registrarPagoVentanilla($solicitud_id, $pagado, array(
                    'forma_pago'     => isset($_POST['forma_pago']) ? $_POST['forma_pago'] : 'efectivo',
                    'numero_recibo'  => isset($_POST['numero_recibo']) ? $_POST['numero_recibo'] : '',
                    'valor_recibido' => isset($_POST['valor_recibido']) ? $_POST['valor_recibido'] : '',
                    'motivo'         => isset($_POST['motivo_ventanilla']) ? $_POST['motivo_ventanilla'] : '',
                ));

                $motivo_v = preinsc_limpiar_texto(isset($_POST['motivo_ventanilla']) ? $_POST['motivo_ventanilla'] : '', 500);

                if ($pagado) {
                    $mensaje = 'Pago registrado. La solicitud pasa a revisión de Secretaría.';
                    $tipo_mensaje = 'success';
                } else {
                    $mensaje = 'La solicitud queda registrada como SIN PAGO. Puede registrar el cobro cuando la familia se acerque.';
                    $tipo_mensaje = 'warning';
                }

                $avisado = PreinscripcionCorreo::pagoVentanillaRegistrado($solicitud_id, $pagado, $motivo_v);
                if (!$avisado) {
                    $mensaje .= ' No se pudo enviar el correo de aviso al representante.';
                    $tipo_mensaje = 'warning';
                }

            } elseif ($accion === 'rechazar') {
                $motivo = preinsc_limpiar_texto(isset($_POST['motivo']) ? $_POST['motivo'] : '', 500);
                $preinscripcion->revisarComprobante($comprobante_id, false, $motivo);
                $mensaje = 'Comprobante rechazado. El representante podrá cargar uno nuevo.';
                $tipo_mensaje = 'warning';

                $avisado = PreinscripcionCorreo::pagoRevisado($solicitud_id, false, $motivo);
                if (!$avisado) {
                    $mensaje .= ' No se pudo enviar el correo de aviso: comuníquese con la familia.';
                }

            } else {
                $mensaje = 'Acción no reconocida.';
                $tipo_mensaje = 'warning';
            }

        } catch (Exception $e) {
            $mensaje = $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

/* ---------------------------------------------------------------------
 *  Filtros y listado
 * ------------------------------------------------------------------- */
$filtros = array(
    'busqueda'    => preinsc_limpiar(isset($_GET['busqueda']) ? $_GET['busqueda'] : '', 60),
    'estado_pago' => isset($_GET['estado_pago']) ? $_GET['estado_pago'] : '',
    'desde'       => (isset($_GET['desde']) && preinsc_validar_fecha($_GET['desde'])) ? $_GET['desde'] : '',
    'hasta'       => (isset($_GET['hasta']) && preinsc_validar_fecha($_GET['hasta'])) ? $_GET['hasta'] : '',
);

$estados_validos = array('pendiente', 'comprobante_enviado', 'aprobado', 'rechazado');

// Filtro propio del cobro en ventanilla: no es un estado_pago distinto,
// es el cruce de "sin pago" con el metodo de pago presencial.
$solo_ventanilla = (isset($_GET['estado_pago']) && $_GET['estado_pago'] === 'ventanilla');
if ($solo_ventanilla) {
    $filtros['ventanilla_pendiente'] = 1;
    $filtros['estado_pago'] = '';
} elseif (!in_array($filtros['estado_pago'], $estados_validos, true)) {
    $filtros['estado_pago'] = '';
}

// Sin filtro explicito, se muestra primero lo que espera revision:
// es la razon por la que Economato entra a esta pantalla.
$sin_filtros = ($filtros['busqueda'] === '' && $filtros['estado_pago'] === '' && !$solo_ventanilla
                && $filtros['desde'] === '' && $filtros['hasta'] === '');
if ($sin_filtros && !isset($_GET['todos'])) {
    // Bandeja de trabajo: comprobantes por revisar y cobros en ventanilla
    // todavia sin registrar.
    $filtros['pendientes_economato'] = 1;
}

$por_pagina = 20;
$pagina  = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset  = ($pagina - 1) * $por_pagina;

$solicitudes = $preinscripcion->listar($filtros, $por_pagina, $offset);
$total       = $preinscripcion->contar($filtros);
$paginas     = max(1, (int)ceil($total / $por_pagina));

$resumen = $preinscripcion->resumenEstados();

/** Conserva los filtros al cambiar de pagina. */
function url_pagina($n)
{
    $parametros = $_GET;
    $parametros['pagina'] = $n;
    return 'economato_preinscripcion.php?' . http_build_query($parametros);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pre-Inscripción - Departamento Financiero</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .fila-revisar { background-color: #fff8e1; }
        .visor { width: 100%; height: 65vh; border: 1px solid #dee2e6; border-radius: 6px; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="economato_dashboard.php">Sistema de Inscripción - Departamento Financiero</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link" href="economato_dashboard.php">Dashboard</a>
            <a class="nav-link" href="registrar_pago.php">Registrar Pago</a>
            <a class="nav-link active" href="economato_preinscripcion.php">Pre-Inscripción</a>
            <a href="logout.php" class="btn btn-outline-danger btn-sm ms-2">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container-fluid my-4 px-4">

    <h4>Pre-Inscripción &middot; Revisión de comprobantes</h4>
    <p class="text-muted small">
        Verifique cada comprobante contra el estado de cuenta institucional antes de aprobarlo.
        Secretaría no puede aceptar una solicitud cuyo pago no haya sido aprobado aquí.
    </p>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo preinsc_e($tipo_mensaje); ?> alert-dismissible">
            <?php echo preinsc_e($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ---------------- Indicadores ---------------- -->
    <div class="row g-2 mb-3">
        <?php
        $tarjetas = array(
            array('Por revisar',   $resumen['por_revisar'],    'warning'),
            array('Aprobados',     $resumen['pago_aprobado'],  'success'),
            array('Rechazados',    $resumen['pago_rechazado'], 'danger'),
            array('Sin pago',      $resumen['pago_pendiente'], 'secondary'),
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
                <div class="col-md-4">
                    <label class="form-label small mb-0">Buscar</label>
                    <input type="text" class="form-control form-control-sm" name="busqueda"
                           placeholder="Código, cédula, representante o estudiante"
                           value="<?php echo preinsc_e($filtros['busqueda']); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-0">Estado del pago</label>
                    <select class="form-select form-select-sm" name="estado_pago">
                        <option value="">Todos</option>
                        <?php
                        $rotulos = array(
                            'comprobante_enviado' => 'Por revisar',
                            'ventanilla'          => 'Ventanilla por cobrar',
                            'aprobado'            => 'Aprobado',
                            'rechazado'           => 'Rechazado',
                            'pendiente'           => 'Sin pago',
                        );
                        foreach ($rotulos as $valor => $rotulo):
                            $marcado = ($valor === 'ventanilla')
                                ? $solo_ventanilla
                                : ($filtros['estado_pago'] === $valor);
                        ?>
                            <option value="<?php echo $valor; ?>"
                                <?php echo $marcado ? 'selected' : ''; ?>>
                                <?php echo preinsc_e($rotulo); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">Desde</label>
                    <input type="date" class="form-control form-control-sm" name="desde"
                           value="<?php echo preinsc_e($filtros['desde']); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">Hasta</label>
                    <input type="date" class="form-control form-control-sm" name="hasta"
                           value="<?php echo preinsc_e($filtros['hasta']); ?>">
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-sm btn-primary">Filtrar</button>
                </div>
            </form>
            <?php if ($sin_filtros && !isset($_GET['todos'])): ?>
                <div class="small text-muted mt-2">
                    Mostrando lo que espera acción del Departamento Financiero: comprobantes por revisar
                    y pagos en ventanilla por registrar.
                    <a href="economato_preinscripcion.php?todos=1">Ver todas</a>.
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
                        <th class="text-end">Valor</th>
                        <th>Registro</th>
                        <th class="text-center">Pago</th>
                        <th class="text-end">Comprobante</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($solicitudes as $s):
                    $comp = $preinscripcion->obtenerComprobanteVigente($s['id']);
                    $por_revisar = ($s['estado_pago'] === 'comprobante_enviado');
                    // Cobro presencial pendiente de registrar por Economato.
                    $ventanilla = (!$comp
                                   && $s['metodo_pago'] === 'ventanilla_institucion'
                                   && in_array($s['estado_pago'], array('pendiente', 'rechazado'), true)
                                   && $s['estado_general'] === 'registrada');
                ?>
                    <tr class="<?php echo ($por_revisar || $ventanilla) ? 'fila-revisar' : ''; ?>">
                        <td class="fw-bold"><?php echo preinsc_e($s['codigo']); ?></td>
                        <td>
                            <?php echo preinsc_e($s['representante']); ?>
                            <div class="text-muted small">
                                C.I. <?php echo preinsc_e($s['representante_cedula']); ?>
                                <?php if (!empty($s['representante_telefono'])): ?>
                                    &middot; <?php echo preinsc_e($s['representante_telefono']); ?>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-center"><?php echo (int)$s['num_estudiantes']; ?></td>
                        <td class="text-end fw-bold"><?php echo preinsc_e(preinsc_moneda($s['valor_total'])); ?></td>
                        <td class="small"><?php echo preinsc_e(preinsc_fecha_corta($s['fecha_registro'])); ?></td>
                        <td class="text-center">
                            <?php
                            $colores = array(
                                'pendiente'           => array('secondary', 'Sin comprobante'),
                                'comprobante_enviado' => array('warning',   'Por revisar'),
                                'aprobado'            => array('success',   'Aprobado'),
                                'rechazado'           => array('danger',    'Rechazado'),
                            );
                            $c = $colores[$s['estado_pago']];
                            if ($s['metodo_pago'] === 'ventanilla_institucion'
                                && $s['estado_pago'] === 'pendiente') {
                                $c = array('warning', 'Ventanilla por cobrar');
                            }
                            ?>
                            <span class="badge bg-<?php echo $c[0]; ?>"><?php echo $c[1]; ?></span>
                            <?php if ($s['metodo_pago'] === 'ventanilla_institucion'): ?>
                                <div class="text-muted small">Pago en ventanilla</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if ($comp): ?>
                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                        data-bs-target="#rev-<?php echo (int)$comp['id']; ?>">
                                    Revisar
                                </button>
                            <?php elseif ($ventanilla): ?>
                                <button class="btn btn-sm btn-success" data-bs-toggle="modal"
                                        data-bs-target="#vent-<?php echo (int)$s['id']; ?>">
                                    Registrar pago
                                </button>
                            <?php else: ?>
                                <span class="text-muted small">Sin archivo</span>
                            <?php endif; ?>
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
                    <a class="page-link" href="<?php echo preinsc_e(url_pagina($i)); ?>"><?php echo $i; ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>

    <p class="text-muted small text-center">
        <?php echo (int)$total; ?> solicitud(es) encontradas.
    </p>
</div>

<!-- ---------------- Modales de cobro en ventanilla ---------------- -->
<?php foreach ($solicitudes as $s):
    $comp_v = $preinscripcion->obtenerComprobanteVigente($s['id']);
    if ($comp_v
        || $s['metodo_pago'] !== 'ventanilla_institucion'
        || $s['estado_general'] !== 'registrada'
        || !in_array($s['estado_pago'], array('pendiente', 'rechazado'), true)) {
        continue;
    }
?>
<div class="modal fade" id="vent-<?php echo (int)$s['id']; ?>" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
        <div class="modal-header">
            <h6 class="modal-title">
                Cobro en ventanilla &middot; <?php echo preinsc_e($s['codigo']); ?>
            </h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <form method="POST">
            <input type="hidden" name="preinscripcion_id" value="<?php echo (int)$s['id']; ?>">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

            <div class="modal-body">
                <dl class="row small mb-3">
                    <dt class="col-5">Representante</dt>
                    <dd class="col-7"><?php echo preinsc_e($s['representante']); ?></dd>

                    <dt class="col-5">Cédula</dt>
                    <dd class="col-7"><?php echo preinsc_e($s['representante_cedula']); ?></dd>

                    <dt class="col-5">Estudiantes</dt>
                    <dd class="col-7"><?php echo (int)$s['num_estudiantes']; ?></dd>

                    <dt class="col-5">Valor a cobrar</dt>
                    <dd class="col-7 fw-bold">
                        <?php echo preinsc_e(preinsc_moneda($s['valor_total'])); ?>
                    </dd>
                </dl>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">Forma de pago</label>
                        <select class="form-select form-select-sm" name="forma_pago">
                            <option value="efectivo">Efectivo</option>
                            <option value="tarjeta">Tarjeta</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Valor recibido</label>
                        <input type="text" class="form-control form-control-sm" name="valor_recibido"
                               value="<?php echo preinsc_e(number_format((float)$s['valor_total'], 2, '.', '')); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">N. de recibo (opcional)</label>
                        <input type="text" class="form-control form-control-sm" name="numero_recibo"
                               maxlength="50" placeholder="Número del recibo entregado a la familia">
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">
                            Observación (obligatoria solo si la marca como sin pago)
                        </label>
                        <input type="text" class="form-control form-control-sm" name="motivo_ventanilla"
                               maxlength="500" placeholder="Ej: la familia aún no se ha acercado a pagar">
                    </div>
                </div>

                <div class="alert alert-info small mt-3 mb-0">
                    Al registrar el pago, la solicitud pasa a revisión de Secretaría, que
                    asignará la fecha de la visita. El representante recibe un correo de aviso.
                </div>
            </div>

            <div class="modal-footer d-flex justify-content-end gap-2">
                <button type="submit" name="accion" value="ventanilla_no_pagado" class="btn btn-outline-danger"
                        onclick="return confirm('Registrar esta solicitud como SIN PAGO?');">
                    Sin pago
                </button>
                <button type="submit" name="accion" value="ventanilla_pagado" class="btn btn-success"
                        onclick="return confirm('¿Confirma que recibió el pago de esta pre-inscripción?');">
                    Registrar como pagado
                </button>
            </div>
        </form>
    </div>
  </div>
</div>
<?php endforeach; ?>

<!-- ---------------- Modales de revision ---------------- -->
<?php foreach ($solicitudes as $s):
    $comp = $preinscripcion->obtenerComprobanteVigente($s['id']);
    if (!$comp) { continue; }
    $historial = $preinscripcion->obtenerComprobantes($s['id']);
    $diferencia = abs((float)$comp['valor_declarado'] - (float)$s['valor_total']) > 0.001;
?>
<div class="modal fade" id="rev-<?php echo (int)$comp['id']; ?>" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
        <div class="modal-header">
            <h6 class="modal-title">
                <?php echo preinsc_e($s['codigo']); ?> &middot;
                <?php echo preinsc_e($s['representante']); ?>
            </h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <div class="row g-3">

            <!-- Datos declarados -->
            <div class="col-lg-5">
                <h6 class="border-bottom pb-1">Datos declarados</h6>
                <dl class="row small mb-3">
                    <dt class="col-6">Cuenta destino</dt>
                    <dd class="col-6"><?php echo preinsc_e($comp['banco_destino']); ?></dd>

                    <dt class="col-6">N. comprobante</dt>
                    <dd class="col-6"><?php echo preinsc_e($comp['numero_documento']); ?></dd>

                    <dt class="col-6">Fecha del pago</dt>
                    <dd class="col-6"><?php echo preinsc_e(preinsc_fecha_corta($comp['fecha_transferencia'])); ?></dd>

                    <dt class="col-6">Valor declarado</dt>
                    <dd class="col-6 <?php echo $diferencia ? 'text-danger fw-bold' : ''; ?>">
                        <?php echo preinsc_e(preinsc_moneda($comp['valor_declarado'])); ?>
                    </dd>

                    <dt class="col-6">Valor esperado</dt>
                    <dd class="col-6"><?php echo preinsc_e(preinsc_moneda($s['valor_total'])); ?></dd>

                    <dt class="col-6">Estudiantes</dt>
                    <dd class="col-6"><?php echo (int)$s['num_estudiantes']; ?></dd>
                </dl>

                <?php if ($diferencia): ?>
                    <div class="alert alert-danger small py-2">
                        El valor declarado no coincide con el total de la solicitud.
                    </div>
                <?php endif; ?>

                <div class="small text-muted mb-3">
                    Archivo original: <?php echo preinsc_e($comp['nombre_original']); ?><br>
                    Tipo: <?php echo preinsc_e($comp['mime_real']); ?> &middot;
                    <?php echo number_format($comp['tamano_bytes'] / 1024, 0); ?> KB<br>
                    Subido: <?php echo preinsc_e(preinsc_fecha_corta($comp['fecha_subida'])); ?>
                </div>

                <?php if (count($historial) > 1): ?>
                    <div class="alert alert-warning small py-2">
                        Esta solicitud tiene <?php echo count($historial); ?> comprobantes.
                        Los anteriores fueron reemplazados por el representante.
                    </div>
                <?php endif; ?>

                <a class="btn btn-sm btn-outline-secondary"
                   href="preinscripcion_descargar.php?id=<?php echo (int)$comp['id']; ?>&descargar=1">
                    Descargar archivo
                </a>
            </div>

            <!-- Visor del archivo -->
            <div class="col-lg-7">
                <h6 class="border-bottom pb-1">Comprobante</h6>
                <?php if ($comp['mime_real'] === 'application/pdf'): ?>
                    <iframe class="visor"
                            src="preinscripcion_descargar.php?id=<?php echo (int)$comp['id']; ?>"></iframe>
                <?php else: ?>
                    <a href="preinscripcion_descargar.php?id=<?php echo (int)$comp['id']; ?>" target="_blank">
                        <img src="preinscripcion_descargar.php?id=<?php echo (int)$comp['id']; ?>"
                             class="img-fluid border rounded" alt="Comprobante">
                    </a>
                    <div class="form-text">Haga clic en la imagen para verla a tamaño completo.</div>
                <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="modal-footer">
        <?php if ($comp['estado'] === 'pendiente'): ?>

            <form method="POST" class="w-100">
                <input type="hidden" name="comprobante_id" value="<?php echo (int)$comp['id']; ?>">
                <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

                <div class="mb-2">
                    <label class="form-label small mb-1">
                        Motivo del rechazo (obligatorio solo si rechaza)
                    </label>
                    <input type="text" class="form-control form-control-sm" name="motivo" maxlength="500"
                           placeholder="Ej: el valor depositado no corresponde, comprobante ilegible...">
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="submit" name="accion" value="rechazar" class="btn btn-danger"
                            onclick="return confirm('¿Rechazar este comprobante? El representante deberá subir otro.');">
                        ¿Rechazar
                    </button>
                    <button type="submit" name="accion" value="aprobar" class="btn btn-success"
                            onclick="return confirm('¿Confirma que el pago fue verificado en el estado de cuenta?');">
                        Aprobar pago
                    </button>
                </div>
            </form>

        <?php else: ?>
            <div class="w-100 small">
                <span class="badge bg-<?php echo ($comp['estado'] === 'aprobado') ? 'success' : 'danger'; ?>">
                    <?php echo preinsc_e(ucfirst($comp['estado'])); ?>
                </span>
                el <?php echo preinsc_e(preinsc_fecha_corta($comp['fecha_revision'])); ?>
                <?php if (!empty($comp['motivo_rechazo'])): ?>
                    <div class="text-danger mt-1">
                        Motivo: <?php echo preinsc_e($comp['motivo_rechazo']); ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>
  </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
