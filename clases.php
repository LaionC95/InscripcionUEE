<?php
// Clase base para usuarios
abstract class Usuario {
    protected $conn;
    protected $table_name = "usuarios";

    public $id;
    public $nombre;
    public $apellido;
    public $email;
    public $password;
    public $tipo;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function login($email, $password) {
        $query = "SELECT id, nombre, apellido, password FROM " . $this->table_name . " WHERE email = ? AND tipo = ? LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->bindParam(2, $this->tipo);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row && password_verify($password, $row['password'])) {
            $this->id = $row['id'];
            $this->nombre = $row['nombre'];
            $this->apellido = $row['apellido'];
            return true;
        }
        return false;
    }
}

// Clase Secretaria
class Secretaria extends Usuario {
    public function login($email, $password) {
        $query = "SELECT id, nombre, apellido, password FROM " . $this->table_name . " WHERE email = ? AND tipo = 'secretaria' LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row && password_verify($password, $row['password'])) {
            $this->id = $row['id'];
            $this->nombre = $row['nombre'];
            $this->apellido = $row['apellido'];
            return true;
        }
        return false;
    }

    public function obtenerEstudiantesPorEstado() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT curso_ingreso, apellidos, nombres, estado, observaciones
                  FROM estudiantes
                  WHERE periodo_id = :periodo_id
                  ORDER BY FIELD(curso_ingreso, 
                               'INICIAL',
                               'PREPARATORIA',
                               '2DO EGB',
                               '3ERO EGB',
                               '4TO EGB',
                               '5TO EGB',
                               '6TO EGB',
                               '7MO EGB',
                               '8VO EGB',
                               '9NO EGB',
                               '10MO EGB',
                               '1ERO BGU',
                               '2DO BGU',
                               '3ERO BGU'),
                          estado,
                          apellidos, 
                          nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerDatosEstudiantesParaExportar() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo, e.fecha_inscripcion, 
                     e.nombre_responsable, e.email_padre, e.email_madre, e.observaciones,
                     e.estado,
                     CASE WHEN ed.id IS NOT NULL THEN 'SÃ­' ELSE 'No' END AS entrevista_dece,
                     ed.observaciones AS observaciones_dece,
                     GROUP_CONCAT(CONCAT(ea.materia, ': ', ea.nota) SEPARATOR ', ') AS evaluaciones
              FROM estudiantes e
              LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
              LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
              WHERE e.periodo_id = :periodo_id
              GROUP BY e.id
              ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantesInscritos() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT id, CONCAT(nombres, ' ', apellidos) AS nombre_completo FROM estudiantes WHERE periodo_id = :periodo_id ORDER BY apellidos, nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscarEstudiantes($busqueda) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT * FROM estudiantes WHERE periodo_id = :periodo_id AND (nombres LIKE :busqueda OR apellidos LIKE :busqueda OR curso_ingreso LIKE :busqueda)";
        $stmt = $this->conn->prepare($query);
        $busqueda = "%$busqueda%";
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':busqueda', $busqueda);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function actualizarEstudiante($datos) {
        $query = "UPDATE estudiantes SET 
                  nombres = :nombres, 
                  apellidos = :apellidos, 
                  curso_ingreso = :curso_ingreso,
                  grupo = :grupo, 
                  nombre_responsable = :nombre_responsable,
                  telefono = :telefono,
                  email_padre = :email_padre,
                  email_madre = :email_madre,
                  observaciones = :observaciones
                  WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':nombres', $datos['nombres']);
        $stmt->bindParam(':apellidos', $datos['apellidos']);
        $stmt->bindParam(':curso_ingreso', $datos['curso_ingreso']);
        $stmt->bindParam(':grupo', $datos['grupo']);
        $stmt->bindParam(':nombre_responsable', $datos['nombre_responsable']);
        $stmt->bindParam(':telefono', $datos['telefono']);
        $stmt->bindParam(':email_padre', $datos['email_padre']);
        $stmt->bindParam(':email_madre', $datos['email_madre']);
        $stmt->bindParam(':observaciones', $datos['observaciones']);
        $stmt->bindParam(':id', $datos['id']);
        return $stmt->execute();
    }

    public function registrarInscripcion($datos, $usuario) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "INSERT INTO estudiantes 
                  (nombres, apellidos, curso_ingreso, grupo, fecha_inscripcion, nombre_responsable, 
                   email_padre, email_madre, telefono, observaciones, usuario, periodo_id) 
                  VALUES 
                  (:nombres, :apellidos, :curso, :grupo, :fecha, :responsable, 
                   :email_padre, :email_madre, :telefono, :observaciones, :usuario, :periodo_id)";
        $stmt = $this->conn->prepare($query);

        // Vincular los parÃ¡metros
        $stmt->bindParam(":nombres", $datos['nombres']);
        $stmt->bindParam(":apellidos", $datos['apellidos']);
        $stmt->bindParam(":curso", $datos['curso_ingreso']);
        $stmt->bindParam(":grupo", $datos['grupo']);
        $stmt->bindParam(":fecha", $datos['fecha_inscripcion']);
        $stmt->bindParam(":responsable", $datos['nombre_responsable']);
        $stmt->bindParam(":email_padre", $datos['email_padre']);
        $stmt->bindParam(":email_madre", $datos['email_madre']);
        $stmt->bindParam(":telefono", $datos['telefono']);
        $stmt->bindParam(":observaciones", $datos['observaciones']);
        $stmt->bindParam(":usuario", $usuario);
        $stmt->bindParam(":periodo_id", $periodo_id, PDO::PARAM_INT);

        if($stmt->execute()) {
            return $this->conn->lastInsertId();
        }
        return false;
    }

     public function agendarCitaDECE($estudiante_id, $fecha_hora) {
        $query = "INSERT INTO citas_dece (estudiante_id, fecha_hora, estado) VALUES (?, ?, 'pendiente')";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$estudiante_id, $fecha_hora]);
    }

    public function obtenerCitasPendientesDECE() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT c.id, CONCAT(e.nombres, ' ', e.apellidos) AS nombre_estudiante, c.fecha_hora 
                  FROM citas_dece c 
                  JOIN estudiantes e ON c.estudiante_id = e.id 
                  WHERE c.estado = 'pendiente'
                  AND e.periodo_id = :periodo_id
                  ORDER BY c.fecha_hora";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadisticas() {
        $query = "SELECT semana, anio, curso, inscritos, aprobados, negados FROM estadisticas ORDER BY anio DESC, semana DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantesParaAsignacionCupos($busqueda = '') {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
     
        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.observaciones, e.observacion_estado,
                         ed.realizada AS entrevista_realizada, ed.observaciones AS observaciones_dece,
                         fa.foto_estudiante
                  FROM estudiantes e
                  INNER JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
                  LEFT JOIN ficha_acumulativa fa ON e.id = fa.estudiante_id
                  INNER JOIN (
                      SELECT estudiante_id
                      FROM evaluaciones_academicas
                      GROUP BY estudiante_id
                      HAVING COUNT(*) > 0
                  ) ea ON e.id = ea.estudiante_id
                  WHERE e.estado = 'pendiente'
                    AND e.periodo_id = :periodo_id
                    AND ed.realizada = 1
                    AND (e.nombres LIKE :busqueda OR e.apellidos LIKE :busqueda OR e.curso_ingreso LIKE :busqueda)
                  ORDER BY FIELD(e.curso_ingreso,
                               'INICIAL',
                               'PREPARATORIA',
                               '2DO EGB',
                               '3ERO EGB',
                               '4TO EGB',
                               '5TO EGB',
                               '6TO EGB',
                               '7MO EGB',
                               '8VO EGB',
                               '9NO EGB',
                               '10MO EGB',
                               '1ERO BGU',
                               '2DO BGU',
                               '3ERO BGU'),
                           e.apellidos, e.nombres";
     
        $stmt = $this->conn->prepare($query);
        $busquedaParam = "%$busqueda%";
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':busqueda', $busquedaParam);
        $stmt->execute();
     
        $estudiantes = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $estudiante = $row;
            $estudiante['evaluaciones'] = $this->obtenerEvaluacionesEstudiante($row['id']);
            $estudiantes[] = $estudiante;
        }
     
        return $estudiantes;
    }


    private function obtenerEvaluacionesEstudiante($estudiante_id) {
        $query = "SELECT materia, nota, observacion 
                  FROM evaluaciones_academicas 
                  WHERE estudiante_id = :estudiante_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadisticasInscripciones() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    curso_ingreso, 
                    COUNT(*) as total,
                    SUM(CASE WHEN estado = 'aprobadofinal' THEN 1 ELSE 0 END) as aprobados,
                    SUM(CASE WHEN estado = 'negado' THEN 1 ELSE 0 END) as rechazados,
                    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
                    SUM(CASE WHEN estado = 'aprobado' THEN 1 ELSE 0 END) as pendiente_rectorado
                  FROM estudiantes
                  WHERE periodo_id = :periodo_id
                  GROUP BY curso_ingreso
                  ORDER BY FIELD(curso_ingreso, 'Inicial', 'Preparatoria', '2do EGB', '3ero EGB', '4to EGB', '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadisticasPorSemana($semanas = 4) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    YEARWEEK(fecha_inscripcion) as semana,
                    COUNT(*) as total,
                    SUM(CASE WHEN estado = 'aprobadofinal' THEN 1 ELSE 0 END) as aprobados,
                    SUM(CASE WHEN estado = 'negado' THEN 1 ELSE 0 END) as rechazados,
                    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes
                  WHERE fecha_inscripcion >= DATE_SUB(CURDATE(), INTERVAL ? WEEK)
                  AND periodo_id = :periodo_id
                  GROUP BY YEARWEEK(fecha_inscripcion)
                  ORDER BY semana DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute([$semanas]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    public function asignarCupo($estudiante_id, $estado, $observacion_estado = null) {
        $query = "UPDATE estudiantes SET estado = ?, observacion_estado = ? WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$estado, $observacion_estado, $estudiante_id]);
    }

    public function obtenerEstudiantePorId($estudiante_id) {
        $query = "SELECT id, nombres, apellidos, email_padre, email_madre FROM estudiantes WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $estudiante_id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
     public function obtenerCitasAgendadas() {
        $query = "SELECT fecha_hora FROM citas_dece WHERE estado = 'pendiente'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function obtenerEstudiantesSinCitaYEntrevista() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT e.id, CONCAT(e.nombres, ' ', e.apellidos) AS nombre_completo
                  FROM estudiantes e
                  LEFT JOIN citas_dece cd ON e.id = cd.estudiante_id
                  LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
                  WHERE cd.id IS NULL AND ed.id IS NULL
                  AND e.periodo_id = :periodo_id
                  ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantesPorCurso($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT 
                    e.id,
                    e.nombres, 
                    e.apellidos,
                    e.estado,
                    MAX(CASE WHEN cd.id IS NOT NULL THEN 1 ELSE 0 END) AS cita_dece,
                    MAX(CASE WHEN ea.id IS NOT NULL THEN 1 ELSE 0 END) AS evaluacion_academica
                  FROM estudiantes e
                  LEFT JOIN citas_dece cd ON e.id = cd.estudiante_id
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.curso_ingreso = :curso
                  AND e.periodo_id = :periodo_id
                  GROUP BY e.id, e.nombres, e.apellidos, e.estado
                  ORDER BY e.apellidos, e.nombres";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':curso', $curso);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        
        $estudiantes = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $estudiantes[] = [
                'nombre' => $row['apellidos'] . ', ' . $row['nombres'],
                'cita_dece' => (bool)$row['cita_dece'],
                'evaluacion_academica' => (bool)$row['evaluacion_academica'],
                'pendiente_rectorado' => ($row['estado'] === 'aprobado')
            ];
        }
        
        return $estudiantes;
    }
}

// Clase DECE
class DECE extends Usuario {
    public function login($email, $password) {
        $query = "SELECT id, nombre, apellido, password FROM " . $this->table_name . " WHERE email = ? AND tipo = 'dece' LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row && password_verify($password, $row['password'])) {
            $this->id = $row['id'];
            $this->nombre = $row['nombre'];
            $this->apellido = $row['apellido'];
            return true;
        }
        return false;
    }

    public function obtenerCitasPendientes() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT c.id, c.estudiante_id, CONCAT(e.nombres, ' ', e.apellidos) AS nombre_estudiante, 
                         e.curso_ingreso, c.fecha_hora 
                  FROM citas_dece c 
                  JOIN estudiantes e ON c.estudiante_id = e.id 
                  WHERE c.estado = 'pendiente'
                  AND e.periodo_id = :periodo_id
                  ORDER BY c.fecha_hora";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerDatosEstudiantesParaExportar() {
        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo, e.fecha_inscripcion, 
                         e.nombre_responsable, e.email_padre, e.email_madre, e.observaciones,
                         e.estado,
                         CASE WHEN ed.id IS NOT NULL THEN 'SÃ­' ELSE 'No' END AS entrevista_dece,
                         ed.observaciones AS observaciones_dece,
                         GROUP_CONCAT(CONCAT(ea.materia, ': ', ea.nota) SEPARATOR ', ') AS evaluaciones
                  FROM estudiantes e
                  LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.periodo_id = :periodo_id
                  GROUP BY e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo, e.fecha_inscripcion, 
                           e.nombre_responsable, e.email_padre, e.email_madre, e.observaciones,
                           e.estado, ed.id, ed.observaciones
                  ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarFichaPDF($estudiante_id, $ruta_pdf) {
        try {
            $this->conn->beginTransaction();
            
            // Verificar si ya existe una ficha acumulativa
            $query = "SELECT id FROM ficha_acumulativa WHERE estudiante_id = :estudiante_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':estudiante_id', $estudiante_id);
            $stmt->execute();
            $ficha = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($ficha) {
                $query = "UPDATE ficha_acumulativa 
                         SET archivo_pdf = :pdf 
                         WHERE estudiante_id = :estudiante_id";
            } else {
                $query = "INSERT INTO ficha_acumulativa 
                         (estudiante_id, archivo_pdf) 
                         VALUES (:estudiante_id, :pdf)";
            }
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':estudiante_id', $estudiante_id);
            $stmt->bindParam(':pdf', $ruta_pdf);
            
            $resultado = $stmt->execute();
            
            if (!$resultado) {
                $this->conn->rollBack();
                error_log("Error al guardar PDF: " . print_r($stmt->errorInfo(), true));
                return false;
            }

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            error_log("ExcepciÃ³n al guardar PDF: " . $e->getMessage());
            $this->conn->rollBack();
            return false;
        }
    }

    public function obtenerRutaFichaActual($estudiante_id) {
        $query = "SELECT archivo_pdf FROM ficha_acumulativa WHERE estudiante_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$estudiante_id]);
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return $resultado ? $resultado['archivo_pdf'] : null;
    }

    public function guardarFotoEstudiante($estudiante_id, $ruta_foto) {
        try {
            // Iniciar transacciÃ³n
            $this->conn->beginTransaction();
            
            // Verificar si ya existe una ficha acumulativa
            $query = "SELECT id FROM ficha_acumulativa WHERE estudiante_id = :estudiante_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':estudiante_id', $estudiante_id);
            $stmt->execute();
            $ficha = $stmt->fetch(PDO::FETCH_ASSOC);
            
            error_log("Verificando ficha existente para estudiante_id: $estudiante_id");
            
            if ($ficha) {
                error_log("Actualizando ficha existente");
                $query = "UPDATE ficha_acumulativa 
                         SET foto_estudiante = :foto 
                         WHERE estudiante_id = :estudiante_id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':foto', $ruta_foto);
                $stmt->bindParam(':estudiante_id', $estudiante_id);
            } else {
                error_log("Creando nueva ficha");
                $query = "INSERT INTO ficha_acumulativa 
                         (estudiante_id, foto_estudiante) 
                         VALUES (:estudiante_id, :foto)";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':estudiante_id', $estudiante_id);
                $stmt->bindParam(':foto', $ruta_foto);
            }

            $resultado = $stmt->execute();
            
            if (!$resultado) {
                $error = $stmt->errorInfo();
                error_log("Error SQL: " . print_r($error, true));
                $this->conn->rollBack();
                return false;
            }

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            error_log("ExcepciÃ³n al guardar foto: " . $e->getMessage());
            error_log("Trace: " . $e->getTraceAsString());
            $this->conn->rollBack();
            return false;
        }
    }

    public function obtenerEstudiantePorCita($cita_id) {
        $query = "SELECT e.id AS estudiante_id, CONCAT(e.nombres, ' ', e.apellidos) AS nombre_completo, c.fecha_hora
                  FROM estudiantes e 
                  JOIN citas_dece c ON e.id = c.estudiante_id 
                  WHERE c.id = ? AND c.estado = 'pendiente'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$cita_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function registrarEntrevista($estudiante_id, $realizada, $observaciones, $usuario) {
        try {
            // Iniciar transacciÃ³n
            $this->conn->beginTransaction();

            // Registrar la entrevista
            $query = "INSERT INTO entrevistas_dece (estudiante_id, realizada, observaciones, usuario) 
                      VALUES (?, ?, ?, ?)";
            $stmt = $this->conn->prepare($query);
            $resultado1 = $stmt->execute([$estudiante_id, $realizada, $observaciones, $usuario]);

            // Actualizar el estado de la cita
            $query = "UPDATE citas_dece SET estado = 'atendida' 
                      WHERE estudiante_id = ? AND estado = 'pendiente'";
            $stmt = $this->conn->prepare($query);
            $resultado2 = $stmt->execute([$estudiante_id]);

            if ($resultado1 && $resultado2) {
                $this->conn->commit();
                return true;
            } else {
                $this->conn->rollBack();
                error_log("Error en registrarEntrevista: R1=$resultado1, R2=$resultado2");
                return false;
            }
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Exception en registrarEntrevista: " . $e->getMessage());
            return false;
        }
    }

    public function cancelarCita($cita_id) {
        $query = "UPDATE citas_dece SET estado = 'cancelada' WHERE id = ? AND estado = 'pendiente'";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $cita_id);
        if($stmt->execute()) {
            return $stmt->rowCount() > 0;
        }
        return false;
    }

    public function reagendarCita($cita_id, $nueva_fecha_hora) {
        $query = "UPDATE citas_dece SET fecha_hora = :nueva_fecha_hora WHERE id = :cita_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':nueva_fecha_hora', $nueva_fecha_hora);
        $stmt->bindParam(':cita_id', $cita_id);
        return $stmt->execute();
    }

    public function obtenerInfoCitaEstudiante($cita_id) {
        $query = "SELECT c.id, c.fecha_hora, e.id AS estudiante_id, e.nombres, e.apellidos, 
                         e.email_padre, e.email_madre
                  FROM citas_dece c
                  JOIN estudiantes e ON c.estudiante_id = e.id
                  WHERE c.id = :cita_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':cita_id', $cita_id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    //FUNCIONES DE FICHA ACUMULATIVA

    public function guardarRepresentante($datos) {
        // Primero, verificamos si ya existe un representante para este estudiante
        $query = "SELECT id FROM familiares WHERE estudiante_id = :estudiante_id AND tipo = 'representante'";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $datos['estudiante_id']);
        $stmt->execute();
        $representante_existente = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($representante_existente) {
            // Si existe, actualizamos
            $query = "UPDATE familiares SET 
                        nombre_apellido = :nombre_apellido,
                        edad = :edad,
                        parentesco = :parentesco,
                        estado_civil = :estado_civil,
                        instruccion = :instruccion,
                        profesion_ocupacion = :profesion_ocupacion,
                        lugar_trabajo = :lugar_trabajo,
                        telefono_contacto = :telefono_contacto
                      WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $representante_existente['id']);
        } else {
            // Si no existe, insertamos
            $query = "INSERT INTO familiares 
                      (estudiante_id, nombre_apellido, edad, parentesco, estado_civil, instruccion, 
                       profesion_ocupacion, lugar_trabajo, telefono_contacto, tipo)
                      VALUES 
                      (:estudiante_id, :nombre_apellido, :edad, :parentesco, :estado_civil, :instruccion, 
                       :profesion_ocupacion, :lugar_trabajo, :telefono_contacto, 'representante')";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':estudiante_id', $datos['estudiante_id']);
        }

        // Vinculamos los parÃ¡metros comunes
        $stmt->bindParam(':nombre_apellido', $datos['rep_nombres']);
        $stmt->bindParam(':edad', $datos['rep_edad']);
        $stmt->bindParam(':parentesco', $datos['rep_parentesco']);
        $stmt->bindParam(':estado_civil', $datos['rep_estado_civil']);
        $stmt->bindParam(':instruccion', $datos['rep_instruccion']);
        $stmt->bindParam(':profesion_ocupacion', $datos['rep_profesion']);
        $stmt->bindParam(':lugar_trabajo', $datos['rep_lugar_trabajo']);
        $stmt->bindParam(':telefono_contacto', $datos['rep_telefono']);

        return $stmt->execute();
    }

    public function obtenerRepresentante($estudiante_id) {
        $query = "SELECT * FROM familiares WHERE estudiante_id = :estudiante_id AND tipo = 'representante'";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

public function guardarFichaAcumulativa($datos, $archivos) {
    $this->conn->beginTransaction();

    try {
        // Manejar servicios_basicos
        if (isset($datos['servicios_basicos']) && is_array($datos['servicios_basicos'])) {
            $servicios_map = [
                'luz_electrica' => 'luz',
                'agua_potable' => 'agua',
                'sshh' => 'sshh',
                'pozo_septico' => 'pozo_septico',
                'telefono' => 'telefono',
                'cable' => 'cable',
                'celular' => 'celular',
                'computadora' => 'computadora',
                'internet' => 'internet'
            ];
            $servicios_validos = [];
            foreach ($datos['servicios_basicos'] as $servicio) {
                if (isset($servicios_map[$servicio])) {
                    $servicios_validos[] = $servicios_map[$servicio];
                } else {
                    $servicios_validos[] = $servicio; // Si ya estÃ¡ en el formato correcto
                }
            }
            $datos['servicios_basicos'] = implode(',', $servicios_validos);
        }

        // Verificar si ya existe una ficha acumulativa
        $stmt = $this->conn->prepare("SELECT id FROM ficha_acumulativa WHERE estudiante_id = :estudiante_id");
        $stmt->execute(['estudiante_id' => $datos['estudiante_id']]);
        $ficha_id = $stmt->fetchColumn();

        // Preparar los datos para ficha_acumulativa
        $ficha_fields = [
            'estudiante_id', 'lugar_nacimiento', 'fecha_nacimiento', 'edad', 'fecha_entrevista', 'direccion_domicilio', 'punto_referencia', 
            'telefono_contacto','personas_vive', 'descripcion_estructura_familiar', 'familiar_con_discapacidad', 
            'familiar_discapacidad_detalle', 'observaciones_familiares', 'ingresos_padre', 
            'ingresos_madre', 'ingresos_otros', 'total_ingresos', 'total_egresos', 
            'condicion_vivienda', 'servicios_basicos', 'observaciones_socioeconomicas', 
            'tiene_discapacidad', 'numero_carnet_discapacidad', 'detalle_discapacidad', 
            'condicion_medica_especifica', 'tiene_alergias', 'detalle_alergias', 
            'medicamentos_alergias', 'atencion_medica', 'medico_regular', 'observaciones_salud', 
            'fecha_ingreso_institucion', 'institucion_procedencia', 'ha_repetido_anio', 
            'asignaturas_preferencia', 'asignaturas_dificultades', 'dignidades_alcanzadas', 
            'logros_academicos', 'participacion_clubes', 'participacion_extracurricular', 'foto_estudiante'
        ];

        // Manejar campos numÃ©ricos
        $campos_numericos = ['ingresos_padre', 'ingresos_madre', 'ingresos_otros', 'total_ingresos', 'total_egresos'];
        foreach ($campos_numericos as $campo) {
            if ($datos[$campo] === '' || $datos[$campo] === null) {
                $datos[$campo] = 0; // O null, dependiendo de cÃ³mo estÃ© configurada tu base de datos
            }
        }

        $ficha_data = array_intersect_key($datos, array_flip($ficha_fields));
        
        error_log("Intentando insertar/actualizar ficha_acumulativa");
        error_log("Datos para ficha_acumulativa: " . print_r($ficha_data, true));
        error_log("Archivos recibidos: " . print_r($archivos, true));

        // Manejar la subida de la foto
        if (isset($archivos['foto_estudiante']) && $archivos['foto_estudiante']['error'] == 0) {
            error_log("Intentando subir foto");
            $foto = $archivos['foto_estudiante'];
            $nombre_foto = uniqid() . '_' . $foto['name'];
            $ruta_destino = 'uploads/' . $nombre_foto;
            
            if (move_uploaded_file($foto['tmp_name'], $ruta_destino)) {
                $ficha_data['foto_estudiante'] = $ruta_destino;
            } else {
                throw new Exception("Error al subir la foto: " . error_get_last()['message']);
                error_log("No se recibiÃ³ foto o hubo un error: " . print_r($archivos['foto_estudiante'], true));
            }
        }

        if ($ficha_id) {
            // Actualizar ficha existente
            $ficha_data['id'] = $ficha_id;
            $this->updateRecord('ficha_acumulativa', $ficha_data, 'id');
        } else {
            // Insertar nueva ficha
            $ficha_id = $this->insertRecord('ficha_acumulativa', $ficha_data);
        }

        //$ficha_id = $this->conn->lastInsertId();
        error_log("ID de ficha_acumulativa despuÃ©s de inserciÃ³n/actualizaciÃ³n: " . $ficha_id);

        // Si no se generÃ³ un nuevo ID, buscar el ID existente
        if ($ficha_id == 0) {
            $stmt = $this->conn->prepare("SELECT id FROM ficha_acumulativa WHERE estudiante_id = :estudiante_id");
            $stmt->execute(['estudiante_id' => $ficha_data['estudiante_id']]);
            $ficha_id = $stmt->fetchColumn();
            
            error_log("ID de ficha_acumulativa obtenido de la base de datos: " . $ficha_id);
            
            if (!$ficha_id) {
                throw new Exception("No se pudo obtener el ID de ficha_acumulativa");
            }
        }

        // Preparar los datos para historia_vital
        $historia_fields = [
            'accidentes_embarazo', 'dificultades_emocionales_embarazo', 
            'tipo_parto', 'metodo_parto', 'otras_dificultades_embarazo', 'peso_nacer', 
            'talla_nacer', 'edad_caminar', 'edad_hablar', 'periodo_lactancia', 
            'edad_dejar_biberon', 'edad_control_esfinteres', 'enfermedades', 'accidentes', 
            'alergias', 'cirugias', 'perdida_conocimiento', 'otros_datos_salud', 
            'antecedentes_patologicos', 'enfermedades_mentales', 'relacion_padre', 
            'relacion_madre', 'relacion_otros', 'observaciones_relaciones', 'habitos_costumbres'
        ];

        // Historia Vital
        $historia_data = array_intersect_key($datos, array_flip($historia_fields));
        $historia_data['ficha_acumulativa_id'] = $ficha_id;

        $stmt = $this->conn->prepare("SELECT id FROM historia_vital WHERE ficha_acumulativa_id = :ficha_id");
        $stmt->execute(['ficha_id' => $ficha_id]);
        $historia_id = $stmt->fetchColumn();

        error_log("Intentando insertar/actualizar historia_vital");
        error_log("Datos para historia_vital: " . print_r($historia_data, true));
        
        if ($historia_id) {
            $historia_data['id'] = $historia_id;
            $this->updateRecord('historia_vital', $historia_data, 'id');
        } else {
            $this->insertRecord('historia_vital', $historia_data);
        }

        // Manejar los datos de familiares (madre, padre, representante)
        $tipos_familiares = ['madre', 'padre', 'representante'];
        foreach ($tipos_familiares as $tipo) {
            if (!empty($datos["{$tipo}_nombres"])) {
                $familiar_data = [
                    'ficha_acumulativa_id' => $ficha_id,
                    'nombre_apellido' => $datos["{$tipo}_nombres"],
                    'edad' => $datos["{$tipo}_edad"] ?? null,
                    'parentesco' => $tipo == 'representante' ? $datos['rep_parentesco'] : $tipo,
                    'estado_civil' => $datos["{$tipo}_estado_civil"] ?? null,
                    'instruccion' => $datos["{$tipo}_instruccion"] ?? null,
                    'profesion_ocupacion' => $datos["{$tipo}_profesion"] ?? null,
                    'lugar_trabajo' => $datos["{$tipo}_lugar_trabajo"] ?? null,
                    'telefono_contacto' => $datos["{$tipo}_telefono"] ?? null,
                    'tipo' => $tipo
                ];

                error_log("Intentando insertar/actualizar familiar: $tipo");
                error_log("Datos para familiar: " . print_r($familiar_data, true));

                $stmt = $this->conn->prepare("SELECT id FROM familiares WHERE ficha_acumulativa_id = :ficha_id AND tipo = :tipo");
                $stmt->execute(['ficha_id' => $ficha_id, 'tipo' => $tipo]);
                $familiar_id = $stmt->fetchColumn();

                if ($familiar_id) {
                    $familiar_data['id'] = $familiar_id;
                    $this->updateRecord('familiares', $familiar_data, 'id');
                } else {
                    $this->insertRecord('familiares', $familiar_data);
                }
            }
        }

        $this->conn->commit();
        error_log("TransacciÃ³n completada con Ã©xito");
        return true;
    } catch (Exception $e) {
        $this->conn->rollBack();
        error_log("Error en guardarFichaAcumulativa: " . $e->getMessage());
        error_log("Stack trace: " . $e->getTraceAsString());
        throw $e;
    }
}

private function insertRecord($table, $data) {
    $fields = array_keys($data);
    $values = array_map(function($field) { return ":$field"; }, $fields);
    
    $query = "INSERT INTO $table (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $values) . ")";
    $stmt = $this->conn->prepare($query);
    
    foreach ($data as $key => $value) {
        $stmt->bindValue(":$key", $value);
    }
    
    $result = $stmt->execute();
    if (!$result) {
        error_log("Error en inserciÃ³n: " . print_r($stmt->errorInfo(), true));
        return false;
    }
    return $this->conn->lastInsertId();
}

private function updateRecord($table, $data, $primary_key) {
    $fields = array_keys($data);
    $set = array_map(function($field) { return "$field = :$field"; }, $fields);
    
    $query = "UPDATE $table SET " . implode(', ', $set) . " WHERE $primary_key = :$primary_key";
    $stmt = $this->conn->prepare($query);
    
    foreach ($data as $key => $value) {
        $stmt->bindValue(":$key", $value);
    }
    
    $result = $stmt->execute();
    if (!$result) {
        error_log("Error en actualizaciÃ³n: " . print_r($stmt->errorInfo(), true));
        return false;
    }
    return true;
}
    private function guardarFamiliar($datos, $tipo) {
        $query = "INSERT INTO familiares (
                    estudiante_id, nombre_apellido, edad, estado_civil, instruccion, 
                    profesion_ocupacion, lugar_trabajo, telefono_contacto, tipo
                  ) VALUES (
                    :estudiante_id, :nombre_apellido, :edad, :estado_civil, :instruccion, 
                    :profesion_ocupacion, :lugar_trabajo, :telefono_contacto, :tipo
                  ) ON DUPLICATE KEY UPDATE 
                    nombre_apellido = VALUES(nombre_apellido),
                    edad = VALUES(edad),
                    estado_civil = VALUES(estado_civil),
                    instruccion = VALUES(instruccion),
                    profesion_ocupacion = VALUES(profesion_ocupacion),
                    lugar_trabajo = VALUES(lugar_trabajo),
                    telefono_contacto = VALUES(telefono_contacto)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':estudiante_id' => $datos['estudiante_id'],
            ':nombre_apellido' => $datos["{$tipo}_nombres"],
            ':edad' => $datos["{$tipo}_edad"],
            ':estado_civil' => $datos["{$tipo}_estado_civil"],
            ':instruccion' => $datos["{$tipo}_instruccion"],
            ':profesion_ocupacion' => $datos["{$tipo}_profesion"],
            ':lugar_trabajo' => $datos["{$tipo}_lugar_trabajo"],
            ':telefono_contacto' => $datos["{$tipo}_telefono"],
            ':tipo' => $tipo
        ]);
    }

public function obtenerDatosCompletosEstudiante($estudiante_id) {
    // Obtener datos bÃ¡sicos del estudiante
    $query = "SELECT * FROM estudiantes WHERE id = :id";
    $stmt = $this->conn->prepare($query);
    $stmt->execute(['id' => $estudiante_id]);
    $estudiante = $stmt->fetch(PDO::FETCH_ASSOC);

    // Obtener datos de ficha_acumulativa
    $query = "SELECT * FROM ficha_acumulativa WHERE estudiante_id = :id";
    $stmt = $this->conn->prepare($query);
    $stmt->execute(['id' => $estudiante_id]);
    $ficha = $stmt->fetch(PDO::FETCH_ASSOC);

    // Obtener datos de historia_vital
    $query = "SELECT * FROM historia_vital WHERE ficha_acumulativa_id = :id";
    $stmt = $this->conn->prepare($query);
    $stmt->execute(['id' => $ficha['id']]);
    $historia = $stmt->fetch(PDO::FETCH_ASSOC);

    // Obtener datos de familiares
    $query = "SELECT * FROM familiares WHERE ficha_acumulativa_id = :id";
    $stmt = $this->conn->prepare($query);
    $stmt->execute(['id' => $ficha['id']]);
    $familiares = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Organizar los familiares por tipo
    $familiares_organizados = [
        'madre' => null,
        'padre' => null,
        'representante' => null,
        'otros' => []
    ];
    foreach ($familiares as $familiar) {
        if ($familiar['tipo'] == 'madre') $familiares_organizados['madre'] = $familiar;
        elseif ($familiar['tipo'] == 'padre') $familiares_organizados['padre'] = $familiar;
        elseif ($familiar['tipo'] == 'representante') $familiares_organizados['representante'] = $familiar;
        else $familiares_organizados['otros'][] = $familiar;
    }

    // Combinar todos los datos
    $datos_completos = array_merge($estudiante, $ficha, $historia, $familiares_organizados);

    return $datos_completos;
}

public function obtenerFichaAcumulativa($estudiante_id) {
    try {
        // Obtener datos de ficha_acumulativa
        $query = "SELECT * FROM ficha_acumulativa WHERE estudiante_id = :estudiante_id";
        $stmt = $this->conn->prepare($query);
        $stmt->execute(['estudiante_id' => $estudiante_id]);
        $ficha = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ficha) {
            return null; // No se encontrÃ³ ficha acumulativa para este estudiante
        }

        // Obtener datos de historia_vital
        $query = "SELECT * FROM historia_vital WHERE ficha_acumulativa_id = :ficha_id";
        $stmt = $this->conn->prepare($query);
        $stmt->execute(['ficha_id' => $ficha['id']]);
        $historia_vital = $stmt->fetch(PDO::FETCH_ASSOC);

        // Combinar datos de historia_vital con ficha
        $ficha['historia_vital'] = $historia_vital;

        // Obtener datos de familiares
        $query = "SELECT * FROM familiares WHERE ficha_acumulativa_id = :ficha_id";
        $stmt = $this->conn->prepare($query);
        $stmt->execute(['ficha_id' => $ficha['id']]);
        $familiares = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Organizar los familiares por tipo
        $ficha['familiares'] = [
            'madre' => null,
            'padre' => null,
            'representante' => null,
            'otros' => []
        ];

        foreach ($familiares as $familiar) {
            switch ($familiar['tipo']) {
                case 'madre':
                    $ficha['familiares']['madre'] = $familiar;
                    break;
                case 'padre':
                    $ficha['familiares']['padre'] = $familiar;
                    break;
                case 'representante':
                    $ficha['familiares']['representante'] = $familiar;
                    break;
                default:
                    $ficha['familiares']['otros'][] = $familiar;
            }
        }

        // Obtener datos del estudiante
        $query = "SELECT nombres, apellidos, curso_ingreso FROM estudiantes WHERE id = :estudiante_id";
        $stmt = $this->conn->prepare($query);
        $stmt->execute(['estudiante_id' => $estudiante_id]);
        $estudiante = $stmt->fetch(PDO::FETCH_ASSOC);

        // Combinar datos del estudiante con ficha
        $ficha['estudiante'] = $estudiante;

        return $ficha;
    } catch (PDOException $e) {
        error_log("Error en obtenerFichaAcumulativa: " . $e->getMessage());
        return null;
    }
}

    public function obtenerEstudiante($estudiante_id) {
        $query = "SELECT id, nombres, apellidos, curso_ingreso 
                  FROM estudiantes 
                  WHERE id = :estudiante_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function obtenerCitasAtendidas($filtro = '') {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT c.id as cita_id, c.fecha_hora, 
                         e.id as entrevista_id, e.observaciones, e.usuario,
                         est.id as estudiante_id, 
                         CONCAT(est.nombres, ' ', est.apellidos) as nombre_estudiante,
                         fa.archivo_pdf,
                         fa.foto_estudiante
                  FROM citas_dece c
                  JOIN entrevistas_dece e ON c.estudiante_id = e.estudiante_id
                  JOIN estudiantes est ON c.estudiante_id = est.id
                  LEFT JOIN ficha_acumulativa fa ON est.id = fa.estudiante_id
                  WHERE c.estado = 'atendida'
                  AND est.periodo_id = :periodo_id";
        
        if (!empty($filtro)) {
            $query .= " AND (est.nombres LIKE :filtro OR est.apellidos LIKE :filtro)";
        }
        
        $query .= " ORDER BY c.fecha_hora DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        
        if (!empty($filtro)) {
            $filtro = "%$filtro%";
            $stmt->bindParam(':filtro', $filtro);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function actualizarObservacionEntrevista($entrevista_id, $nueva_observacion) {
        $query = "UPDATE entrevistas_dece SET observaciones = :observaciones WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':observaciones', $nueva_observacion);
        $stmt->bindParam(':id', $entrevista_id);
        return $stmt->execute();
    }

    public function obtenerCitasAgendadas() {
        $query = "SELECT fecha_hora FROM citas_dece WHERE estado = 'pendiente'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }


}

// Clase Academico
class Academico extends Usuario {
    public function login($email, $password) {
        $query = "SELECT id, nombre, apellido, password FROM " . $this->table_name . " WHERE email = ? AND tipo = 'academico' LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row && password_verify($password, $row['password'])) {
            $this->id = $row['id'];
            $this->nombre = $row['nombre'];
            $this->apellido = $row['apellido'];
            return true;
        }
        return false;
    }

    public function obtenerEstudiantesParaEvaluar() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, 
                         CASE WHEN ed.id IS NOT NULL THEN 'SÃ­' ELSE 'No' END AS entrevista_dece
                  FROM estudiantes e
                  LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
                  WHERE e.estado = 'pendiente'
                  AND e.periodo_id = :periodo_id
                  ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

public function registrarEvaluacion($estudiante_id, $materia, $nota, $observacion) {
    // Primero, verificamos si ya existe una evaluaciÃ³n para este estudiante y materia
    $query = "SELECT id FROM evaluaciones_academicas 
              WHERE estudiante_id = ? AND materia = ?";
    $stmt = $this->conn->prepare($query);
    $stmt->execute([$estudiante_id, $materia]);
    $existente = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existente) {
        // Si existe, actualizamos la evaluaciÃ³n
        $query = "UPDATE evaluaciones_academicas 
                  SET nota = ?, observacion = ? 
                  WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$nota, $observacion, $existente['id']]);
    } else {
        // Si no existe, insertamos una nueva evaluaciÃ³n
        $query = "INSERT INTO evaluaciones_academicas (estudiante_id, materia, nota, observacion) 
                  VALUES (?, ?, ?, ?)";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$estudiante_id, $materia, $nota, $observacion]);
    }
}

    public function obtenerEvaluacionesEstudiante($estudiante_id) {
        $query = "SELECT materia, nota, observacion 
                  FROM evaluaciones_academicas 
                  WHERE estudiante_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$estudiante_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantesSinNotas($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT e.id, CONCAT(e.apellidos, ', ', e.nombres) AS nombre_completo
                  FROM estudiantes e
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.curso_ingreso = :curso AND e.periodo_id = :periodo_id AND ea.id IS NULL 
                  ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':curso', $curso);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantes($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT e.id, CONCAT(e.apellidos, ', ', e.nombres) AS nombre_completo,
                         MAX(CASE WHEN ea.materia = 'ingles' THEN ea.nota END) AS ingles_nota,
                         MAX(CASE WHEN ea.materia = 'ingles' THEN ea.observacion END) AS ingles_observacion,
                         MAX(CASE WHEN ea.materia = 'matematicas' THEN ea.nota END) AS matematicas_nota,
                         MAX(CASE WHEN ea.materia = 'matematicas' THEN ea.observacion END) AS matematicas_observacion,
                         MAX(CASE WHEN ea.materia = 'lenguaje' THEN ea.nota END) AS lenguaje_nota,
                         MAX(CASE WHEN ea.materia = 'lenguaje' THEN ea.observacion END) AS lenguaje_observacion,
                         MAX(CASE WHEN ea.materia = 'evaluacion' THEN ea.nota END) AS evaluacion_nota,
                         MAX(CASE WHEN ea.materia = 'evaluacion' THEN ea.observacion END) AS evaluacion_observacion
                  FROM estudiantes e
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.curso_ingreso = :curso
                  AND e.periodo_id = :periodo_id
                  GROUP BY e.id
                  ORDER BY e.apellidos, e.nombres";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':curso', $curso, PDO::PARAM_STR);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function registrarNota($estudiante_id, $materia, $nota, $observacion, $subnivel) {
        // Primero, verificamos si ya existe una nota para este estudiante y materia
        $query = "SELECT id FROM evaluaciones_academicas 
                  WHERE estudiante_id = :estudiante_id AND materia = :materia AND subnivel = :subnivel";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id, PDO::PARAM_INT);
        $stmt->bindParam(':materia', $materia, PDO::PARAM_STR);
        $stmt->bindParam(':subnivel', $subnivel, PDO::PARAM_STR);
        $stmt->execute();
        $existente = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existente) {
            // Si existe, actualizamos la nota
            $query = "UPDATE evaluaciones_academicas 
                      SET nota = :nota, observacion = :observacion 
                      WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':nota', $nota);
            $stmt->bindParam(':observacion', $observacion);
            $stmt->bindParam(':id', $existente['id'], PDO::PARAM_INT);
        } else {
            // Si no existe, insertamos una nueva nota
            $query = "INSERT INTO evaluaciones_academicas (estudiante_id, materia, nota, observacion, subnivel) 
                      VALUES (:estudiante_id, :materia, :nota, :observacion, :subnivel)";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':estudiante_id', $estudiante_id, PDO::PARAM_INT);
            $stmt->bindParam(':materia', $materia);
            $stmt->bindParam(':nota', $nota);
            $stmt->bindParam(':observacion', $observacion);
            $stmt->bindParam(':subnivel', $subnivel);
        }

        return $stmt->execute();
    }

    public function obtenerEstadisticasInscripciones() {
        $query = "SELECT 
                    curso_ingreso, 
                    COUNT(*) as total,
                    SUM(CASE WHEN EXISTS (
                        SELECT 1 FROM evaluaciones_academicas ea 
                        WHERE ea.estudiante_id = e.id
                    ) THEN 1 ELSE 0 END) as evaluados,
                    SUM(CASE WHEN NOT EXISTS (
                        SELECT 1 FROM evaluaciones_academicas ea 
                        WHERE ea.estudiante_id = e.id
                    ) THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes e
                  WHERE periodo_id = :periodo_id
                  GROUP BY curso_ingreso
                  ORDER BY FIELD(curso_ingreso, 'Inicial', 'Preparatoria', '2do EGB', '3ero EGB', 
                               '4to EGB', '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', 
                               '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantesPorCursoAcademico($curso) {
        $query = "SELECT 
                    e.id,
                    e.nombres, 
                    e.apellidos,
                    CASE WHEN MAX(ea.id) IS NOT NULL THEN 1 ELSE 0 END as evaluado,
                    MAX(ea.nota) as ultima_nota
                  FROM estudiantes e
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.curso_ingreso = :curso
                  AND e.periodo_id = :periodo_id
                  GROUP BY e.id, e.nombres, e.apellidos
                  ORDER BY e.apellidos, e.nombres";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':curso', $curso);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        
        $estudiantes = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $estudiantes[] = [
                'nombre' => $row['apellidos'] . ', ' . $row['nombres'],
                'evaluado' => (bool)$row['evaluado'],
                'ultima_nota' => $row['ultima_nota']
            ];
        }
        
        return $estudiantes;
    }
    public function obtenerEstadisticasPorSemana($semanas = 4) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    YEARWEEK(fecha_inscripcion) as semana,
                    COUNT(*) as total,
                    SUM(CASE WHEN estado = 'aprobadofinal' THEN 1 ELSE 0 END) as aprobados,
                    SUM(CASE WHEN estado = 'rechazado' THEN 1 ELSE 0 END) as rechazados,
                    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes
                  WHERE fecha_inscripcion >= DATE_SUB(CURDATE(), INTERVAL ? WEEK)
                  AND periodo_id = :periodo_id
                  GROUP BY YEARWEEK(fecha_inscripcion)
                  ORDER BY semana DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute([$semanas]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerCursosConNotas() {

    $periodo_id = $_SESSION['periodo_id'] ?? null;
    $query = "SELECT DISTINCT e.curso_ingreso 
              FROM estudiantes e
              INNER JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
              WHERE periodo_id = :periodo_id
              ORDER BY FIELD(e.curso_ingreso, 
                  'Inicial', 'Preparatoria', '2do EGB', '3ero EGB', '4to EGB', 
                  '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', 
                  '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU')";
    $stmt = $this->conn->prepare($query);
    $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

    public function obtenerEstudiantesConNotas($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT DISTINCT e.id, CONCAT(e.apellidos, ', ', e.nombres) AS nombre_completo
                  FROM estudiantes e
                  INNER JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.curso_ingreso = :curso
                  AND periodo_id = :periodo_id
                  ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':curso', $curso);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerDatosParaActa($estudiante_id) {
        // Obtener datos del estudiante
        $query = "SELECT e.nombres, e.apellidos, e.curso_ingreso, e.nombre_responsable,
                         MAX(CASE WHEN ea.materia = 'matematicas' THEN ea.nota END) AS nota_matematicas,
                         MAX(CASE WHEN ea.materia = 'lenguaje' THEN ea.nota END) AS nota_lenguaje,
                         MAX(CASE WHEN ea.materia = 'ingles' THEN ea.nota END) AS nota_ingles
                  FROM estudiantes e
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.id = :estudiante_id
                  GROUP BY e.id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id, PDO::PARAM_INT);
        $stmt->execute();
        $datos = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($datos) {
            // Formatear el nombre completo del estudiante
            $datos['nombre_estudiante'] = $datos['nombres'] . ' ' . $datos['apellidos'];
            
            // Establecer valores por defecto si no hay notas
            $datos['nota_matematicas'] = $datos['nota_matematicas'] ?? 'N/A';
            $datos['nota_lenguaje'] = $datos['nota_lenguaje'] ?? 'N/A';
            $datos['nota_ingles'] = $datos['nota_ingles'] ?? 'N/A';
        }
        
        return $datos;
    }
}


class Economato extends Usuario {
    public function __construct($db) {
        parent::__construct($db);
        $this->tipo = 'economato';
    }

    public function login($email, $password) {
        return parent::login($email, $password);
    }

    public function actualizarPagoInscripcion($estudiante_id, $pago_estado) {
        $query = "UPDATE estudiantes SET pago_inscripcion = :pago_estado WHERE id = :id AND pago_inscripcion IS NULL";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':pago_estado', $pago_estado);
        $stmt->bindParam(':id', $estudiante_id);
        return $stmt->execute();
    }

        public function obtenerEstadisticasInscripciones() {

        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    curso_ingreso, 
                    COUNT(*) as total,
                    SUM(CASE WHEN pago_inscripcion = 1 THEN 1 ELSE 0 END) as pagados,
                    SUM(CASE WHEN pago_inscripcion IS NULL THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes
                  WHERE periodo_id = :periodo_id
                  GROUP BY curso_ingreso
                  ORDER BY FIELD(curso_ingreso, 'Inicial', 'Preparatoria', '2do EGB', '3ero EGB', '4to EGB', '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadisticasPorSemana($semanas = 4) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    YEARWEEK(fecha_inscripcion) as semana,
                    COUNT(*) as total,
                    SUM(CASE WHEN pago_inscripcion = 1 THEN 1 ELSE 0 END) as pagados,
                    SUM(CASE WHEN pago_inscripcion IS NULL THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes
                  WHERE fecha_inscripcion >= DATE_SUB(CURDATE(), INTERVAL ? WEEK)
                  AND periodo_id = :periodo_id
                  GROUP BY YEARWEEK(fecha_inscripcion)
                  ORDER BY semana DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute([$semanas]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstudiantes($filtro = '', $limite = null, $offset = 0) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT id, nombres, apellidos, curso_ingreso, pago_inscripcion 
                  FROM estudiantes 
                  WHERE periodo_id = :periodo_id
                  AND (nombres LIKE :filtro OR apellidos LIKE :filtro)
                  ORDER BY apellidos, nombres";
        
        if ($limite !== null) {
            $query .= " LIMIT :offset, :limite";
        }
        
        $stmt = $this->conn->prepare($query);
        $filtro = "%$filtro%";
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':filtro', $filtro, PDO::PARAM_STR);
        
        if ($limite !== null) {
            $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindParam(':limite', $limite, PDO::PARAM_INT);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarEstudiantes($filtro = '') {
        $periodo_id = $_SESSION['periodo_id'] ?? null;

        $query = "SELECT COUNT(*) FROM estudiantes WHERE periodo_id = :periodo_id AND (nombres LIKE :filtro OR apellidos LIKE :filtro)";
        $stmt = $this->conn->prepare($query);
        $filtro = "%$filtro%";
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':filtro', $filtro, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchColumn();
    }

    public function obtenerEstudiantePorId($id) {
        $query = "SELECT id, nombres, apellidos, curso_ingreso, pago_inscripcion 
                  FROM estudiantes 
                  WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function obtenerCursosConAprobadosFinal() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT DISTINCT curso_ingreso 
                  FROM estudiantes 
                  WHERE periodo_id = :periodo_id 
                  AND estado = 'aprobadofinal'
                  ORDER BY FIELD(curso_ingreso, 
                    'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', 
                    '5TO EGB', '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', 
                    '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function obtenerEstudiantesAprobadosFinalPorCurso($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT id, nombres, apellidos, curso_ingreso, monto_abono, observacion_abono 
                  FROM estudiantes 
                  WHERE periodo_id = :periodo_id 
                  AND estado = 'aprobadofinal'
                  AND curso_ingreso = :curso
                  ORDER BY apellidos, nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':curso', $curso, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function registrarAbono($estudiante_id, $monto, $observacion = null) {
        $query = "UPDATE estudiantes 
                  SET monto_abono = :monto, observacion_abono = :observacion 
                  WHERE id = :id AND estado = 'aprobadofinal'";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':monto', $monto, PDO::PARAM_STR);
        $stmt->bindParam(':observacion', $observacion, PDO::PARAM_STR);
        $stmt->bindParam(':id', $estudiante_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function obtenerEstadisticasAbonos() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    curso_ingreso,
                    COALESCE(SUM(monto_abono), 0) as total_abonos,
                    COUNT(CASE WHEN monto_abono IS NOT NULL AND monto_abono > 0 THEN 1 END) as estudiantes_con_abono
                  FROM estudiantes
                  WHERE periodo_id = :periodo_id 
                  AND estado = 'aprobadofinal'
                  GROUP BY curso_ingreso
                  ORDER BY FIELD(curso_ingreso, 
                    'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', 
                    '5TO EGB', '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', 
                    '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerAbonosPorCurso($curso) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT id, nombres, apellidos, monto_abono, observacion_abono 
                  FROM estudiantes 
                  WHERE periodo_id = :periodo_id 
                  AND estado = 'aprobadofinal'
                  AND curso_ingreso = :curso
                  ORDER BY apellidos, nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':curso', $curso, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function obtenerDatosReporteAbonos() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT id, nombres, apellidos, curso_ingreso, monto_abono, observacion_abono 
                  FROM estudiantes 
                  WHERE periodo_id = :periodo_id 
                  AND estado = 'aprobadofinal'
                  ORDER BY FIELD(curso_ingreso, 
                    'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', 
                    '5TO EGB', '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', 
                    '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU'),
                    apellidos, nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Agrupar por curso
        $datosPorCurso = [];
        foreach ($estudiantes as $est) {
            $curso = $est['curso_ingreso'];
            if (!isset($datosPorCurso[$curso])) {
                $datosPorCurso[$curso] = [];
            }
            $datosPorCurso[$curso][] = $est;
        }
        
        return $datosPorCurso;
    }
}

// Clase Directivo
class Directivo extends Usuario {
    public function __construct($db) {
        parent::__construct($db);
        $this->tipo = 'directivo';
    }

    public function obtenerDatosEstudiantesParaExportar() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo, e.fecha_inscripcion, 
                     e.nombre_responsable, e.email_padre, e.email_madre, e.observaciones,
                     e.estado,
                     CASE WHEN ed.id IS NOT NULL THEN 'SÃ­' ELSE 'No' END AS entrevista_dece,
                     ed.observaciones AS observaciones_dece,
                     GROUP_CONCAT(CONCAT(ea.materia, ': ', ea.nota) SEPARATOR ', ') AS evaluaciones
              FROM estudiantes e
              LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
              LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
              WHERE e.periodo_id = :periodo_id
              GROUP BY e.id
              ORDER BY e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function login($email, $password) {
        $query = "SELECT id, nombre, apellido, password FROM " . $this->table_name . " WHERE email = ? AND tipo = 'directivo' LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $email);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row && password_verify($password, $row['password'])) {
            $this->id = $row['id'];
            $this->nombre = $row['nombre'];
            $this->apellido = $row['apellido'];
            return true;
        }
        return false;
    }

    public function obtenerEstadisticasInscripciones() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    curso_ingreso, 
                    COUNT(*) as total,
                    SUM(CASE WHEN estado = 'aprobadofinal' THEN 1 ELSE 0 END) as aprobados,
                    SUM(CASE WHEN estado = 'negado' THEN 1 ELSE 0 END) as rechazados,
                    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
                    SUM(CASE WHEN estado = 'aprobado' THEN 1 ELSE 0 END) as pendiente_rectorado
                  FROM estudiantes
                  WHERE periodo_id = :periodo_id
                  GROUP BY curso_ingreso
                  ORDER BY FIELD(curso_ingreso, 'INICIAL', 'PREPARATORIA', '2do EGB', '3ero EGB', '4to EGB', '5to EGB', '6to EGB', '7mo EGB', '8vo EGB', '9no EGB', '10mo EGB', '1ero BGU', '2do BGU', '3ero BGU')";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadisticasPorSemana($semanas = 4) {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT 
                    YEARWEEK(fecha_inscripcion) as semana,
                    COUNT(*) as total,
                    SUM(CASE WHEN estado = 'aprobadofinal' THEN 1 ELSE 0 END) as aprobados,
                    SUM(CASE WHEN estado = 'negado' THEN 1 ELSE 0 END) as rechazados,
                    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes
                  FROM estudiantes
                  WHERE fecha_inscripcion >= DATE_SUB(CURDATE(), INTERVAL ? WEEK)
                  AND periodo_id = :periodo_id
                  GROUP BY YEARWEEK(fecha_inscripcion)
                  ORDER BY semana DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute([$semanas]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public function obtenerDatosInformeDetallado() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.grupo,
                         e.estado, e.observaciones, e.observacion_estado,
                         ed.observaciones AS observaciones_dece,
                         GROUP_CONCAT(
                             CONCAT(ea.materia, ': ', ea.nota, ' (', COALESCE(ea.observacion, 'Sin observaciones'), ')')
                             SEPARATOR '\n'
                         ) AS evaluaciones
                  FROM estudiantes e
                  LEFT JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
                  LEFT JOIN evaluaciones_academicas ea ON e.id = ea.estudiante_id
                  WHERE e.periodo_id = :periodo_id
                  GROUP BY e.id, e.curso_ingreso, e.grupo
                  ORDER BY e.grupo, FIELD(e.curso_ingreso, 
                    'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', 
                    '5TO EGB', '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', 
                    '10MO EGB', '1ERO BGU', '2DO BGU', '3ERO BGU'), 
                    e.apellidos, e.nombres";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerGruposUnicos() {
        $periodo_id = $_SESSION['periodo_id'] ?? null;
        $query = "SELECT DISTINCT grupo FROM estudiantes WHERE grupo IS NOT NULL AND periodo_id = :periodo_id ORDER BY grupo";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function obtenerEstudiantesParaAprobacionFinal($busqueda = '') {
    $periodo_id = $_SESSION['periodo_id'] ?? null;
 
    $query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso, e.observaciones,
                     ed.realizada AS entrevista_realizada, ed.observaciones AS observaciones_dece,
                     fa.foto_estudiante
              FROM estudiantes e
              INNER JOIN entrevistas_dece ed ON e.id = ed.estudiante_id
              LEFT JOIN ficha_acumulativa fa ON e.id = fa.estudiante_id
              INNER JOIN (
                  SELECT estudiante_id
                  FROM evaluaciones_academicas
                  GROUP BY estudiante_id
                  HAVING COUNT(*) > 0
              ) ea ON e.id = ea.estudiante_id
              WHERE e.estado = 'aprobado'
                AND e.periodo_id = :periodo_id
                AND ed.realizada = 1
                AND (e.nombres LIKE :busqueda OR e.apellidos LIKE :busqueda OR e.curso_ingreso LIKE :busqueda)
              ORDER BY FIELD(e.curso_ingreso,
                           'INICIAL',
                           'PREPARATORIA',
                           '2DO EGB',
                           '3ERO EGB',
                           '4TO EGB',
                           '5TO EGB',
                           '6TO EGB',
                           '7MO EGB',
                           '8VO EGB',
                           '9NO EGB',
                           '10MO EGB',
                           '1ERO BGU',
                           '2DO BGU',
                           '3ERO BGU'),
                       e.apellidos, e.nombres";
 
        $stmt = $this->conn->prepare($query);
        $busquedaParam = "%$busqueda%";
        $stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
        $stmt->bindParam(':busqueda', $busquedaParam);
        $stmt->execute();
 
        $estudiantes = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $estudiante = $row;
            $estudiante['evaluaciones'] = $this->obtenerEvaluacionesEstudiante($row['id']);
            $estudiantes[] = $estudiante;
        }
 
        return $estudiantes;
    }


    private function obtenerEvaluacionesEstudiante($estudiante_id) {
        $query = "SELECT materia, nota, observacion 
                  FROM evaluaciones_academicas 
                  WHERE estudiante_id = :estudiante_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':estudiante_id', $estudiante_id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function aprobarCupoFinal($estudiante_id) {
        $query = "UPDATE estudiantes SET estado = 'aprobadofinal' WHERE id = ? AND estado = 'aprobado'";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$estudiante_id]);
    }
}

class PeriodoLectivo {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    public function obtenerPeriodoActivo() {
        $query = "SELECT * FROM periodos_lectivos WHERE activo = 1 LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function obtenerTodosPeriodos() {
        $query = "SELECT * FROM periodos_lectivos ORDER BY anio_inicio DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function obtenerPeriodoPorId($id) {
        $query = "SELECT * FROM periodos_lectivos WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function cambiarPeriodoActivo($nuevo_periodo_id) {
        try {
            $this->conn->beginTransaction();
            
            // Desactivar todos los periodos
            $query = "UPDATE periodos_lectivos SET activo = 0";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            // Activar el nuevo periodo
            $query = "UPDATE periodos_lectivos SET activo = 1 WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $nuevo_periodo_id);
            $stmt->execute();
            
            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error al cambiar periodo: " . $e->getMessage());
            return false;
        }
    }
}

// FunciÃ³n para actualizar estadÃ­sticas
function actualizarEstadisticas($conn, $curso, $estado) {
    $semana = date('W');
    $anio = date('Y');

    $query = "INSERT INTO estadisticas (semana, anio, curso, inscritos, aprobados, negados) 
              VALUES (:semana, :anio, :curso, 1, :aprobados, :negados) 
              ON DUPLICATE KEY UPDATE 
              inscritos = inscritos + 1, 
              aprobados = aprobados + :aprobados, 
              negados = negados + :negados";

    $stmt = $conn->prepare($query);
    $stmt->bindParam(":semana", $semana);
    $stmt->bindParam(":anio", $anio);
    $stmt->bindParam(":curso", $curso);
    $aprobados = ($estado == 'aprobadofinal') ? 1 : 0;
    $negados = ($estado == 'negado') ? 1 : 0;
    $stmt->bindParam(":aprobados", $aprobados);
    $stmt->bindParam(":negados", $negados);

    return $stmt->execute();
}
?>