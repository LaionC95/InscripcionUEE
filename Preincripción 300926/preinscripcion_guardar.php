<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_guardar.php  -  Endpoint POST del asistente publico
 * =====================================================================
 *
 *  Responde SIEMPRE en JSON.
 *
 *  Este archivo es la unica fuente de verdad de la validacion.
 *  El JavaScript del formulario valida tambien, pero solo para mejorar
 *  la experiencia: aqui se vuelve a comprobar todo desde cero, porque
 *  nada de lo que llega del navegador es confiable.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

/* ---------------------------------------------------------------------
 *  Guardas generales
 * ------------------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    preinsc_json_error('Metodo no permitido.', array(), 405);
}

if (!PreinscripcionConfig::abierta()) {
    preinsc_json_error('El proceso de pre-inscripcion no se encuentra habilitado en este momento.', array(), 403);
}

if (!preinsc_limite_ok('guardar', 40, 60)) {
    preinsc_json_error('Demasiadas peticiones. Espere un momento e intente nuevamente.', array(), 429);
}

if (!preinsc_csrf_valido(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
    preinsc_json_error('Su sesion expiro. Recargue la pagina e intente de nuevo.', array(), 419);
}

// Trampa para robots: un campo oculto que una persona nunca rellena.
if (!empty($_POST['sitio_web'])) {
    preinsc_log('Honeypot activado desde ' . preinsc_ip());
    preinsc_json_error('No se pudo procesar el formulario.', array(), 400);
}

$paso = isset($_POST['paso']) ? (int)$_POST['paso'] : 0;
if ($paso < 1 || $paso > 5) {
    preinsc_json_error('Paso invalido.', array(), 400);
}


/* ---------------------------------------------------------------------
 *  Validadores
 * ------------------------------------------------------------------- */

/**
 * Valida los datos de una persona adulta.
 *
 * @param string      $prefijo      rep_ | mad_ | pad_
 * @param bool|string $obligatoria  true para el representante;
 *                                  'progenitor' para mama/papa: exige
 *                                  nombres, apellidos, cedula y telefono
 * @param array  $errores      se llena por referencia
 * @return array|null          datos limpios, o null si se omite
 */
function validar_persona($prefijo, $obligatoria, array &$errores)
{
    $nombres   = preinsc_limpiar(isset($_POST[$prefijo . 'nombres']) ? $_POST[$prefijo . 'nombres'] : '', 100);
    $apellidos = preinsc_limpiar(isset($_POST[$prefijo . 'apellidos']) ? $_POST[$prefijo . 'apellidos'] : '', 100);
    $fecha     = preinsc_limpiar(isset($_POST[$prefijo . 'fecha_nacimiento']) ? $_POST[$prefijo . 'fecha_nacimiento'] : '', 10);
    $cedula    = preinsc_solo_digitos(isset($_POST[$prefijo . 'cedula']) ? $_POST[$prefijo . 'cedula'] : '');
    $email     = preinsc_limpiar(isset($_POST[$prefijo . 'email']) ? $_POST[$prefijo . 'email'] : '', 120);
    $telefono  = preinsc_solo_digitos(isset($_POST[$prefijo . 'telefono']) ? $_POST[$prefijo . 'telefono'] : '');

    // Nivel de exigencia: el representante lo exige todo; mama y papa
    // (obligatorios desde v3) exigen identificacion y telefono.
    $exige_todo   = ($obligatoria === true);
    $exige_basico = ($obligatoria === true || $obligatoria === 'progenitor');

    // Si no es obligatoria y esta completamente vacia, se omite.
    if (!$obligatoria && $nombres === '' && $apellidos === '' && $cedula === ''
        && $email === '' && $telefono === '') {
        return null;
    }

    // --- Nombres y apellidos: siempre exigidos ---
    if ($nombres === '') {
        $errores[$prefijo . 'nombres'] = 'Ingrese los nombres.';
    } elseif (!preinsc_validar_nombre($nombres)) {
        $errores[$prefijo . 'nombres'] = 'Los nombres solo pueden contener letras y espacios.';
    }

    if ($apellidos === '') {
        $errores[$prefijo . 'apellidos'] = 'Ingrese los apellidos.';
    } elseif (!preinsc_validar_nombre($apellidos)) {
        $errores[$prefijo . 'apellidos'] = 'Los apellidos solo pueden contener letras y espacios.';
    }

    // --- Cedula ---
    if ($cedula === '') {
        if ($exige_basico) {
            $errores[$prefijo . 'cedula'] = 'Ingrese el numero de cedula.';
        }
    } elseif (!preinsc_validar_cedula($cedula)) {
        $errores[$prefijo . 'cedula'] = 'La cedula ingresada no es valida.';
    }

    // --- Fecha de nacimiento ---
    if ($fecha === '') {
        if ($exige_todo) {
            $errores[$prefijo . 'fecha_nacimiento'] = 'Ingrese la fecha de nacimiento.';
        }
        $fecha = null;
    } elseif (!preinsc_validar_fecha($fecha)) {
        $errores[$prefijo . 'fecha_nacimiento'] = 'Fecha invalida.';
        $fecha = null;
    } else {
        $edad = preinsc_edad($fecha);
        if ($edad === null) {
            $errores[$prefijo . 'fecha_nacimiento'] = 'La fecha no puede ser futura.';
            $fecha = null;
        } elseif ($edad < 18) {
            $errores[$prefijo . 'fecha_nacimiento'] = 'Debe ser mayor de edad.';
        } elseif ($edad > 100) {
            $errores[$prefijo . 'fecha_nacimiento'] = 'Verifique la fecha de nacimiento.';
        }
    }

    // --- Email ---
    if ($email === '') {
        if ($exige_todo) {
            $errores[$prefijo . 'email'] = 'Ingrese el correo electronico.';
        }
        $email = null;
    } elseif (!preinsc_validar_email($email)) {
        $errores[$prefijo . 'email'] = 'El correo electronico no es valido.';
    }

    // --- Telefono ---
    if ($telefono === '') {
        if ($exige_basico) {
            $errores[$prefijo . 'telefono'] = 'Ingrese el numero de telefono.';
        }
        $telefono = null;
    } elseif (!preinsc_validar_telefono($telefono)) {
        $errores[$prefijo . 'telefono'] = 'El telefono debe tener entre 7 y 15 digitos.';
    }

    return array(
        'nombres'          => $nombres,
        'apellidos'        => $apellidos,
        'fecha_nacimiento' => $fecha,
        'cedula'           => ($cedula === '') ? null : $cedula,
        'email'            => $email ? strtolower($email) : null,
        'telefono'         => $telefono,
        'parentesco'       => null,
    );
}


/**
 * Motivo por el que no se proporcionan los datos de mama o papa.
 * @return string|null  texto a guardar
 */
function validar_motivo_sin_datos($prefijo, array &$errores)
{
    $motivos = preinsc_motivos_sin_datos();
    $clave   = isset($_POST[$prefijo . 'motivo']) ? (string)$_POST[$prefijo . 'motivo'] : '';
    $detalle = preinsc_limpiar(isset($_POST[$prefijo . 'motivo_otro']) ? $_POST[$prefijo . 'motivo_otro'] : '', 200);

    if (!isset($motivos[$clave])) {
        $errores[$prefijo . 'motivo'] = 'Seleccione el motivo.';
        return null;
    }
    if ($clave === 'OTRA') {
        if ($detalle === '') {
            $errores[$prefijo . 'motivo_otro'] = 'Describa la situacion.';
            return null;
        }
        return 'Otra situación: ' . $detalle;
    }
    return $motivos[$clave];
}


/* ---------------------------------------------------------------------
 *  Recuperacion de la solicitud en curso
 * ------------------------------------------------------------------- */

$preinscripcion = new Preinscripcion();
$token     = preinsc_token_actual();
$solicitud = $token ? $preinscripcion->obtenerPorToken($token) : null;

// A partir del paso 2 tiene que existir una solicitud.
if ($paso > 1 && !$solicitud) {
    preinsc_json_error(
        'No encontramos su solicitud. Por favor inicie el proceso nuevamente.',
        array(), 404
    );
}

// Una vez registrada, el formulario publico ya no puede modificarla.
if ($solicitud && $solicitud['estado_general'] !== 'borrador') {
    preinsc_json_error(
        'Esta solicitud ya fue registrada y no admite cambios.',
        array(), 409
    );
}


/* =====================================================================
 *  PASO 1 - DATOS FAMILIARES
 * ===================================================================== */
if ($paso === 1) {

    $errores = array();

    /* ---- 1. Madre y padre: obligatorios salvo "No puedo proporcionar" ---- */
    $rep_legal = isset($_POST['rep_legal']) ? (string)$_POST['rep_legal'] : '';
    if (!in_array($rep_legal, array('MAMÁ', 'PAPÁ', 'OTRO'), true)) {
        $errores['rep_legal'] = 'Indique quien sera el representante legal.';
        $rep_legal = '';
    }

    $sin_datos = array('madre' => null, 'padre' => null);
    $madre = null;
    $padre = null;

    foreach (array('madre' => array('mad_', 'MAMÁ'), 'padre' => array('pad_', 'PAPÁ')) as $tipo => $def) {
        list($pref, $opcion_rep) = $def;
        $no_disponible = !empty($_POST[$pref . 'sin_datos']);

        if ($no_disponible && $rep_legal === $opcion_rep) {
            $errores['rep_legal'] = ($tipo === 'madre')
                ? 'No puede elegir a la mama como representante si no proporciona sus datos.'
                : 'No puede elegir al papa como representante si no proporciona sus datos.';
        }

        if ($no_disponible) {
            // No se inventan datos: solo se registra el motivo.
            $sin_datos[$tipo] = validar_motivo_sin_datos($pref, $errores);
        } else {
            // Si es el representante, se le exige todo (correo incluido).
            $nivel = ($rep_legal === $opcion_rep) ? true : 'progenitor';
            $persona = validar_persona($pref, $nivel, $errores);
            if ($tipo === 'madre') { $madre = $persona; } else { $padre = $persona; }
        }
    }

    /* ---- 2. Representante legal ---- */
    $representante = null;

    if ($rep_legal === 'OTRO') {
        $representante = validar_persona('rep_', true, $errores);

        $parentesco      = preinsc_limpiar(isset($_POST['rep_parentesco']) ? $_POST['rep_parentesco'] : '', 30);
        $parentesco_otro = preinsc_limpiar(isset($_POST['rep_parentesco_otro']) ? $_POST['rep_parentesco_otro'] : '', 50);
        $permitidos = preinsc_parentescos_representante();

        if (!in_array($parentesco, $permitidos, true) && $parentesco !== 'OTRO') {
            $errores['rep_parentesco'] = 'Seleccione el parentesco con el estudiante.';
        } elseif ($parentesco === 'OTRO') {
            // Se guarda el parentesco real, no la palabra OTRO.
            if ($parentesco_otro === '') {
                $errores['rep_parentesco_otro'] = 'Especifique el parentesco.';
            } elseif (!preinsc_validar_nombre($parentesco_otro)) {
                $errores['rep_parentesco_otro'] = 'Use solo letras y espacios.';
            } else {
                $representante['parentesco'] = preinsc_mayusculas($parentesco_otro);
            }
        } else {
            $representante['parentesco'] = $parentesco;
        }

    } elseif ($rep_legal === 'MAMÁ' && $madre) {
        // Se usan los datos ya registrados de la mama: no se piden dos veces.
        $representante = $madre;
        $representante['parentesco'] = 'MAMÁ';

    } elseif ($rep_legal === 'PAPÁ' && $padre) {
        $representante = $padre;
        $representante['parentesco'] = 'PAPÁ';
    }

    // Ninguna cedula puede repetirse entre personas distintas.
    $cedulas = array();
    $distintas = array('mad_' => $madre, 'pad_' => $padre);
    if ($rep_legal === 'OTRO') { $distintas['rep_'] = $representante; }
    foreach ($distintas as $pref => $persona) {
        if ($persona && !empty($persona['cedula'])) {
            if (in_array($persona['cedula'], $cedulas, true)) {
                $errores[$pref . 'cedula'] = 'Esta cedula ya fue ingresada para otra persona.';
            }
            $cedulas[] = $persona['cedula'];
        }
    }

    if (!empty($errores)) {
        preinsc_json_error('Revise los datos marcados.', $errores);
    }

    try {
        // Si aun no existe la solicitud, se crea ahora.
        if (!$solicitud) {
            $periodo_id = null;
            try {
                if (!class_exists('PeriodoLectivo')) {
                    require_once __DIR__ . '/clases.php';
                }
                $periodoLectivo = new PeriodoLectivo(preinsc_db());
                $activo = $periodoLectivo->obtenerPeriodoActivo();
                if ($activo && isset($activo['id'])) {
                    $periodo_id = (int)$activo['id'];
                }
            } catch (Exception $e) {
                // El periodo es informativo; su ausencia no debe impedir
                // que una familia se pre-inscriba.
                preinsc_log('No se pudo determinar el periodo activo: ' . $e->getMessage());
            }

            $solicitud = $preinscripcion->crearBorrador($periodo_id);
            preinsc_recordar_token($solicitud['token_acceso']);
        }

        $preinscripcion->guardarPersonas($solicitud['id'], array(
            'representante' => $representante,
            'madre'         => $madre,
            'padre'         => $padre,
        ), $sin_datos);

    } catch (Exception $e) {
        preinsc_log('paso 1: ' . $e->getMessage());
        preinsc_json_error('No se pudieron guardar los datos. Intente nuevamente.', array(), 500);
    }

    preinsc_json(array(
        'ok'             => true,
        'token'          => $solicitud['token_acceso'],
        'paso_siguiente' => 2,
    ));
}


/* =====================================================================
 *  PASO 2 - ESTUDIANTES
 * ===================================================================== */
if ($paso === 2) {

    $errores      = array();
    $advertencias = array();

    $minimo  = PreinscripcionConfig::minEstudiantes();
    $maximo  = PreinscripcionConfig::maxEstudiantes();
    $cursos  = PreinscripcionConfig::cursosHabilitados();
    $exentos = PreinscripcionConfig::cursosSinProcedencia();

    $cantidad = isset($_POST['cantidad']) ? (int)$_POST['cantidad'] : 0;
    if ($cantidad < $minimo || $cantidad > $maximo) {
        preinsc_json_error(
            'Seleccione entre ' . $minimo . ' y ' . $maximo . ' estudiantes.',
            array('cantidad' => 'Cantidad no valida.')
        );
    }

    $entrada = isset($_POST['est']) && is_array($_POST['est']) ? $_POST['est'] : array();
    $lista   = array();

    for ($i = 1; $i <= $cantidad; $i++) {

        $e = isset($entrada[$i]) && is_array($entrada[$i]) ? $entrada[$i] : array();

        $nombres    = preinsc_limpiar(isset($e['nombres']) ? $e['nombres'] : '', 100);
        $apellidos  = preinsc_limpiar(isset($e['apellidos']) ? $e['apellidos'] : '', 100);
        $fecha      = preinsc_limpiar(isset($e['fecha_nacimiento']) ? $e['fecha_nacimiento'] : '', 10);
        $escuela    = preinsc_limpiar(isset($e['escuela_procedencia']) ? $e['escuela_procedencia'] : '', 150);
        $curso      = preinsc_limpiar(isset($e['curso_ingreso']) ? $e['curso_ingreso'] : '', 30);
        $cedula_est = preinsc_solo_digitos(isset($e['cedula']) ? $e['cedula'] : '');
        $observacion = preinsc_limpiar_texto(isset($e['observacion']) ? $e['observacion'] : '', 500);

        if ($nombres === '') {
            $errores["est_{$i}_nombres"] = 'Ingrese los nombres.';
        } elseif (!preinsc_validar_nombre($nombres)) {
            $errores["est_{$i}_nombres"] = 'Los nombres solo pueden contener letras y espacios.';
        }

        if ($apellidos === '') {
            $errores["est_{$i}_apellidos"] = 'Ingrese los apellidos.';
        } elseif (!preinsc_validar_nombre($apellidos)) {
            $errores["est_{$i}_apellidos"] = 'Los apellidos solo pueden contener letras y espacios.';
        }

        if ($fecha === '') {
            $errores["est_{$i}_fecha_nacimiento"] = 'Ingrese la fecha de nacimiento.';
            $fecha = null;
        } elseif (!preinsc_validar_fecha($fecha)) {
            $errores["est_{$i}_fecha_nacimiento"] = 'Fecha invalida.';
            $fecha = null;
        } else {
            $edad = preinsc_edad($fecha);
            if ($edad === null) {
                $errores["est_{$i}_fecha_nacimiento"] = 'La fecha no puede ser futura.';
                $fecha = null;
            } elseif ($edad < 3 || $edad > 25) {
                // Advertencia, no bloqueo: existen casos de educacion
                // especial, repeticion o ingreso tardio.
                $advertencias["est_{$i}_fecha_nacimiento"] =
                    'La edad calculada es de ' . $edad . ' anos. Verifique que la fecha sea correcta.';
            }
        }

        if ($cedula_est !== '' && !preinsc_validar_cedula($cedula_est)) {
            $errores["est_{$i}_cedula"] = 'La cedula ingresada no es valida.';
        }

        // Lista blanca: el curso debe existir en el catalogo vigente.
        if ($curso === '') {
            $errores["est_{$i}_curso_ingreso"] = 'Seleccione el curso al que desea ingresar.';
        } elseif (!in_array(preinsc_mayusculas($curso), $cursos, true)) {
            $errores["est_{$i}_curso_ingreso"] = 'El curso seleccionado no esta disponible.';
        } elseif ($escuela === '' && preinsc_escuela_obligatoria($curso, $exentos)) {
            // Obligatoria desde 2DO EGB en adelante. Opcional en INICIAL y
            // PREPARATORIA (primero de EGB), donde el aspirante no viene
            // de ninguna institucion. Se valida aqui y no solo en el
            // navegador: el backend no confia en la validacion del cliente.
            $errores["est_{$i}_escuela_procedencia"] =
                'La escuela o colegio de procedencia es obligatorio para este curso.';
        }

        $lista[] = array(
            'nombres'             => $nombres,
            'apellidos'           => $apellidos,
            'cedula'              => ($cedula_est === '') ? null : $cedula_est,
            'fecha_nacimiento'    => $fecha,
            'escuela_procedencia' => ($escuela === '') ? null : $escuela,
            'curso_ingreso'       => preinsc_mayusculas($curso),
            'observacion'         => ($observacion === '') ? null : $observacion,
        );
    }

    if (!empty($errores)) {
        preinsc_json_error('Revise los datos marcados.', $errores);
    }

    try {
        $preinscripcion->guardarEstudiantes($solicitud['id'], $lista);
    } catch (Exception $e) {
        preinsc_log('paso 2: ' . $e->getMessage());
        preinsc_json_error('No se pudieron guardar los estudiantes. Intente nuevamente.', array(), 500);
    }

    preinsc_json(array(
        'ok'             => true,
        'token'          => $solicitud['token_acceso'],
        'paso_siguiente' => 3,
        'advertencias'   => $advertencias,
    ));
}


/* =====================================================================
 *  PASO 3 - CONFIRMACION DEL RESUMEN
 *  Aqui se asigna el codigo: el representante lo necesita como
 *  referencia antes de hacer la transferencia.
 * ===================================================================== */
if ($paso === 3) {

    $representante = $preinscripcion->obtenerRepresentante($solicitud['id']);
    $estudiantes   = $preinscripcion->obtenerEstudiantes($solicitud['id']);

    if (!$representante) {
        preinsc_json_error('Faltan los datos del representante.', array(), 409);
    }
    if (empty($estudiantes)) {
        preinsc_json_error('Debe registrar al menos un estudiante.', array(), 409);
    }

    try {
        $codigo = $preinscripcion->asignarCodigo($solicitud['id']);
        $preinscripcion->actualizarPaso($solicitud['id'], 4);
    } catch (Exception $e) {
        preinsc_log('paso 3: ' . $e->getMessage());
        preinsc_json_error('No se pudo generar el codigo de pre-inscripcion.', array(), 500);
    }

    preinsc_json(array(
        'ok'             => true,
        'token'          => $solicitud['token_acceso'],
        'codigo'         => $codigo,
        'paso_siguiente' => 4,
    ));
}


/* =====================================================================
 *  PASO 4 - METODO DE PAGO
 *
 *  Dos caminos distintos:
 *
 *  a) transferencia -> continua al paso 5 (comprobante + consentimiento)
 *
 *  b) ventanilla_institucion -> el pago se hara presencialmente, de modo
 *     que no hay comprobante ni reserva de visita que pedir. El proceso
 *     EN LINEA termina aqui, y por eso el consentimiento debe aceptarse
 *     en este mismo paso: no puede quedar una solicitud registrada sin
 *     la aceptacion.
 * ===================================================================== */
if ($paso === 4) {

    if (empty($solicitud['codigo'])) {
        preinsc_json_error('Debe confirmar primero el resumen de su solicitud.', array(), 409);
    }

    $metodo = isset($_POST['metodo_pago']) ? $_POST['metodo_pago'] : 'transferencia';
    if (!in_array($metodo, array('transferencia', 'ventanilla_institucion'), true)) {
        $metodo = 'transferencia';
    }

    /* ---------- b) Pago presencial: cierra el proceso en linea ---------- */
    if ($metodo === 'ventanilla_institucion') {

        if (empty($_POST['consentimiento'])) {
            preinsc_json_error(
                'Debe leer y aceptar el Consentimiento de Proteccion de Datos para continuar.',
                array('consentimiento' => 'Marque la casilla para continuar.')
            );
        }

        try {
            $preinscripcion->aceptarConsentimiento(
                $solicitud['id'],
                preinsc_version_consentimiento($solicitud['periodo_id'])
            );
            $preinscripcion->finalizarPresencial($solicitud['id']);
        } catch (RuntimeException $e) {
            preinsc_json_error($e->getMessage(), array(), 409);
        } catch (Exception $e) {
            preinsc_log('paso 4 presencial: ' . $e->getMessage());
            preinsc_json_error('No se pudo registrar su solicitud. Intente nuevamente.', array(), 500);
        }

        /* Correo especifico: nada de "suba su comprobante" ni
           "agende su visita". */
        require_once __DIR__ . '/preinscripcion_correo.php';
        $correo_ok = PreinscripcionCorreo::registroPresencial($solicitud['id']);

        preinsc_json(array(
            'ok'             => true,
            'token'          => $solicitud['token_acceso'],
            'codigo'         => $solicitud['codigo'],
            'presencial'     => true,
            'correo_enviado' => $correo_ok,
            'paso_siguiente' => 7,
            'redirigir'      => 'preinscripcion_estado.php?nueva=1',
        ));
    }

    /* ---------- a) Transferencia: sigue el flujo en linea ---------- */
    try {
        $stmt = preinsc_db()->prepare(
            'UPDATE preinscripciones SET metodo_pago = :metodo WHERE id = :id'
        );
        $stmt->execute(array(':metodo' => $metodo, ':id' => $solicitud['id']));

        $preinscripcion->actualizarPaso($solicitud['id'], 5);
    } catch (Exception $e) {
        preinsc_log('paso 4: ' . $e->getMessage());
        preinsc_json_error('No se pudo continuar. Intente nuevamente.', array(), 500);
    }

    preinsc_json(array(
        'ok'             => true,
        'token'          => $solicitud['token_acceso'],
        'paso_siguiente' => 5,
    ));
}


/* =====================================================================
 *  PASO 5 - ACEPTACION DEL CONSENTIMIENTO
 *
 *  El comprobante se sube por su propio endpoint
 *  (preinscripcion_comprobante.php). Aqui se registra la aceptacion
 *  virtual del consentimiento y se habilita el paso 6.
 * ===================================================================== */
if ($paso === 5) {

    if (empty($solicitud['codigo'])) {
        preinsc_json_error('Debe confirmar primero el resumen de su solicitud.', array(), 409);
    }

    $comprobante = $preinscripcion->obtenerComprobanteVigente($solicitud['id']);
    if (!$comprobante) {
        preinsc_json_error('Debe cargar primero el comprobante de pago.', array(), 409);
    }

    if (empty($_POST['consentimiento'])) {
        preinsc_json_error(
            'Debe leer y aceptar el Consentimiento de Proteccion de Datos para continuar.',
            array('consentimiento' => 'Marque la casilla para continuar.')
        );
    }

    try {
        $preinscripcion->aceptarConsentimiento(
            $solicitud['id'],
            preinsc_version_consentimiento($solicitud['periodo_id'])
        );
        $preinscripcion->actualizarPaso($solicitud['id'], 6);
    } catch (Exception $e) {
        preinsc_log('paso 5: ' . $e->getMessage());
        preinsc_json_error('No se pudo registrar la aceptacion. Intente nuevamente.', array(), 500);
    }

    preinsc_json(array(
        'ok'             => true,
        'token'          => $solicitud['token_acceso'],
        'paso_siguiente' => 6,
    ));
}


preinsc_json_error('Paso no reconocido.', array(), 400);
