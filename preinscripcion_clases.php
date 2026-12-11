<?php
/**
 * =====================================================================
 *  InscripcionesUEE - Modulo PRE-INSCRIPCION EN LINEA
 *  preinscripcion_clases.php  -  Logica de negocio
 * =====================================================================
 *
 *  clases.php NO se modifica. Todo lo del modulo vive aqui.
 *
 *  Clases:
 *    PreinscripcionConfig     Parametros administrables
 *    PreinscripcionAuditoria  Bitacora
 *    Preinscripcion           Solicitud (cabecera, personas, estudiantes)
 *    PreinscripcionHorario    Franjas y reservas (control de concurrencia)
 *    PreinscripcionPromotor   Traspaso a la tabla `estudiantes`
 * =====================================================================
 */

require_once __DIR__ . '/preinscripcion_helpers.php';


/* =====================================================================
 *  PreinscripcionConfig
 * ===================================================================== */
class PreinscripcionConfig
{
    private static $cache = null;

    /** Carga toda la configuracion una sola vez por peticion. */
    private static function cargar()
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = array();
        try {
            $stmt = preinsc_db()->query('SELECT clave, valor FROM preinscripcion_config');
            foreach ($stmt->fetchAll() as $fila) {
                self::$cache[$fila['clave']] = $fila['valor'];
            }
        } catch (Exception $e) {
            preinsc_log('Error al leer la configuracion: ' . $e->getMessage());
        }
    }

    public static function obtener($clave, $porDefecto = null)
    {
        self::cargar();
        return array_key_exists($clave, self::$cache) ? self::$cache[$clave] : $porDefecto;
    }

    public static function entero($clave, $porDefecto = 0)
    {
        return (int)self::obtener($clave, $porDefecto);
    }

    public static function decimal($clave, $porDefecto = 0.0)
    {
        return (float)self::obtener($clave, $porDefecto);
    }

    public static function booleano($clave, $porDefecto = false)
    {
        $valor = self::obtener($clave, $porDefecto ? '1' : '0');
        return in_array((string)$valor, array('1', 'true', 'si', 'SI'), true);
    }

    public static function json($clave, $porDefecto = array())
    {
        $valor = self::obtener($clave, null);
        if ($valor === null || $valor === '') {
            return $porDefecto;
        }
        $decodificado = json_decode($valor, true);
        return is_array($decodificado) ? $decodificado : $porDefecto;
    }

    /** Guarda un parametro y deja constancia en la auditoria. */
    public static function guardar($clave, $valor, $usuario_id = null)
    {
        $sql = 'INSERT INTO preinscripcion_config (clave, valor, actualizado_por, fecha_actualizacion)
                VALUES (:clave, :valor, :usuario, NOW())
                ON DUPLICATE KEY UPDATE
                    valor = VALUES(valor),
                    actualizado_por = VALUES(actualizado_por),
                    fecha_actualizacion = VALUES(fecha_actualizacion)';
        $stmt = preinsc_db()->prepare($sql);
        $stmt->execute(array(
            ':clave'   => $clave,
            ':valor'   => is_array($valor) ? json_encode($valor, JSON_UNESCAPED_UNICODE) : (string)$valor,
            ':usuario' => $usuario_id,
        ));
        self::$cache = null;
        return true;
    }

    // --- Accesos con nombre, para no repetir claves por el codigo ---

    public static function abierta()          { return self::booleano('preinscripcion_abierta', true); }
    public static function valorUnitario()    { return self::decimal('valor_por_estudiante', 20.00); }
    public static function minEstudiantes()   { return max(1, self::entero('min_estudiantes', 1)); }
    public static function maxEstudiantes()   { return max(1, self::entero('max_estudiantes', 4)); }
    public static function gruposMax()        { return max(1, self::entero('grupos_max', 25)); }
    public static function diasExpiracion()   { return max(1, self::entero('dias_expiracion_borrador', 30)); }

    public static function cursosHabilitados()
    {
        return self::json('cursos_habilitados', array(
            'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', '5TO EGB',
            '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', '10MO EGB',
            '1ERO BGU', '2DO BGU', '3ERO BGU'
        ));
    }

    /**
     * Cursos en los que la escuela de procedencia es opcional.
     * PREPARATORIA es el primer grado de EGB en el catalogo del sistema.
     */
    public static function cursosSinProcedencia()
    {
        return self::json('cursos_sin_procedencia', array('INICIAL', 'PREPARATORIA'));
    }

    /** Solo las cuentas marcadas como activas. */
    public static function cuentasBancarias()
    {
        $cuentas = self::json('cuentas_bancarias', array());
        $activas = array();
        foreach ($cuentas as $cuenta) {
            if (!isset($cuenta['activa']) || $cuenta['activa']) {
                $activas[] = $cuenta;
            }
        }
        return $activas;
    }

    public static function comprobanteMaxBytes()
    {
        return self::entero('comprobante_max_mb', 5) * 1048576;
    }

    public static function comprobanteExtensiones()
    {
        return self::json('comprobante_extensiones', array('pdf', 'jpg', 'jpeg', 'png'));
    }

    public static function comprobanteMimes()
    {
        return self::json('comprobante_mimes', array('application/pdf', 'image/jpeg', 'image/png'));
    }
}


/* =====================================================================
 *  PreinscripcionAuditoria
 * ===================================================================== */
class PreinscripcionAuditoria
{
    /**
     * Registra una accion.
     *
     * Se pasa la conexion explicitamente para que la escritura ocurra
     * DENTRO de la misma transaccion que la accion auditada: si la
     * operacion se revierte, la bitacora tambien.
     *
     * @param PDO   $conn
     * @param array $datos
     */
    public static function registrar(PDO $conn, array $datos)
    {
        $usuario = preinsc_usuario_actual();

        $sql = 'INSERT INTO preinscripcion_auditoria
                    (preinscripcion_id, usuario_id, usuario_tipo, usuario_nombre,
                     accion, tabla_afectada, registro_id,
                     estado_anterior, estado_nuevo, observacion, ip, fecha_hora)
                VALUES
                    (:preinscripcion_id, :usuario_id, :usuario_tipo, :usuario_nombre,
                     :accion, :tabla, :registro_id,
                     :anterior, :nuevo, :observacion, :ip, NOW())';

        try {
            $stmt = $conn->prepare($sql);
            $stmt->execute(array(
                ':preinscripcion_id' => isset($datos['preinscripcion_id']) ? $datos['preinscripcion_id'] : null,
                ':usuario_id'        => isset($datos['usuario_id']) ? $datos['usuario_id'] : $usuario['id'],
                ':usuario_tipo'      => isset($datos['usuario_tipo']) ? $datos['usuario_tipo'] : $usuario['tipo'],
                ':usuario_nombre'    => isset($datos['usuario_nombre']) ? $datos['usuario_nombre'] : $usuario['nombre'],
                ':accion'            => $datos['accion'],
                ':tabla'             => isset($datos['tabla_afectada']) ? $datos['tabla_afectada'] : null,
                ':registro_id'       => isset($datos['registro_id']) ? $datos['registro_id'] : null,
                ':anterior'          => isset($datos['estado_anterior']) ? $datos['estado_anterior'] : null,
                ':nuevo'             => isset($datos['estado_nuevo']) ? $datos['estado_nuevo'] : null,
                ':observacion'       => isset($datos['observacion']) ? $datos['observacion'] : null,
                ':ip'                => preinsc_ip(),
            ));
        } catch (Exception $e) {
            // Una bitacora que falla no debe tumbar la operacion principal,
            // pero si debe quedar registrada en el log del servidor.
            preinsc_log('Fallo al auditar (' . $datos['accion'] . '): ' . $e->getMessage());
        }
    }

    /** Historial de una solicitud, del mas reciente al mas antiguo. */
    public static function historial($preinscripcion_id, $limite = 100)
    {
        $sql = 'SELECT * FROM preinscripcion_auditoria
                 WHERE preinscripcion_id = :id
                 ORDER BY fecha_hora DESC, id DESC
                 LIMIT ' . (int)$limite;
        $stmt = preinsc_db()->prepare($sql);
        $stmt->execute(array(':id' => $preinscripcion_id));
        return $stmt->fetchAll();
    }
}


/* =====================================================================
 *  Preinscripcion
 * ===================================================================== */
class Preinscripcion
{
    private $conn;

    public function __construct(PDO $conn = null)
    {
        $this->conn = ($conn === null) ? preinsc_db() : $conn;
    }

    /* ---------------------------------------------------------------
     *  Creacion y recuperacion
     * --------------------------------------------------------------- */

    /**
     * Crea un borrador y devuelve la fila completa.
     * El codigo se asigna mas tarde (al confirmar el resumen).
     */
    public function crearBorrador($periodo_id = null)
    {
        $token = preinsc_generar_token();

        $sql = 'INSERT INTO preinscripciones
                    (token_acceso, periodo_id, estado_general, paso_actual,
                     valor_unitario, ip_origen, user_agent, fecha_creacion)
                VALUES
                    (:token, :periodo, \'borrador\', 1,
                     :valor, :ip, :ua, NOW())';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute(array(
            ':token'   => $token,
            ':periodo' => $periodo_id,
            ':valor'   => PreinscripcionConfig::valorUnitario(),
            ':ip'      => preinsc_ip(),
            ':ua'      => preinsc_user_agent(),
        ));

        $id = (int)$this->conn->lastInsertId();

        PreinscripcionAuditoria::registrar($this->conn, array(
            'preinscripcion_id' => $id,
            'usuario_tipo'      => 'publico',
            'accion'            => 'crear_borrador',
            'tabla_afectada'    => 'preinscripciones',
            'registro_id'       => $id,
            'estado_nuevo'      => 'borrador',
        ));

        return $this->obtenerPorId($id);
    }

    public function obtenerPorId($id)
    {
        $stmt = $this->conn->prepare('SELECT * FROM preinscripciones WHERE id = :id');
        $stmt->execute(array(':id' => (int)$id));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    public function obtenerPorToken($token)
    {
        if (!preinsc_token_valido($token)) {
            return null;
        }
        $stmt = $this->conn->prepare('SELECT * FROM preinscripciones WHERE token_acceso = :t');
        $stmt->execute(array(':t' => $token));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    public function obtenerPorCodigo($codigo)
    {
        $stmt = $this->conn->prepare('SELECT * FROM preinscripciones WHERE codigo = :c');
        $stmt->execute(array(':c' => $codigo));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    /** Solicitud completa: cabecera + personas + estudiantes + comprobante + visita. */
    public function obtenerCompleta($id)
    {
        $solicitud = $this->obtenerPorId($id);
        if (!$solicitud) {
            return null;
        }
        $solicitud['personas']    = $this->obtenerPersonas($id);
        $solicitud['estudiantes'] = $this->obtenerEstudiantes($id);
        $solicitud['comprobante'] = $this->obtenerComprobanteVigente($id);
        $solicitud['visita']      = $this->obtenerVisita($id);
        return $solicitud;
    }

    /* ---------------------------------------------------------------
     *  Personas (representante / madre / padre)
     * --------------------------------------------------------------- */

    public function obtenerPersonas($preinscripcion_id)
    {
        $sql = "SELECT * FROM preinscripcion_personas
                 WHERE preinscripcion_id = :id
                 ORDER BY FIELD(tipo, 'representante', 'madre', 'padre')";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute(array(':id' => (int)$preinscripcion_id));

        $personas = array();
        foreach ($stmt->fetchAll() as $fila) {
            $personas[$fila['tipo']] = $fila;
        }
        return $personas;
    }

    public function obtenerRepresentante($preinscripcion_id)
    {
        $personas = $this->obtenerPersonas($preinscripcion_id);
        return isset($personas['representante']) ? $personas['representante'] : null;
    }

    /**
     * Guarda representante, madre y padre en una transaccion.
     * Un tipo ausente en $personas se elimina (el usuario lo desmarco).
     *
     * @param int   $preinscripcion_id
     * @param array $personas  array('representante'=>array(...), 'madre'=>..., 'padre'=>...)
     */
    public function guardarPersonas($preinscripcion_id, array $personas, array $sin_datos = null)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $tipos = array('representante', 'madre', 'padre');
        $propia = !$this->conn->inTransaction();

        if ($propia) {
            $this->conn->beginTransaction();
        }

        try {
            foreach ($tipos as $tipo) {
                if (empty($personas[$tipo])) {
                    $del = $this->conn->prepare(
                        'DELETE FROM preinscripcion_personas
                          WHERE preinscripcion_id = :id AND tipo = :tipo'
                    );
                    $del->execute(array(':id' => $preinscripcion_id, ':tipo' => $tipo));
                    continue;
                }

                $d = $personas[$tipo];

                $sql = 'INSERT INTO preinscripcion_personas
                            (preinscripcion_id, tipo, nombres, apellidos, fecha_nacimiento,
                             cedula, email, telefono, parentesco, fecha_creacion)
                        VALUES
                            (:id, :tipo, :nombres, :apellidos, :nacimiento,
                             :cedula, :email, :telefono, :parentesco, NOW())
                        ON DUPLICATE KEY UPDATE
                            nombres          = VALUES(nombres),
                            apellidos        = VALUES(apellidos),
                            fecha_nacimiento = VALUES(fecha_nacimiento),
                            cedula           = VALUES(cedula),
                            email            = VALUES(email),
                            telefono         = VALUES(telefono),
                            parentesco       = VALUES(parentesco)';

                $stmt = $this->conn->prepare($sql);
                $stmt->execute(array(
                    ':id'         => $preinscripcion_id,
                    ':tipo'       => $tipo,
                    ':nombres'    => preinsc_mayusculas($d['nombres']),
                    ':apellidos'  => preinsc_mayusculas($d['apellidos']),
                    ':nacimiento' => !empty($d['fecha_nacimiento']) ? $d['fecha_nacimiento'] : null,
                    ':cedula'     => !empty($d['cedula']) ? preinsc_solo_digitos($d['cedula']) : null,
                    ':email'      => !empty($d['email']) ? strtolower(trim($d['email'])) : null,
                    ':telefono'   => !empty($d['telefono']) ? preinsc_solo_digitos($d['telefono']) : null,
                    ':parentesco' => !empty($d['parentesco']) ? preinsc_mayusculas($d['parentesco']) : null,
                ));
            }

            // v3: registra si los datos de mama o papa no fueron
            // proporcionados, y el motivo. No se inventan datos.
            if ($sin_datos !== null) {
                $this->conn->prepare(
                    'UPDATE preinscripciones
                        SET madre_sin_datos = :ms, madre_sin_datos_motivo = :mm,
                            padre_sin_datos = :ps, padre_sin_datos_motivo = :pm
                      WHERE id = :id'
                )->execute(array(
                    ':ms' => empty($sin_datos['madre']) ? 0 : 1,
                    ':mm' => empty($sin_datos['madre']) ? null : $sin_datos['madre'],
                    ':ps' => empty($sin_datos['padre']) ? 0 : 1,
                    ':pm' => empty($sin_datos['padre']) ? null : $sin_datos['padre'],
                    ':id' => $preinscripcion_id,
                ));
            }

            $this->actualizarPaso($preinscripcion_id, 2);

            if ($propia) {
                $this->conn->commit();
            }
            return true;

        } catch (Exception $e) {
            if ($propia && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('guardarPersonas: ' . $e->getMessage());
            throw $e;
        }
    }

    /* ---------------------------------------------------------------
     *  Estudiantes
     * --------------------------------------------------------------- */

    public function obtenerEstudiantes($preinscripcion_id)
    {
        $stmt = $this->conn->prepare(
            'SELECT * FROM preinscripcion_estudiantes
              WHERE preinscripcion_id = :id ORDER BY orden ASC'
        );
        $stmt->execute(array(':id' => (int)$preinscripcion_id));
        return $stmt->fetchAll();
    }

    /**
     * Reemplaza la lista de estudiantes y recalcula el valor a pagar.
     * Se borra e inserta porque el usuario puede cambiar la cantidad de
     * hijos mientras esta en borrador.
     */
    public function guardarEstudiantes($preinscripcion_id, array $lista)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $propia = !$this->conn->inTransaction();

        if ($propia) {
            $this->conn->beginTransaction();
        }

        try {
            // Bloquea la solicitud: evita que dos pestanias del mismo
            // navegador guarden listas distintas a la vez.
            $lock = $this->conn->prepare('SELECT id FROM preinscripciones WHERE id = :id FOR UPDATE');
            $lock->execute(array(':id' => $preinscripcion_id));

            $del = $this->conn->prepare(
                'DELETE FROM preinscripcion_estudiantes WHERE preinscripcion_id = :id'
            );
            $del->execute(array(':id' => $preinscripcion_id));

            $sql = 'INSERT INTO preinscripcion_estudiantes
                        (preinscripcion_id, orden, nombres, apellidos, cedula, fecha_nacimiento,
                         escuela_procedencia, curso_ingreso, observacion, fecha_creacion)
                    VALUES
                        (:id, :orden, :nombres, :apellidos, :cedula, :nacimiento,
                         :escuela, :curso, :observacion, NOW())';
            $stmt = $this->conn->prepare($sql);

            $orden = 1;
            foreach ($lista as $e) {
                $stmt->execute(array(
                    ':id'          => $preinscripcion_id,
                    ':orden'       => $orden,
                    ':nombres'     => preinsc_mayusculas($e['nombres']),
                    ':apellidos'   => preinsc_mayusculas($e['apellidos']),
                    ':cedula'      => !empty($e['cedula']) ? $e['cedula'] : null,
                    ':nacimiento'  => !empty($e['fecha_nacimiento']) ? $e['fecha_nacimiento'] : null,
                    ':escuela'     => !empty($e['escuela_procedencia']) ? preinsc_mayusculas($e['escuela_procedencia']) : null,
                    ':curso'       => preinsc_mayusculas($e['curso_ingreso']),
                    ':observacion' => !empty($e['observacion']) ? $e['observacion'] : null,
                ));
                $orden++;
            }

            $cantidad = count($lista);
            $this->recalcularValores($preinscripcion_id, $cantidad);
            $this->actualizarPaso($preinscripcion_id, 3);

            if ($propia) {
                $this->conn->commit();
            }
            return true;

        } catch (Exception $e) {
            if ($propia && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('guardarEstudiantes: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Recalcula el total. El valor unitario NO se relee de la
     * configuracion: se usa el que quedo congelado al crear la
     * solicitud, para que un cambio de tarifa no altere solicitudes
     * ya emitidas.
     */
    private function recalcularValores($preinscripcion_id, $cantidad)
    {
        $sql = 'UPDATE preinscripciones
                   SET num_estudiantes = :cantidad,
                       valor_total = valor_unitario * :cantidad2
                 WHERE id = :id';
        $stmt = $this->conn->prepare($sql);
        $stmt->execute(array(
            ':cantidad'  => (int)$cantidad,
            ':cantidad2' => (int)$cantidad,
            ':id'        => (int)$preinscripcion_id,
        ));
    }

    /* ---------------------------------------------------------------
     *  Codigo de pre-inscripcion
     * --------------------------------------------------------------- */

    /**
     * Asigna el codigo PRE-AAAA-NNNNNN si aun no lo tiene.
     *
     * La numeracion sale de preinscripcion_secuencia mediante un UPDATE
     * atomico, nunca de SELECT MAX(), que es una condicion de carrera.
     */
    public function asignarCodigo($preinscripcion_id)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $propia = !$this->conn->inTransaction();

        if ($propia) {
            $this->conn->beginTransaction();
        }

        try {
            $stmt = $this->conn->prepare(
                'SELECT codigo FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $fila = $stmt->fetch();

            if (!$fila) {
                throw new RuntimeException('Solicitud no encontrada.');
            }
            if (!empty($fila['codigo'])) {
                if ($propia) { $this->conn->commit(); }
                return $fila['codigo'];
            }

            $anio = (int)date('Y');

            $upd = $this->conn->prepare(
                'UPDATE preinscripcion_secuencia SET ultimo = ultimo + 1 WHERE anio = :anio'
            );
            $upd->execute(array(':anio' => $anio));

            if ($upd->rowCount() === 0) {
                // Primer codigo del anio.
                $ins = $this->conn->prepare(
                    'INSERT IGNORE INTO preinscripcion_secuencia (anio, ultimo) VALUES (:anio, 0)'
                );
                $ins->execute(array(':anio' => $anio));
                $upd->execute(array(':anio' => $anio));
            }

            $sel = $this->conn->prepare(
                'SELECT ultimo FROM preinscripcion_secuencia WHERE anio = :anio'
            );
            $sel->execute(array(':anio' => $anio));
            $secuencia = (int)$sel->fetchColumn();

            $codigo = sprintf('PRE-%d-%06d', $anio, $secuencia);

            $set = $this->conn->prepare(
                'UPDATE preinscripciones SET codigo = :codigo WHERE id = :id'
            );
            $set->execute(array(':codigo' => $codigo, ':id' => $preinscripcion_id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'usuario_tipo'      => 'publico',
                'accion'            => 'asignar_codigo',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => $preinscripcion_id,
                'estado_nuevo'      => $codigo,
            ));

            if ($propia) {
                $this->conn->commit();
            }
            return $codigo;

        } catch (Exception $e) {
            if ($propia && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('asignarCodigo: ' . $e->getMessage());
            throw $e;
        }
    }

    /* ---------------------------------------------------------------
     *  Comprobantes
     * --------------------------------------------------------------- */

    public function obtenerComprobanteVigente($preinscripcion_id)
    {
        $stmt = $this->conn->prepare(
            'SELECT * FROM preinscripcion_comprobantes
              WHERE preinscripcion_id = :id AND vigente = 1
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(array(':id' => (int)$preinscripcion_id));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    public function obtenerComprobantes($preinscripcion_id)
    {
        $stmt = $this->conn->prepare(
            'SELECT * FROM preinscripcion_comprobantes
              WHERE preinscripcion_id = :id ORDER BY id DESC'
        );
        $stmt->execute(array(':id' => (int)$preinscripcion_id));
        return $stmt->fetchAll();
    }

    /**
     * Registra un comprobante. El anterior deja de ser vigente pero se
     * conserva: es evidencia de un movimiento economico.
     */
    public function registrarComprobante($preinscripcion_id, array $datos)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $propia = !$this->conn->inTransaction();

        if ($propia) {
            $this->conn->beginTransaction();
        }

        try {
            $this->conn->prepare(
                'UPDATE preinscripcion_comprobantes SET vigente = 0
                  WHERE preinscripcion_id = :id AND vigente = 1'
            )->execute(array(':id' => $preinscripcion_id));

            $sql = 'INSERT INTO preinscripcion_comprobantes
                        (preinscripcion_id, metodo_pago, banco_destino, numero_documento,
                         fecha_transferencia, valor_declarado,
                         nombre_original, nombre_archivo, ruta_relativa,
                         mime_real, extension, tamano_bytes, hash_sha256,
                         estado, vigente, ip_origen, fecha_subida)
                    VALUES
                        (:id, :metodo, :banco, :documento,
                         :fecha, :valor,
                         :original, :archivo, :ruta,
                         :mime, :extension, :tamano, :hash,
                         \'pendiente\', 1, :ip, NOW())';

            $stmt = $this->conn->prepare($sql);
            $stmt->execute(array(
                ':id'        => $preinscripcion_id,
                ':metodo'    => isset($datos['metodo_pago']) ? $datos['metodo_pago'] : 'transferencia',
                ':banco'     => isset($datos['banco_destino']) ? $datos['banco_destino'] : null,
                ':documento' => isset($datos['numero_documento']) ? $datos['numero_documento'] : null,
                ':fecha'     => !empty($datos['fecha_transferencia']) ? $datos['fecha_transferencia'] : null,
                ':valor'     => isset($datos['valor_declarado']) ? $datos['valor_declarado'] : null,
                ':original'  => $datos['nombre_original'],
                ':archivo'   => $datos['nombre_archivo'],
                ':ruta'      => $datos['ruta_relativa'],
                ':mime'      => $datos['mime_real'],
                ':extension' => $datos['extension'],
                ':tamano'    => $datos['tamano_bytes'],
                ':hash'      => $datos['hash_sha256'],
                ':ip'        => preinsc_ip(),
            ));

            $comprobante_id = (int)$this->conn->lastInsertId();

            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET estado_pago = \'comprobante_enviado\',
                        metodo_pago = :metodo
                  WHERE id = :id'
            )->execute(array(
                ':metodo' => isset($datos['metodo_pago']) ? $datos['metodo_pago'] : 'transferencia',
                ':id'     => $preinscripcion_id,
            ));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'usuario_tipo'      => 'publico',
                'accion'            => 'subir_comprobante',
                'tabla_afectada'    => 'preinscripcion_comprobantes',
                'registro_id'       => $comprobante_id,
                'estado_nuevo'      => 'comprobante_enviado',
            ));

            if ($propia) {
                $this->conn->commit();
            }
            return $comprobante_id;

        } catch (Exception $e) {
            if ($propia && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('registrarComprobante: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * ECONOMATO aprueba o rechaza el comprobante.
     * Es la unica via para cambiar estado_pago a aprobado/rechazado.
     */
    public function revisarComprobante($comprobante_id, $aprobado, $motivo = null)
    {
        $comprobante_id = (int)$comprobante_id;
        $usuario = preinsc_usuario_actual();

        if ($usuario['tipo'] !== 'economato') {
            throw new RuntimeException('Solo el perfil Departamento Financiero puede revisar comprobantes.');
        }
        if (!$aprobado && trim((string)$motivo) === '') {
            throw new InvalidArgumentException('Debe indicar el motivo del rechazo.');
        }

        $this->conn->beginTransaction();

        try {
            $stmt = $this->conn->prepare(
                'SELECT * FROM preinscripcion_comprobantes WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $comprobante_id));
            $comprobante = $stmt->fetch();

            if (!$comprobante) {
                throw new RuntimeException('Comprobante no encontrado.');
            }
            if (!$comprobante['vigente']) {
                throw new RuntimeException('Este comprobante fue reemplazado por uno más reciente.');
            }
            if ($comprobante['estado'] !== 'pendiente') {
                throw new RuntimeException('Este comprobante ya fue revisado.');
            }

            $nuevo = $aprobado ? 'aprobado' : 'rechazado';

            $this->conn->prepare(
                'UPDATE preinscripcion_comprobantes
                    SET estado = :estado, revisado_por = :usuario,
                        fecha_revision = NOW(), motivo_rechazo = :motivo
                  WHERE id = :id'
            )->execute(array(
                ':estado'  => $nuevo,
                ':usuario' => $usuario['id'],
                ':motivo'  => $aprobado ? null : trim($motivo),
                ':id'      => $comprobante_id,
            ));

            $this->conn->prepare(
                'UPDATE preinscripciones SET estado_pago = :estado WHERE id = :id'
            )->execute(array(
                ':estado' => $nuevo,
                ':id'     => $comprobante['preinscripcion_id'],
            ));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $comprobante['preinscripcion_id'],
                'accion'            => $aprobado ? 'aprobar_pago' : 'rechazar_pago',
                'tabla_afectada'    => 'preinscripcion_comprobantes',
                'registro_id'       => $comprobante_id,
                'estado_anterior'   => 'comprobante_enviado',
                'estado_nuevo'      => $nuevo,
                'observacion'       => $aprobado ? null : trim($motivo),
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * ECONOMATO registra el cobro PRESENCIAL de una solicitud que eligio
     * "deposito en ventanilla de la institucion".
     *
     * En ese flujo no existe comprobante que revisar: la familia paga en
     * la ventanilla (efectivo o tarjeta) y Economato deja constancia aqui
     * de que el pago fue recibido, o de que la solicitud sigue sin pago.
     *
     * Es la unica via -junto con revisarComprobante()- para cambiar
     * estado_pago. Secretaria sigue sin poder aceptar una solicitud cuyo
     * pago no este aprobado.
     *
     * @param  int   $preinscripcion_id
     * @param  bool  $pagado   true = pagado, false = sin pago
     * @param  array $datos    forma_pago (efectivo|tarjeta|otro),
     *                         numero_recibo, valor_recibido, motivo
     * @return bool
     */
    public function registrarPagoVentanilla($preinscripcion_id, $pagado, array $datos = array())
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $usuario = preinsc_usuario_actual();

        if ($usuario['tipo'] !== 'economato') {
            throw new RuntimeException('Solo el perfil Departamento Financiero puede registrar el pago en ventanilla.');
        }

        $motivo = isset($datos['motivo']) ? trim((string)$datos['motivo']) : '';
        if (!$pagado && $motivo === '') {
            throw new InvalidArgumentException('Debe indicar el motivo por el que la solicitud queda sin pago.');
        }

        $formas = array('efectivo', 'tarjeta', 'otro');
        $forma  = (isset($datos['forma_pago']) && in_array($datos['forma_pago'], $formas, true))
                ? $datos['forma_pago'] : 'efectivo';

        $recibo = isset($datos['numero_recibo']) ? preinsc_limpiar($datos['numero_recibo'], 50) : '';
        if ($recibo !== '' && !preg_match('/^[A-Za-z0-9\-\.\/ ]{1,50}$/', $recibo)) {
            throw new InvalidArgumentException('El número de recibo contiene caracteres no permitidos.');
        }

        $valor = null;
        if (isset($datos['valor_recibido']) && $datos['valor_recibido'] !== '') {
            $limpio = str_replace(',', '.', trim((string)$datos['valor_recibido']));
            if (!is_numeric($limpio) || (float)$limpio <= 0) {
                throw new InvalidArgumentException('El valor recibido no es válido.');
            }
            $valor = round((float)$limpio, 2);
        }

        $this->conn->beginTransaction();

        try {
            $stmt = $this->conn->prepare(
                'SELECT * FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $solicitud = $stmt->fetch();

            if (!$solicitud) {
                throw new RuntimeException('Solicitud no encontrada.');
            }
            if ($solicitud['estado_general'] !== 'registrada') {
                throw new RuntimeException('Solo se puede registrar el pago de solicitudes en estado registrada.');
            }
            if ($solicitud['metodo_pago'] !== 'ventanilla_institucion') {
                throw new RuntimeException(
                    'Esta solicitud no eligió depósito en ventanilla. Su pago se revisa desde el comprobante.'
                );
            }
            if ($solicitud['estado_pago'] === 'aprobado') {
                throw new RuntimeException('El pago de esta solicitud ya fue aprobado.');
            }

            // Si la familia llego a cargar un comprobante, ese es el camino
            // correcto: no se registra un cobro en ventanilla en paralelo.
            $vigente = $this->obtenerComprobanteVigente($preinscripcion_id);
            if ($vigente) {
                throw new RuntimeException(
                    'Esta solicitud tiene un comprobante cargado. Reviselo desde el boton Revisar.'
                );
            }

            $nuevo = $pagado ? 'aprobado' : 'rechazado';

            // La referencia queda en la cabecera para que se vea de un
            // vistazo; el detalle completo va a la bitacora.
            $referencia = null;
            if ($pagado) {
                $referencia = 'VENTANILLA ' . strtoupper($forma);
                if ($recibo !== '') { $referencia .= ' REC. ' . $recibo; }
                $referencia = substr($referencia, 0, 100);
            }

            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET estado_pago = :estado,
                        referencia_externa = COALESCE(:referencia, referencia_externa)
                  WHERE id = :id'
            )->execute(array(
                ':estado'     => $nuevo,
                ':referencia' => $referencia,
                ':id'         => $preinscripcion_id,
            ));

            $detalle = array();
            if ($pagado) {
                $detalle[] = 'Forma de pago: ' . $forma;
                if ($recibo !== '') { $detalle[] = 'Recibo: ' . $recibo; }
                if ($valor !== null) {
                    $detalle[] = 'Valor recibido: ' . number_format($valor, 2, '.', '');
                    if (abs($valor - (float)$solicitud['valor_total']) > 0.001) {
                        $detalle[] = 'ATENCION: no coincide con el total de '
                                   . number_format((float)$solicitud['valor_total'], 2, '.', '');
                    }
                }
            }
            if ($motivo !== '') { $detalle[] = 'Observacion: ' . $motivo; }

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'accion'            => $pagado ? 'registrar_pago_ventanilla' : 'rechazar_pago_ventanilla',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => $preinscripcion_id,
                'estado_anterior'   => $solicitud['estado_pago'],
                'estado_nuevo'      => $nuevo,
                'observacion'       => implode(' | ', $detalle),
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Detecta si el mismo archivo ya fue usado en otra solicitud. */
    public function comprobanteDuplicado($hash, $excluir_preinscripcion_id = 0)
    {
        $stmt = $this->conn->prepare(
            'SELECT c.id, c.preinscripcion_id, p.codigo
               FROM preinscripcion_comprobantes c
               JOIN preinscripciones p ON p.id = c.preinscripcion_id
              WHERE c.hash_sha256 = :hash
                AND c.preinscripcion_id <> :excluir
              LIMIT 1'
        );
        $stmt->execute(array(':hash' => $hash, ':excluir' => (int)$excluir_preinscripcion_id));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    /* ---------------------------------------------------------------
     *  Visita
     * --------------------------------------------------------------- */

    public function obtenerVisita($preinscripcion_id)
    {
        $sql = 'SELECT r.*, h.fecha, h.hora_inicio, h.hora_fin, h.observacion AS observacion_horario
                  FROM preinscripcion_reservas r
                  JOIN preinscripcion_horarios h ON h.id = r.horario_id
                 WHERE r.preinscripcion_id = :id
                 LIMIT 1';
        $stmt = $this->conn->prepare($sql);
        $stmt->execute(array(':id' => (int)$preinscripcion_id));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    /* ---------------------------------------------------------------
     *  Estado del proceso
     * --------------------------------------------------------------- */

    public function actualizarPaso($preinscripcion_id, $paso)
    {
        $stmt = $this->conn->prepare(
            'UPDATE preinscripciones
                SET paso_actual = GREATEST(paso_actual, :paso)
              WHERE id = :id AND estado_general = \'borrador\''
        );
        $stmt->execute(array(':paso' => (int)$paso, ':id' => (int)$preinscripcion_id));
    }

    /**
     * Registra la aceptacion virtual del consentimiento LOPDP.
     *
     * Es idempotente: si ya estaba aceptado no se sobrescribe la fecha,
     * porque el dato que interesa es cuando lo acepto por primera vez.
     *
     * @param  int    $preinscripcion_id
     * @param  string $version  plantilla y hash del documento mostrado
     * @return bool
     */
    public function aceptarConsentimiento($preinscripcion_id, $version = null)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $propia = !$this->conn->inTransaction();

        if ($propia) {
            $this->conn->beginTransaction();
        }

        try {
            $stmt = $this->conn->prepare(
                'SELECT consentimiento_aceptado FROM preinscripciones
                  WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $ya = $stmt->fetchColumn();

            if ($ya === false) {
                throw new RuntimeException('Solicitud no encontrada.');
            }

            if ((int)$ya === 1) {
                if ($propia) { $this->conn->commit(); }
                return true;
            }

            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET consentimiento_aceptado = 1,
                        consentimiento_fecha = NOW(),
                        consentimiento_version = :version
                  WHERE id = :id'
            )->execute(array(
                ':version' => $version,
                ':id'      => $preinscripcion_id,
            ));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'usuario_tipo'      => 'publico',
                'accion'            => 'aceptar_consentimiento',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => $preinscripcion_id,
                'estado_nuevo'      => 'aceptado',
                'observacion'       => $version,
            ));

            if ($propia) {
                $this->conn->commit();
            }
            return true;

        } catch (Exception $e) {
            if ($propia && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('aceptarConsentimiento: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Cierra el proceso EN LINEA de una solicitud que pagara
     * presencialmente en la institucion (deposito en ventanilla).
     *
     * A diferencia del flujo con transferencia, aqui no hay comprobante
     * ni reserva de visita: la solicitud queda registrada con el pago
     * pendiente y sera Secretaria quien agende la visita despues de que
     * Economato valide el pago en ventanilla.
     *
     * @return bool true si la solicitud paso a 'registrada'
     */
    public function finalizarPresencial($preinscripcion_id)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $this->conn->beginTransaction();

        try {
            $stmt = $this->conn->prepare(
                'SELECT codigo, estado_general, consentimiento_aceptado
                   FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $fila = $stmt->fetch();

            if (!$fila) {
                throw new RuntimeException('Solicitud no encontrada.');
            }
            if (empty($fila['codigo'])) {
                throw new RuntimeException('Debe confirmar primero el resumen de su solicitud.');
            }
            if ($fila['estado_general'] !== 'borrador') {
                throw new RuntimeException('Esta solicitud ya fue registrada.');
            }
            // No se permite una solicitud finalizada sin consentimiento.
            if ((int)$fila['consentimiento_aceptado'] !== 1) {
                throw new RuntimeException(
                    'Debe leer y aceptar el Consentimiento de Protección de Datos para continuar.'
                );
            }

            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET metodo_pago = \'ventanilla_institucion\',
                        estado_general = \'registrada\',
                        estado_pago = \'pendiente\',
                        estado_visita = \'sin_agendar\',
                        fecha_registro = NOW(),
                        paso_actual = 7
                  WHERE id = :id AND estado_general = \'borrador\''
            )->execute(array(':id' => $preinscripcion_id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'usuario_tipo'      => 'publico',
                'accion'            => 'registrar_preinscripcion_presencial',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => $preinscripcion_id,
                'estado_anterior'   => 'borrador',
                'estado_nuevo'      => 'registrada / pago presencial',
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Cierra el proceso publico: borrador -> registrada. */
    public function marcarRegistrada($preinscripcion_id)
    {
        $stmt = $this->conn->prepare(
            'UPDATE preinscripciones
                SET estado_general = \'registrada\',
                    fecha_registro = NOW(),
                    paso_actual = 7
              WHERE id = :id AND estado_general = \'borrador\''
        );
        $stmt->execute(array(':id' => (int)$preinscripcion_id));

        if ($stmt->rowCount() > 0) {
            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => (int)$preinscripcion_id,
                'usuario_tipo'      => 'publico',
                'accion'            => 'registrar_preinscripcion',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => (int)$preinscripcion_id,
                'estado_anterior'   => 'borrador',
                'estado_nuevo'      => 'registrada',
            ));
            return true;
        }
        return false;
    }

    /**
     * SECRETARIA rechaza la solicitud.
     * (La aceptacion pasa por PreinscripcionPromotor, porque implica
     *  crear registros en `estudiantes`.)
     */
    public function rechazar($preinscripcion_id, $motivo)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'secretaria') {
            throw new RuntimeException('Solo el perfil Secretaría puede rechazar una solicitud.');
        }
        if (trim((string)$motivo) === '') {
            throw new InvalidArgumentException('Debe indicar el motivo del rechazo.');
        }

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                'SELECT estado_general, promovida FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => (int)$preinscripcion_id));
            $fila = $stmt->fetch();

            if (!$fila) {
                throw new RuntimeException('Solicitud no encontrada.');
            }
            if ($fila['promovida']) {
                throw new RuntimeException('La solicitud ya fue aceptada y promovida. Corrija desde el modulo de estudiantes.');
            }
            if ($fila['estado_general'] !== 'registrada') {
                throw new RuntimeException('Solo se pueden rechazar solicitudes en estado registrada.');
            }

            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET estado_general = \'rechazada\', motivo_rechazo = :motivo,
                        usuario_decide_id = :usuario, fecha_decision = NOW()
                  WHERE id = :id'
            )->execute(array(
                ':motivo'  => trim($motivo),
                ':usuario' => $usuario['id'],
                ':id'      => (int)$preinscripcion_id,
            ));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => (int)$preinscripcion_id,
                'accion'            => 'rechazar_preinscripcion',
                'tabla_afectada'    => 'preinscripciones',
                'registro_id'       => (int)$preinscripcion_id,
                'estado_anterior'   => 'registrada',
                'estado_nuevo'      => 'rechazada',
                'observacion'       => trim($motivo),
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Asigna el grupo a un estudiante pre-inscrito (SECRETARIA). */
    public function asignarGrupo($preinscripcion_estudiante_id, $grupo)
    {
        $usuario = preinsc_usuario_actual();
        // v3: la asignacion de grupo paso de Secretaria a Academico.
        if ($usuario['tipo'] !== 'academico') {
            throw new RuntimeException('Solo el perfil Académico puede asignar grupos.');
        }

        $grupo = trim((string)$grupo);
        $maximo = PreinscripcionConfig::gruposMax();
        if (!ctype_digit($grupo) || (int)$grupo < 1 || (int)$grupo > $maximo) {
            throw new InvalidArgumentException('Grupo inválido. Debe estar entre 1 y ' . $maximo . '.');
        }

        $stmt = $this->conn->prepare(
            'UPDATE preinscripcion_estudiantes
                SET grupo_asignado = :grupo
              WHERE id = :id AND estudiante_id IS NULL'
        );
        $stmt->execute(array(':grupo' => $grupo, ':id' => (int)$preinscripcion_estudiante_id));

        return $stmt->rowCount() > 0;
    }

    /* ---------------------------------------------------------------
     *  v3 - Perfil ACADEMICO
     * --------------------------------------------------------------- */

    /**
     * Estudiantes aceptados por Secretaria que ya tienen cita DECE
     * (pendiente o atendida): los de pre-inscripcion aceptada y los de
     * inscripcion directa en Secretaria. Es la lista de quienes deben pasar
     * a la evaluacion academica despues del DECE, y donde Academico asigna
     * el grupo a todos.
     */
    public function listarParaAcademico($periodo_id = null, $busqueda = '')
    {
        $sql = "SELECT e.id AS estudiante_id, e.nombres, e.apellidos, e.curso_ingreso, e.usuario_moodle,
                       e.grupo, e.estado AS estado_estudiante,
                       pe.cedula, p.id AS preinscripcion_id, p.codigo,
                       c.fecha_hora AS cita_fecha_hora, c.estado AS cita_estado
                  FROM estudiantes e
                  JOIN citas_dece c       ON c.id = (SELECT c2.id FROM citas_dece c2
                                                      WHERE c2.estudiante_id = e.id
                                                        AND c2.estado <> 'cancelada'
                                                      ORDER BY c2.id DESC LIMIT 1)
                  LEFT JOIN preinscripcion_estudiantes pe ON pe.estudiante_id = e.id
                  LEFT JOIN preinscripciones p            ON p.id = pe.preinscripcion_id
                 WHERE (pe.id IS NULL OR p.promovida = 1)";
        $params = array();
        if ($periodo_id) {
            $sql .= ' AND e.periodo_id = :periodo';
            $params[':periodo'] = (int)$periodo_id;
        }
        if ($busqueda !== '') {
            $sql .= ' AND (CONCAT(e.nombres, \' \', e.apellidos) LIKE :q OR IFNULL(pe.cedula, \'\') LIKE :q2
                           OR e.curso_ingreso LIKE :q3 OR IFNULL(p.codigo, \'\') LIKE :q4)';
            $termino = '%' . $busqueda . '%';
            $params[':q'] = $termino; $params[':q2'] = $termino;
            $params[':q3'] = $termino; $params[':q4'] = $termino;
        }
        $sql .= ' ORDER BY c.fecha_hora ASC, e.apellidos ASC';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $filas = $stmt->fetchAll();

        // Evaluacion academica ya registrada (tabla del sistema existente).
        // Si la tabla no existe en esta base, simplemente no se marca.
        $evaluados = array();
        if (!empty($filas)) {
            try {
                $ids = array_map('intval', array_column($filas, 'estudiante_id'));
                $ev = $this->conn->query(
                    'SELECT DISTINCT estudiante_id FROM evaluaciones_academicas
                      WHERE estudiante_id IN (' . implode(',', $ids) . ')'
                );
                foreach ($ev->fetchAll(PDO::FETCH_COLUMN) as $id_ev) {
                    $evaluados[(int)$id_ev] = true;
                }
            } catch (Exception $e) {
                // sin tabla de evaluaciones: se omite la marca
            }
        }
        foreach ($filas as &$f) {
            $f['evaluado'] = isset($evaluados[(int)$f['estudiante_id']]);
        }
        unset($f);

        return $filas;
    }

    /** Nombre del usuario interno, para la bitacora (Academico no guarda username en sesion). */
    private function nombreUsuarioInterno(array $usuario)
    {
        if (!empty($usuario['nombre'])) {
            return $usuario['nombre'];
        }
        try {
            $stmt = $this->conn->prepare(
                "SELECT CONCAT(nombre, ' ', apellido) FROM usuarios WHERE id = :id"
            );
            $stmt->execute(array(':id' => (int)$usuario['id']));
            $nombre = $stmt->fetchColumn();
            return $nombre ? $nombre : null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * ACADEMICO asigna o cambia el grupo de un estudiante que llego por
     * pre-inscripcion. Actualiza el registro oficial (`estudiantes`) y la
     * pre-inscripcion, y deja constancia en la bitacora.
     */
    public function asignarGrupoAcademico($estudiante_id, $grupo)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'academico') {
            throw new RuntimeException('Solo el perfil Académico puede asignar grupos.');
        }

        $grupo  = trim((string)$grupo);
        $maximo = PreinscripcionConfig::gruposMax();
        if (!ctype_digit($grupo) || (int)$grupo < 1 || (int)$grupo > $maximo) {
            throw new InvalidArgumentException('Grupo inválido. Debe estar entre 1 y ' . $maximo . '.');
        }

        $this->conn->beginTransaction();
        try {
            // Vale para estudiantes de pre-inscripcion y de inscripcion
            // directa: desde v3 Academico asigna el grupo a todos.
            $stmt = $this->conn->prepare(
                'SELECT e.id, e.grupo, pe.id AS pe_id, pe.preinscripcion_id
                   FROM estudiantes e
                   LEFT JOIN preinscripcion_estudiantes pe ON pe.estudiante_id = e.id
                  WHERE e.id = :id
                  FOR UPDATE'
            );
            $stmt->execute(array(':id' => (int)$estudiante_id));
            $fila = $stmt->fetch();

            if (!$fila) {
                throw new RuntimeException('Estudiante no encontrado.');
            }

            $this->conn->prepare('UPDATE estudiantes SET grupo = :g WHERE id = :id')
                       ->execute(array(':g' => $grupo, ':id' => (int)$estudiante_id));
            if (!empty($fila['pe_id'])) {
                $this->conn->prepare('UPDATE preinscripcion_estudiantes SET grupo_asignado = :g WHERE id = :id')
                           ->execute(array(':g' => $grupo, ':id' => (int)$fila['pe_id']));
            }

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => empty($fila['preinscripcion_id']) ? null : (int)$fila['preinscripcion_id'],
                'usuario_nombre'    => $this->nombreUsuarioInterno($usuario),
                'accion'            => 'asignar_grupo',
                'tabla_afectada'    => 'estudiantes',
                'registro_id'       => (int)$estudiante_id,
                'estado_anterior'   => ($fila['grupo'] === null || $fila['grupo'] === '') ? 'sin grupo' : 'Grupo ' . $fila['grupo'],
                'estado_nuevo'      => 'Grupo ' . $grupo,
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Deja constancia de que Academico consulto una credencial Moodle. */
    public function registrarConsultaMoodle($estudiante_id)
    {
        $usuario = preinsc_usuario_actual();
        $stmt = $this->conn->prepare(
            'SELECT preinscripcion_id FROM preinscripcion_estudiantes WHERE estudiante_id = :id'
        );
        $stmt->execute(array(':id' => (int)$estudiante_id));
        $pid = $stmt->fetchColumn();
        PreinscripcionAuditoria::registrar($this->conn, array(
            'preinscripcion_id' => $pid ? (int)$pid : null,
            'usuario_nombre'    => $this->nombreUsuarioInterno($usuario),
            'accion'            => 'ver_credencial_moodle',
            'tabla_afectada'    => 'estudiantes',
            'registro_id'       => (int)$estudiante_id,
        ));
        return true;
    }

    /* ---------------------------------------------------------------
     *  Listados internos
     * --------------------------------------------------------------- */

    /**
     * Listado con filtros para los modulos internos.
     *
     * @param array $filtros  busqueda, estado_general, estado_pago,
     *                        estado_visita, periodo_id, desde, hasta
     */
    /**
     * Construye la clausula WHERE compartida por listar() y contar().
     *
     * Las cadenas SQL usan comillas simples escapadas, no comillas
     * dobles: si algun dia el servidor arranca con el modo ANSI_QUOTES,
     * las comillas dobles pasarian a interpretarse como identificadores
     * y la consulta fallaria.
     *
     * @param array $filtros
     * @param array $params  se llena por referencia
     * @return string
     */
    private function construirWhere(array $filtros, array &$params)
    {
        $where  = array('p.estado_general <> \'borrador\'');
        $params = array();

        if (!empty($filtros['busqueda'])) {
            $where[] = '(p.codigo LIKE :q
                         OR EXISTS (SELECT 1 FROM preinscripcion_personas pe
                                     WHERE pe.preinscripcion_id = p.id
                                       AND (pe.cedula LIKE :q2
                                            OR CONCAT(pe.nombres, \' \', pe.apellidos) LIKE :q3))
                         OR EXISTS (SELECT 1 FROM preinscripcion_estudiantes es
                                     WHERE es.preinscripcion_id = p.id
                                       AND CONCAT(es.nombres, \' \', es.apellidos) LIKE :q4))';
            $termino = '%' . $filtros['busqueda'] . '%';
            $params[':q']  = $termino;
            $params[':q2'] = $termino;
            $params[':q3'] = $termino;
            $params[':q4'] = $termino;
        }

        foreach (array('estado_general', 'estado_pago', 'estado_visita') as $campo) {
            if (!empty($filtros[$campo])) {
                $where[] = 'p.' . $campo . ' = :' . $campo;
                $params[':' . $campo] = $filtros[$campo];
            }
        }

        if (!empty($filtros['periodo_id'])) {
            $where[] = 'p.periodo_id = :periodo';
            $params[':periodo'] = (int)$filtros['periodo_id'];
        }
        if (!empty($filtros['desde'])) {
            $where[] = 'DATE(p.fecha_registro) >= :desde';
            $params[':desde'] = $filtros['desde'];
        }
        if (!empty($filtros['hasta'])) {
            $where[] = 'DATE(p.fecha_registro) <= :hasta';
            $params[':hasta'] = $filtros['hasta'];
        }

        // Bandeja de Economato: comprobantes por revisar mas los cobros
        // en ventanilla que todavia no se han registrado.
        if (!empty($filtros['pendientes_economato'])) {
            $where[] = '(p.estado_pago = \'comprobante_enviado\'
                         OR (p.estado_pago = \'pendiente\'
                             AND p.metodo_pago = \'ventanilla_institucion\'))';
        }
        if (!empty($filtros['ventanilla_pendiente'])) {
            $where[] = '(p.estado_pago = \'pendiente\'
                         AND p.metodo_pago = \'ventanilla_institucion\')';
        }

        // Solo solicitudes con visita en una fecha concreta (uso del DECE).
        if (!empty($filtros['visita_fecha'])) {
            $where[] = 'h.fecha = :visita_fecha';
            $params[':visita_fecha'] = $filtros['visita_fecha'];
        }
        if (!empty($filtros['solo_con_visita'])) {
            $where[] = 'r.id IS NOT NULL';
        }

        return implode(' AND ', $where);
    }

    public function listar(array $filtros = array(), $limite = 25, $offset = 0)
    {
        $params = array();
        $where  = $this->construirWhere($filtros, $params);

        $sql = 'SELECT p.*,
                       (SELECT CONCAT(pe.nombres, \' \', pe.apellidos)
                          FROM preinscripcion_personas pe
                         WHERE pe.preinscripcion_id = p.id AND pe.tipo = \'representante\'
                         LIMIT 1) AS representante,
                       (SELECT pe.cedula FROM preinscripcion_personas pe
                         WHERE pe.preinscripcion_id = p.id AND pe.tipo = \'representante\'
                         LIMIT 1) AS representante_cedula,
                       (SELECT pe.telefono FROM preinscripcion_personas pe
                         WHERE pe.preinscripcion_id = p.id AND pe.tipo = \'representante\'
                         LIMIT 1) AS representante_telefono,
                       h.fecha AS visita_fecha,
                       h.hora_inicio AS visita_hora,
                       r.estado AS visita_estado
                  FROM preinscripciones p
                  LEFT JOIN preinscripcion_reservas r
                         ON r.preinscripcion_id = p.id AND r.estado <> \'cancelada\'
                  LEFT JOIN preinscripcion_horarios h ON h.id = r.horario_id
                 WHERE ' . $where . '
                 ORDER BY p.fecha_registro DESC, p.id DESC
                 LIMIT ' . (int)$limite . ' OFFSET ' . (int)$offset;

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** COUNT dedicado: no trae filas para contarlas. */
    public function contar(array $filtros = array())
    {
        $params = array();
        $where  = $this->construirWhere($filtros, $params);

        $sql = 'SELECT COUNT(DISTINCT p.id)
                  FROM preinscripciones p
                  LEFT JOIN preinscripcion_reservas r
                         ON r.preinscripcion_id = p.id AND r.estado <> \'cancelada\'
                  LEFT JOIN preinscripcion_horarios h ON h.id = r.horario_id
                 WHERE ' . $where;

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /** Comprobante por id, con el codigo de su solicitud. */
    public function obtenerComprobantePorId($comprobante_id)
    {
        $stmt = $this->conn->prepare(
            'SELECT c.*, p.codigo, p.valor_total, p.id AS preinscripcion
               FROM preinscripcion_comprobantes c
               JOIN preinscripciones p ON p.id = c.preinscripcion_id
              WHERE c.id = :id'
        );
        $stmt->execute(array(':id' => (int)$comprobante_id));
        $fila = $stmt->fetch();
        return $fila ? $fila : null;
    }

    /** Conteos por estado para las cabeceras de los modulos internos. */
    public function resumenEstados($periodo_id = null)
    {
        $sql = 'SELECT estado_general, estado_pago, estado_visita, COUNT(*) AS total
                  FROM preinscripciones
                 WHERE estado_general <> \'borrador\'';
        $params = array();
        if ($periodo_id) {
            $sql .= ' AND periodo_id = :periodo';
            $params[':periodo'] = (int)$periodo_id;
        }
        $sql .= ' GROUP BY estado_general, estado_pago, estado_visita';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);

        $resumen = array(
            'total' => 0, 'pago_pendiente' => 0, 'pago_aprobado' => 0,
            'pago_rechazado' => 0, 'por_revisar' => 0,
            'aceptadas' => 0, 'rechazadas' => 0, 'visitas_pendientes' => 0,
        );

        foreach ($stmt->fetchAll() as $f) {
            $n = (int)$f['total'];
            $resumen['total'] += $n;

            if ($f['estado_pago'] === 'comprobante_enviado') { $resumen['por_revisar']    += $n; }
            if ($f['estado_pago'] === 'pendiente')           { $resumen['pago_pendiente'] += $n; }
            if ($f['estado_pago'] === 'aprobado')            { $resumen['pago_aprobado']  += $n; }
            if ($f['estado_pago'] === 'rechazado')           { $resumen['pago_rechazado'] += $n; }

            if ($f['estado_general'] === 'aceptada')  { $resumen['aceptadas']  += $n; }
            if ($f['estado_general'] === 'rechazada') { $resumen['rechazadas'] += $n; }

            if ($f['estado_visita'] === 'agendada')   { $resumen['visitas_pendientes'] += $n; }
        }

        return $resumen;
    }
}


/* =====================================================================
 *  PreinscripcionHorario
 * ===================================================================== */
class PreinscripcionHorario
{
    private $conn;

    public function __construct(PDO $conn = null)
    {
        $this->conn = ($conn === null) ? preinsc_db() : $conn;
    }

    /* --------------------------- DECE --------------------------- */

    public function crear(array $datos)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'dece') {
            throw new RuntimeException('Solo el perfil DECE puede configurar horarios.');
        }

        $this->validarDatos($datos);

        $this->conn->beginTransaction();
        try {
            $sql = 'INSERT INTO preinscripcion_horarios
                        (periodo_id, fecha, hora_inicio, hora_fin, cupos_total,
                         cupos_ocupados, activo, observacion, creado_por, fecha_creacion)
                    VALUES
                        (:periodo, :fecha, :inicio, :fin, :cupos,
                         0, :activo, :observacion, :usuario, NOW())';
            $stmt = $this->conn->prepare($sql);
            $stmt->execute(array(
                ':periodo'     => isset($datos['periodo_id']) ? $datos['periodo_id'] : null,
                ':fecha'       => $datos['fecha'],
                ':inicio'      => $datos['hora_inicio'],
                ':fin'         => $datos['hora_fin'],
                ':cupos'       => (int)$datos['cupos_total'],
                ':activo'      => empty($datos['activo']) ? 0 : 1,
                ':observacion' => isset($datos['observacion']) ? $datos['observacion'] : null,
                ':usuario'     => $usuario['id'],
            ));

            $id = (int)$this->conn->lastInsertId();

            PreinscripcionAuditoria::registrar($this->conn, array(
                'accion'         => 'crear_horario',
                'tabla_afectada' => 'preinscripcion_horarios',
                'registro_id'    => $id,
                'estado_nuevo'   => $datos['fecha'] . ' ' . $datos['hora_inicio']
                                    . ' (' . (int)$datos['cupos_total'] . ' cupos)',
            ));

            $this->conn->commit();
            return $id;

        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Ya existe una franja para esa fecha y hora.');
            }
            throw $e;
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Edita una franja. Nunca permite dejar cupos_total por debajo de
     * los cupos ya reservados: eso invalidaria reservas confirmadas.
     */
    public function editar($id, array $datos)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'dece') {
            throw new RuntimeException('Solo el perfil DECE puede modificar horarios.');
        }

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                'SELECT * FROM preinscripcion_horarios WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => (int)$id));
            $actual = $stmt->fetch();

            if (!$actual) {
                throw new RuntimeException('Horario no encontrado.');
            }

            $cupos = isset($datos['cupos_total']) ? (int)$datos['cupos_total'] : (int)$actual['cupos_total'];
            if ($cupos < (int)$actual['cupos_ocupados']) {
                throw new RuntimeException(
                    'No se puede reducir a ' . $cupos . ' cupos: ya hay '
                    . (int)$actual['cupos_ocupados'] . ' reservados.'
                );
            }

            $this->conn->prepare(
                'UPDATE preinscripcion_horarios
                    SET cupos_total = :cupos, activo = :activo, observacion = :observacion
                  WHERE id = :id'
            )->execute(array(
                ':cupos'       => $cupos,
                ':activo'      => empty($datos['activo']) ? 0 : 1,
                ':observacion' => isset($datos['observacion']) ? $datos['observacion'] : null,
                ':id'          => (int)$id,
            ));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'accion'          => 'editar_horario',
                'tabla_afectada'  => 'preinscripcion_horarios',
                'registro_id'     => (int)$id,
                'estado_anterior' => $actual['cupos_total'] . ' cupos, activo=' . $actual['activo'],
                'estado_nuevo'    => $cupos . ' cupos, activo=' . (empty($datos['activo']) ? 0 : 1),
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Solo se puede eliminar una franja sin reservas. */
    public function eliminar($id)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'dece') {
            throw new RuntimeException('Solo el perfil DECE puede eliminar horarios.');
        }

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                'SELECT cupos_ocupados FROM preinscripcion_horarios WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => (int)$id));
            $ocupados = $stmt->fetchColumn();

            if ($ocupados === false) {
                throw new RuntimeException('Horario no encontrado.');
            }
            if ((int)$ocupados > 0) {
                throw new RuntimeException(
                    'No se puede eliminar: la franja tiene ' . (int)$ocupados
                    . ' reserva(s). Desactivela en su lugar.'
                );
            }

            $this->conn->prepare('DELETE FROM preinscripcion_horarios WHERE id = :id')
                       ->execute(array(':id' => (int)$id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'accion'         => 'eliminar_horario',
                'tabla_afectada' => 'preinscripcion_horarios',
                'registro_id'    => (int)$id,
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    private function validarDatos(array $datos)
    {
        if (!preinsc_validar_fecha(isset($datos['fecha']) ? $datos['fecha'] : '')) {
            throw new InvalidArgumentException('Fecha inválida.');
        }
        if (strtotime($datos['fecha']) < strtotime('today')) {
            throw new InvalidArgumentException('No se pueden crear franjas en fechas pasadas.');
        }
        foreach (array('hora_inicio', 'hora_fin') as $campo) {
            if (empty($datos[$campo]) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $datos[$campo])) {
                throw new InvalidArgumentException('Hora inválida.');
            }
        }
        if (strtotime($datos['hora_fin']) <= strtotime($datos['hora_inicio'])) {
            throw new InvalidArgumentException('La hora final debe ser posterior a la inicial.');
        }
        $cupos = isset($datos['cupos_total']) ? (int)$datos['cupos_total'] : 0;
        if ($cupos < 1 || $cupos > 200) {
            throw new InvalidArgumentException('Los cupos deben estar entre 1 y 200.');
        }
    }

    /* ------------------------- Consultas ------------------------- */

    /** Franjas con cupo libre, para el formulario publico. */
    public function disponibles($desde = null, $hasta = null, $periodo_id = null)
    {
        // v5: margen minimo de 48 horas (ver preinsc_fecha_minima_cita).
        $where  = array('h.activo = 1', 'h.cupos_ocupados < h.cupos_total', 'h.fecha >= :fmin', 'DAYOFWEEK(h.fecha) <> 1');
        $params = array(':fmin' => preinsc_fecha_minima_cita());

        if ($desde) { $where[] = 'h.fecha >= :desde'; $params[':desde'] = $desde; }
        if ($hasta) { $where[] = 'h.fecha <= :hasta'; $params[':hasta'] = $hasta; }
        if ($periodo_id) {
            $where[] = '(h.periodo_id = :periodo OR h.periodo_id IS NULL)';
            $params[':periodo'] = (int)$periodo_id;
        }

        $sql = 'SELECT h.id, h.fecha, h.hora_inicio, h.hora_fin, h.observacion,
                       (h.cupos_total - h.cupos_ocupados) AS cupos_libres
                  FROM preinscripcion_horarios h
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY h.fecha ASC, h.hora_inicio ASC';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Todas las franjas, para la gestion de DECE. */
    public function listar($desde = null, $hasta = null)
    {
        $where  = array('1=1');
        $params = array();
        if ($desde) { $where[] = 'h.fecha >= :desde'; $params[':desde'] = $desde; }
        if ($hasta) { $where[] = 'h.fecha <= :hasta'; $params[':hasta'] = $hasta; }

        $sql = 'SELECT h.* FROM preinscripcion_horarios h
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY h.fecha ASC, h.hora_inicio ASC';
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /* ------------------------- Reservas -------------------------- */

    /**
     * RESERVA ATOMICA - punto critico de concurrencia.
     *
     * No se hace SELECT de cupos seguido de INSERT: la condicion viaja
     * DENTRO del UPDATE, de modo que MySQL bloquea la fila y el segundo
     * solicitante reevalua sobre el valor ya incrementado.
     *
     * @return array array('ok'=>bool, 'motivo'=>string)
     */
    public function reservar($preinscripcion_id, $horario_id)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $horario_id        = (int)$horario_id;

        $this->conn->beginTransaction();

        try {
            // 1. La solicitud debe estar en un estado que admita reserva.
            $stmt = $this->conn->prepare(
                'SELECT id, codigo, estado_general, estado_visita
                   FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $solicitud = $stmt->fetch();

            if (!$solicitud) {
                $this->conn->rollBack();
                return array('ok' => false, 'motivo' => 'solicitud_invalida');
            }
            if ($solicitud['estado_visita'] !== 'sin_agendar') {
                $this->conn->rollBack();
                return array('ok' => false, 'motivo' => 'ya_agendada');
            }

            // 2. Incremento condicional: aqui se resuelve la carrera.
            $upd = $this->conn->prepare(
                'UPDATE preinscripcion_horarios
                    SET cupos_ocupados = cupos_ocupados + 1
                  WHERE id = :id
                    AND activo = 1
                    AND fecha >= :fmin
                    AND DAYOFWEEK(fecha) <> 1
                    AND cupos_ocupados < cupos_total'
            );
            $upd->execute(array(':id' => $horario_id, ':fmin' => preinsc_fecha_minima_cita()));

            if ($upd->rowCount() === 0) {
                $this->conn->rollBack();
                return array('ok' => false, 'motivo' => 'sin_cupo');
            }

            // 3. La reserva. El UNIQUE(preinscripcion_id) es la segunda
            //    linea de defensa ante peticiones duplicadas.
            $this->conn->prepare(
                'INSERT INTO preinscripcion_reservas
                     (preinscripcion_id, horario_id, estado, fecha_reserva)
                 VALUES (:preinscripcion, :horario, \'reservada\', NOW())'
            )->execute(array(
                ':preinscripcion' => $preinscripcion_id,
                ':horario'        => $horario_id,
            ));

            $reserva_id = (int)$this->conn->lastInsertId();

            // 4. Estado de la solicitud.
            $this->conn->prepare(
                'UPDATE preinscripciones SET estado_visita = \'agendada\' WHERE id = :id'
            )->execute(array(':id' => $preinscripcion_id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                // No se fuerza 'publico': esta misma reserva la usa tambien
                // Secretaria para el flujo de pago presencial, y la bitacora
                // debe decir quien la hizo realmente. Sin sesion interna,
                // preinsc_usuario_actual() ya devuelve 'publico'.
                'accion'            => 'reservar_visita',
                'tabla_afectada'    => 'preinscripcion_reservas',
                'registro_id'       => $reserva_id,
                'estado_anterior'   => 'sin_agendar',
                'estado_nuevo'      => 'agendada',
            ));

            $this->conn->commit();
            return array('ok' => true, 'motivo' => '', 'reserva_id' => $reserva_id);

        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e->getCode() === '23000') {
                return array('ok' => false, 'motivo' => 'ya_agendada');
            }
            preinsc_log('reservar: ' . $e->getMessage());
            return array('ok' => false, 'motivo' => 'error');
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('reservar: ' . $e->getMessage());
            return array('ok' => false, 'motivo' => 'error');
        }
    }

    /** Cancela una reserva y devuelve el cupo, en la misma transaccion. */
    public function cancelarReserva($preinscripcion_id, $motivo = null)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $this->conn->beginTransaction();

        try {
            $stmt = $this->conn->prepare(
                'SELECT * FROM preinscripcion_reservas
                  WHERE preinscripcion_id = :id AND estado = \'reservada\'
                  FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $reserva = $stmt->fetch();

            if (!$reserva) {
                $this->conn->rollBack();
                return false;
            }

            $this->conn->prepare(
                'UPDATE preinscripcion_reservas SET estado = \'cancelada\',
                        observacion_dece = :motivo
                  WHERE id = :id'
            )->execute(array(':motivo' => $motivo, ':id' => $reserva['id']));

            // WHERE cupos_ocupados > 0 evita bajar de cero si hubo una
            // correccion manual en la base de datos.
            $this->conn->prepare(
                'UPDATE preinscripcion_horarios
                    SET cupos_ocupados = cupos_ocupados - 1
                  WHERE id = :id AND cupos_ocupados > 0'
            )->execute(array(':id' => $reserva['horario_id']));

            $this->conn->prepare(
                'UPDATE preinscripciones SET estado_visita = \'sin_agendar\' WHERE id = :id'
            )->execute(array(':id' => $preinscripcion_id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'accion'            => 'cancelar_reserva',
                'tabla_afectada'    => 'preinscripcion_reservas',
                'registro_id'       => (int)$reserva['id'],
                'estado_anterior'   => 'agendada',
                'estado_nuevo'      => 'sin_agendar',
                'observacion'       => $motivo,
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** DECE marca el resultado de la visita. */
    public function marcarAtencion($preinscripcion_id, $asistio, $observacion = null)
    {
        $usuario = preinsc_usuario_actual();
        if ($usuario['tipo'] !== 'dece') {
            throw new RuntimeException('Solo el perfil DECE puede registrar la atencion.');
        }

        $nuevo = $asistio ? 'atendida' : 'no_asistio';
        $this->conn->beginTransaction();

        try {
            $this->conn->prepare(
                'UPDATE preinscripcion_reservas
                    SET estado = :estado, observacion_dece = :observacion,
                        atendida_por = :usuario, fecha_atencion = NOW()
                  WHERE preinscripcion_id = :id AND estado = \'reservada\''
            )->execute(array(
                ':estado'      => $nuevo,
                ':observacion' => $observacion,
                ':usuario'     => $usuario['id'],
                ':id'          => (int)$preinscripcion_id,
            ));

            $this->conn->prepare(
                'UPDATE preinscripciones SET estado_visita = :estado WHERE id = :id'
            )->execute(array(':estado' => $nuevo, ':id' => (int)$preinscripcion_id));

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => (int)$preinscripcion_id,
                'accion'            => 'registrar_visita',
                'tabla_afectada'    => 'preinscripcion_reservas',
                'estado_anterior'   => 'agendada',
                'estado_nuevo'      => $nuevo,
                'observacion'       => $observacion,
            ));

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }
}


/* =====================================================================
 *  PreinscripcionPromotor
 *
 *  Unico punto del modulo que escribe en las tablas del sistema
 *  existente (`estudiantes` y `familiares`). Todo ocurre dentro de una
 *  transaccion: o se crean todos los estudiantes de la solicitud, o no
 *  se crea ninguno.
 * ===================================================================== */
class PreinscripcionPromotor
{
    private $conn;
    private $preinscripcion;

    public function __construct(PDO $conn = null)
    {
        $this->conn = ($conn === null) ? preinsc_db() : $conn;
        $this->preinscripcion = new Preinscripcion($this->conn);
    }

    /**
     * Acepta la solicitud y crea los registros oficiales.
     *
     * @param  int   $preinscripcion_id
     * @param  array $grupos  sin uso desde v3 (el grupo lo asigna Academico);
     *                        se conserva el parametro por compatibilidad
     * @param  string $observacion
     * @return array          IDs creados en `estudiantes`
     */
    public function aceptarYPromover($preinscripcion_id, array $grupos, $observacion = null)
    {
        $preinscripcion_id = (int)$preinscripcion_id;
        $usuario = preinsc_usuario_actual();

        if ($usuario['tipo'] !== 'secretaria') {
            throw new RuntimeException('Solo el perfil Secretaría puede aceptar una pre-inscripción.');
        }

        $periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : null;
        if (!$periodo_id) {
            throw new RuntimeException('No hay un periodo lectivo seleccionado en la sesión.');
        }

        $this->conn->beginTransaction();

        try {
            /* ---- 1. Bloqueo y validaciones ---- */
            $stmt = $this->conn->prepare(
                'SELECT * FROM preinscripciones WHERE id = :id FOR UPDATE'
            );
            $stmt->execute(array(':id' => $preinscripcion_id));
            $solicitud = $stmt->fetch();

            if (!$solicitud) {
                throw new RuntimeException('Solicitud no encontrada.');
            }
            if ((int)$solicitud['promovida'] === 1) {
                throw new RuntimeException('Esta solicitud ya fue promovida anteriormente.');
            }
            if ($solicitud['estado_general'] !== 'registrada') {
                throw new RuntimeException('Solo se pueden aceptar solicitudes en estado registrada.');
            }
            // Regla de negocio confirmada: sin pago aprobado no hay aceptacion.
            if ($solicitud['estado_pago'] !== 'aprobado') {
                throw new RuntimeException(
                    'El pago aún no ha sido aprobado por el Departamento Financiero. No es posible aceptar la solicitud.'
                );
            }

            $estudiantes = $this->preinscripcion->obtenerEstudiantes($preinscripcion_id);
            if (empty($estudiantes)) {
                throw new RuntimeException('La solicitud no tiene estudiantes registrados.');
            }

            $personas      = $this->preinscripcion->obtenerPersonas($preinscripcion_id);
            $representante = isset($personas['representante']) ? $personas['representante'] : null;
            if (!$representante) {
                throw new RuntimeException('La solicitud no tiene representante registrado.');
            }

            $cursos_validos = PreinscripcionConfig::cursosHabilitados();

            /* ---- 2. Correos segun lo registrado ---- */
            $email_padre = null;
            $email_madre = null;
            if (!empty($personas['padre']['email'])) { $email_padre = $personas['padre']['email']; }
            if (!empty($personas['madre']['email'])) { $email_madre = $personas['madre']['email']; }
            // Si no hay padre ni madre, el correo del representante ocupa
            // el campo email_padre para que las notificaciones existentes
            // (guardar_cita_dece.php, enviar_aprobados.php) sigan llegando.
            if ($email_padre === null && $email_madre === null && !empty($representante['email'])) {
                $email_padre = $representante['email'];
            }

            $nombre_responsable = preinsc_mayusculas(
                trim($representante['nombres'] . ' ' . $representante['apellidos'])
            );
            $telefono = isset($representante['telefono']) ? $representante['telefono'] : null;

            /* ---- 3. Un registro en `estudiantes` por cada hijo ---- */
            $sql_estudiante = 'INSERT INTO estudiantes
                    (nombres, apellidos, curso_ingreso, grupo, fecha_inscripcion,
                     nombre_responsable, email_padre, email_madre, telefono,
                     observaciones, usuario, periodo_id)
                VALUES
                    (:nombres, :apellidos, :curso, :grupo, :fecha,
                     :responsable, :email_padre, :email_madre, :telefono,
                     :observaciones, :usuario, :periodo_id)';
            $stmt_estudiante = $this->conn->prepare($sql_estudiante);

            $ids_creados = array();

            foreach ($estudiantes as $e) {
                // v3: el grupo lo asigna Academico despues de la aceptacion.
                // Secretaria ya no lo envia; si la solicitud traia uno
                // asignado antes del cambio, se conserva.
                $grupo = trim((string)$e['grupo_asignado']);
                if ($grupo === '') {
                    $grupo = null;
                }

                if (!in_array($e['curso_ingreso'], $cursos_validos, true)) {
                    throw new RuntimeException(
                        'El curso "' . $e['curso_ingreso'] . '" no pertenece al catalogo vigente.'
                    );
                }

                // Trazabilidad visible en el modulo existente.
                $observaciones = trim((string)$e['observacion']);
                $marca = 'Pre-inscripcion ' . $solicitud['codigo'];
                $observaciones = ($observaciones === '') ? $marca : $observaciones . ' | ' . $marca;

                $stmt_estudiante->execute(array(
                    ':nombres'       => $e['nombres'],
                    ':apellidos'     => $e['apellidos'],
                    ':curso'         => $e['curso_ingreso'],
                    ':grupo'         => $grupo,
                    ':fecha'         => date('Y-m-d'),
                    ':responsable'   => $nombre_responsable,
                    ':email_padre'   => $email_padre,
                    ':email_madre'   => $email_madre,
                    ':telefono'      => $telefono,
                    ':observaciones' => preinsc_mayusculas($observaciones),
                    ':usuario'       => $usuario['nombre'],
                    ':periodo_id'    => $periodo_id,
                ));

                $estudiante_id = (int)$this->conn->lastInsertId();
                if ($estudiante_id <= 0) {
                    throw new RuntimeException('No se pudo crear el registro del estudiante.');
                }
                $ids_creados[] = $estudiante_id;

                $this->conn->prepare(
                    'UPDATE preinscripcion_estudiantes
                        SET estudiante_id = :estudiante, grupo_asignado = :grupo
                      WHERE id = :id'
                )->execute(array(
                    ':estudiante' => $estudiante_id,
                    ':grupo'      => $grupo,
                    ':id'         => $e['id'],
                ));

                /* ---- 4. Familiares del estudiante recien creado ---- */
                $this->crearFamiliares($estudiante_id, $personas);
            }

            /* ---- 4b. Cita DECE en el modulo existente ----
             * Si el padre agendo la visita y aun no fue atendida, se crea la
             * cita pendiente en `citas_dece` (misma fecha y hora) para cada
             * estudiante, igual que hace agendarCitaDECE(). Asi el DECE la
             * sigue gestionando desde dece_dashboard.php con la logica actual
             * (Registrar Entrevista, Subir Ficha, Reagendar/Cancelar).
             */
            $citas_creadas = 0;
            $stmt_visita = $this->conn->prepare(
                'SELECT CONCAT(h.fecha, \' \', h.hora_inicio) AS fecha_hora
                   FROM preinscripcion_reservas r
                   JOIN preinscripcion_horarios h ON h.id = r.horario_id
                  WHERE r.preinscripcion_id = :id AND r.estado = \'reservada\'
                  LIMIT 1'
            );
            $stmt_visita->execute(array(':id' => $preinscripcion_id));
            $visita = $stmt_visita->fetch();
            if ($visita && !empty($visita['fecha_hora'])) {
                $stmt_cita = $this->conn->prepare(
                    'INSERT INTO citas_dece (estudiante_id, fecha_hora, estado)
                     VALUES (:estudiante, :fecha_hora, \'pendiente\')'
                );
                foreach ($ids_creados as $id_creado) {
                    $stmt_cita->execute(array(
                        ':estudiante' => $id_creado,
                        ':fecha_hora' => $visita['fecha_hora'],
                    ));
                    $citas_creadas++;
                }
            }

            /* ---- 5. Cierre de la solicitud ---- */
            $this->conn->prepare(
                'UPDATE preinscripciones
                    SET estado_general = \'aceptada\',
                        promovida = 1,
                        fecha_promocion = NOW(),
                        usuario_decide_id = :usuario,
                        fecha_decision = NOW(),
                        observacion_secretaria = :observacion
                  WHERE id = :id'
            )->execute(array(
                ':usuario'     => $usuario['id'],
                ':observacion' => $observacion,
                ':id'          => $preinscripcion_id,
            ));

            /* ---- 6. Auditoria ---- */
            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => $preinscripcion_id,
                'accion'            => 'aceptar_y_promover',
                'tabla_afectada'    => 'estudiantes',
                'registro_id'       => $preinscripcion_id,
                'estado_anterior'   => 'registrada',
                'estado_nuevo'      => 'aceptada',
                'observacion'       => 'Estudiantes creados: ' . implode(', ', $ids_creados)
                                       . ($citas_creadas > 0 ? ' | Citas DECE creadas: ' . $citas_creadas : ''),
            ));

            $this->conn->commit();
            return $ids_creados;

        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            preinsc_log('aceptarYPromover(' . $preinscripcion_id . '): ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Crea en Moodle la cuenta de cada estudiante recien aceptado, con la
     * MISMA integracion que usa registrar_inscripcion.php
     * (moodle_integracion.php): mismo usuario, misma contrasena y solo para
     * los cursos que tienen aula virtual.
     *
     * Se llama DESPUES del commit de la aceptacion: si Moodle no responde,
     * la aceptacion y los estudiantes creados se mantienen (igual que en la
     * inscripcion directa, donde un fallo de Moodle no detiene el registro).
     *
     * @return array  un mensaje por estudiante procesado
     */
    public function crearCuentasMoodle($preinscripcion_id, array $estudiante_ids)
    {
        $archivo = __DIR__ . '/moodle_integracion.php';
        if (!is_file($archivo)) {
            return array('Moodle: no se encontro moodle_integracion.php; las cuentas no se crearon.');
        }
        require_once $archivo;

        $mensajes = array();
        $stmt = $this->conn->prepare(
            'SELECT nombres, apellidos, curso_ingreso FROM estudiantes WHERE id = :id'
        );

        foreach ($estudiante_ids as $estudiante_id) {
            $stmt->execute(array(':id' => (int)$estudiante_id));
            $e = $stmt->fetch();
            if (!$e) {
                continue;
            }

            try {
                $r = integrarConMoodle($e['nombres'], $e['apellidos'], $e['curso_ingreso'], moodle_cursos_mapeo());
            } catch (Throwable $t) {
                $r = array('procesado' => true, 'mensaje' => '', 'error' => $t->getMessage());
            }

            // Curso sin aula virtual: no hay cuenta que crear.
            if (empty($r['procesado'])) {
                continue;
            }

            // Se guarda el usuario creado (lleva numeros aleatorios).
            if (!empty($r['username'])) {
                moodle_guardar_usuario($this->conn, (int)$estudiante_id, $r['username']);
            }

            $texto = !empty($r['error']) ? 'Moodle: ' . $r['error'] : $r['mensaje'];
            $mensajes[] = $e['nombres'] . ' ' . $e['apellidos'] . ': ' . $texto;

            PreinscripcionAuditoria::registrar($this->conn, array(
                'preinscripcion_id' => (int)$preinscripcion_id,
                'accion'            => 'crear_cuenta_moodle',
                'tabla_afectada'    => 'estudiantes',
                'registro_id'       => (int)$estudiante_id,
                'estado_nuevo'      => !empty($r['error']) ? 'error' : 'ok',
                'observacion'       => $texto,
            ));
        }

        return $mensajes;
    }

    /**
     * Crea las filas de `familiares` con los datos que la pre-inscripcion
     * realmente capturo. Los campos propios de la ficha DECE (edad,
     * instruccion, profesion, lugar de trabajo) quedan NULL y los
     * completa el DECE mas adelante, como ocurre hoy.
     */
    private function crearFamiliares($estudiante_id, array $personas)
    {
        // En la base de produccion `familiares` se vincula por
        // `ficha_acumulativa_id` (la ficha la crea el DECE) y puede no tener
        // la columna `estudiante_id`. En ese caso no se crean familiares aqui:
        // los datos del representante ya quedan en `estudiantes`
        // (nombre_responsable, telefono, correos) y el DECE registra los
        // familiares al llenar la ficha acumulativa, como hoy.
        $col = $this->conn->query("SHOW COLUMNS FROM familiares LIKE 'estudiante_id'");
        if (!$col || !$col->fetch()) {
            return;
        }

        $sql = 'INSERT INTO familiares
                    (estudiante_id, nombre_apellido, parentesco, telefono_contacto, tipo)
                VALUES
                    (:estudiante_id, :nombre, :parentesco, :telefono, :tipo)';
        $stmt = $this->conn->prepare($sql);

        foreach (array('representante', 'madre', 'padre') as $tipo) {
            if (empty($personas[$tipo])) {
                continue;
            }
            $p = $personas[$tipo];

            if ($tipo === 'representante') {
                $parentesco = !empty($p['parentesco']) ? $p['parentesco'] : 'REPRESENTANTE';
            } else {
                $parentesco = preinsc_mayusculas($tipo);
            }

            $stmt->execute(array(
                ':estudiante_id' => $estudiante_id,
                ':nombre'        => preinsc_mayusculas(trim($p['nombres'] . ' ' . $p['apellidos'])),
                ':parentesco'    => $parentesco,
                ':telefono'      => isset($p['telefono']) ? $p['telefono'] : null,
                ':tipo'          => $tipo,
            ));
        }
    }
}
