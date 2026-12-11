<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Temario de la evaluacion de conocimiento
 *  temario_evaluacion.php
 * =====================================================================
 *
 *  Un PDF por curso, en la carpeta:
 *
 *      plantillas/temarios/
 *
 *  con el nombre que entrega Academico, sin modificarlo, por ejemplo:
 *      SEGUNDO EGB.pdf, TERCERO EGB.pdf, ..., SEGUNDO BGU.pdf
 *
 *  El curso registrado ("2DO EGB", "10MO EGB", "1ERO BGU"...) se traduce
 *  a su nombre ("SEGUNDO EGB", "DECIMO EGB", "PRIMERO BGU") y se busca el
 *  PDF comparando sin tildes ni mayusculas/minusculas, de modo que
 *  "DÉCIMO EGB.pdf" o "Decimo EGB.pdf" funcionan igual.
 *
 *  Pre-inscripcion: el temario se envia cuando el Departamento
 *  Financiero aprueba el pago (preinscripcion_correo.php).
 *  Si un PDF no existe, el correo se envia igual sin ese adjunto y queda
 *  registrado en el log de PHP.
 * =====================================================================
 */

if (!defined('TEMARIO_EVALUACION')) {
    define('TEMARIO_EVALUACION', true);

/** Carpeta de los temarios (uno por curso). */
function temario_carpeta()
{
    return __DIR__ . '/plantillas/temarios';
}

/** Mayusculas, sin tildes, espacios simples y sin extension. */
function temario_normalizar($texto)
{
    $texto = preg_replace('/\.pdf$/i', '', trim((string)$texto));
    $texto = strtr($texto, array(
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
    ));
    return strtoupper(preg_replace('/\s+/', ' ', $texto));
}

/** "2DO EGB" -> "SEGUNDO EGB". Si ya viene con palabras, se respeta. */
function temario_nombre_curso($curso)
{
    $curso = temario_normalizar($curso);
    $ordinales = array(
        1 => 'PRIMERO', 2 => 'SEGUNDO', 3 => 'TERCERO', 4 => 'CUARTO', 5 => 'QUINTO',
        6 => 'SEXTO', 7 => 'SEPTIMO', 8 => 'OCTAVO', 9 => 'NOVENO', 10 => 'DECIMO',
    );
    if (preg_match('/^(\d{1,2})\s*[A-Z]*\s+(EGB|BGU)$/', $curso, $m) && isset($ordinales[(int)$m[1]])) {
        return $ordinales[(int)$m[1]] . ' ' . $m[2];
    }
    return $curso;
}

/** true si el curso tiene evaluacion de conocimiento con temario (EGB/BGU). */
function temario_aplica($curso)
{
    return (bool)preg_match('/ (EGB|BGU)$/', temario_nombre_curso($curso));
}

/** Ruta del PDF del curso, o null si no esta en el servidor. */
function temario_ruta_curso($curso)
{
    $buscado = temario_nombre_curso($curso);
    if ($buscado === '') {
        return null;
    }
    $archivos = glob(temario_carpeta() . '/*.[pP][dD][fF]');
    foreach ((array)$archivos as $archivo) {
        if (is_readable($archivo) && temario_normalizar(basename($archivo)) === $buscado) {
            return $archivo;
        }
    }
    error_log('[temario] No existe plantillas/temarios/' . $buscado . '.pdf (curso ' . $curso . ').');
    return null;
}

/**
 * Adjuntos (sin repetir) para una lista de cursos.
 * @return array lista de array('ruta' => ..., 'nombre' => nombre original del archivo)
 */
function temario_adjuntos(array $cursos)
{
    $adjuntos = array();
    foreach ($cursos as $curso) {
        $ruta = temario_ruta_curso($curso);
        if ($ruta !== null && !isset($adjuntos[$ruta])) {
            $adjuntos[$ruta] = array('ruta' => $ruta, 'nombre' => basename($ruta));
        }
    }
    return array_values($adjuntos);
}

/**
 * Adjunta el temario del curso a un PHPMailer ya configurado.
 * Nunca lanza excepciones. @return bool true si quedo adjunto
 */
function temario_adjuntar($mail, $curso = null)
{
    $ruta = temario_ruta_curso($curso);
    if ($ruta === null) {
        return false;
    }
    try {
        $mail->addAttachment($ruta, basename($ruta), 'base64', 'application/pdf');
        return true;
    } catch (Exception $e) {
        error_log('[temario] No se pudo adjuntar el temario: ' . $e->getMessage());
        return false;
    }
}

/** Se mantiene por compatibilidad; el aviso de correo va solo al final. */
function temario_html_aviso_inicio()
{
    return '';
}

/**
 * Apartado "Evaluacion de conocimiento" (Departamento Academico).
 * @param bool $con_adjunto  si el temario va adjunto en este correo
 */
function temario_html_evaluacion($con_adjunto)
{
    $temario = $con_adjunto
        ? 'El <strong>temario adjunto</strong> corresponde a esta evaluaci&oacute;n de conocimiento y '
          . 'contiene los contenidos que el estudiante deber&aacute; revisar y preparar. Le pedimos '
          . 'revisar el documento y comunicar al estudiante la importancia de prepararse con anticipaci&oacute;n.'
        : 'El temario correspondiente al curso le ser&aacute; enviado por este mismo medio. Le pedimos '
          . 'comunicar al estudiante la importancia de prepararse con anticipaci&oacute;n.';

    return '<div style="background:#e7f1ff;border-left:4px solid #0d6efd;padding:14px;margin:18px 0;font-size:14px;">'
         . '<div style="font-size:16px;font-weight:bold;color:#0d6efd;margin-bottom:6px;">'
         . 'Evaluaci&oacute;n de conocimiento</div>'
         . '<p style="margin:0 0 8px;">La cita con el DECE corresponde a una <strong>entrevista/evaluaci&oacute;n '
         . 'psicosocial</strong> con el estudiante y su representante. Despu&eacute;s de la cita con el DECE, '
         . 'el estudiante rendir&aacute; la <strong>evaluaci&oacute;n de conocimiento</strong> con el '
         . 'Departamento Acad&eacute;mico, que es parte obligatoria del proceso de admisi&oacute;n.</p>'
         . '<p style="margin:0;">' . $temario . '</p>'
         . '</div>';
}

/** Aviso destacado para el final del correo, antes de la despedida. */
function temario_html_aviso_final()
{
    return '<div style="background:#fdecea;border:2px solid #dc3545;padding:14px;margin:20px 0;font-size:14px;">'
         . '<strong>IMPORTANTE:</strong> Mant&eacute;ngase pendiente del correo electr&oacute;nico '
         . 'proporcionado durante la preinscripci&oacute;n, ya que all&iacute; recibir&aacute; las '
         . 'notificaciones y actualizaciones sobre el avance de su proceso. Revise tambi&eacute;n la '
         . 'carpeta de <strong>spam o correo no deseado</strong>.'
         . '</div>';
}

} // fin TEMARIO_EVALUACION
