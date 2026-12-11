<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_consentimiento.php  -  FASE 6
 *  Consentimiento informado LOPDP - un PDF por estudiante
 * =====================================================================
 *
 *  ESTRATEGIA: SUPERPOSICION SOBRE EL DOCUMENTO ORIGINAL
 *  -----------------------------------------------------
 *  El texto legal NO se reconstruye. FPDI importa las paginas del PDF
 *  oficial tal cual (plantillas/consentimiento_lopdp.pdf) y sobre ellas
 *  solo se escriben los datos variables.
 *
 *  Consecuencia deliberada: este archivo no tiene forma de alterar una
 *  sola palabra del contenido legal, porque nunca accede al texto.
 *
 *  La linea de firma se deja intacta y en blanco: se firma a mano.
 *
 *  COORDENADAS
 *  -----------
 *  Viven en preinscripcion_config.consentimiento_coordenadas (JSON), no
 *  en el codigo. Si la institucion actualiza la plantilla y algo se
 *  desalinea, se recalibra desde la base de datos.
 *  Modo de calibracion (solo perfiles internos):
 *      preinscripcion_consentimiento.php?estudiante=N&calibrar=1
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';

preinsc_sesion();

if (!preinsc_limite_ok('consentimiento', 40, 300)) {
    header('HTTP/1.1 429 Too Many Requests');
    exit('Demasiadas solicitudes. Espere un momento.');
}

/* ---------------------------------------------------------------------
 *  Identificacion del estudiante y control de acceso
 *
 *  Publico  -> por token de su propia solicitud
 *  Interno  -> secretaria y dece, para reimprimir un documento
 * ------------------------------------------------------------------- */
$estudiante_id = isset($_GET['estudiante']) ? (int)$_GET['estudiante'] : 0;
if ($estudiante_id <= 0) {
    header('HTTP/1.1 400 Bad Request');
    exit('Solicitud inválida.');
}

$conn = preinsc_db();
$stmt = $conn->prepare(
    'SELECT e.*, p.id AS pid, p.codigo, p.token_acceso, p.periodo_id
       FROM preinscripcion_estudiantes e
       JOIN preinscripciones p ON p.id = e.preinscripcion_id
      WHERE e.id = :id'
);
$stmt->execute(array(':id' => $estudiante_id));
$estudiante = $stmt->fetch();

if (!$estudiante) {
    header('HTTP/1.1 404 Not Found');
    exit('Documento no encontrado.');
}

$usuario  = preinsc_usuario_actual();
$interno  = in_array($usuario['tipo'], array('secretaria', 'dece'), true) && !empty($usuario['id']);
$token    = preinsc_token_actual();
$publico  = ($token !== null && hash_equals($estudiante['token_acceso'], $token));

if (!$interno && !$publico) {
    header('HTTP/1.1 403 Forbidden');
    exit('No tiene autorizacion para descargar este documento.');
}

/* ---------------------------------------------------------------------
 *  Datos que se van a escribir
 * ------------------------------------------------------------------- */
$preinscripcion = new Preinscripcion();
$representante  = $preinscripcion->obtenerRepresentante($estudiante['pid']);

if (!$representante) {
    header('HTTP/1.1 409 Conflict');
    exit('La solicitud no tiene representante registrado.');
}

/**
 * Presenta el curso con el mismo estilo que usa el sistema en pantalla:
 * "4to EGB", "1ero BGU", "Preparatoria". Los niveles van en mayusculas.
 */
function preinsc_curso_documento($curso)
{
    $texto = ucwords(strtolower(trim((string)$curso)));
    return preg_replace_callback(
        '/\b(egb|bgu)\b/i',
        function ($m) { return strtoupper($m[1]); },
        $texto
    );
}

$valores = array(
    'nombre_representante' => trim($representante['nombres'] . ' ' . $representante['apellidos']),
    'cedula_representante' => (string)$representante['cedula'],
    'email_representante'  => (string)$representante['email'],
    'nombre_estudiante'    => trim($estudiante['nombres'] . ' ' . $estudiante['apellidos']),
    'curso_estudiante'     => preinsc_curso_documento($estudiante['curso_ingreso']),
    'fecha'                => preinsc_fecha_larga(),
);

/* ---------------------------------------------------------------------
 *  Plantilla
 *
 *  Se busca primero una plantilla especifica del periodo lectivo
 *  (el titulo del documento lleva el periodo impreso), y si no existe
 *  se usa la general.
 * ------------------------------------------------------------------- */
$plantilla = preinsc_plantilla_consentimiento($estudiante['periodo_id']);

if ($plantilla === null) {
    preinsc_log('Plantilla del consentimiento no encontrada en ' . PREINSC_DIR_PLANTILLAS);
    header('HTTP/1.1 503 Service Unavailable');
    header('Content-Type: text/html; charset=utf-8');
    exit('<p style="font-family:sans-serif">El documento de consentimiento no esta disponible '
       . 'en este momento. Comuníquese con la Secretaría de la institución.</p>');
}

/* ---------------------------------------------------------------------
 *  Librerias
 * ------------------------------------------------------------------- */
$fpdf = __DIR__ . '/vendor/setasign/fpdf/fpdf.php';
$fpdi = __DIR__ . '/vendor/setasign/fpdi/src/autoload.php';

if (!is_file($fpdf) || !is_file($fpdi)) {
    preinsc_log('Falta FPDF o FPDI para generar el consentimiento.');
    header('HTTP/1.1 503 Service Unavailable');
    exit('Generador de documentos no disponible.');
}

if (!class_exists('FPDF')) {
    require_once $fpdf;
}
require_once $fpdi;

/* ---------------------------------------------------------------------
 *  Coordenadas
 * ------------------------------------------------------------------- */
$por_defecto = array(
    'pagina'        => 3,
    'cubrir_puntos' => true,
    'fuente'        => 'Arial',
    'tamano'        => 10,
    'campos' => array(
        'nombre_representante' => array('x' => 43.87, 'y' => 140.30, 'w' => 47.70, 'h' => 4.90),
        'cedula_representante' => array('x' => 53.95, 'y' => 146.72, 'w' => 37.68, 'h' => 4.90),
        'email_representante'  => array('x' => 43.81, 'y' => 153.21, 'w' => 47.76, 'h' => 4.90),
        'nombre_estudiante'    => array('x' => 50.56, 'y' => 159.71, 'w' => 41.19, 'h' => 4.90),
        'curso_estudiante'     => array('x' => 56.75, 'y' => 166.13, 'w' => 36.05, 'h' => 4.90),
        'fecha'                => array('x' => 30.48, 'y' => 182.10, 'w' => 17.85, 'h' => 4.34),
    ),
);

$config = PreinscripcionConfig::json('consentimiento_coordenadas', array());
if (empty($config['campos'])) {
    $config = $por_defecto;
} else {
    $config = array_merge($por_defecto, $config);
}

$calibrar = (!empty($_GET['calibrar']) && $interno);

/* ---------------------------------------------------------------------
 *  Generacion
 * ------------------------------------------------------------------- */
while (ob_get_level()) {
    ob_end_clean();
}

try {
    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->SetCreator('InscripcionesUEE');
    $pdf->SetTitle('Consentimiento informado - ' . $estudiante['codigo']);
    $pdf->SetAutoPageBreak(false);

    $paginas = $pdf->setSourceFile($plantilla);

    for ($n = 1; $n <= $paginas; $n++) {

        $importada = $pdf->importPage($n);
        $tamano    = $pdf->getTemplateSize($importada);

        $pdf->AddPage($tamano['orientation'], array($tamano['width'], $tamano['height']));
        $pdf->useTemplate($importada);

        // Rejilla de calibracion: 10 mm, con rotulos cada 20 mm.
        if ($calibrar) {
            $pdf->SetDrawColor(200, 200, 200);
            $pdf->SetTextColor(150, 150, 150);
            $pdf->SetFont('Arial', '', 5);
            for ($x = 0; $x <= $tamano['width']; $x += 10) {
                $pdf->Line($x, 0, $x, $tamano['height']);
                if ($x % 20 === 0) { $pdf->Text($x + 0.4, 3, (string)$x); }
            }
            for ($y = 0; $y <= $tamano['height']; $y += 10) {
                $pdf->Line(0, $y, $tamano['width'], $y);
                if ($y % 20 === 0) { $pdf->Text(0.4, $y - 0.4, (string)$y); }
            }
            $pdf->SetTextColor(0, 0, 0);
        }

        if ((int)$n !== (int)$config['pagina']) {
            continue;
        }

        // --- Escritura de los datos variables ---
        $pdf->SetFont($config['fuente'], '', (float)$config['tamano']);
        $pdf->SetTextColor(0, 0, 0);

        foreach ($config['campos'] as $clave => $caja) {
            if (!isset($valores[$clave])) {
                continue;
            }

            $texto = preinsc_pdf_texto($valores[$clave]);
            if ($texto === '') {
                continue;
            }

            // Se cubren los puntos suspensivos del formulario para que el
            // dato quede legible. Nunca se cubre la linea de firma.
            if (!empty($config['cubrir_puntos'])) {
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Rect($caja['x'], $caja['y'], $caja['w'], $caja['h'], 'F');
            }

            // El ancho de los puntos suspensivos no limita al texto: a la
            // derecha hay margen libre. Solo se reduce el cuerpo de letra
            // si el dato no cabe hasta el margen de la pagina, para no
            // desbordar fuera del papel.
            $margen_derecho = isset($config['margen_derecho'])
                ? (float)$config['margen_derecho'] : 15.0;
            $ancho_util = max($caja['w'], $tamano['width'] - $caja['x'] - $margen_derecho);

            $tamano_actual = (float)$config['tamano'];
            while ($tamano_actual > 6
                   && $pdf->GetStringWidth($texto) > ($ancho_util - 1)) {
                $tamano_actual -= 0.5;
                $pdf->SetFont($config['fuente'], '', $tamano_actual);
            }

            $pdf->SetXY($caja['x'] + 0.5, $caja['y']);
            $pdf->Cell($ancho_util - 0.5, $caja['h'], $texto, 0, 0, 'L');

            $pdf->SetFont($config['fuente'], '', (float)$config['tamano']);

            if ($calibrar) {
                $pdf->SetDrawColor(255, 0, 0);
                $pdf->Rect($caja['x'], $caja['y'], $caja['w'], $caja['h']);
            }
        }
    }

    $nombre = preg_replace(
        '/[^A-Za-z0-9._-]/', '_',
        'consentimiento_' . $estudiante['codigo'] . '_' . $estudiante['apellidos'] . '.pdf'
    );

    // Auditoria: es un documento con datos personales de un menor.
    try {
        PreinscripcionAuditoria::registrar($conn, array(
            'preinscripcion_id' => (int)$estudiante['pid'],
            'accion'            => 'generar_consentimiento',
            'tabla_afectada'    => 'preinscripcion_estudiantes',
            'registro_id'       => $estudiante_id,
            'usuario_tipo'      => $interno ? $usuario['tipo'] : 'publico',
        ));
    } catch (Exception $e) {
        preinsc_log('auditoria consentimiento: ' . $e->getMessage());
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $nombre . '"');
    header('Cache-Control: private, no-store, must-revalidate');
    header('X-Content-Type-Options: nosniff');

    $pdf->Output('I', $nombre);
    exit;

} catch (Exception $e) {
    preinsc_log('Consentimiento (' . $estudiante_id . '): ' . $e->getMessage());
    if (!headers_sent()) {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: text/html; charset=utf-8');
    }
    exit('<p style="font-family:sans-serif">No se pudo generar el documento. '
       . 'Comuníquese con la Secretaría de la institución.</p>');
}
