<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion.php  -  Asistente publico de 7 pasos
 * =====================================================================
 *
 *  Pagina PUBLICA: no requiere usuario, contrasena ni sesion iniciada.
 *  No interfiere con login.php ni con ningun modulo interno.
 *
 *  Estado de implementacion:
 *    Pasos 1-5  implementados (Fases 4 y 5)
 *    Paso  6    agenda de visita  -> Fase 7
 *    Paso  7    confirmacion      -> Fase 7
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

$modulo_abierto = PreinscripcionConfig::abierta();

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

// Una solicitud ya registrada no vuelve al asistente: se consulta.
if ($solicitud && $solicitud['estado_general'] !== 'borrador') {
    header('Location: preinscripcion_estado.php?t=' . urlencode($solicitud['token_acceso']));
    exit();
}

if ($solicitud) {
    preinsc_recordar_token($solicitud['token_acceso']);
}

/* ---------------------------------------------------------------------
 *  Paso a mostrar. Nunca se permite saltar hacia adelante.
 * ------------------------------------------------------------------- */
$paso_maximo = $solicitud ? max(1, (int)$solicitud['paso_actual']) : 1;
$paso        = isset($_GET['paso']) ? (int)$_GET['paso'] : $paso_maximo;

if ($paso < 1)            { $paso = 1; }
if ($paso > $paso_maximo) { $paso = $paso_maximo; }
if (!$solicitud)          { $paso = 1; }

/* ---------------------------------------------------------------------
 *  Datos para pintar el formulario
 * ------------------------------------------------------------------- */
$personas    = $solicitud ? $preinscripcion->obtenerPersonas($solicitud['id']) : array();
$estudiantes = $solicitud ? $preinscripcion->obtenerEstudiantes($solicitud['id']) : array();
$comprobante = $solicitud ? $preinscripcion->obtenerComprobanteVigente($solicitud['id']) : null;
$visita      = $solicitud ? $preinscripcion->obtenerVisita($solicitud['id']) : null;

$cursos          = PreinscripcionConfig::cursosHabilitados();
$cuentas         = PreinscripcionConfig::cuentasBancarias();
$max_estudiantes = PreinscripcionConfig::maxEstudiantes();
$min_estudiantes = PreinscripcionConfig::minEstudiantes();
$valor_unitario  = $solicitud ? (float)$solicitud['valor_unitario'] : PreinscripcionConfig::valorUnitario();
$max_mb          = PreinscripcionConfig::entero('comprobante_max_mb', 5);
$cursos_sin_proc = PreinscripcionConfig::cursosSinProcedencia();

$titulos = array(
    1 => 'Datos familiares',
    2 => 'Estudiantes',
    3 => 'Resumen',
    4 => 'Pago',
    5 => 'Comprobante y documentacion',
    6 => 'Agenda de visita',
    7 => 'Confirmacion',
);

/** Valor previo de un campo de persona. */
function valor_persona($personas, $tipo, $campo)
{
    return isset($personas[$tipo][$campo]) ? $personas[$tipo][$campo] : '';
}

/** Etiqueta legible de un curso, con el mismo estilo del sistema actual. */
function etiqueta_curso($curso)
{
    return ucwords(strtolower($curso));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Pre-Inscripcion en Linea - Unidad Educativa Fiscomisional Ejemplo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-image: url('background.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            min-height: 100vh;
            padding-bottom: 3rem;
        }
        .panel {
            background-color: rgba(255, 255, 255, 0.96);
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.2);
            padding: 24px;
        }
        .logo { max-width: 110px; }

        /* Barra de progreso de 7 pasos */
        .pasos { display: flex; align-items: flex-start; gap: 4px; margin: 18px 0 6px; }
        .pasos .paso { flex: 1; text-align: center; position: relative; }
        .pasos .bolita {
            width: 30px; height: 30px; line-height: 30px; border-radius: 50%;
            background: #dee2e6; color: #6c757d; margin: 0 auto 4px;
            font-size: .85rem; font-weight: 600;
        }
        .pasos .paso.hecho   .bolita { background: #198754; color: #fff; }
        .pasos .paso.actual  .bolita { background: #0d6efd; color: #fff; }
        .pasos .rotulo { font-size: .72rem; color: #6c757d; line-height: 1.1; }
        .pasos .paso.actual .rotulo { color: #0d6efd; font-weight: 600; }
        @media (max-width: 576px) {
            .pasos .rotulo { display: none; }
            .pasos .bolita { width: 22px; height: 22px; line-height: 22px; font-size: .72rem; }
        }

        .obligatorio::after { content: " *"; color: #dc3545; font-weight: 700; }
        .opcional { color: #6c757d; font-weight: 400; font-size: .85rem; }
        .tarjeta-estudiante { border-left: 4px solid #0d6efd; }
        .cuenta { border-left: 4px solid #198754; }
        .honeypot { position: absolute; left: -9999px; opacity: 0; height: 0; }
        .valor-grande { font-size: 2rem; font-weight: 700; color: #0d6efd; }
    </style>
</head>
<body>
<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-lg-9">
      <div class="panel">

        <div class="text-center mb-2">
            <img src="logo.png" alt="Logo" class="logo mb-2">
            <h4 class="mb-0">Pre-Inscripcion en Linea</h4>
            <div class="text-muted small">Unidad Educativa Fiscomisional &laquo;Ejemplo&raquo;</div>
        </div>

<?php if (!$modulo_abierto): ?>

        <div class="alert alert-warning mt-4 mb-0">
            <h5 class="alert-heading">Proceso no disponible</h5>
            <p class="mb-0">
                En este momento el proceso de pre-inscripcion en linea no se encuentra habilitado.
                Comuniquese con la Secretaria de la institucion para mayor informacion.
            </p>
        </div>

<?php else: ?>

        <!-- ---------------- Barra de progreso ---------------- -->
        <div class="pasos">
            <?php foreach ($titulos as $n => $rotulo): ?>
                <div class="paso <?php echo ($n < $paso ? 'hecho' : ($n == $paso ? 'actual' : '')); ?>">
                    <div class="bolita"><?php echo $n; ?></div>
                    <div class="rotulo"><?php echo preinsc_e($rotulo); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="text-center text-muted small mb-4">
            Paso <?php echo $paso; ?> de 7 &middot; <?php echo preinsc_e($titulos[$paso]); ?>
            <?php if ($solicitud && !empty($solicitud['codigo'])): ?>
                <br><span class="badge bg-primary mt-1">Codigo: <?php echo preinsc_e($solicitud['codigo']); ?></span>
            <?php endif; ?>
        </p>

        <div id="alerta" class="alert d-none" role="alert"></div>

<?php /* ================================================================
        PASO 1 - DATOS FAMILIARES
   ================================================================ */ ?>
<?php if ($paso === 1): ?>

        <form id="form-paso" novalidate>
            <input type="hidden" name="paso" value="1">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
            <div class="honeypot"><input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></div>

            <div class="alert alert-info small">
                Los campos marcados con <strong class="text-danger">*</strong> son obligatorios.
                Los datos de mama y papa son obligatorios; si no puede proporcionar los de alguno,
                marque la casilla correspondiente e indique el motivo.
            </div>

            <?php
            /* ---- Estado previo, para volver a pintar el formulario ---- */
            $rep_guardado = valor_persona($personas, 'representante', 'parentesco');
            $rep_legal = '';
            if (in_array($rep_guardado, array('MAMÁ', 'MAMA'), true)) {
                $rep_legal = 'MAMÁ';
            } elseif (in_array($rep_guardado, array('PAPÁ', 'PAPA'), true)) {
                $rep_legal = 'PAPÁ';
            } elseif ($rep_guardado !== '') {
                $rep_legal = 'OTRO';
            }
            $lista_parentescos = preinsc_parentescos_representante();
            $parentesco_sel  = '';
            $parentesco_otro = '';
            if ($rep_legal === 'OTRO') {
                if (in_array($rep_guardado, $lista_parentescos, true)) {
                    $parentesco_sel = $rep_guardado;
                } else {
                    $parentesco_sel  = 'OTRO';
                    $parentesco_otro = $rep_guardado;
                }
            }
            // Si el representante es mama o papa, sus datos se leen del bloque
            // de mama o papa (el registro del representante es una copia).
            $motivos = preinsc_motivos_sin_datos();

            $bloques = array(
                'madre' => array('prefijo' => 'mad_', 'titulo' => 'Datos de la mamá', 'persona' => 'la mamá'),
                'padre' => array('prefijo' => 'pad_', 'titulo' => 'Datos del papá',   'persona' => 'el papá'),
            );
            foreach ($bloques as $tipo => $b):
                $pref     = $b['prefijo'];
                $sin      = $solicitud && !empty($solicitud[$tipo . '_sin_datos']);
                $motivo   = preinsc_descomponer_motivo($solicitud ? $solicitud[$tipo . '_sin_datos_motivo'] : '');
            ?>
            <h5 class="border-bottom pb-2"><?php echo preinsc_e($b['titulo']); ?></h5>

            <div class="form-check mb-2">
                <input class="form-check-input sin-datos" type="checkbox" value="1"
                       id="<?php echo $pref; ?>sin_datos" name="<?php echo $pref; ?>sin_datos"
                       data-campos="campos_<?php echo $tipo; ?>" data-motivo="motivo_<?php echo $tipo; ?>"
                       <?php echo $sin ? 'checked' : ''; ?>>
                <label class="form-check-label" for="<?php echo $pref; ?>sin_datos">
                    No puedo proporcionar los datos de esta persona / No aplica
                </label>
            </div>

            <div class="row g-3 mb-4 <?php echo $sin ? '' : 'd-none'; ?>" id="motivo_<?php echo $tipo; ?>">
                <div class="col-md-6">
                    <label class="form-label obligatorio">Motivo</label>
                    <select class="form-select selector-motivo" name="<?php echo $pref; ?>motivo"
                            data-otro="motivo_otro_<?php echo $tipo; ?>">
                        <option value="">Seleccione</option>
                        <?php foreach ($motivos as $clave => $texto): ?>
                            <option value="<?php echo preinsc_e($clave); ?>"
                                <?php echo ($motivo['clave'] === $clave) ? 'selected' : ''; ?>>
                                <?php echo preinsc_e($texto); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 <?php echo ($motivo['clave'] === 'OTRA') ? '' : 'd-none'; ?>"
                     id="motivo_otro_<?php echo $tipo; ?>">
                    <label class="form-label obligatorio">Describa la situacion</label>
                    <input type="text" class="form-control" name="<?php echo $pref; ?>motivo_otro" maxlength="200"
                           value="<?php echo preinsc_e($motivo['detalle']); ?>">
                </div>
            </div>

            <div class="row g-3 mb-4 <?php echo $sin ? 'd-none' : ''; ?>" id="campos_<?php echo $tipo; ?>">
                <div class="col-md-6">
                    <label class="form-label obligatorio">Nombres</label>
                    <input type="text" class="form-control" name="<?php echo $pref; ?>nombres" maxlength="100"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'nombres')); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label obligatorio">Apellidos</label>
                    <input type="text" class="form-control" name="<?php echo $pref; ?>apellidos" maxlength="100"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'apellidos')); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label obligatorio">Cedula</label>
                    <input type="text" class="form-control" name="<?php echo $pref; ?>cedula"
                           inputmode="numeric" maxlength="10" placeholder="Sin guiones"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'cedula')); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">
                        Fecha de nacimiento
                        <span class="opcional nota-rep">(obligatoria si es el representante legal)</span>
                    </label>
                    <input type="date" class="form-control" name="<?php echo $pref; ?>fecha_nacimiento"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'fecha_nacimiento')); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label obligatorio">Telefono</label>
                    <input type="tel" class="form-control" name="<?php echo $pref; ?>telefono"
                           inputmode="numeric" maxlength="15"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'telefono')); ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">
                        Correo electronico
                        <span class="opcional nota-rep">(obligatorio si es el representante legal)</span>
                    </label>
                    <input type="email" class="form-control" name="<?php echo $pref; ?>email" maxlength="120"
                           value="<?php echo preinsc_e(valor_persona($personas,$tipo,'email')); ?>">
                </div>
            </div>
            <?php endforeach; ?>

            <!-- ---------------- Representante legal ---------------- -->
            <h5 class="border-bottom pb-2">Representante legal</h5>
            <p class="text-muted small mb-2">
                Persona responsable del estudiante ante la institucion. Es quien recibira
                todas las comunicaciones del proceso.
            </p>

            <label class="form-label obligatorio">Quien sera el representante legal?</label>
            <div class="mb-3" id="grupo-rep-legal">
                <?php foreach (array('MAMÁ', 'PAPÁ', 'OTRO') as $opcion): ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input opcion-rep" type="radio" name="rep_legal"
                               id="rep_legal_<?php echo preinsc_e(strtolower(preinsc_substr($opcion, 3))); ?>"
                               value="<?php echo preinsc_e($opcion); ?>"
                               <?php echo ($rep_legal === $opcion) ? 'checked' : ''; ?>>
                        <label class="form-check-label"
                               for="rep_legal_<?php echo preinsc_e(strtolower(preinsc_substr($opcion, 3))); ?>">
                            <?php echo preinsc_e($opcion); ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="alert alert-light border small <?php echo in_array($rep_legal, array('MAMÁ', 'PAPÁ'), true) ? '' : 'd-none'; ?>"
                 id="aviso_rep_progenitor">
                Se utilizaran los datos registrados arriba. Verifique que la fecha de nacimiento y
                el correo electronico esten completos: son obligatorios para el representante legal.
            </div>

            <div class="<?php echo ($rep_legal === 'OTRO') ? '' : 'd-none'; ?>" id="bloque_rep_otro">
                <div class="alert alert-warning">
                    <strong>Importante:</strong> Para poder ser representante legal del estudiante,
                    esta persona debera presentar un poder notariado que la autorice para realizar
                    el proceso correspondiente.
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label obligatorio">Nombres</label>
                        <input type="text" class="form-control" name="rep_nombres" maxlength="100"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','nombres') : ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label obligatorio">Apellidos</label>
                        <input type="text" class="form-control" name="rep_apellidos" maxlength="100"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','apellidos') : ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label obligatorio">Cedula</label>
                        <input type="text" class="form-control" name="rep_cedula" inputmode="numeric"
                               maxlength="10" placeholder="Sin guiones"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','cedula') : ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label obligatorio">Fecha de nacimiento</label>
                        <input type="date" class="form-control" name="rep_fecha_nacimiento"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','fecha_nacimiento') : ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label obligatorio">Telefono</label>
                        <input type="tel" class="form-control" name="rep_telefono" inputmode="numeric" maxlength="15"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','telefono') : ''); ?>">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label obligatorio">Correo electronico</label>
                        <input type="email" class="form-control" name="rep_email" maxlength="120"
                               value="<?php echo preinsc_e($rep_legal === 'OTRO' ? valor_persona($personas,'representante','email') : ''); ?>">
                        <div class="form-text">A esta direccion enviaremos su codigo de pre-inscripcion.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label obligatorio">Parentesco con el estudiante</label>
                        <select class="form-select" name="rep_parentesco" id="rep_parentesco">
                            <option value="">Seleccione</option>
                            <?php foreach ($lista_parentescos as $opcion): ?>
                                <option value="<?php echo preinsc_e($opcion); ?>"
                                    <?php echo ($parentesco_sel === $opcion) ? 'selected' : ''; ?>>
                                    <?php echo preinsc_e($opcion); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="OTRO" <?php echo ($parentesco_sel === 'OTRO') ? 'selected' : ''; ?>>OTRO</option>
                        </select>
                    </div>
                    <div class="col-md-4 <?php echo ($parentesco_sel === 'OTRO') ? '' : 'd-none'; ?>"
                         id="bloque_parentesco_otro">
                        <label class="form-label obligatorio">Especifique el parentesco</label>
                        <input type="text" class="form-control" name="rep_parentesco_otro" maxlength="50"
                               placeholder="Padrino, madrina, primo..."
                               value="<?php echo preinsc_e($parentesco_otro); ?>">
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary px-4">Continuar</button>
            </div>
        </form>

<?php /* ================================================================
        PASO 2 - ESTUDIANTES
   ================================================================ */ ?>
<?php elseif ($paso === 2): ?>

        <form id="form-paso" novalidate>
            <input type="hidden" name="paso" value="2">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
            <div class="honeypot"><input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></div>

            <div class="mb-4">
                <label class="form-label obligatorio">
                    Cuantos estudiantes desea pre-inscribir?
                </label>
                <select class="form-select w-auto" id="cantidad" name="cantidad">
                    <?php
                    $seleccionados = count($estudiantes);
                    if ($seleccionados < $min_estudiantes) { $seleccionados = $min_estudiantes; }
                    for ($i = $min_estudiantes; $i <= $max_estudiantes; $i++): ?>
                        <option value="<?php echo $i; ?>" <?php echo ($i === $seleccionados) ? 'selected' : ''; ?>>
                            <?php echo $i; ?> estudiante<?php echo ($i > 1) ? 's' : ''; ?>
                        </option>
                    <?php endfor; ?>
                </select>
                <div class="form-text">
                    El costo es de <?php echo preinsc_e(preinsc_moneda($valor_unitario)); ?> por estudiante.
                    <span id="calculo-vivo" class="fw-bold"></span>
                </div>
            </div>

            <?php for ($i = 1; $i <= $max_estudiantes; $i++):
                $e = isset($estudiantes[$i - 1]) ? $estudiantes[$i - 1] : array();
                $visible = ($i <= $seleccionados);
            ?>
            <div class="card mb-3 tarjeta-estudiante bloque-estudiante <?php echo $visible ? '' : 'd-none'; ?>"
                 data-indice="<?php echo $i; ?>">
                <div class="card-body">
                    <h6 class="card-title text-primary">Estudiante <?php echo $i; ?></h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label obligatorio">Nombres</label>
                            <input type="text" class="form-control" name="est[<?php echo $i; ?>][nombres]" maxlength="100"
                                   value="<?php echo preinsc_e(isset($e['nombres']) ? $e['nombres'] : ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label obligatorio">Apellidos</label>
                            <input type="text" class="form-control" name="est[<?php echo $i; ?>][apellidos]" maxlength="100"
                                   value="<?php echo preinsc_e(isset($e['apellidos']) ? $e['apellidos'] : ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cedula <span class="opcional">(opcional)</span></label>
                            <input type="text" class="form-control" name="est[<?php echo $i; ?>][cedula]"
                                   inputmode="numeric" maxlength="10" placeholder="Sin guiones"
                                   value="<?php echo preinsc_e(isset($e['cedula']) ? $e['cedula'] : ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label obligatorio">Fecha de nacimiento</label>
                            <input type="date" class="form-control" name="est[<?php echo $i; ?>][fecha_nacimiento]"
                                   value="<?php echo preinsc_e(isset($e['fecha_nacimiento']) ? $e['fecha_nacimiento'] : ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label obligatorio">Curso al que desea ingresar</label>
                            <select class="form-select selector-curso" name="est[<?php echo $i; ?>][curso_ingreso]">
                                <option value="">Seleccione un curso</option>
                                <?php foreach ($cursos as $curso): ?>
                                    <option value="<?php echo preinsc_e($curso); ?>"
                                        <?php echo (isset($e['curso_ingreso']) && $e['curso_ingreso'] === $curso) ? 'selected' : ''; ?>>
                                        <?php echo preinsc_e(etiqueta_curso($curso)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <?php
                            // Obligatoria desde 2DO EGB. La clase se calcula en
                            // el servidor para que al volver atras el formulario
                            // ya muestre el estado correcto, y el JavaScript la
                            // actualiza al cambiar el curso.
                            $curso_actual = isset($e['curso_ingreso']) ? $e['curso_ingreso'] : '';
                            $obliga = preinsc_escuela_obligatoria($curso_actual, $cursos_sin_proc);
                            ?>
                            <label class="form-label etiqueta-escuela <?php echo $obliga ? 'obligatorio' : ''; ?>">
                                Escuela o colegio de procedencia
                                <span class="opcional <?php echo $obliga ? 'd-none' : ''; ?>">(opcional)</span>
                            </label>
                            <input type="text" class="form-control campo-escuela"
                                   name="est[<?php echo $i; ?>][escuela_procedencia]"
                                   maxlength="150"
                                   data-obligatorio="<?php echo $obliga ? '1' : '0'; ?>"
                                   placeholder="<?php echo $obliga
                                        ? 'Institucion de la que proviene el estudiante'
                                        : 'Dejar en blanco si es su primer ingreso al sistema educativo'; ?>"
                                   value="<?php echo preinsc_e(isset($e['escuela_procedencia']) ? $e['escuela_procedencia'] : ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Observacion <span class="opcional">(opcional)</span></label>
                            <textarea class="form-control" rows="2" maxlength="500"
                                      name="est[<?php echo $i; ?>][observacion]"><?php
                                echo preinsc_e(isset($e['observacion']) ? $e['observacion'] : ''); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <?php endfor; ?>

            <div class="d-flex justify-content-between">
                <a href="preinscripcion.php?paso=1" class="btn btn-outline-secondary">Atras</a>
                <button type="submit" class="btn btn-primary px-4">Continuar</button>
            </div>
        </form>

<?php /* ================================================================
        PASO 3 - RESUMEN
   ================================================================ */ ?>
<?php elseif ($paso === 3): ?>

        <p class="text-muted">
            Revise que toda la informacion sea correcta. Si algo esta mal, puede volver atras
            y corregirlo: no perdera nada de lo que ya escribio.
        </p>

        <h6 class="border-bottom pb-2">Representante legal</h6>
        <?php $r = isset($personas['representante']) ? $personas['representante'] : null; ?>
        <?php if ($r): ?>
        <dl class="row small">
            <dt class="col-sm-3">Nombre</dt>
            <dd class="col-sm-9"><?php echo preinsc_e($r['nombres'] . ' ' . $r['apellidos']); ?></dd>
            <dt class="col-sm-3">Parentesco</dt>
            <dd class="col-sm-9"><?php echo preinsc_e($r['parentesco']); ?></dd>
            <dt class="col-sm-3">Cedula</dt>
            <dd class="col-sm-9"><?php echo preinsc_e($r['cedula']); ?></dd>
            <dt class="col-sm-3">Correo</dt>
            <dd class="col-sm-9"><?php echo preinsc_e($r['email']); ?></dd>
            <dt class="col-sm-3">Telefono</dt>
            <dd class="col-sm-9"><?php echo preinsc_e($r['telefono']); ?></dd>
        </dl>
        <?php endif; ?>

        <?php foreach (array('madre' => 'Mamá', 'padre' => 'Papá') as $tipo => $rotulo): ?>
            <?php if (!isset($personas[$tipo]) && !empty($solicitud[$tipo . '_sin_datos'])): ?>
            <h6 class="border-bottom pb-2 mt-3"><?php echo $rotulo; ?></h6>
            <p class="small text-muted">
                Datos no proporcionados. Motivo:
                <?php echo preinsc_e($solicitud[$tipo . '_sin_datos_motivo']); ?>
            </p>
            <?php endif; ?>
            <?php if (isset($personas[$tipo])): $p = $personas[$tipo]; ?>
            <h6 class="border-bottom pb-2 mt-3"><?php echo $rotulo; ?></h6>
            <dl class="row small">
                <dt class="col-sm-3">Nombre</dt>
                <dd class="col-sm-9"><?php echo preinsc_e($p['nombres'] . ' ' . $p['apellidos']); ?></dd>
                <?php if (!empty($p['cedula'])): ?>
                    <dt class="col-sm-3">Cedula</dt>
                    <dd class="col-sm-9"><?php echo preinsc_e($p['cedula']); ?></dd>
                <?php endif; ?>
                <?php if (!empty($p['telefono'])): ?>
                    <dt class="col-sm-3">Telefono</dt>
                    <dd class="col-sm-9"><?php echo preinsc_e($p['telefono']); ?></dd>
                <?php endif; ?>
                <?php if (!empty($p['email'])): ?>
                    <dt class="col-sm-3">Correo</dt>
                    <dd class="col-sm-9"><?php echo preinsc_e($p['email']); ?></dd>
                <?php endif; ?>
            </dl>
            <?php endif; ?>
        <?php endforeach; ?>

        <h6 class="border-bottom pb-2 mt-3">Estudiantes</h6>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th><th>Nombre</th><th>Nacimiento</th>
                        <th>Procedencia</th><th>Curso</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($estudiantes as $n => $e): ?>
                    <tr>
                        <td><?php echo $n + 1; ?></td>
                        <td>
                            <?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?>
                            <?php if (!empty($e['cedula'])): ?>
                                <div class="text-muted small">C.I. <?php echo preinsc_e($e['cedula']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty($e['observacion'])): ?>
                                <div class="text-muted small"><?php echo preinsc_e($e['observacion']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo preinsc_e(preinsc_fecha_corta($e['fecha_nacimiento'])); ?></td>
                        <td><?php echo preinsc_e($e['escuela_procedencia'] ? $e['escuela_procedencia'] : '-'); ?></td>
                        <td><?php echo preinsc_e(etiqueta_curso($e['curso_ingreso'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card bg-light mt-3">
            <div class="card-body">
                <h6 class="card-title">Valor a pagar</h6>
                <div class="d-flex justify-content-between small">
                    <span>Estudiantes</span>
                    <span><?php echo (int)$solicitud['num_estudiantes']; ?></span>
                </div>
                <div class="d-flex justify-content-between small">
                    <span>Valor por estudiante</span>
                    <span><?php echo preinsc_e(preinsc_moneda($solicitud['valor_unitario'])); ?></span>
                </div>
                <hr class="my-2">
                <div class="d-flex justify-content-between">
                    <strong>Total</strong>
                    <strong><?php echo preinsc_e(preinsc_moneda($solicitud['valor_total'])); ?></strong>
                </div>
            </div>
        </div>

        <div class="alert alert-warning small mt-3 mb-4">
            Al continuar se generara su <strong>codigo de pre-inscripcion</strong>, que debera
            usar como referencia al realizar el pago.
        </div>

        <form id="form-paso">
            <input type="hidden" name="paso" value="3">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
            <div class="d-flex justify-content-between">
                <a href="preinscripcion.php?paso=2" class="btn btn-outline-secondary">Corregir</a>
                <button type="submit" class="btn btn-primary px-4">Confirmar y continuar</button>
            </div>
        </form>

<?php /* ================================================================
        PASO 4 - PAGO
   ================================================================ */ ?>
<?php elseif ($paso === 4): ?>

        <div class="text-center mb-4">
            <div class="text-muted small">Valor a pagar</div>
            <div class="valor-grande"><?php echo preinsc_e(preinsc_moneda($solicitud['valor_total'])); ?></div>
            <div class="text-muted small">
                <?php echo (int)$solicitud['num_estudiantes']; ?> estudiante(s)
                x <?php echo preinsc_e(preinsc_moneda($solicitud['valor_unitario'])); ?>
            </div>
        </div>

        <h6 class="border-bottom pb-2">Cuentas para el pago</h6>
        <p class="text-muted small">
            Realice una transferencia o deposito por el valor exacto a cualquiera de las
            siguientes cuentas. Guarde el comprobante: lo necesitara en el siguiente paso.
        </p>

        <?php foreach ($cuentas as $cuenta): ?>
        <div class="card mb-3 cuenta">
            <div class="card-body">
                <h6 class="card-title mb-2"><?php echo preinsc_e($cuenta['banco']); ?></h6>
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Tipo de cuenta</dt>
                    <dd class="col-sm-8"><?php echo preinsc_e($cuenta['tipo']); ?></dd>
                    <dt class="col-sm-4">Numero de cuenta</dt>
                    <dd class="col-sm-8">
                        <span class="fw-bold" id="cta<?php echo preinsc_e($cuenta['numero']); ?>">
                            <?php echo preinsc_e($cuenta['numero']); ?>
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-secondary ms-2 copiar"
                                data-valor="<?php echo preinsc_e($cuenta['numero']); ?>">Copiar</button>
                    </dd>
                    <dt class="col-sm-4">Titular</dt>
                    <dd class="col-sm-8"><?php echo preinsc_e($cuenta['titular']); ?></dd>
                    <dt class="col-sm-4">RUC</dt>
                    <dd class="col-sm-8"><?php echo preinsc_e($cuenta['ruc']); ?></dd>
                </dl>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="alert alert-info small">
            <strong>Importante:</strong> al realizar la transferencia indique como referencia
            su codigo <strong><?php echo preinsc_e($solicitud['codigo']); ?></strong>.
            Esto permite que Economato identifique su pago con mayor rapidez.
        </div>

        <form id="form-paso">
            <input type="hidden" name="paso" value="4">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

            <div class="mb-3">
                <label class="form-label obligatorio">Como realizara el pago?</label>
                <select class="form-select" id="metodo_pago" name="metodo_pago" style="max-width:420px">
                    <option value="transferencia"
                        <?php echo ($solicitud['metodo_pago'] !== 'ventanilla_institucion') ? 'selected' : ''; ?>>
                        Transferencia bancaria
                    </option>
                    <option value="ventanilla_institucion"
                        <?php echo ($solicitud['metodo_pago'] === 'ventanilla_institucion') ? 'selected' : ''; ?>>
                        Deposito en ventanilla de la institucion
                    </option>
                </select>
            </div>

            <!-- ---------- Camino presencial ---------- -->
            <div id="bloque-presencial" class="d-none">

                <div class="alert alert-warning">
                    <h6 class="alert-heading mb-1">Debe acercarse a la institucion</h6>
                    <p class="mb-0">
                        Debe acercarse a la institucion a realizar el respectivo proceso
                        de forma presencial. Al finalizar aqui, su pre-inscripcion queda
                        registrada y el pago se realiza en el Departamento de Economato.
                    </p>
                </div>

                <div class="alert alert-info small">
                    <strong>Con esta opcion no se le pedira comprobante ni horario de visita.</strong>
                    Economato validara su pago en ventanilla y Secretaria le asignara
                    la fecha y hora de su visita, que recibira por correo.
                </div>

                <h6 class="border-bottom pb-2 mt-4">Consentimiento de proteccion de datos</h6>
                <p class="text-muted small">
                    Antes de finalizar debe revisar y aceptar el consentimiento informado
                    para el tratamiento de datos personales, conforme a la Ley Organica de
                    Proteccion de Datos Personales.
                </p>

                <?php foreach ($estudiantes as $e): ?>
                    <div class="d-flex justify-content-between align-items-center border rounded p-2 mb-2">
                        <div class="small">
                            <strong><?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?></strong>
                            <div class="text-muted"><?php echo preinsc_e(etiqueta_curso($e['curso_ingreso'])); ?></div>
                        </div>
                        <a class="btn btn-sm btn-outline-primary"
                           href="preinscripcion_consentimiento.php?estudiante=<?php echo (int)$e['id']; ?>"
                           target="_blank" rel="noopener">Ver / Descargar Consentimiento</a>
                    </div>
                <?php endforeach; ?>

                <div class="form-check border rounded p-3 mt-3 bg-light">
                    <input class="form-check-input" type="checkbox" value="1"
                           name="consentimiento" id="consentimiento_p">
                    <label class="form-check-label" for="consentimiento_p">
                        <strong>He leido y acepto el Consentimiento de Proteccion de Datos.</strong>
                    </label>
                </div>
            </div>

            <div class="d-flex justify-content-between mt-4">
                <a href="preinscripcion.php?paso=3" class="btn btn-outline-secondary">Atras</a>
                <button type="submit" class="btn btn-primary px-4" id="btn-paso4">
                    Ya realice el pago, continuar
                </button>
            </div>
        </form>

<?php /* ================================================================
        PASO 5 - COMPROBANTE Y DOCUMENTACION
   ================================================================ */ ?>
<?php elseif ($paso === 5): ?>

        <h6 class="border-bottom pb-2">Comprobante de pago</h6>

        <?php if ($comprobante): ?>
        <div class="alert alert-success small">
            Ya cargo el archivo <strong><?php echo preinsc_e($comprobante['nombre_original']); ?></strong>
            el <?php echo preinsc_e(preinsc_fecha_corta($comprobante['fecha_subida'])); ?>.
            Si se equivoco, puede subir otro y reemplazarlo.
        </div>
        <?php endif; ?>

        <form id="form-comprobante" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
            <div class="honeypot"><input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label obligatorio">Cuenta a la que pago</label>
                    <select class="form-select" name="banco_destino">
                        <option value="">Seleccione</option>
                        <?php foreach ($cuentas as $cuenta): ?>
                            <option value="<?php echo preinsc_e($cuenta['banco']); ?>"
                                <?php echo ($comprobante && $comprobante['banco_destino'] === $cuenta['banco']) ? 'selected' : ''; ?>>
                                <?php echo preinsc_e($cuenta['banco'] . ' - ' . $cuenta['numero']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">
                        Numero de comprobante o transaccion <span class="opcional">(opcional)</span>
                    </label>
                    <input type="text" class="form-control" name="numero_documento" maxlength="50"
                           value="<?php echo preinsc_e($comprobante ? $comprobante['numero_documento'] : ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label obligatorio">Fecha del pago</label>
                    <input type="date" class="form-control" name="fecha_transferencia"
                           max="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo preinsc_e($comprobante ? $comprobante['fecha_transferencia'] : date('Y-m-d')); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label obligatorio">Valor depositado (USD)</label>
                    <input type="text" class="form-control" name="valor_declarado" inputmode="decimal"
                           value="<?php echo preinsc_e($comprobante ? $comprobante['valor_declarado'] : number_format((float)$solicitud['valor_total'], 2, '.', '')); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label obligatorio">Archivo del comprobante</label>
                    <input type="file" class="form-control" name="comprobante"
                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <div class="form-text">
                        Formatos aceptados: PDF, JPG o PNG. Tamano maximo:
                        <?php echo (int)$max_mb; ?> MB.
                        Puede tomar una fotografia del comprobante con su celular.
                    </div>
                </div>
            </div>

            <div class="d-grid d-md-flex justify-content-md-end mt-3">
                <button type="submit" class="btn btn-success px-4" id="btn-subir">
                    <?php echo $comprobante ? 'Reemplazar comprobante' : 'Subir comprobante'; ?>
                </button>
            </div>
        </form>

        <h6 class="border-bottom pb-2 mt-4">Consentimiento de proteccion de datos</h6>

        <div class="alert alert-secondary small">
            <p class="mb-0">
                De acuerdo con la Ley Organica de Proteccion de Datos Personales, antes de
                continuar debe revisar y aceptar el consentimiento informado para el
                tratamiento de datos personales correspondiente a cada estudiante.
                <strong>La aceptacion se registra aqui mismo; no necesita traerlo firmado.</strong>
            </p>
        </div>

        <?php foreach ($estudiantes as $n => $e): ?>
            <div class="d-flex justify-content-between align-items-center border rounded p-2 mb-2">
                <div class="small">
                    <strong><?php echo preinsc_e($e['nombres'] . ' ' . $e['apellidos']); ?></strong>
                    <div class="text-muted"><?php echo preinsc_e(etiqueta_curso($e['curso_ingreso'])); ?></div>
                </div>
                <a class="btn btn-sm btn-outline-primary"
                   href="preinscripcion_consentimiento.php?estudiante=<?php echo (int)$e['id']; ?>"
                   target="_blank" rel="noopener">Ver / Descargar Consentimiento</a>
            </div>
        <?php endforeach; ?>

        <?php if (!empty($solicitud['consentimiento_aceptado'])): ?>

            <div class="alert alert-success d-flex justify-content-between align-items-center">
                <div>
                    <strong>Consentimiento aceptado.</strong>
                    <div class="small">
                        <?php echo preinsc_e(preinsc_fecha_larga($solicitud['consentimiento_fecha'])); ?>
                        a las <?php echo preinsc_e(date('H:i', strtotime($solicitud['consentimiento_fecha']))); ?>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-between mt-4">
                <a href="preinscripcion.php?paso=4" class="btn btn-outline-secondary">Atras</a>
                <a href="preinscripcion.php?paso=6" class="btn btn-primary px-4">Continuar a la agenda</a>
            </div>

        <?php else: ?>

            <form id="form-paso">
                <input type="hidden" name="paso" value="5">
                <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">

                <div class="form-check border rounded p-3 bg-light">
                    <input class="form-check-input" type="checkbox" value="1"
                           name="consentimiento" id="consentimiento">
                    <label class="form-check-label" for="consentimiento">
                        <strong>He leido y acepto el Consentimiento de Proteccion de Datos.</strong>
                    </label>
                </div>

                <div class="d-flex justify-content-between mt-4">
                    <a href="preinscripcion.php?paso=4" class="btn btn-outline-secondary">Atras</a>
                    <button type="submit" class="btn btn-primary px-4"
                            <?php echo $comprobante ? '' : 'disabled'; ?>>
                        Aceptar y continuar a la agenda
                    </button>
                </div>
                <?php if (!$comprobante): ?>
                    <div class="form-text text-end">
                        Debe cargar el comprobante antes de continuar.
                    </div>
                <?php endif; ?>
            </form>

        <?php endif; ?>

<?php /* ================================================================
        PASO 6 - AGENDA DE VISITA
   ================================================================ */ ?>
<?php else: ?>

        <h6 class="border-bottom pb-2">Agende su visita a la institucion</h6>
        <p class="text-muted small">
            Seleccione el dia y la hora en que podra acercarse a la institucion.
        </p>

        <?php if (!$comprobante): ?>
            <div class="alert alert-warning">
                Debe cargar primero su comprobante de pago.
                <a href="preinscripcion.php?paso=5" class="alert-link">Volver al paso anterior</a>.
            </div>
        <?php else: ?>

        <div id="cargando-horarios" class="text-center py-4 text-muted">
            Consultando horarios disponibles...
        </div>

        <div id="sin-horarios" class="alert alert-warning d-none">
            <strong>No hay horarios disponibles en este momento.</strong>
            <p class="mb-0 small mt-2">
                La institucion aun no ha publicado franjas de atencion, o todas se encuentran
                ocupadas. Su solicitud ya quedo guardada con el codigo
                <strong><?php echo preinsc_e($solicitud['codigo']); ?></strong>.
                Vuelva a intentarlo mas tarde o comuniquese con Secretaria.
            </p>
        </div>

        <div id="lista-horarios" class="d-none"></div>

        <form id="form-reserva" class="d-none">
            <input type="hidden" name="csrf" value="<?php echo preinsc_e(preinsc_csrf_token()); ?>">
            <input type="hidden" name="horario_id" id="horario_id" value="">

            <div class="alert alert-primary d-flex justify-content-between align-items-center mt-3">
                <div>
                    <div class="small">Horario seleccionado</div>
                    <strong id="horario-elegido">-</strong>
                </div>
                <button type="submit" class="btn btn-success" id="btn-reservar">
                    Confirmar visita y finalizar
                </button>
            </div>

            <div class="alert alert-warning">
                <h6 class="alert-heading mb-1">&#128337; IMPORTANTE</h6>
                <p class="mb-0">
                    <?php echo preinsc_e(preinsc_aviso_llegada()); ?>
                </p>
            </div>
        </form>

        <?php endif; ?>

        <div class="mt-3">
            <a href="preinscripcion.php?paso=5" class="btn btn-outline-secondary">Atras</a>
        </div>

<?php endif; ?>

<?php endif; /* modulo abierto */ ?>

      </div>

      <p class="text-center text-white small mt-3 mb-0" style="text-shadow: 0 1px 3px rgba(0,0,0,.8);">
          Sus datos se guardan automaticamente. Puede cerrar esta pagina y continuar mas tarde
          desde el mismo navegador.
      </p>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    'use strict';

    var alerta = document.getElementById('alerta');

    function mostrarAlerta(tipo, mensaje) {
        if (!alerta) { return; }
        alerta.className = 'alert alert-' + tipo;
        alerta.innerHTML = mensaje;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function ocultarAlerta() {
        if (alerta) { alerta.className = 'alert d-none'; }
    }

    function limpiarErrores(formulario) {
        formulario.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
        });
        formulario.querySelectorAll('.invalid-feedback.js').forEach(function (el) {
            el.remove();
        });
    }

    /* Coloca el mensaje justo debajo del campo que corresponde. */
    function pintarErrores(formulario, errores) {
        var primero = null;
        Object.keys(errores).forEach(function (clave) {
            var campo = formulario.querySelector('[name="' + clave + '"]');

            // Los errores de estudiantes llegan como est_2_nombres
            if (!campo) {
                var m = clave.match(/^est_(\d+)_(.+)$/);
                if (m) {
                    campo = formulario.querySelector('[name="est[' + m[1] + '][' + m[2] + ']"]');
                }
            }
            if (!campo) { return; }

            campo.classList.add('is-invalid');
            var aviso = document.createElement('div');
            aviso.className = 'invalid-feedback js d-block';
            aviso.textContent = errores[clave];
            // Un grupo de opciones muestra el aviso debajo de todas ellas.
            var destino = (campo.type === 'radio' && campo.closest('div[id]'))
                ? campo.closest('div[id]') : campo.parentNode;
            destino.appendChild(aviso);

            if (!primero) { primero = campo; }
        });

        if (primero) {
            primero.scrollIntoView({ behavior: 'smooth', block: 'center' });
            primero.focus({ preventScroll: true });
        }
    }

    /* ------- Bloques que se muestran u ocultan en el paso 1 -------
       Un bloque oculto deshabilita sus campos: el navegador no los
       envia y el servidor no los valida. */
    var mostrarBloque = function (bloque, visible) {
        if (!bloque) { return; }
        bloque.classList.toggle('d-none', !visible);
        bloque.querySelectorAll('input, select, textarea').forEach(function (campo) {
            campo.disabled = !visible;
        });
    };

    /* ---- Mama / papa: "No puedo proporcionar los datos" ---- */
    document.querySelectorAll('.sin-datos').forEach(function (casilla) {
        var refrescarSinDatos = function () {
            mostrarBloque(document.getElementById(casilla.dataset.campos), !casilla.checked);
            mostrarBloque(document.getElementById(casilla.dataset.motivo), casilla.checked);
            if (casilla.checked) {
                var selector = document.querySelector('#' + casilla.dataset.motivo + ' .selector-motivo');
                if (selector) { selector.dispatchEvent(new Event('change')); }
            }
        };
        casilla.addEventListener('change', refrescarSinDatos);
        refrescarSinDatos();
    });

    document.querySelectorAll('.selector-motivo').forEach(function (selector) {
        var refrescarMotivo = function () {
            var otro = document.getElementById(selector.dataset.otro);
            var visible = !selector.disabled && selector.value === 'OTRA';
            mostrarBloque(otro, visible);
        };
        selector.addEventListener('change', refrescarMotivo);
        refrescarMotivo();
    });

    /* ---- Representante legal: MAMA / PAPA / OTRO ---- */
    var opcionesRep = document.querySelectorAll('.opcion-rep');
    if (opcionesRep.length) {
        var refrescarRep = function () {
            var elegido = document.querySelector('.opcion-rep:checked');
            var valor = elegido ? elegido.value : '';
            mostrarBloque(document.getElementById('bloque_rep_otro'), valor === 'OTRO');
            document.getElementById('aviso_rep_progenitor')
                .classList.toggle('d-none', !(valor === 'MAMÁ' || valor === 'PAPÁ'));
            if (valor === 'OTRO' && selectorParentescoRep) {
                selectorParentescoRep.dispatchEvent(new Event('change'));
            }
        };
        opcionesRep.forEach(function (op) { op.addEventListener('change', refrescarRep); });
        var selectorParentescoRep = document.getElementById('rep_parentesco');
        refrescarRep();
    }

    /* ---------------- Parentesco: campo condicional ---------------- */
    var selectorParentesco = document.getElementById('rep_parentesco');
    if (selectorParentesco) {
        var bloqueOtro = document.getElementById('bloque_parentesco_otro');
        selectorParentesco.addEventListener('change', function () {
            var esOtro = (this.value === 'OTRO' && !this.disabled);
            bloqueOtro.classList.toggle('d-none', !esOtro);
            var campo = bloqueOtro.querySelector('input');
            if (campo) { campo.disabled = !esOtro; }
        });
        selectorParentesco.dispatchEvent(new Event('change'));
    }

    /* ---------------- Cantidad de estudiantes ---------------- */
    var cantidad = document.getElementById('cantidad');
    if (cantidad) {
        var valorUnitario = <?php echo json_encode((float)$valor_unitario); ?>;

        var refrescar = function () {
            var n = parseInt(cantidad.value, 10) || 1;

            document.querySelectorAll('.bloque-estudiante').forEach(function (bloque) {
                var visible = parseInt(bloque.dataset.indice, 10) <= n;
                bloque.classList.toggle('d-none', !visible);
                // Los campos ocultos se deshabilitan para que el navegador
                // no los valide ni los envie.
                bloque.querySelectorAll('input, select, textarea').forEach(function (campo) {
                    campo.disabled = !visible;
                });
            });

            var calculo = document.getElementById('calculo-vivo');
            if (calculo) {
                calculo.textContent = ' Total: $' + (n * valorUnitario).toFixed(2);
            }
        };

        cantidad.addEventListener('change', refrescar);
        refrescar();
    }

    /* ------- Escuela de procedencia: obligatoria segun el curso -------
       La misma regla se vuelve a validar en el servidor; esto solo
       mejora la experiencia. Ver preinscripcion_guardar.php, paso 2. */
    var cursosSinProcedencia = <?php echo json_encode(array_values($cursos_sin_proc)); ?>;

    var refrescarEscuela = function (tarjeta) {
        var selector = tarjeta.querySelector('.selector-curso');
        var campo    = tarjeta.querySelector('.campo-escuela');
        var etiqueta = tarjeta.querySelector('.etiqueta-escuela');
        if (!selector || !campo || !etiqueta) { return; }

        var curso = (selector.value || '').toUpperCase();
        var exento = (curso === '') || (cursosSinProcedencia.indexOf(curso) !== -1);
        var obliga = !exento;

        campo.dataset.obligatorio = obliga ? '1' : '0';
        etiqueta.classList.toggle('obligatorio', obliga);

        var opcional = etiqueta.querySelector('.opcional');
        if (opcional) { opcional.classList.toggle('d-none', obliga); }

        campo.placeholder = obliga
            ? 'Institucion de la que proviene el estudiante'
            : 'Dejar en blanco si es su primer ingreso al sistema educativo';

        if (!obliga) {
            campo.classList.remove('is-invalid');
            var aviso = campo.parentNode.querySelector('.invalid-feedback.js');
            if (aviso) { aviso.remove(); }
        }
    };

    document.querySelectorAll('.bloque-estudiante').forEach(function (tarjeta) {
        var selector = tarjeta.querySelector('.selector-curso');
        if (!selector) { return; }
        selector.addEventListener('change', function () { refrescarEscuela(tarjeta); });
        refrescarEscuela(tarjeta);
    });

    /* ------- Metodo de pago: camino presencial (paso 4) ------- */
    var metodoPago = document.getElementById('metodo_pago');
    if (metodoPago) {
        var bloquePresencial = document.getElementById('bloque-presencial');
        var botonPaso4 = document.getElementById('btn-paso4');

        var refrescarMetodo = function () {
            var presencial = (metodoPago.value === 'ventanilla_institucion');
            bloquePresencial.classList.toggle('d-none', !presencial);
            botonPaso4.textContent = presencial
                ? 'Finalizar pre-inscripcion'
                : 'Ya realice el pago, continuar';
            botonPaso4.classList.toggle('btn-success', presencial);
            botonPaso4.classList.toggle('btn-primary', !presencial);
        };

        metodoPago.addEventListener('change', refrescarMetodo);
        refrescarMetodo();
    }

    /* ---------------- Copiar numero de cuenta ---------------- */
    document.querySelectorAll('.copiar').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var valor = this.dataset.valor;
            var original = this.textContent;
            var self = this;

            var exito = function () {
                self.textContent = 'Copiado';
                setTimeout(function () { self.textContent = original; }, 1500);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(valor).then(exito);
            } else {
                var temporal = document.createElement('textarea');
                temporal.value = valor;
                temporal.style.position = 'fixed';
                temporal.style.left = '-9999px';
                document.body.appendChild(temporal);
                temporal.select();
                try { document.execCommand('copy'); exito(); } catch (e) { /* sin portapapeles */ }
                document.body.removeChild(temporal);
            }
        });
    });

    /* ---------------- Envio de los pasos 1 a 4 ---------------- */
    var formulario = document.getElementById('form-paso');
    if (formulario) {
        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();
            ocultarAlerta();
            limpiarErrores(formulario);

            var boton = formulario.querySelector('button[type="submit"]');
            var textoOriginal = boton ? boton.innerHTML : '';
            if (boton) {
                boton.disabled = true;
                boton.innerHTML = 'Guardando...';
            }

            // Comprobacion local de la escuela de procedencia, para no
            // gastar un viaje al servidor con un error evitable.
            var faltaEscuela = null;
            formulario.querySelectorAll('.bloque-estudiante:not(.d-none)').forEach(function (t) {
                var campo = t.querySelector('.campo-escuela');
                if (campo && campo.dataset.obligatorio === '1' && campo.value.trim() === '') {
                    if (!faltaEscuela) { faltaEscuela = campo; }
                }
            });
            if (faltaEscuela) {
                mostrarAlerta('danger', 'Revise los datos marcados.');
                faltaEscuela.classList.add('is-invalid');
                var av = document.createElement('div');
                av.className = 'invalid-feedback js d-block';
                av.textContent = 'La escuela o colegio de procedencia es obligatorio para este curso.';
                faltaEscuela.parentNode.appendChild(av);
                faltaEscuela.scrollIntoView({ behavior: 'smooth', block: 'center' });
                faltaEscuela.focus({ preventScroll: true });
                if (boton) { boton.disabled = false; boton.innerHTML = textoOriginal; }
                return;
            }

            fetch('preinscripcion_guardar.php', {
                method: 'POST',
                body: new FormData(formulario),
                credentials: 'same-origin'
            })
            .then(function (respuesta) { return respuesta.json(); })
            .then(function (datos) {
                if (datos.ok) {
                    if (datos.redirigir) {
                        window.location.href = datos.redirigir;
                        return;
                    }
                    if (datos.advertencias && Object.keys(datos.advertencias).length) {
                        // Se avisa, pero no se detiene el proceso.
                        console.warn(datos.advertencias);
                    }
                    window.location.href = 'preinscripcion.php?paso=' + datos.paso_siguiente;
                    return;
                }
                mostrarAlerta('danger', datos.mensaje || 'No se pudo guardar la informacion.');
                if (datos.errores) { pintarErrores(formulario, datos.errores); }
                if (boton) { boton.disabled = false; boton.innerHTML = textoOriginal; }
            })
            .catch(function () {
                mostrarAlerta('danger',
                    'No pudimos conectar con el servidor. Revise su conexion a internet e intente de nuevo.');
                if (boton) { boton.disabled = false; boton.innerHTML = textoOriginal; }
            });
        });
    }

    /* ---------------- Agenda de visita (paso 6) ---------------- */
    var listaHorarios = document.getElementById('lista-horarios');
    if (listaHorarios) {

        var cargando   = document.getElementById('cargando-horarios');
        var sinCupos   = document.getElementById('sin-horarios');
        var formReserva = document.getElementById('form-reserva');

        var escapar = function (texto) {
            var div = document.createElement('div');
            div.textContent = texto === null ? '' : texto;
            return div.innerHTML;
        };

        var cargarHorarios = function () {
            cargando.classList.remove('d-none');
            listaHorarios.classList.add('d-none');
            sinCupos.classList.add('d-none');

            fetch('preinscripcion_horarios_libres.php', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (datos) {
                    cargando.classList.add('d-none');

                    if (!datos.ok || !datos.dias || datos.dias.length === 0) {
                        sinCupos.classList.remove('d-none');
                        return;
                    }

                    var html = '';
                    datos.dias.forEach(function (dia) {
                        html += '<div class="card mb-2"><div class="card-body py-2">';
                        html += '<div class="fw-bold text-primary mb-2">' + escapar(dia.fecha_legible) + '</div>';
                        html += '<div class="d-flex flex-wrap gap-2">';

                        dia.franjas.forEach(function (franja) {
                            var rotulo = franja.hora + ' - ' + franja.hora_fin;
                            html += '<button type="button" class="btn btn-sm btn-outline-primary franja"'
                                  + ' data-id="' + franja.id + '"'
                                  + ' data-rotulo="' + escapar(dia.fecha_legible + ', ' + rotulo) + '">'
                                  + escapar(rotulo)
                                  + ' <span class="badge bg-light text-dark ms-1">'
                                  + franja.cupos_libres + '</span>'
                                  + '</button>';
                        });

                        html += '</div></div></div>';
                    });

                    listaHorarios.innerHTML = html;
                    listaHorarios.classList.remove('d-none');

                    listaHorarios.querySelectorAll('.franja').forEach(function (boton) {
                        boton.addEventListener('click', function () {
                            listaHorarios.querySelectorAll('.franja').forEach(function (b) {
                                b.classList.remove('btn-primary');
                                b.classList.add('btn-outline-primary');
                            });
                            this.classList.remove('btn-outline-primary');
                            this.classList.add('btn-primary');

                            document.getElementById('horario_id').value = this.dataset.id;
                            document.getElementById('horario-elegido').textContent = this.dataset.rotulo;
                            formReserva.classList.remove('d-none');
                            formReserva.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        });
                    });
                })
                .catch(function () {
                    cargando.classList.add('d-none');
                    mostrarAlerta('danger', 'No pudimos consultar los horarios. Revise su conexion.');
                });
        };

        cargarHorarios();

        formReserva.addEventListener('submit', function (evento) {
            evento.preventDefault();
            ocultarAlerta();

            var boton = document.getElementById('btn-reservar');
            var textoOriginal = boton.innerHTML;
            boton.disabled = true;
            boton.innerHTML = 'Confirmando...';

            fetch('preinscripcion_reservar.php', {
                method: 'POST',
                body: new FormData(formReserva),
                credentials: 'same-origin'
            })
            .then(function (r) { return r.json(); })
            .then(function (datos) {
                if (datos.ok) {
                    window.location.href = 'preinscripcion_estado.php?nueva=1';
                    return;
                }

                mostrarAlerta('warning', datos.mensaje || 'No se pudo reservar el horario.');
                boton.disabled = false;
                boton.innerHTML = textoOriginal;

                // Si el cupo se agoto mientras elegia, se recarga la lista
                // para que vea la disponibilidad real.
                if (datos.motivo === 'sin_cupo') {
                    formReserva.classList.add('d-none');
                    document.getElementById('horario_id').value = '';
                    cargarHorarios();
                }
            })
            .catch(function () {
                mostrarAlerta('danger', 'No pudimos completar la reserva. Intente de nuevo.');
                boton.disabled = false;
                boton.innerHTML = textoOriginal;
            });
        });
    }

    /* ---------------- Subida del comprobante ---------------- */
    var formComprobante = document.getElementById('form-comprobante');
    if (formComprobante) {
        formComprobante.addEventListener('submit', function (evento) {
            evento.preventDefault();
            ocultarAlerta();
            limpiarErrores(formComprobante);

            var boton = document.getElementById('btn-subir');
            var textoOriginal = boton.innerHTML;
            boton.disabled = true;
            boton.innerHTML = 'Subiendo...';

            fetch('preinscripcion_comprobante.php', {
                method: 'POST',
                body: new FormData(formComprobante),
                credentials: 'same-origin'
            })
            .then(function (respuesta) { return respuesta.json(); })
            .then(function (datos) {
                if (datos.ok) {
                    var mensaje = 'Comprobante cargado correctamente.';
                    if (datos.aviso) { mensaje += ' ' + datos.aviso; }
                    mostrarAlerta('success', mensaje);
                    setTimeout(function () { window.location.reload(); }, 1800);
                    return;
                }
                mostrarAlerta('danger', datos.mensaje || 'No se pudo subir el comprobante.');
                if (datos.errores) { pintarErrores(formComprobante, datos.errores); }
                boton.disabled = false;
                boton.innerHTML = textoOriginal;
            })
            .catch(function () {
                mostrarAlerta('danger',
                    'No pudimos subir el archivo. Verifique su conexion e intente de nuevo.');
                boton.disabled = false;
                boton.innerHTML = textoOriginal;
            });
        });
    }
})();
</script>
</body>
</html>
