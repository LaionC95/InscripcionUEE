<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_correo.php  -  FASE 11
 *  Notificaciones al representante
 * =====================================================================
 *
 *  Reutiliza PHPMailer, que ya esta en vendor/. No se crea un sistema
 *  de correo paralelo.
 *
 *  PRINCIPIO IRRENUNCIABLE DE ESTE ARCHIVO
 *  ---------------------------------------
 *  Un fallo de correo NUNCA interrumpe una operacion ni revierte una
 *  transaccion. El correo es un complemento: el codigo, el estado y el
 *  enlace de seguimiento siempre estan visibles en pantalla.
 *  Por eso todos los metodos devuelven bool y jamas lanzan excepciones
 *  hacia arriba.
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_clases.php';
require_once __DIR__ . '/preinscripcion_correo_config.php';
// Temario de la evaluacion de conocimiento (correos de cita DECE).
if (is_file(__DIR__ . '/temario_evaluacion.php')) {
    require_once __DIR__ . '/temario_evaluacion.php';
}


class PreinscripcionCorreo
{
    /* =================================================================
     *  Infraestructura
     * ================================================================= */

    /** true si las notificaciones estan habilitadas y PHPMailer disponible. */
    private static function disponible()
    {
        if (!PreinscripcionConfig::booleano('correo_notificaciones_activo', true)) {
            return false;
        }

        if (!class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
            $autoload = __DIR__ . '/vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
            }
        }

        if (!class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
            preinsc_log('PHPMailer no disponible: no se enviaran notificaciones.');
            return false;
        }

        return true;
    }

    /** Direccion base del sistema, para construir los enlaces del correo. */
    private static function urlBase()
    {
        $base = trim((string)PreinscripcionConfig::obtener('url_base', ''));

        if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
            $esquema = preinsc_es_https() ? 'https' : 'http';
            $ruta    = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
            $base    = $esquema . '://' . $_SERVER['HTTP_HOST'] . $ruta;
        }

        return rtrim($base, '/');
    }

    /** Enlace de seguimiento de una solicitud. */
    private static function enlaceSeguimiento($token)
    {
        return self::urlBase() . '/preinscripcion_estado.php?t=' . urlencode($token);
    }

    /**
     * Destinatarios de una solicitud: representante, madre y padre.
     * Se eliminan duplicados y direcciones invalidas.
     */
    private static function destinatarios(array $personas)
    {
        $correos = array();
        foreach (array('representante', 'madre', 'padre') as $tipo) {
            if (!empty($personas[$tipo]['email'])) {
                $email = strtolower(trim($personas[$tipo]['email']));
                if (preinsc_validar_email($email) && !in_array($email, $correos, true)) {
                    $correos[] = $email;
                }
            }
        }
        return $correos;
    }

    /**
     * Envoltorio HTML institucional.
     * Se usan estilos en linea porque los clientes de correo ignoran
     * las hojas de estilo externas y buena parte de las etiquetas <style>.
     */
    private static function plantilla($titulo, $contenido)
    {
        return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#333;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0"
             style="background:#ffffff;border-radius:8px;overflow:hidden;max-width:600px;">

        <tr><td style="background:#0d6efd;padding:20px;text-align:center;color:#ffffff;">
          <div style="font-size:13px;letter-spacing:1px;">UNIDAD EDUCATIVA FISCOMISIONAL</div>
          <div style="font-size:20px;font-weight:bold;">&laquo;Ejemplo&raquo;</div>
        </td></tr>

        <tr><td style="padding:26px;">
          <h2 style="margin:0 0 16px;font-size:18px;color:#0d6efd;">' . $titulo . '</h2>
          ' . $contenido . '
        </td></tr>

        <tr><td style="background:#f8f9fa;padding:18px;font-size:12px;color:#6c757d;">
          <div style="background:#fdecea;border:2px solid #dc3545;padding:12px;margin:0 0 14px;font-size:13px;color:#333;">
            <strong>IMPORTANTE:</strong> Mant&eacute;ngase pendiente del correo electr&oacute;nico proporcionado
            durante la preinscripci&oacute;n, ya que all&iacute; recibir&aacute; las notificaciones y
            actualizaciones sobre el avance de su proceso. Revise tambi&eacute;n la carpeta de spam o correo no deseado.
          </div>
          <strong>Dpto. de Secretar&iacute;a</strong><br>
          Unidad Educativa Fiscomisional &laquo;Ejemplo&raquo;<br>
          Wsp: 0990000000 &middot; correo@ejemplo.edu.ec
          <p style="margin:12px 0 0;color:#dc3545;">
            <strong>ATENCI&Oacute;N:</strong> este mensaje fue generado autom&aacute;ticamente.
            Por favor no responda a esta direcci&oacute;n; las respuestas no llegan al remitente.
          </p>
        </td></tr>

      </table>
    </td></tr>
  </table>
</body></html>';
    }

    /** Boton de accion reutilizable. */
    private static function boton($texto, $url, $color = '#0d6efd')
    {
        return '<p style="text-align:center;margin:22px 0;">
                  <a href="' . $url . '"
                     style="background:' . $color . ';color:#ffffff;text-decoration:none;
                            padding:12px 26px;border-radius:6px;display:inline-block;
                            font-weight:bold;font-size:14px;">' . $texto . '</a>
                </p>';
    }

    /**
     * Envio efectivo. Nunca lanza excepciones.
     *
     * @return bool
     */
    private static function enviar(array $destinatarios, $asunto, $cuerpo_html, array $adjuntos = array())
    {
        if (empty($destinatarios) || !self::disponible()) {
            return false;
        }

        $config = preinsc_correo_config();

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

            $mail->isSMTP();
            $mail->Host       = $config['host'];
            $mail->Port       = $config['puerto'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['usuario'];
            $mail->Password   = $config['password'];
            $mail->Timeout    = isset($config['timeout']) ? (int)$config['timeout'] : 12;
            $mail->SMTPDebug  = isset($config['depuracion']) ? (int)$config['depuracion'] : 0;
            $mail->Debugoutput = 'error_log';

            if ($config['seguridad'] === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($config['seguridad'] === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->CharSet  = 'UTF-8';
            $mail->Encoding = 'base64';

            $remitente = PreinscripcionConfig::obtener('correo_remitente', $config['usuario']);
            $nombre    = PreinscripcionConfig::obtener('correo_nombre_remitente', 'Secretaría UEE');
            $mail->setFrom($remitente, $nombre);

            // Los destinatarios van en copia oculta entre si: una familia
            // no tiene por que ver el correo de la otra si alguna vez se
            // agrupan envios.
            $mail->addAddress($destinatarios[0]);
            for ($i = 1; $i < count($destinatarios); $i++) {
                $mail->addCC($destinatarios[$i]);
            }

            $copia_interna = trim((string)PreinscripcionConfig::obtener('correo_copia_interna', ''));
            if ($copia_interna !== '' && preinsc_validar_email($copia_interna)) {
                $mail->addBCC($copia_interna);
            }

            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body    = $cuerpo_html;
            $mail->AltBody = trim(strip_tags(str_replace(
                array('<br>', '</p>', '</tr>'), "\n", $cuerpo_html
            )));

            // Adjuntos reales (hoy: el temario en los correos de cita DECE).
            foreach ($adjuntos as $adjunto) {
                $mail->addAttachment($adjunto['ruta'], $adjunto['nombre'], 'base64', 'application/pdf');
            }

            $mail->send();
            return true;

        } catch (Exception $e) {
            preinsc_log('Fallo el envío de correo: ' . $e->getMessage());
            return false;
        }
    }

    /** Deja constancia del intento de envio en la bitacora. */
    private static function auditar($preinscripcion_id, $accion, $enviado, $destinatarios)
    {
        try {
            PreinscripcionAuditoria::registrar(preinsc_db(), array(
                'preinscripcion_id' => (int)$preinscripcion_id,
                'accion'            => $accion,
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => (int)$preinscripcion_id,
                'estado_nuevo'      => $enviado ? 'enviado' : 'fallido',
                'observacion'       => count($destinatarios) . ' destinatario(s)',
            ));
        } catch (Exception $e) {
            preinsc_log('auditoria de correo: ' . $e->getMessage());
        }
    }

    /**
     * Bloque "ruta del proceso" despues de la pre-inscripcion.
     *
     * v3: el contenido sale de preinsc_ruta_proceso(), la misma fuente que
     * usa la pantalla final. En transferencia ya no se pide pasar por
     * Colecturia/Economato: el pago se valida internamente. La ruta deja
     * claro que primero es DECE y despues Academico.
     *
     * @param string $modo  transferencia | presencial | posterior_pago | visita
     */
    private static function pasosEnInstitucion($modo = 'transferencia')
    {
        $e = function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); };

        $html = '<h3 style="margin:26px 0 12px;font-size:16px;color:#0d6efd;">'
              . 'RUTA DEL PROCESO</h3>'
              . '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">';

        foreach (preinsc_ruta_proceso($modo) as $i => $paso) {
            $html .= '<tr>'
                  . '<td width="34" valign="top" style="padding:8px 0;">'
                  . '<div style="width:26px;height:26px;border-radius:13px;background:#0d6efd;'
                  . 'color:#ffffff;text-align:center;line-height:26px;font-weight:bold;'
                  . 'font-size:13px;">' . ($i + 1) . '</div></td>'
                  . '<td valign="top" style="padding:8px 0;border-bottom:1px solid #eeeeee;">'
                  . '<strong>' . $e(mb_strtoupper($paso['titulo'], 'UTF-8')) . '</strong><br>'
                  . '<span style="color:#555555;">' . $e($paso['texto']) . '</span>';

            if ($paso['documentos']) {
                $html .= '<ul style="margin:8px 0 0;padding-left:18px;color:#555555;">';
                foreach (preinsc_documentos_requeridos() as $doc) {
                    $html .= '<li style="margin-bottom:3px;">' . $e($doc) . '</li>';
                }
                $html .= '</ul>';
            }
            if ($paso['duracion']) {
                $html .= '<div style="margin-top:4px;color:#555555;"><em>Duraci&oacute;n aproximada: '
                      . $e($paso['duracion']) . '.</em></div>';
            }
            $html .= '</td></tr>';
        }

        return $html . '</table>'
             . '<p style="font-size:14px;margin:12px 0 0;"><strong>Orden:</strong> '
             . 'primero la cita con el DECE (entrevista/evaluaci&oacute;n psicosocial del estudiante y su '
             . 'representante) y, al terminar, la evaluaci&oacute;n de conocimiento en el '
             . 'Departamento Acad&eacute;mico (DECE &rarr; Acad&eacute;mico). '
             . 'No son actividades simult&aacute;neas.</p>';
    }

    /**
     * Temario de la evaluacion de conocimiento (Departamento Academico):
     * un PDF por curso. Se envia solo cuando el Departamento Financiero
     * aprueba el pago (pagoRevisado / pagoVentanillaRegistrado).
     */
    private static function bloquesTemario(array $estudiantes)
    {
        if (!function_exists('temario_adjuntos')) {
            return array('evaluacion' => '', 'adjuntos' => array());
        }
        $cursos = array();
        foreach ($estudiantes as $e) {
            // Solo EGB/BGU tienen temario (no Inicial ni Preparatoria).
            if (temario_aplica($e['curso_ingreso'])) {
                $cursos[] = $e['curso_ingreso'];
            }
        }
        if (empty($cursos)) {
            return array('evaluacion' => '', 'adjuntos' => array());
        }
        $adjuntos = temario_adjuntos($cursos);
        return array(
            'evaluacion' => temario_html_evaluacion(!empty($adjuntos)),
            'adjuntos'   => $adjuntos,
        );
    }

    /** Tabla HTML con los estudiantes de la solicitud. */
    private static function tablaEstudiantes(array $estudiantes)
    {
        $filas = '';
        foreach ($estudiantes as $e) {
            $filas .= '<tr>
                <td style="padding:8px;border-bottom:1px solid #eee;">'
                . htmlspecialchars($e['nombres'] . ' ' . $e['apellidos'], ENT_QUOTES, 'UTF-8') . '</td>
                <td style="padding:8px;border-bottom:1px solid #eee;">'
                . htmlspecialchars(ucwords(strtolower($e['curso_ingreso'])), ENT_QUOTES, 'UTF-8') . '</td>
            </tr>';
        }

        return '<table width="100%" cellpadding="0" cellspacing="0"
                       style="border-collapse:collapse;font-size:14px;margin:14px 0;">
                  <tr style="background:#f1f3f5;">
                    <th style="padding:8px;text-align:left;">Estudiante</th>
                    <th style="padding:8px;text-align:left;">Curso</th>
                  </tr>' . $filas . '</table>';
    }


    /* =================================================================
     *  Notificacion 1 - Pre-inscripcion registrada
     * ================================================================= */
    public static function registroCompletado($preinscripcion_id)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $representante = isset($s['personas']['representante'])
                ? $s['personas']['representante'] : null;
            $nombre = $representante
                ? htmlspecialchars($representante['nombres'], ENT_QUOTES, 'UTF-8') : '';

            $visita_html = '';
            if (!empty($s['visita'])) {
                $visita_html = '
                <div style="background:#e7f1ff;border-left:4px solid #0d6efd;padding:14px;margin:18px 0;">
                  <div style="font-size:13px;color:#6c757d;">SU CITA CON EL DECE</div>
                  <div style="font-size:16px;font-weight:bold;margin-top:4px;">'
                  . htmlspecialchars(preinsc_fecha_larga($s['visita']['fecha']), ENT_QUOTES, 'UTF-8')
                  . '<br>' . htmlspecialchars(
                        preinsc_hora($s['visita']['hora_inicio']), ENT_QUOTES, 'UTF-8')
                  . '</div>
                  <div style="margin-top:6px;font-size:14px;">Entrevista/evaluaci&oacute;n psicosocial
                    con el estudiante y su representante.</div>
                  <div style="margin-top:10px;padding:10px;background:#fff3cd;border-left:4px solid #ffc107;">
                    <strong>IMPORTANTE:</strong> '
                    . htmlspecialchars(preinsc_aviso_llegada(), ENT_QUOTES, 'UTF-8') . '
                  </div>
                </div>';
            }

            $contenido = '
              <p>Estimado/a ' . $nombre . ':</p>
              <p>Hemos recibido correctamente la pre-inscripci&oacute;n de su(s) representado(s).
                 Conserve el siguiente c&oacute;digo: lo necesitar&aacute; para cualquier
                 consulta sobre este proceso.</p>

              <div style="text-align:center;background:#f8f9fa;border:2px dashed #0d6efd;
                          padding:16px;margin:18px 0;">
                <div style="font-size:12px;color:#6c757d;">C&Oacute;DIGO DE PRE-INSCRIPCI&Oacute;N</div>
                <div style="font-size:26px;font-weight:bold;color:#0d6efd;letter-spacing:2px;">'
                . htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8') . '</div>
              </div>'

              . self::tablaEstudiantes($s['estudiantes']) .

              '<p style="font-size:14px;">
                 <strong>Valor declarado:</strong> '
                 . htmlspecialchars(preinsc_moneda($s['valor_total']), ENT_QUOTES, 'UTF-8')
                 . ' (' . (int)$s['num_estudiantes'] . ' estudiante(s) &times; '
                 . htmlspecialchars(preinsc_moneda($s['valor_unitario']), ENT_QUOTES, 'UTF-8') . ')<br>
                 <strong>Estado del pago:</strong> en revisi&oacute;n por el Departamento Financiero.
              </p>'

              . $visita_html .

              '<div style="background:#e8f5e9;border-left:4px solid #198754;padding:14px;margin:18px 0;">
                 <strong>Consentimiento de protecci&oacute;n de datos</strong>
                 <p style="margin:8px 0 0;font-size:14px;">
                   Usted acept&oacute; el consentimiento durante la pre-inscripci&oacute;n,
                   de modo que <strong>no necesita imprimirlo ni traerlo firmado</strong>.
                   Puede consultarlo cuando quiera desde el enlace de seguimiento.
                 </p>
               </div>'

              . self::pasosEnInstitucion()

              . self::boton('Consultar el estado de mi solicitud',
                            self::enlaceSeguimiento($s['token_acceso'])) .

              '<p style="font-size:13px;color:#6c757d;">
                 Guarde este correo: el enlace anterior es personal y le permite consultar
                 su solicitud en cualquier momento.
               </p>
               <p style="font-size:13px;color:#6c757d;">
                 La pre-inscripci&oacute;n registra su solicitud e inicia el proceso de admisi&oacute;n.
                 No constituye por s&iacute; sola la admisi&oacute;n definitiva del estudiante.
               </p>';

            $enviado = self::enviar(
                $destinatarios,
                'Preinscripción registrada - ' . $s['codigo'],
                self::plantilla('Pre-inscripci&oacute;n registrada correctamente', $contenido)
            );

            self::auditar($preinscripcion_id, 'notificar_registro', $enviado, $destinatarios);
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('registroCompletado: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Notificacion 1-B - Registro con pago en ventanilla de la institucion
     *
     *  Este correo NO debe pedir comprobante ni agendamiento: con este
     *  metodo de pago el proceso continua presencialmente.
     * ================================================================= */
    public static function registroPresencial($preinscripcion_id)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $representante = isset($s['personas']['representante'])
                ? $s['personas']['representante'] : null;
            $nombre = $representante
                ? htmlspecialchars($representante['nombres'], ENT_QUOTES, 'UTF-8') : '';

            $contenido = '
              <p>Estimado/a ' . $nombre . ':</p>
              <p>Hemos registrado correctamente la pre-inscripci&oacute;n de su(s)
                 representado(s). Conserve el siguiente c&oacute;digo: lo necesitar&aacute;
                 al acercarse a la instituci&oacute;n.</p>

              <div style="text-align:center;background:#f8f9fa;border:2px dashed #0d6efd;
                          padding:16px;margin:18px 0;">
                <div style="font-size:12px;color:#6c757d;">C&Oacute;DIGO DE PRE-INSCRIPCI&Oacute;N</div>
                <div style="font-size:26px;font-weight:bold;color:#0d6efd;letter-spacing:2px;">'
                . htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8') . '</div>
              </div>'

              . self::tablaEstudiantes($s['estudiantes']) .

              '<div style="background:#fff8e1;border-left:4px solid #ffc107;padding:14px;margin:18px 0;">
                 <strong>Usted eligi&oacute;: dep&oacute;sito en ventanilla de la instituci&oacute;n</strong>
                 <p style="margin:8px 0 0;font-size:14px;">
                   Debe acercarse a la instituci&oacute;n a realizar el respectivo proceso
                   de pago de forma presencial, por un valor de <strong>'
                   . htmlspecialchars(preinsc_moneda($s['valor_total']), ENT_QUOTES, 'UTF-8')
                   . '</strong> ('
                   . (int)$s['num_estudiantes'] . ' estudiante(s) &times; '
                   . htmlspecialchars(preinsc_moneda($s['valor_unitario']), ENT_QUOTES, 'UTF-8') . ').
                 </p>
               </div>

               <div style="background:#e7f1ff;border-left:4px solid #0d6efd;padding:14px;margin:18px 0;">
                 <strong>Sobre la fecha de su visita</strong>
                 <p style="margin:8px 0 0;font-size:14px;">
                   Con este m&eacute;todo de pago <strong>no debe agendar ninguna cita
                   desde el sistema</strong>. Una vez validado su pago, la Secretar&iacute;a
                   de la instituci&oacute;n le asignar&aacute; la fecha y hora de su visita
                   y se la comunicar&aacute; por este mismo medio.
                 </p>
               </div>

               <div style="background:#e8f5e9;border-left:4px solid #198754;padding:14px;margin:18px 0;">
                 <strong>Consentimiento de protecci&oacute;n de datos</strong>
                 <p style="margin:8px 0 0;font-size:14px;">
                   Usted acept&oacute; el consentimiento durante la pre-inscripci&oacute;n,
                   de modo que no necesita imprimirlo ni traerlo firmado.
                 </p>
               </div>'

              . self::pasosEnInstitucion('presencial')

              . self::boton('Consultar el estado de mi solicitud',
                            self::enlaceSeguimiento($s['token_acceso'])) .

              '<p style="font-size:13px;color:#6c757d;">
                 Guarde este correo: el enlace anterior es personal y le permite consultar
                 su solicitud en cualquier momento.
               </p>
               <p style="font-size:13px;color:#6c757d;">
                 La pre-inscripci&oacute;n registra su solicitud e inicia el proceso de
                 admisi&oacute;n. No constituye por s&iacute; sola la admisi&oacute;n
                 definitiva del estudiante.
               </p>';

            $enviado = self::enviar(
                $destinatarios,
                'Preinscripción registrada - ' . $s['codigo'] . ' - pago en ventanilla',
                self::plantilla('Pre-inscripci&oacute;n registrada', $contenido)
            );

            self::auditar($preinscripcion_id, 'notificar_registro_presencial',
                          $enviado, $destinatarios);
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('registroPresencial: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Notificacion 4 - Secretaria agendo la visita
     *
     *  Solo para el flujo de pago presencial: la familia no eligio el
     *  horario, se lo asigno la institucion.
     * ================================================================= */
    public static function visitaAgendadaPorInstitucion($preinscripcion_id)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s || empty($s['visita'])) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $v = $s['visita'];

            $contenido = '
              <p>Le informamos que la instituci&oacute;n ha agendado la cita con el DECE
                 correspondiente a su pre-inscripci&oacute;n <strong>'
                 . htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8') . '</strong>.</p>

              <div style="background:#e7f1ff;border-left:4px solid #0d6efd;padding:16px;margin:18px 0;">
                <div style="font-size:13px;color:#6c757d;">SU CITA CON EL DECE</div>
                <div style="font-size:17px;font-weight:bold;margin-top:4px;">'
                . htmlspecialchars(preinsc_fecha_larga($v['fecha']), ENT_QUOTES, 'UTF-8')
                . '<br>'
                . htmlspecialchars(preinsc_hora($v['hora_inicio']), ENT_QUOTES, 'UTF-8')
                . '</div>
                <div style="margin-top:6px;font-size:14px;">Entrevista/evaluaci&oacute;n psicosocial
                  con el estudiante y su representante.</div>
                <div style="margin-top:10px;padding:10px;background:#fff3cd;border-left:4px solid #ffc107;">
                  <strong>IMPORTANTE:</strong> '
                  . htmlspecialchars(preinsc_aviso_llegada(), ENT_QUOTES, 'UTF-8') . '
                </div>
              </div>

              <p style="font-size:14px;">
                <strong>Esta cita fue agendada por la instituci&oacute;n</strong>, de
                acuerdo con la disponibilidad de horarios. Si no puede asistir en esa
                fecha, comun&iacute;quese con Secretar&iacute;a indicando su c&oacute;digo.
              </p>'

              . self::tablaEstudiantes($s['estudiantes'])
              . '<p style="font-size:14px;"><strong>Lugar:</strong> Departamento de Consejer&iacute;a '
              . 'Estudiantil (DECE) de la instituci&oacute;n. <strong>Documentos:</strong> '
              . htmlspecialchars(implode(' ', preinsc_documentos_requeridos()), ENT_QUOTES, 'UTF-8')
              . '</p>'
              . self::pasosEnInstitucion('visita')
              . self::boton('Ver el estado de mi solicitud',
                            self::enlaceSeguimiento($s['token_acceso']));

            $enviado = self::enviar(
                $destinatarios,
                'Cita DECE agendada - ' . $s['codigo'],
                self::plantilla('Su cita con el DECE ha sido agendada', $contenido)
            );

            self::auditar($preinscripcion_id, 'notificar_visita_agendada',
                          $enviado, $destinatarios);
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('visitaAgendadaPorInstitucion: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Notificacion 2 - Economato reviso el pago
     * ================================================================= */
    public static function pagoRevisado($preinscripcion_id, $aprobado, $motivo = null)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $codigo = htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8');
            $enlace = self::enlaceSeguimiento($s['token_acceso']);

            $temario = $aprobado ? self::bloquesTemario($s['estudiantes'])
                                 : array('evaluacion' => '', 'adjuntos' => array());

            if ($aprobado) {
                $titulo    = 'Su pago ha sido verificado';
                $asunto    = 'Pago aprobado - ' . $s['codigo'];
                $contenido = '
                  <p>Le informamos que el comprobante correspondiente a la pre-inscripci&oacute;n
                     <strong>' . $codigo . '</strong> fue verificado y aprobado por el
                     Departamento Financiero.</p>'
                  . self::tablaEstudiantes($s['estudiantes']) . '

                  <div style="background:#e8f5e9;border-left:4px solid #198754;padding:14px;margin:18px 0;">
                    <strong>Pago aprobado</strong>
                    <p style="margin:8px 0 0;font-size:14px;">
                      Su solicitud pasa ahora a revisi&oacute;n de Secretar&iacute;a.
                      Le informaremos del resultado por este mismo medio.
                    </p>
                  </div>

                  <p style="font-size:14px;">
                    No necesita traer ning&uacute;n documento firmado del consentimiento:
                    su aceptaci&oacute;n qued&oacute; registrada durante la pre-inscripci&oacute;n.
                  </p>'
                  . $temario['evaluacion']
                  . self::pasosEnInstitucion()
                  . self::boton('Ver el estado de mi solicitud', $enlace, '#198754');

            } else {
                $titulo = 'Necesitamos revisar su comprobante';
                $asunto = 'Comprobante rechazado - ' . $s['codigo'];

                $motivo_html = '';
                if (trim((string)$motivo) !== '') {
                    $motivo_html = '<p style="margin:8px 0 0;font-size:14px;"><strong>Motivo:</strong> '
                        . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . '</p>';
                }

                $contenido = '
                  <p>Al revisar el comprobante de la pre-inscripci&oacute;n
                     <strong>' . $codigo . '</strong> no pudimos validar el pago.</p>

                  <div style="background:#fdecea;border-left:4px solid #dc3545;padding:14px;margin:18px 0;">
                    <strong>Comprobante no validado</strong>'
                    . $motivo_html . '
                  </div>

                  <p style="font-size:14px;">
                    Puede cargar un nuevo comprobante desde el enlace siguiente.
                    Su solicitud y sus datos se conservan; no debe llenar el formulario otra vez.
                  </p>'
                  . self::boton('Cargar un nuevo comprobante', $enlace, '#dc3545') .

                  '<p style="font-size:13px;color:#6c757d;">
                     Si considera que se trata de un error, comun&iacute;quese con el
                     Departamento Financiero indicando su c&oacute;digo.
                   </p>';
            }

            $enviado = self::enviar($destinatarios, $asunto, self::plantilla($titulo, $contenido),
                                    $temario['adjuntos']);

            self::auditar(
                $preinscripcion_id,
                $aprobado ? 'notificar_pago_aprobado' : 'notificar_pago_rechazado',
                $enviado, $destinatarios
            );
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('pagoRevisado: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Notificacion 2-B - Economato registro el cobro en ventanilla
     *
     *  Para el flujo de deposito en ventanilla: no hay comprobante, el
     *  pago se recibio en la institucion.
     * ================================================================= */
    public static function pagoVentanillaRegistrado($preinscripcion_id, $pagado, $motivo = null)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $codigo = htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8');
            $enlace = self::enlaceSeguimiento($s['token_acceso']);

            $temario = $pagado ? self::bloquesTemario($s['estudiantes'])
                               : array('evaluacion' => '', 'adjuntos' => array());

            if ($pagado) {
                $titulo = 'Su pago ha sido registrado';
                $asunto = 'Pago registrado - ' . $s['codigo'];
                $contenido = '
                  <p>Le informamos que el pago de la pre-inscripci&oacute;n
                     <strong>' . $codigo . '</strong> fue recibido en la instituci&oacute;n
                     y registrado por el Departamento Financiero.</p>'
                  . self::tablaEstudiantes($s['estudiantes']) . '

                  <div style="background:#e8f5e9;border-left:4px solid #198754;padding:14px;margin:18px 0;">
                    <strong>Pago registrado</strong>
                    <p style="margin:8px 0 0;font-size:14px;">
                      Valor: ' . htmlspecialchars(preinsc_moneda($s['valor_total']), ENT_QUOTES, 'UTF-8') . '.
                      Su solicitud pasa ahora a revisi&oacute;n de Secretar&iacute;a, que le asignar&aacute;
                      la fecha y hora de su cita con el DECE y se la comunicar&aacute; por este medio.
                    </p>
                  </div>'
                  . $temario['evaluacion']
                  . self::pasosEnInstitucion('posterior_pago')
                  . self::boton('Ver el estado de mi solicitud', $enlace, '#198754');

            } else {
                $titulo = 'Su pre-inscripci&oacute;n sigue sin pago';
                $asunto = 'Pago pendiente - ' . $s['codigo'];

                $motivo_html = '';
                if (trim((string)$motivo) !== '') {
                    $motivo_html = '<p style="margin:8px 0 0;font-size:14px;"><strong>Detalle:</strong> '
                        . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . '</p>';
                }

                $contenido = '
                  <p>La pre-inscripci&oacute;n <strong>' . $codigo . '</strong> contin&uacute;a
                     registrada, pero el pago todav&iacute;a no ha sido recibido en la
                     instituci&oacute;n.</p>

                  <div style="background:#fff8e1;border-left:4px solid #ffc107;padding:14px;margin:18px 0;">
                    <strong>Pago pendiente</strong>
                    <p style="margin:8px 0 0;font-size:14px;">
                      Ac&eacute;rquese al Departamento Financiero para completar el pago de
                      ' . htmlspecialchars(preinsc_moneda($s['valor_total']), ENT_QUOTES, 'UTF-8') . '.
                      Mientras tanto, su solicitud no puede continuar con el proceso de admisi&oacute;n.
                    </p>' . $motivo_html . '
                  </div>'
                  . self::boton('Ver el estado de mi solicitud', $enlace, '#ffc107');
            }

            $enviado = self::enviar($destinatarios, $asunto, self::plantilla($titulo, $contenido),
                                    $temario['adjuntos']);

            self::auditar(
                $preinscripcion_id,
                $pagado ? 'notificar_pago_ventanilla' : 'notificar_pago_ventanilla_pendiente',
                $enviado, $destinatarios
            );
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('pagoVentanillaRegistrado: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Notificacion 3 - Secretaria decidio
     * ================================================================= */
    public static function decisionSecretaria($preinscripcion_id, $aceptada, $motivo = null)
    {
        try {
            $p = new Preinscripcion();
            $s = $p->obtenerCompleta($preinscripcion_id);
            if (!$s) { return false; }

            $destinatarios = self::destinatarios($s['personas']);
            if (empty($destinatarios)) { return false; }

            $codigo = htmlspecialchars($s['codigo'], ENT_QUOTES, 'UTF-8');
            $enlace = self::enlaceSeguimiento($s['token_acceso']);

            if ($aceptada) {
                $titulo = 'Su solicitud ha sido aceptada';
                $asunto = 'Preinscripción aceptada - ' . $s['codigo'];

                $visita_html = '';
                if (!empty($s['visita']) && $s['visita']['estado'] === 'reservada') {
                    $visita_html = '
                      <div style="background:#e7f1ff;border-left:4px solid #0d6efd;padding:14px;margin:18px 0;">
                        <div style="font-size:13px;color:#6c757d;">RECUERDE SU CITA CON EL DECE</div>
                        <div style="font-size:15px;font-weight:bold;margin-top:4px;">'
                        . htmlspecialchars(preinsc_fecha_larga($s['visita']['fecha']), ENT_QUOTES, 'UTF-8')
                        . ' &middot; '
                        . htmlspecialchars(preinsc_hora($s['visita']['hora_inicio']), ENT_QUOTES, 'UTF-8')
                        . '</div>
                        <div style="margin-top:10px;padding:10px;background:#fff3cd;border-left:4px solid #ffc107;">
                          <strong>IMPORTANTE:</strong> '
                          . htmlspecialchars(preinsc_aviso_llegada(), ENT_QUOTES, 'UTF-8') . '
                        </div>
                      </div>';
                }

                $contenido = '
                  <p>Nos complace informarle que la pre-inscripci&oacute;n
                     <strong>' . $codigo . '</strong> ha sido aceptada por la instituci&oacute;n.</p>'

                  . self::tablaEstudiantes($s['estudiantes']) .

                  '<div style="background:#e8f5e9;border-left:4px solid #198754;padding:14px;margin:18px 0;">
                     <strong>Siguiente paso</strong>
                     <p style="margin:8px 0 0;font-size:14px;">
                       Su(s) representado(s) contin&uacute;an en el proceso de admisi&oacute;n.
                       Secretar&iacute;a se comunicar&aacute; con usted para los pasos restantes.
                     </p>
                   </div>'

                  . $visita_html
                  . self::pasosEnInstitucion('aceptada')
                  . self::boton('Ver el estado de mi solicitud', $enlace, '#198754');

            } else {
                $titulo = 'Resultado de su pre-inscripci&oacute;n';
                $asunto = 'Resultado de la preinscripción - ' . $s['codigo'];

                $motivo_html = '';
                if (trim((string)$motivo) !== '') {
                    $motivo_html = '<p style="margin:8px 0 0;font-size:14px;">'
                        . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . '</p>';
                }

                $contenido = '
                  <p>Le agradecemos el inter&eacute;s en la Unidad Educativa Fiscomisional
                     &laquo;Ejemplo&raquo;.</p>

                  <p>Tras revisar la solicitud <strong>' . $codigo . '</strong>,
                     lamentamos informarle que no ha sido aceptada en esta ocasi&oacute;n.</p>

                  <div style="background:#f8f9fa;border-left:4px solid #6c757d;padding:14px;margin:18px 0;">'
                    . $motivo_html . '
                  </div>

                  <p style="font-size:14px;">
                    Si desea m&aacute;s informaci&oacute;n sobre esta decisi&oacute;n, puede
                    comunicarse con Secretar&iacute;a indicando su c&oacute;digo de pre-inscripci&oacute;n.
                  </p>'
                  . self::boton('Ver el estado de mi solicitud', $enlace, '#6c757d');
            }

            $enviado = self::enviar($destinatarios, $asunto, self::plantilla($titulo, $contenido));

            self::auditar(
                $preinscripcion_id,
                $aceptada ? 'notificar_aceptacion' : 'notificar_rechazo',
                $enviado, $destinatarios
            );
            return $enviado;

        } catch (Exception $e) {
            preinsc_log('decisionSecretaria: ' . $e->getMessage());
            return false;
        }
    }


    /* =================================================================
     *  Prueba de configuracion
     *  La usa preinscripcion_probar_correo.php
     * ================================================================= */
    public static function prueba($destino)
    {
        if (!preinsc_validar_email($destino)) {
            return false;
        }

        $contenido = '
          <p>Este es un mensaje de prueba del m&oacute;dulo de pre-inscripci&oacute;n en l&iacute;nea.</p>
          <p style="font-size:14px;">Si lo est&aacute; leyendo, la configuraci&oacute;n SMTP
             funciona correctamente y las notificaciones a los representantes se enviar&aacute;n
             sin problema.</p>
          <p style="font-size:13px;color:#6c757d;">Enviado el '
          . htmlspecialchars(preinsc_fecha_larga(), ENT_QUOTES, 'UTF-8')
          . ' a las ' . date('H:i') . '.</p>';

        return self::enviar(
            array($destino),
            'Prueba de configuración - Preinscripción UEE',
            self::plantilla('Prueba de configuraci&oacute;n', $contenido)
        );
    }
}
