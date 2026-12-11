<?php
/**
 * =====================================================================
 *  InscripcionesUEE
 *  secretaria_cita_dece_inscripcion.php
 *  Cita DECE para la inscripcion presencial (registrar_inscripcion.php)
 * =====================================================================
 *
 *  Caso: la familia NO uso la pre-inscripcion en linea y se acerca
 *  directamente a Secretaria. Secretaria registra al estudiante con
 *  registrar_inscripcion.php y, en el mismo formulario, le asigna la
 *  cita con el DECE en uno de los horarios que el DECE publica en
 *  "Horarios de Pre-Inscripcion".
 *
 *  - Usa los MISMOS horarios y cupos que la pre-inscripcion, asi el DECE
 *    no recibe mas personas de las que definio en cada franja.
 *  - El cupo se ocupa con un UPDATE condicional (atomico), igual que
 *    PreinscripcionHorario::reservar(): nunca SELECT -> IF -> INSERT.
 *  - La cita se guarda en `citas_dece` (estado 'pendiente'), igual que
 *    agendarCitaDECE(), por lo que aparece en dece_dashboard.php y sigue
 *    la logica actual (Registrar Entrevista, Subir Ficha, Reagendar,
 *    Cancelar).
 *  - El correo al representante usa el mismo texto que
 *    agendar_cita_dece.php. Si el correo falla, la cita queda igual.
 *
 *  No incluye los archivos del modulo de pre-inscripcion ni modifica
 *  clases.php. Trabaja con la conexion $db de la pagina.
 * =====================================================================
 */

if (!function_exists('sci_horarios_disponibles')) {

    /**
     * Primera fecha en que Secretaria puede agendar la cita DECE (Y-m-d).
     * Misma regla que la pre-inscripcion en linea: margen minimo de 48
     * horas (2 dias). El domingo no hay labores: si la fecha resultante
     * cae en domingo pasa al lunes (viernes y sabado -> lunes siguiente).
     */
    function sci_fecha_minima_cita($hoy = null)
    {
        $base = $hoy ? strtotime($hoy) : strtotime(date('Y-m-d'));
        $min  = strtotime('+2 days', $base);
        if (date('N', $base) == 6 || date('N', $min) == 7) {
            $min = strtotime('next monday', $base);
        }
        return date('Y-m-d', $min);
    }

    /**
     * Franjas DECE activas, con cupo libre y a partir de 48 horas.
     * Mismo criterio que PreinscripcionHorario::disponibles().
     *
     * @return array  Filas: id, fecha, hora_inicio, hora_fin, cupos_libres
     */
    function sci_horarios_disponibles($db, $periodo_id)
    {
        if (!($db instanceof PDO)) {
            return array();
        }
        try {
            $sql = "SELECT h.id, h.fecha, h.hora_inicio, h.hora_fin, h.observacion,
                           (h.cupos_total - h.cupos_ocupados) AS cupos_libres
                      FROM preinscripcion_horarios h
                     WHERE h.activo = 1
                       AND h.cupos_ocupados < h.cupos_total
                       AND h.fecha >= :fmin
                       AND DAYOFWEEK(h.fecha) <> 1
                       AND (h.periodo_id = :periodo OR h.periodo_id IS NULL)
                     ORDER BY h.fecha ASC, h.hora_inicio ASC";
            $stmt = $db->prepare($sql);
            if ($stmt === false) {
                return array();
            }
            $stmt->bindValue(':periodo', (int)$periodo_id, PDO::PARAM_INT);
            $stmt->bindValue(':fmin', sci_fecha_minima_cita());
            if ($stmt->execute() === false) {
                return array();
            }
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($filas) ? $filas : array();
        } catch (Throwable $e) {
            error_log('sci_horarios_disponibles: ' . $e->getMessage());
            return array();
        }
    }

    /** "Lun 05/10/2027  10:00-10:30  (3 cupo(s))" para el select. */
    function sci_etiqueta_horario(array $h)
    {
        $dias = array('Dom', 'Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab');
        $t = strtotime($h['fecha']);
        return $dias[(int)date('w', $t)] . ' ' . date('d/m/Y', $t) . '  '
             . substr($h['hora_inicio'], 0, 5) . '-' . substr($h['hora_fin'], 0, 5)
             . '  (' . (int)$h['cupos_libres'] . ' cupo(s))';
    }

    /**
     * Ocupa un cupo del horario y crea la cita pendiente en citas_dece.
     * Todo en una transaccion: o se hacen ambas cosas o ninguna.
     *
     * @return array  array('ok'=>bool, 'motivo'=>string, 'fecha'=>..., 'hora'=>..., 'hora_fin'=>...)
     */
    function sci_asignar_cita($db, $estudiante_id, $horario_id)
    {
        $estudiante_id = (int)$estudiante_id;
        $horario_id    = (int)$horario_id;

        if (!($db instanceof PDO) || $estudiante_id <= 0 || $horario_id <= 0) {
            return array('ok' => false, 'motivo' => 'datos_invalidos');
        }

        // La conexion del sistema actual no lanza excepciones (modo
        // silencioso en PHP 7.4). Se activan solo durante esta operacion
        // para que cualquier fallo revierta la transaccion.
        $modo_anterior = $db->getAttribute(PDO::ATTR_ERRMODE);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $resultado = array('ok' => false, 'motivo' => 'error');

        try {
            $db->beginTransaction();

            // 1. El estudiante no debe tener ya una cita (misma regla que
            //    guardar_cita_dece.php).
            $stmt = $db->prepare('SELECT COUNT(*) FROM citas_dece WHERE estudiante_id = :id');
            $stmt->execute(array(':id' => $estudiante_id));
            if ((int)$stmt->fetchColumn() > 0) {
                $db->rollBack();
                $resultado = array('ok' => false, 'motivo' => 'ya_tiene_cita');
            } else {
                // 2. Incremento condicional: aqui se resuelve la concurrencia.
                $upd = $db->prepare(
                    'UPDATE preinscripcion_horarios
                        SET cupos_ocupados = cupos_ocupados + 1
                      WHERE id = :id
                        AND activo = 1
                        AND fecha >= :fmin
                        AND DAYOFWEEK(fecha) <> 1
                        AND cupos_ocupados < cupos_total'
                );
                $upd->execute(array(':id' => $horario_id, ':fmin' => sci_fecha_minima_cita()));

                if ($upd->rowCount() === 0) {
                    $db->rollBack();
                    $resultado = array('ok' => false, 'motivo' => 'sin_cupo');
                } else {
                    $sel = $db->prepare(
                        'SELECT fecha, hora_inicio, hora_fin FROM preinscripcion_horarios WHERE id = :id'
                    );
                    $sel->execute(array(':id' => $horario_id));
                    $h = $sel->fetch(PDO::FETCH_ASSOC);

                    // 3. La cita, igual que agendarCitaDECE().
                    $db->prepare(
                        "INSERT INTO citas_dece (estudiante_id, fecha_hora, estado)
                         VALUES (:estudiante, :fecha_hora, 'pendiente')"
                    )->execute(array(
                        ':estudiante' => $estudiante_id,
                        ':fecha_hora' => $h['fecha'] . ' ' . $h['hora_inicio'],
                    ));
                    $cita_id = (int)$db->lastInsertId();

                    $db->commit();

                    $resultado = array(
                        'ok'       => true,
                        'motivo'   => '',
                        'cita_id'  => $cita_id,
                        'fecha'    => $h['fecha'],
                        'hora'     => substr($h['hora_inicio'], 0, 5),
                        'hora_fin' => substr($h['hora_fin'], 0, 5),
                    );

                    sci_auditar($db, $horario_id, $cita_id, $estudiante_id,
                                $h['fecha'] . ' ' . $h['hora_inicio']);
                }
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('sci_asignar_cita: ' . $e->getMessage());
            $resultado = array('ok' => false, 'motivo' => 'error');
        }

        $db->setAttribute(PDO::ATTR_ERRMODE, $modo_anterior);
        return $resultado;
    }

    /**
     * Deja constancia en la bitacora del modulo: explica por que el
     * contador de cupos de la franja subio sin una reserva en linea.
     * Si falla, no afecta a la cita (ya confirmada).
     */
    function sci_auditar($db, $horario_id, $cita_id, $estudiante_id, $fecha_hora)
    {
        try {
            $db->prepare(
                'INSERT INTO preinscripcion_auditoria
                     (preinscripcion_id, usuario_id, usuario_tipo, usuario_nombre,
                      accion, tabla_afectada, registro_id, estado_nuevo, observacion, ip, fecha_hora)
                 VALUES
                     (NULL, :uid, :tipo, :nombre,
                      \'cita_dece_inscripcion_directa\', \'citas_dece\', :cita, :nuevo, :obs, :ip, NOW())'
            )->execute(array(
                ':uid'    => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                ':tipo'   => isset($_SESSION['user_type']) ? $_SESSION['user_type'] : null,
                ':nombre' => isset($_SESSION['username']) ? $_SESSION['username'] : null,
                ':cita'   => (int)$cita_id,
                ':nuevo'  => $fecha_hora,
                ':obs'    => 'Inscripción presencial. Estudiante ' . (int)$estudiante_id
                             . ', horario ' . (int)$horario_id . ' (ocupa 1 cupo)',
                ':ip'     => isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : null,
            ));
        } catch (Throwable $e) {
            error_log('sci_auditar: ' . $e->getMessage());
        }
    }

    /** Texto del motivo de fallo para mostrar a Secretaria. */
    function sci_mensaje_error($motivo)
    {
        $textos = array(
            'sin_cupo'        => 'el horario elegido ya no está disponible (sin cupo o con menos de 48 horas de anticipación)',
            'ya_tiene_cita'   => 'el estudiante ya tiene una cita registrada',
            'datos_invalidos' => 'los datos de la cita no son válidos',
        );
        return isset($textos[$motivo]) ? $textos[$motivo] : 'ocurrió un error al guardarla';
    }

    /**
     * Correo al representante con el mismo contenido que envia
     * agendar_cita_dece.php. Nunca lanza excepciones.
     *
     * @return bool  true si se envio
     */
    function sci_enviar_correo($db, $estudiante_id, $fecha, $hora)
    {
        try {
            $stmt = $db->prepare(
                'SELECT nombres, apellidos, curso_ingreso, email_padre, email_madre FROM estudiantes WHERE id = :id'
            );
            if ($stmt === false || $stmt->execute(array(':id' => (int)$estudiante_id)) === false) {
                return false;
            }
            $e = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$e || (empty($e['email_padre']) && empty($e['email_madre']))) {
                return false;
            }

            if (!class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
                if (!is_file(__DIR__ . '/vendor/autoload.php')) {
                    return false;
                }
                require_once __DIR__ . '/vendor/autoload.php';
            }

            // Credenciales: las del modulo si existe su configuracion
            // (un solo lugar); si no, las mismas del sistema actual.
            $config = array(
                'host' => 'smtp.office365.com', 'puerto' => 587,
                'usuario' => 'correo@ejemplo.edu.ec',
                'password' => 'CAMBIAR_CLAVE', 'seguridad' => 'tls', 'timeout' => 12,
            );
            if (is_file(__DIR__ . '/preinscripcion_correo_config.php')) {
                require_once __DIR__ . '/preinscripcion_correo_config.php';
                if (function_exists('preinsc_correo_config')) {
                    $config = array_merge($config, preinsc_correo_config());
                }
            }

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $config['host'];
            $mail->Port       = (int)$config['puerto'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['usuario'];
            $mail->Password   = $config['password'];
            $mail->Timeout    = (int)$config['timeout'];
            if ($config['seguridad'] === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($config['seguridad'] === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->CharSet  = 'UTF-8';
            $mail->Encoding = 'base64';

            $mail->setFrom('correo@ejemplo.edu.ec', 'Secretaría UEE');
            if (!empty($e['email_padre'])) { $mail->addAddress($e['email_padre']); }
            if (!empty($e['email_madre'])) { $mail->addAddress($e['email_madre']); }

            $alumno = htmlspecialchars($e['nombres'] . ' ' . $e['apellidos'], ENT_QUOTES, 'UTF-8');
            $f      = htmlspecialchars($fecha, ENT_QUOTES, 'UTF-8');
            $hh     = htmlspecialchars($hora, ENT_QUOTES, 'UTF-8');

            // Temario de la evaluacion de conocimiento y avisos del correo.
            $t_ini = '';
            $t_eval = '';
            $t_fin = '';
            if (is_file(__DIR__ . '/temario_evaluacion.php')) {
                require_once __DIR__ . '/temario_evaluacion.php';
                $con_temario = temario_adjuntar($mail, isset($e['curso_ingreso']) ? $e['curso_ingreso'] : null);
                $t_ini  = temario_html_aviso_inicio();
                $t_eval = temario_aplica(isset($e['curso_ingreso']) ? $e['curso_ingreso'] : null) ? temario_html_evaluacion($con_temario) : '';
                $t_fin  = temario_html_aviso_final();
            }

            $mail->isHTML(true);
            $mail->Subject = 'UNIDAD EDUCATIVA FISCOMISIONAL EJEMPLO - Cita DECE Agendada';
            $mail->Body = "<html><head><meta charset='UTF-8'></head><body>
                {$t_ini}
                <p>Estimado Padre de Familia.</p>
                <p><br />Nos complace mucho recibir la inscripci&oacute;n de su representado en la Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;. Sabemos lo importante que es para ustedes el proceso de educaci&oacute;n de sus hijos, y estamos emocionados de que nos hayan elegido como una opci&oacute;n para acompa&ntilde;arlos en esta etapa.<br />Continuando con nuestro proceso de admisi&oacute;n se ha agendado su cita para la Entrevista con el DECE.</p>
                <p><br /><strong>DETALLE DE FECHA Y HORA.</strong></p>
                <table style='height: 69px;' width='528' border='1'><tbody>
                <tr>
                <td style='width: 200px; text-align: center;'><strong>Alumno</strong></td>
                <td style='width: 200px; text-align: center;'><strong>Fecha</strong></td>
                <td style='width: 200px; text-align: center;'><strong>Hora</strong></td>
                </tr>
                <tr>
                <td style='width: 200px; text-align: center;'>{$alumno}</td>
                <td style='width: 200px; text-align: center;'>{$f}</td>
                <td style='width: 200px; text-align: center;'>{$hh}</td>
                </tr>
                </tbody></table>
                {$t_eval}
                <p><br />Nuestro equipo est&aacute; comprometido en ofrecer un ambiente acad&eacute;mico que promueve el crecimiento, el aprendizaje y el desarrollo integral de cada estudiante.</p>
                <p>A medida que avanza el proceso de admisi&oacute;n, estaremos atentos para brindarles toda la informaci&oacute;n y asistencia que necesiten.</p>
                {$t_fin}
                <p>Con afecto,</p>
                <p><strong>Dpto. de Secretar&iacute;a</strong><br /><strong>Unidad Educativa Fiscomisional &ldquo;Ejemplo&rdquo;</strong></p>
                <p><strong>CONTACTO:</strong><br /><strong>Wsp:</strong> 0990000000<br /><strong>Email:</strong> correo@ejemplo.edu.ec &ndash; correo@ejemplo.edu.ec<br /></p>
                <p>Este correo ha sido generado de forma autom&aacute;tica. Por favor, NO RESPONDA a esta direcci&oacute;n.</p>
                <h6><span style='color: #ff0000;'><strong>ATENCI&Oacute;N:</strong> Este mensaje no se puede responder. Si responde no llegar&aacute; al remitente debido a que el centro ha deshabilitado la opci&oacute;n de responder a estos correos. Cualquier duda p&oacute;ngase en contacto&nbsp;con&nbsp;su&nbsp;centro.</span></h6>
                </body></html>";

            $mail->send();
            return true;

        } catch (Throwable $ex) {
            error_log('sci_enviar_correo: ' . $ex->getMessage());
            return false;
        }
    }
}
