<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$test_file = 'uploads/test.txt';
if (file_put_contents($test_file, 'Test') === false) {
    die("No se puede escribir en la carpeta uploads. Por favor, verifica los permisos.");
} else {
    unlink($test_file);
    //die("se subio el archivo");
}

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

$mensaje = '';
$ficha = null;
$estudiante_id = isset($_GET['estudiante_id']) ? $_GET['estudiante_id'] : null;

// Definir el valor por defecto para las fechas
$fecha_default = null; // o cualquiera de las otras opciones mencionadas

// Aplicar el valor por defecto a los campos de fecha
$campos_fecha = ['fecha_nacimiento', 'fecha_entrevista', 'fecha_ingreso_institucion'];

foreach ($campos_fecha as $campo) {
    if (!isset($_POST[$campo]) || empty($_POST[$campo])) {
        $_POST[$campo] = $fecha_default;
    }
}

$campos_numericos = ['ingresos_padre', 'ingresos_madre', 'ingresos_otros', 'total_ingresos', 'total_egresos'];
foreach ($campos_numericos as $campo) {
    if (!isset($_POST[$campo]) || $_POST[$campo] === '') {
        $_POST[$campo] = 0; // O null, dependiendo de cómo esté configurada tu base de datos
    }
}

if ($estudiante_id) {
    // Obtener información del estudiante
    $estudiante = $dece->obtenerEstudiante($estudiante_id);
    $ficha = $dece->obtenerFichaAcumulativa($estudiante_id);
}



if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // Para servicios_basicos
    if (isset($_POST['servicios_basicos']) && is_array($_POST['servicios_basicos'])) {
        $_POST['servicios_basicos'] = implode(',', $_POST['servicios_basicos']);
    } else {
        $_POST['servicios_basicos'] = '';
    }

    // Para atencion_medica
    if (isset($_POST['atencion_medica']) && is_array($_POST['atencion_medica'])) {
        $_POST['atencion_medica'] = implode(',', $_POST['atencion_medica']);
    } else {
        $_POST['atencion_medica'] = '';
    }

    // Para antecedentes_patologicos
    if (isset($_POST['antecedentes_patologicos']) && is_array($_POST['antecedentes_patologicos'])) {
        $_POST['antecedentes_patologicos'] = implode(',', $_POST['antecedentes_patologicos']);
    } else {
        $_POST['antecedentes_patologicos'] = '';
    }

    // Convertir checkboxes a booleanos
    $campos_booleanos = ['familiar_con_discapacidad', 'tiene_discapacidad', 'tiene_alergias', 'ha_repetido_anio'];
    foreach ($campos_booleanos as $campo) {
        $_POST[$campo] = isset($_POST[$campo]) ? 1 : 0;
    }

    $campos = [
    'estudiante_id', 'fecha_entrevista', 'direccion_domicilio', 'punto_referencia', 
    'telefono_contacto', 'descripcion_estructura_familiar', 'familiar_con_discapacidad', 
    'familiar_discapacidad_detalle', 'observaciones_familiares', 'ingresos_padre', 
    'ingresos_madre', 'ingresos_otros', 'total_ingresos', 'total_egresos', 
    'condicion_vivienda', 'servicios_basicos', 'observaciones_socioeconomicas', 
    'tiene_discapacidad', 'numero_carnet_discapacidad', 'detalle_discapacidad', 
    'condicion_medica_especifica', 'tiene_alergias', 'detalle_alergias', 
    'medicamentos_alergias', 'atencion_medica', 'medico_regular', 'observaciones_salud', 
    'fecha_ingreso_institucion', 'institucion_procedencia', 'ha_repetido_anio', 
    'asignaturas_preferencia', 'asignaturas_dificultades', 'dignidades_alcanzadas', 
    'logros_academicos', 'participacion_clubes', 'participacion_extracurricular', 'accidentes_embarazo', 'dificultades_emocionales_embarazo', 
    'tipo_parto', 'metodo_parto', 'otras_dificultades_embarazo', 'peso_nacer', 
    'talla_nacer', 'edad_caminar', 'edad_hablar', 'periodo_lactancia', 
    'edad_dejar_biberon', 'edad_control_esfinteres', 'enfermedades', 'accidentes', 
    'alergias', 'cirugias', 'perdida_conocimiento', 'otros_datos_salud', 
    'antecedentes_patologicos', 'enfermedades_mentales', 'relacion_padre', 
    'relacion_madre', 'relacion_otros', 'observaciones_relaciones', 'habitos_costumbres'
    ];

    $datos = array();
    foreach ($campos as $campo) {
        $datos[$campo] = isset($_POST[$campo]) ? $_POST[$campo] : null;
    }
    error_log("Datos POST recibidos: " . print_r($_POST, true));

   try {
        $estudiante_id = isset($_GET['estudiante_id']) ? $_GET['estudiante_id'] : null;
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $_POST['estudiante_id'] = $estudiante_id;  // Asegúrate de que el ID del estudiante esté en los datos POST
            $resultado = $dece->guardarFichaAcumulativa($_POST,  $_FILES);
            if ($resultado) {
                $mensaje = "Ficha acumulativa guardada con éxito.";
            } else {
                $mensaje = "Error al guardar la ficha acumulativa. Por favor, revise los logs para más detalles.";
            }
        }
    } catch (Exception $e) {
        $mensaje = "Error: " . $e->getMessage();
        error_log("Error en ficha_acumulativa.php: " . $e->getMessage());
    }
    
    // Recargar la ficha con los datos actualizados
    $ficha = $dece->obtenerFichaAcumulativa($estudiante_id);
}



?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha Acumulativa - DECE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="dece_dashboard.php">DECE Dashboard</a>
            <div class="navbar-nav">
                <a class="nav-link" href="dece_dashboard.php">Volver al Dashboard</a>
                <a href="logout.php" class="btn btn-outline-danger">Cerrar Sesión</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>Ficha Acumulativa</h2>
        <?php if ($mensaje): ?>
            <div class="alert alert-info"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if ($estudiante): ?>
            <p>Estudiante: <?php echo htmlspecialchars($estudiante['nombres'] . ' ' . $estudiante['apellidos']); ?></p>
            <p>Curso: <?php echo htmlspecialchars($estudiante['curso_ingreso']); ?></p>
        <?php endif; ?>
        <a href="generar_reporte.php?id=<?php echo $estudiante_id; ?>" class="btn btn-primary">Generar Reporte PDF</a>

        <form method="POST" action="" enctype="multipart/form-data">
            <input type="hidden" name="estudiante_id" value="<?php echo $estudiante_id; ?>">

            <h3>1. Datos de Identificación / Información</h3>

            <div class="mb-3">
                <label for="foto_estudiante" class="form-label">Foto del Estudiante</label>
                <input type="file" class="form-control" id="foto_estudiante" name="foto_estudiante" accept="image/*">
                <?php if (isset($ficha['foto_estudiante']) && !empty($ficha['foto_estudiante'])): ?>
                    <img src="<?php echo htmlspecialchars($ficha['foto_estudiante']); ?>" alt="Foto del estudiante" class="mt-2" style="max-width: 200px;">
                <?php endif; ?>
            </div>
            <div class="mb-3">
                <label for="lugar_nacimiento" class="form-label">Lugar de Nacimiento</label>
                <input type="hidden" name="lugar_nacimiento" value=" ">
                <input type="text" class="form-control" id="lugar_nacimiento" name="lugar_nacimiento" value="<?php echo $ficha ? $ficha['lugar_nacimiento'] : ''; ?>" required>
            </div>
            <div class="mb-3">
                <label for="fecha_nacimiento" class="form-label">Fecha de Nacimiento</label>
                <input type="date" class="form-control" id="fecha_nacimiento" name="fecha_nacimiento" value="<?php echo $ficha ? $ficha['fecha_nacimiento'] : ''; ?>" required>
            </div>
            <div class="mb-3">
                <label for="edad" class="form-label">Edad</label>
                <input type="text" class="form-control" id="edad" name="edad" value="<?php echo $ficha ? $ficha['edad'] : ''; ?>" required>
            </div>
            <div class="mb-3">
                <label for="fecha_entrevista" class="form-label">Fecha de la Entrevista</label>
                <input type="date" class="form-control" id="fecha_entrevista" name="fecha_entrevista" value="<?php echo $ficha ? $ficha['fecha_entrevista'] : ''; ?>" required>
            </div>
            <div class="mb-3">
                <label for="direccion_domicilio" class="form-label">Dirección del Domicilio</label>
                <input type="text" class="form-control" id="direccion_domicilio" name="direccion_domicilio" value="<?php echo $ficha ? $ficha['direccion_domicilio'] : ''; ?>" required>
            </div>
            <div class="mb-3">
                <label for="punto_referencia" class="form-label">Punto de Referencia</label>
                <input type="text" class="form-control" id="punto_referencia" name="punto_referencia" value="<?php echo $ficha ? $ficha['punto_referencia'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="telefono" class="form-label">Teléfono</label>
                <input type="tel" class="form-control" id="telefono" name="telefono_contacto" value="<?php echo $ficha ? $ficha['telefono_contacto'] : ''; ?>">
            </div>

            <h3>2. Datos Familiares</h3>
            <!-- Datos de la Madre -->
            <?php
            $madre = [];
            if (isset($ficha['familiares']) && is_array($ficha['familiares'])) {
                foreach ($ficha['familiares'] as $familiar) {
                    if (isset($familiar['tipo']) && $familiar['tipo'] === 'madre') {
                        $madre = $familiar;
                        break;
                    }
                }
            }
            ?>
            <h4>Madre</h4>
            <div class="mb-3">
            <label for="madre_nombres" class="form-label">Nombres y Apellidos de la Madre</label>
            <input type="hidden" name="madre_nombres" value=" ">
            <input type="text" class="form-control" id="madre_nombres" name="madre_nombres" value="<?php echo isset($madre['nombre_apellido']) ? htmlspecialchars($madre['nombre_apellido']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_edad" class="form-label">Edad</label>
            <input type="hidden" name="madre_edad" value="0">
            <input type="number" class="form-control" id="madre_edad" name="madre_edad" value="<?php echo isset($madre['edad']) ? htmlspecialchars($madre['edad']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_estado_civil" class="form-label">Estado Civil</label>
            <input type="hidden" name="madre_estado_civil" value=" ">
            <input type="text" class="form-control" id="madre_estado_civil" name="madre_estado_civil" value="<?php echo isset($madre['estado_civil']) ? htmlspecialchars($madre['estado_civil']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_instruccion" class="form-label">Instrucción</label>
            <input type="hidden" name="madre_instruccion" value=" ">
            <input type="text" class="form-control" id="madre_instruccion" name="madre_instruccion" value="<?php echo isset($madre['instruccion']) ? htmlspecialchars($madre['instruccion']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_profesion" class="form-label">Profesión u Ocupación</label>
            <input type="hidden" name="madre_profesion" value=" ">
            <input type="text" class="form-control" id="madre_profesion" name="madre_profesion" value="<?php echo isset($madre['profesion_ocupacion']) ? htmlspecialchars($madre['profesion_ocupacion']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_lugar_trabajo" class="form-label">Lugar de Trabajo</label>
            <input type="hidden" name="madre_lugar_trabajo" value=" ">
            <input type="text" class="form-control" id="madre_lugar_trabajo" name="madre_lugar_trabajo" value="<?php echo isset($madre['lugar_trabajo']) ? htmlspecialchars($madre['lugar_trabajo']) : ''; ?>">
        </div>
        <div class="mb-3">
            <label for="madre_telefono" class="form-label">Teléfono de Contacto</label>
            <input type="hidden" name="madre_telefono" value=" ">
            <input type="tel" class="form-control" id="madre_telefono" name="madre_telefono" value="<?php echo isset($madre['telefono_contacto']) ? htmlspecialchars($madre['telefono_contacto']) : ''; ?>">
        </div>

            <!-- Datos del Padre -->
            <?php
                $padre = [];
                if (isset($ficha['familiares']) && is_array($ficha['familiares'])) {
                    foreach ($ficha['familiares'] as $familiar) {
                        if (isset($familiar['tipo']) && $familiar['tipo'] === 'padre') {
                            $padre = $familiar;
                            break;
                        }
                    }
                }
            ?>
            <h4>Padre</h4>
            <div class="mb-3">
                <label for="padre_nombres" class="form-label">Nombres y Apellidos del Padre</label>
                <input type="hidden" name="padre_nombres" value=" ">
                <input type="text" class="form-control" id="padre_nombres" name="padre_nombres" value="<?php echo isset($padre['nombre_apellido']) ? htmlspecialchars($padre['nombre_apellido']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_edad" class="form-label">Edad</label>
                <input type="hidden" name="padre_edad" value="0">
                <input type="number" class="form-control" id="padre_edad" name="padre_edad" value="<?php echo isset($padre['edad']) ? htmlspecialchars($padre['edad']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_estado_civil" class="form-label">Estado Civil</label>
                <input type="hidden" name="padre_estado_civil" value=" ">
                <input type="text" class="form-control" id="padre_estado_civil" name="padre_estado_civil" value="<?php echo isset($padre['estado_civil']) ? htmlspecialchars($padre['estado_civil']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_instruccion" class="form-label">Instrucción</label>
                <input type="hidden" name="padre_instruccion" value=" ">
                <input type="text" class="form-control" id="padre_instruccion" name="padre_instruccion" value="<?php echo isset($padre['instruccion']) ? htmlspecialchars($padre['instruccion']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_profesion" class="form-label">Profesión u Ocupación</label>
                <input type="hidden" name="padre_profesion" value=" ">
                <input type="text" class="form-control" id="padre_profesion" name="padre_profesion" value="<?php echo isset($padre['profesion_ocupacion']) ? htmlspecialchars($padre['profesion_ocupacion']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_lugar_trabajo" class="form-label">Lugar de Trabajo</label>
                <input type="hidden" name="padre_lugar_trabajo" value=" ">
                <input type="text" class="form-control" id="padre_lugar_trabajo" name="padre_lugar_trabajo" value="<?php echo isset($padre['lugar_trabajo']) ? htmlspecialchars($padre['lugar_trabajo']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="padre_telefono" class="form-label">Teléfono de Contacto</label>
                <input type="hidden" name="padre_telefono" value=" ">
                <input type="tel" class="form-control" id="padre_telefono" name="padre_telefono" value="<?php echo isset($padre['telefono_contacto']) ? htmlspecialchars($padre['telefono_contacto']) : ''; ?>">
            </div>

            <h3>Representante</h3>
            <input type="hidden" name="tipo_representante" value="0">
            <div class="mb-3">
                <label class="form-label">Seleccione el Representante:</label>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tipo_representante" id="rep_madre" value="madre" 
                           <?php echo (isset($madre['tipo']) && $madre['tipo'] === 'madre') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="rep_madre">Mamá</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tipo_representante" id="rep_padre" value="padre" 
                           <?php echo (isset($padre['tipo']) && $padre['tipo'] === 'padre') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="rep_padre">Papá</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tipo_representante" id="rep_otro" value="otro" 
                           <?php echo (isset($representante['tipo']) && $representante['tipo'] !== 'madre' && $representante['tipo'] !== 'padre') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="rep_otro">Otro</label>
                </div>
            </div>

            <div id="datos_representante">
                <div id="parentesco_container" class="mb-3" style="display: none;">
                    <label for="rep_parentesco" class="form-label">Parentesco</label>
                    <input type="hidden" name="rep_parentesco" value=" ">
                    <input type="text" class="form-control" id="rep_parentesco" name="rep_parentesco" value="<?php echo $ficha ? $ficha['rep_parentesco'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_nombres" class="form-label">Nombres y Apellidos del Representante</label>
                    <input type="hidden" name="rep_nombres" value=" ">
                    <input type="text" class="form-control" id="rep_nombres" name="rep_nombres" value="<?php echo $ficha ? $ficha['rep_nombres'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_edad" class="form-label">Edad</label>
                    <input type="hidden" name="rep_edad" value="0">
                    <input type="number" class="form-control" id="rep_edad" name="rep_edad" value="<?php echo $ficha ? $ficha['rep_edad'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_estado_civil" class="form-label">Estado Civil</label>
                    <input type="hidden" name="rep_estado_civil" value=" ">
                    <input type="text" class="form-control" id="rep_estado_civil" name="rep_estado_civil" value="<?php echo $ficha ? $ficha['rep_estado_civil'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_instruccion" class="form-label">Instrucción</label>
                    <input type="hidden" name="rep_instruccion" value=" ">
                    <input type="text" class="form-control" id="rep_instruccion" name="rep_instruccion" value="<?php echo $ficha ? $ficha['rep_instruccion'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_profesion" class="form-label">Profesión u Ocupación</label>
                    <input type="hidden" name="rep_profesion" value=" ">
                    <input type="text" class="form-control" id="rep_profesion" name="rep_profesion" value="<?php echo $ficha ? $ficha['rep_profesion'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_lugar_trabajo" class="form-label">Lugar de Trabajo</label>
                    <input type="hidden" name="rep_lugar_trabajo" value=" ">
                    <input type="text" class="form-control" id="rep_lugar_trabajo" name="rep_lugar_trabajo" value="<?php echo $ficha ? $ficha['rep_lugar_trabajo'] : ''; ?>">
                </div>
                <div class="mb-3">
                    <label for="rep_telefono" class="form-label">Teléfono de Contacto</label>
                    <input type="hidden" name="rep_telefono" value=" ">
                    <input type="tel" class="form-control" id="rep_telefono" name="rep_telefono" value="<?php echo $ficha ? $ficha['rep_telefono'] : ''; ?>">
                </div>
            </div>

            <h4>Referencias Familiares del Estudiante</h4>
            <div class="mb-3">
                <label for="personas_vive" class="form-label">Personas con quien vive el estudiante</label>
                <input type="hidden" name="personas_vive" value=" ">
                <textarea class="form-control" id="personas_vive" name="personas_vive" rows="3"><?php echo $ficha ? $ficha['personas_vive'] : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="estructura_familiar" class="form-label">Descripción de la Estructura Familiar</label>
                <input type="hidden" name="descripcion_estructura_familiar" value=" ">
                <textarea class="form-control" id="estructura_familiar" name="descripcion_estructura_familiar" rows="3"><?php echo $ficha ? $ficha['descripcion_estructura_familiar'] : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label">Familiar con alguna discapacidad</label>
                <div class="form-check">
                    <input type="hidden" name="familiar_con_discapacidad" value="0">
                    <input class="form-check-input" type="radio" name="familiar_con_discapacidad" id="familiar_discapacidad_si" value="1" <?php echo ($ficha && $ficha['familiar_con_discapacidad'] == 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="familiar_discapacidad_si">Sí</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="familiar_con_discapacidad" id="familiar_discapacidad_no" value="0" <?php echo ($ficha && $ficha['familiar_con_discapacidad'] == 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="familiar_discapacidad_no">No</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="familiar_discapacidad_quien" class="form-label">Determinar quién (en caso de discapacidad)</label>
                <input type="hidden" name="familiar_discapacidad_detalle" value=" ">
                <input type="text" class="form-control" id="familiar_discapacidad_quien" name="familiar_discapacidad_detalle" value="<?php echo $ficha ? $ficha['familiar_discapacidad_detalle'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="observaciones_familiares" class="form-label">Observaciones</label>
                <input type="hidden" name="observaciones_familiares" value=" ">
                <textarea class="form-control" id="observaciones_familiares" name="observaciones_familiares" rows="3"><?php echo $ficha ? $ficha['observaciones_familiares'] : ''; ?></textarea>
            </div>

             <h3>3. Referencias Socioeconómicas Generales</h3>
            <h4>Ingresos y Egresos de los Miembros de la Familia</h4>
            <div class="mb-3">
                <label for="ingresos_padre" class="form-label">Padre</label>
                <input type="hidden" name="ingresos_padre" value="0,00">
                <input type="number" step="0.01" class="form-control" id="ingresos_padre" name="ingresos_padre" value="<?php echo $ficha ? $ficha['ingresos_padre'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="ingresos_madre" class="form-label">Madre</label>
                <input type="hidden" name="ingresos_madre" value="0,00">
                <input type="number" step="0.01" class="form-control" id="ingresos_madre" name="ingresos_madre" value="<?php echo $ficha ? $ficha['ingresos_madre'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="ingresos_otros" class="form-label">Otros</label>
                <input type="hidden" name="ingresos_otros" value="0,00">
                <input type="number" step="0.01" class="form-control" id="ingresos_otros" name="ingresos_otros" value="<?php echo $ficha ? $ficha['ingresos_otros'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="total_ingresos" class="form-label">Total Ingresos</label>
                <input type="hidden" name="total_ingresos" value="0,00">
                <input type="number" step="0.01" class="form-control" id="total_ingresos" name="total_ingresos" value="<?php echo $ficha ? $ficha['total_ingresos'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="total_egresos" class="form-label">Total Egresos</label>
                <input type="hidden" name="total_egresos" value="0,00">
                <input type="number" step="0.01" class="form-control" id="total_egresos" name="total_egresos" value="<?php echo $ficha ? $ficha['total_egresos'] : ''; ?>">
            </div>

            <h4>Condiciones de Vivienda</h4>
            <div class="mb-3">
                <label class="form-label">Tipo de Vivienda</label>
                <input type="hidden" name="condicion_vivienda" value="0">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="condicion_vivienda" id="vivienda_propia" value="propia" <?php echo ($ficha && $ficha['condicion_vivienda'] == 'propia') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="vivienda_propia">Propia</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="condicion_vivienda" id="vivienda_arrendada" value="arrendada" <?php echo ($ficha && $ficha['condicion_vivienda'] == 'arrendada') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="vivienda_arrendada">Arrendada</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="condicion_vivienda" id="vivienda_prestada" value="prestada" <?php echo ($ficha && $ficha['condicion_vivienda'] == 'prestada') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="vivienda_prestada">Prestada</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="condicion_vivienda" id="vivienda_hipotecada" value="hipotecada" <?php echo ($ficha && $ficha['condicion_vivienda'] == 'hipotecada') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="vivienda_hipotecada">Hipotecada</label>
                </div>
            </div>

            <h4>Servicios</h4>
            <div class="mb-3">
                <div class="form-check">
                    <input type="hidden" name="servicios_basicos" value="">
                    <input class="form-check-input" type="checkbox" id="luz_electrica" name="servicios_basicos[]" value="luz" <?php echo ($ficha && in_array('luz_electrica', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="luz_electrica">Luz Eléctrica</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="agua_potable" name="servicios_basicos[]" value="agua" <?php echo ($ficha && in_array('agua_potable', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="agua_potable">Agua Potable</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sshh" name="servicios_basicos[]" value="sshh" <?php echo ($ficha && in_array('sshh', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="sshh">SSHH</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="pozo_septico" name="servicios_basicos[]" value="pozo_septico" <?php echo ($ficha && in_array('pozo_septico', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="pozo_septico">Pozo Séptico</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="telefono" name="servicios_basicos[]" value="telefono" <?php echo ($ficha && in_array('telefono', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="telefono">Teléfono</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="cable" name="servicios_basicos[]" value="cable" <?php echo ($ficha && in_array('cable', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="cable">Cable</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="celular" name="servicios_basicos[]" value="celular" <?php echo ($ficha && in_array('celular', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="celular">Celular</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="computadora" name="servicios_basicos[]" value="computadora" <?php echo ($ficha && in_array('computadora', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="computadora">Computadora</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="internet" name="servicios_basicos[]" value="internet" <?php echo ($ficha && in_array('internet', explode(',', $ficha['servicios_basicos']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="internet">Internet</label>
                </div>
            </div>

            <div class="mb-3">
                <label for="observaciones_socioeconomicas" class="form-label">Observaciones</label>
                <input type="hidden" name="observaciones_socioeconomicas" value=" ">
                <textarea class="form-control" id="observaciones_socioeconomicas" name="observaciones_socioeconomicas" rows="3"><?php echo $ficha ? $ficha['observaciones_socioeconomicas'] : ''; ?></textarea>
            </div>

            <h3>4. Datos de Salud del Estudiante</h3>
            <div class="mb-3">
                <label class="form-label">¿El estudiante tiene algún tipo de discapacidad?</label>
                <div class="form-check">
                    <input type="hidden" name="tiene_discapacidad" value="0">
                    <input class="form-check-input" type="radio" name="tiene_discapacidad" id="discapacidad_si" value="1" <?php echo ($ficha && $ficha['tiene_discapacidad'] == 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="discapacidad_si">Sí</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tiene_discapacidad" id="discapacidad_no" value="0" <?php echo ($ficha && $ficha['tiene_discapacidad'] == 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="discapacidad_no">No</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="numero_carnet" class="form-label">Nº de Carnet</label>
                <input type="hidden" name="numero_carnet_discapacidad" value=" ">
                <input type="text" class="form-control" id="numero_carnet" name="numero_carnet_discapacidad" value="<?php echo $ficha ? $ficha['numero_carnet_discapacidad'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="tipo_discapacidad" class="form-label">Determinar cuál</label>
                <input type="hidden" name="detalle_discapacidad" value=" ">
                <input type="text" class="form-control" id="tipo_discapacidad" name="detalle_discapacidad" value="<?php echo $ficha ? $ficha['detalle_discapacidad'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">¿El estudiante tiene alguna condición médica específica?</label>
                <div class="form-check">
                    <input type="hidden" name="condicion_medica_especifica" value="0">
                    <input class="form-check-input" type="radio" name="condicion_medica_especifica" id="condicion_medica_si" value="1" <?php echo ($ficha && $ficha['condicion_medica_especifica'] == 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="condicion_medica_si">Sí</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="condicion_medica_especifica" id="condicion_medica_no" value="0" <?php echo ($ficha && $ficha['condicion_medica_especifica'] == 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="condicion_medica_no">No</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="condicion_medica" class="form-label">Determinar cuál</label>
                <input type="hidden" name="condicion_medica" value=" ">
                <input type="text" class="form-control" id="condicion_medica" name="condicion_medica" value="<?php echo $ficha ? $ficha['condicion_medica'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">¿El estudiante padece de alergias?</label>
                <div class="form-check">
                    <input type="hidden" name="tiene_alergias" value="0">
                    <input class="form-check-input" type="radio" name="tiene_alergias" id="alergias_si" value="1" <?php echo ($ficha && $ficha['tiene_alergias'] == 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="alergias_si">Sí</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tiene_alergias" id="alergias_no" value="0" <?php echo ($ficha && $ficha['tiene_alergias'] == 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="alergias_no">No</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="alergias" class="form-label">Determinar cuáles</label>
                <input type="hidden" name="detalle_alergias" value=" ">
                <input type="text" class="form-control" id="alergias" name="detalle_alergias" value="<?php echo $ficha ? $ficha['detalle_alergias'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="medicamentos_alergias" class="form-label">Especificar medicamentos que utiliza</label>
                <input type="hidden" name="medicamentos_alergias" value=" ">
                <input type="text" class="form-control" id="medicamentos_alergias" name="medicamentos_alergias" value="<?php echo $ficha ? $ficha['medicamentos_alergias'] : ''; ?>">
            </div>
                        <div class="mb-3">
                <label class="form-label">El estudiante recibe atención médica en:</label>
                <div class="form-check">
                    <input type="hidden" name="atencion_medica" value="">
                    <input class="form-check-input" type="checkbox" id="atencion_centro_salud" name="atencion_medica[]" value="centro_salud" <?php echo ($ficha && in_array('centro_salud', explode(',', $ficha['atencion_medica']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="atencion_centro_salud">Centro de Salud</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="atencion_hospital_iess" name="atencion_medica[]" value="hospital_iess" <?php echo ($ficha && in_array('hospital_iess', explode(',', $ficha['atencion_medica']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="atencion_hospital_iess">Hospital IESS</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="atencion_clinica_particular" name="atencion_medica[]" value="clinica_particular" <?php echo ($ficha && in_array('clinica_particular', explode(',', $ficha['atencion_medica']))) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="atencion_clinica_particular">Clínica Particular</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="medico_tratante" class="form-label">Nombre del Médico que atiende regularmente al estudiante</label>
                <input type="hidden" name="medico_regular" value=" ">
                <input type="text" class="form-control" id="medico_tratante" name="medico_regular" value="<?php echo $ficha ? $ficha['medico_regular'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="observaciones_salud" class="form-label">Observaciones</label>
                <input type="hidden" name="observaciones_salud" value=" ">
                <textarea class="form-control" id="observaciones_salud" name="observaciones_salud" rows="3"><?php echo $ficha ? $ficha['observaciones_salud'] : ''; ?></textarea>
            </div>

            <h3>5. Datos Académicos / Rendimiento Escolar</h3>
            <div class="mb-3">
                <label for="fecha_ingreso_institucion" class="form-label">Fecha de Ingreso a la Institución</label>
                <input type="hidden" name="fecha_ingreso_institucion" value="">
                <input type="date" class="form-control" id="fecha_ingreso_institucion" name="fecha_ingreso_institucion" value="<?php echo $ficha ? $ficha['fecha_ingreso_institucion'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="institucion_procedencia" class="form-label">Institución Educativa que Procede</label>
                <input type="hidden" name="institucion_procedencia" value=" ">
                <input type="text" class="form-control" id="institucion_procedencia" name="institucion_procedencia" value="<?php echo $ficha ? $ficha['institucion_procedencia'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">¿El estudiante ha repetido de año?</label>
                <div class="form-check">
                    <input type="hidden" name="ha_repetido_anio" value="0">
                    <input class="form-check-input" type="radio" name="ha_repetido_anio" id="repetido_si" value="1" <?php echo ($ficha && $ficha['ha_repetido_anio'] == 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="repetido_si">Sí</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="ha_repetido_anio" id="repetido_no" value="0" <?php echo ($ficha && $ficha['ha_repetido_anio'] == 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="repetido_no">No</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="asignaturas_preferencia" class="form-label">Asignaturas de preferencia del estudiante</label>
                <input type="hidden" name="asignaturas_preferencia" value=" ">
                <input type="text" class="form-control" id="asignaturas_preferencia" name="asignaturas_preferencia" value="<?php echo $ficha ? $ficha['asignaturas_preferencia'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="asignaturas_dificultad" class="form-label">Asignaturas en las que ha tenido dificultades</label>
                <input type="hidden" name="asignaturas_dificultades" value=" ">
                <input type="text" class="form-control" id="asignaturas_dificultad" name="asignaturas_dificultades" value="<?php echo $ficha ? $ficha['asignaturas_dificultades'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="dignidades_alcanzadas" class="form-label">Dignidades Alcanzadas</label>
                <input type="hidden" name="dignidades_alcanzadas" value=" ">
                <input type="text" class="form-control" id="dignidades_alcanzadas" name="dignidades_alcanzadas" value="<?php echo $ficha ? $ficha['dignidades_alcanzadas'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="logros_academicos" class="form-label">Logros Académicos</label>
                <input type="hidden" name="logros_academicos" value=" ">
                <input type="text" class="form-control" id="logros_academicos" name="logros_academicos" value="<?php echo $ficha ? $ficha['logros_academicos'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="participacion_clubes" class="form-label">Participación en Clubes</label>
                <input type="hidden" name="participacion_clubes" value=" ">
                <input type="text" class="form-control" id="participacion_clubes" name="participacion_clubes" value="<?php echo $ficha ? $ficha['participacion_clubes'] : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="actividades_extracurriculares" class="form-label">Actividades Extracurriculares</label>
                <input type="hidden" name="participacion_extracurricular" value=" ">
                <input type="text" class="form-control" id="actividades_extracurriculares" name="participacion_extracurricular" value="<?php echo $ficha ? $ficha['participacion_extracurricular'] : ''; ?>">
            </div>

            <h3>6. Historia Vital</h3>

            <?php
            // Asegúrate de que $ficha['historia_vital'] exista y sea un array
            $historia_vital = isset($ficha['historia_vital']) && is_array($ficha['historia_vital']) ? $ficha['historia_vital'] : [];
            ?>

            <h4>6.1) Embarazo y Parto</h4>
            <div class="mb-3">
                <label for="accidentes_embarazo" class="form-label">Accidentes durante el embarazo</label>
                <input type="hidden" name="accidentes_embarazo" value=" ">
                <input type="text" class="form-control" id="accidentes_embarazo" name="accidentes_embarazo" value="<?php echo isset($historia_vital['accidentes_embarazo']) ? htmlspecialchars($historia_vital['accidentes_embarazo']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="dificultades_embarazo" class="form-label">Dificultades emocionales durante el embarazo</label>
                <input type="hidden" name="dificultades_emocionales_embarazo" value=" ">
                <input type="text" class="form-control" id="dificultades_embarazo" name="dificultades_emocionales_embarazo" value="<?php echo isset($historia_vital['dificultades_emocionales_embarazo']) ? htmlspecialchars($historia_vital['dificultades_emocionales_embarazo']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Parto</label>
                <div class="form-check">
                    <input type="hidden" name="tipo_parto" value="0">
                    <input class="form-check-input" type="radio" name="tipo_parto" id="parto_prematuro" value="prematuro" <?php echo (isset($historia_vital['tipo_parto']) && $historia_vital['tipo_parto'] == 'prematuro') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="parto_prematuro">Prematuro</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="tipo_parto" id="parto_termino" value="a_termino" <?php echo (isset($historia_vital['tipo_parto']) && $historia_vital['tipo_parto'] == 'a_termino') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="parto_termino">A Término</label>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Método de Parto</label>
                <div class="form-check">
                    <input type="hidden" name="metodo_parto" value="0">
                    <input class="form-check-input" type="radio" name="metodo_parto" id="parto_cesarea" value="cesarea" <?php echo (isset($historia_vital['metodo_parto']) && $historia_vital['metodo_parto'] == 'cesarea') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="parto_cesarea">Cesárea</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="metodo_parto" id="parto_normal" value="normal" <?php echo (isset($historia_vital['metodo_parto']) && $historia_vital['metodo_parto'] == 'normal') ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="parto_normal">Parto Normal</label>
                </div>
            </div>
            <div class="mb-3">
                <label for="otras_dificultades_embarazo" class="form-label">Especificar cualquier otra dificultad en el embarazo</label>
                <input type="hidden" name="otras_dificultades_embarazo" value=" ">
                <textarea class="form-control" id="otras_dificultades_embarazo" name="otras_dificultades_embarazo" rows="3"><?php echo isset($historia_vital['otras_dificultades_embarazo']) ? htmlspecialchars($historia_vital['otras_dificultades_embarazo']) : ''; ?></textarea>
            </div>

            <h4>6.2) Datos del Niño/a Recién Nacido</h4>
            <div class="mb-3">
                <label for="peso_nacer" class="form-label">Peso al Nacer</label>
                <input type="hidden" name="peso_nacer" value=" ">
                <input type="text" class="form-control" id="peso_nacer" name="peso_nacer" value="<?php echo isset($historia_vital['peso_nacer']) ? htmlspecialchars($historia_vital['peso_nacer']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="talla_nacer" class="form-label">Talla al Nacer</label>
                <input type="hidden" name="talla_nacer" value=" ">
                <input type="text" class="form-control" id="talla_nacer" name="talla_nacer" value="<?php echo isset($historia_vital['talla_nacer']) ? htmlspecialchars($historia_vital['talla_nacer']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="edad_caminar" class="form-label">Edad que empezó a caminar</label>
                <input type="hidden" name="edad_caminar" value=" ">
                <input type="text" class="form-control" id="edad_caminar" name="edad_caminar" value="<?php echo isset($historia_vital['edad_caminar']) ? htmlspecialchars($historia_vital['edad_caminar']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="edad_hablar" class="form-label">Edad que habló por primera vez</label>
                <input type="hidden" name="edad_hablar" value=" ">
                <input type="text" class="form-control" id="edad_hablar" name="edad_hablar" value="<?php echo isset($historia_vital['edad_hablar']) ? htmlspecialchars($historia_vital['edad_hablar']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="periodo_lactancia" class="form-label">Periodo de Lactancia</label>
                <input type="hidden" name="periodo_lactancia" value=" ">
                <input type="text" class="form-control" id="periodo_lactancia" name="periodo_lactancia" value="<?php echo isset($historia_vital['periodo_lactancia']) ? htmlspecialchars($historia_vital['periodo_lactancia']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="edad_biberon" class="form-label">Edad hasta la cual utilizó el biberón</label>
                <input type="hidden" name="edad_dejar_biberon" value=" ">
                <input type="text" class="form-control" id="edad_biberon" name="edad_dejar_biberon" value="<?php echo isset($historia_vital['edad_dejar_biberon']) ? htmlspecialchars($historia_vital['edad_dejar_biberon']) : ''; ?>">
            </div>
            <div class="mb-3">
                <label for="edad_control_esfinteres" class="form-label">Edad que aprendió a controlar esfínteres</label>
                <input type="hidden" name="edad_control_esfinteres" value=" ">
                <input type="text" class="form-control" id="edad_control_esfinteres" name="edad_control_esfinteres" value="<?php echo isset($historia_vital['edad_control_esfinteres']) ? htmlspecialchars($historia_vital['edad_control_esfinteres']) : ''; ?>">
            </div>

            <h4>6.3) Enfermedades (Desde la infancia hasta la actualidad)</h4>
            <div class="mb-3">
                <label for="enfermedades" class="form-label">Enfermedades</label>
                <input type="hidden" name="enfermedades" value=" ">
                <textarea class="form-control" id="enfermedades" name="enfermedades" rows="3"><?php echo isset($historia_vital['enfermedades']) ? htmlspecialchars($historia_vital['enfermedades']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="accidentes" class="form-label">Accidentes</label>
                <input type="hidden" name="accidentes" value=" ">
                <textarea class="form-control" id="accidentes" name="accidentes" rows="3"><?php echo isset($historia_vital['accidentes']) ? htmlspecialchars($historia_vital['accidentes']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="alergias_hist" class="form-label">Alergias</label>
                <input type="hidden" name="alergias_hist" value=" ">
                <textarea class="form-control" id="alergias_hist" name="alergias_hist" rows="3"><?php echo isset($historia_vital['alergias']) ? htmlspecialchars($historia_vital['alergias']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="cirugias" class="form-label">Cirugías</label>
                <input type="hidden" name="cirugias" value=" ">

                <textarea class="form-control" id="cirugias" name="cirugias" rows="3"><?php echo isset($historia_vital['cirugias']) ? htmlspecialchars($historia_vital['cirugias']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="perdida_conocimiento" class="form-label">Pérdida de Conocimiento</label>
                <input type="hidden" name="perdida_conocimiento" value=" ">
                <textarea class="form-control" id="perdida_conocimiento" name="perdida_conocimiento" rows="3"><?php echo isset($historia_vital['perdida_conocimiento']) ? htmlspecialchars($historia_vital['perdida_conocimiento']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="otros_hist_medica" class="form-label">Otros</label>
                <input type="hidden" name="otros_hist_medica" value=" ">
                <textarea class="form-control" id="otros_hist_medica" name="otros_hist_medica" rows="3"><?php echo isset($historia_vital['otros_datos_salud']) ? htmlspecialchars($historia_vital['otros_datos_salud']) : ''; ?></textarea>
            </div>

            <h4>6.4) Antecedentes Patológicos Familiares</h4>
            <div class="mb-3">
                <label class="form-label">Seleccione los antecedentes patológicos familiares:</label>
                <?php
                $antecedentes = isset($historia_vital['antecedentes_patologicos']) ? explode(',', $historia_vital['antecedentes_patologicos']) : [];
                $opciones_antecedentes = ['obesidad', 'enfermedades_cardiacas', 'hipertension', 'diabetes', 'otros'];
                foreach ($opciones_antecedentes as $opcion) :
                ?>
                    <div class="form-check">
                        <input type="hidden" name="antecedentes_patologicos" value="">
                        <input class="form-check-input" type="checkbox" id="<?php echo $opcion; ?>" name="antecedentes_patologicos[]" value="<?php echo $opcion; ?>" <?php echo in_array($opcion, $antecedentes) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="<?php echo $opcion; ?>"><?php echo ucfirst(str_replace('_', ' ', $opcion)); ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mb-3">
                <label for="enfermedades_mentales" class="form-label">Enfermedades Mentales</label>
                <input type="hidden" name="enfermedades_mentales" value=" ">
                <input type="text" class="form-control" id="enfermedades_mentales" name="enfermedades_mentales" value="<?php echo isset($historia_vital['enfermedades_mentales']) ? htmlspecialchars($historia_vital['enfermedades_mentales']) : ''; ?>">
            </div>

            <h4>6.5) Cómo describe la relación del estudiante con:</h4>
            <div class="mb-3">
                <label for="relacion_padre" class="form-label">Padre</label>
                <input type="hidden" name="relacion_padre" value=" ">
                <textarea class="form-control" id="relacion_padre" name="relacion_padre" rows="3"><?php echo isset($historia_vital['relacion_padre']) ? htmlspecialchars($historia_vital['relacion_padre']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="relacion_madre" class="form-label">Madre</label>
                <input type="hidden" name="relacion_madre" value=" ">
                <textarea class="form-control" id="relacion_madre" name="relacion_madre" rows="3"><?php echo isset($historia_vital['relacion_madre']) ? htmlspecialchars($historia_vital['relacion_madre']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="relacion_otros" class="form-label">Otros</label>
                <input type="hidden" name="relacion_otros" value=" ">
                <textarea class="form-control" id="relacion_otros" name="relacion_otros" rows="3"><?php echo isset($historia_vital['relacion_otros']) ? htmlspecialchars($historia_vital['relacion_otros']) : ''; ?></textarea>
            </div>
            <div class="mb-3">
                <label for="observaciones_relaciones" class="form-label">Observaciones</label>
                <input type="hidden" name="observaciones_relaciones" value=" ">
                <textarea class="form-control" id="observaciones_relaciones" name="observaciones_relaciones" rows="3"><?php echo isset($historia_vital['observaciones_relaciones']) ? htmlspecialchars($historia_vital['observaciones_relaciones']) : ''; ?></textarea>
            </div>

            <h4>6.6) Costumbres, Hábitos</h4>
            <div class="mb-3">
                <label for="habitos_costumbres" class="form-label">Descripción de hábitos de sueño, hábitos alimenticios, actividades en el tiempo libre, tareas diarias y tiempo que les dedica</label>
                <input type="hidden" name="habitos_costumbres" value=" ">
                <textarea class="form-control" id="habitos_costumbres" name="habitos_costumbres" rows="5"><?php echo isset($historia_vital['habitos_costumbres']) ? htmlspecialchars($historia_vital['habitos_costumbres']) : ''; ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Guardar Ficha Acumulativa</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    const radios = document.querySelectorAll('input[name="tipo_representante"]');
    const datosRepresentante = document.getElementById('datos_representante');
    const parentescoContainer = document.getElementById('parentesco_container');

    function actualizarDatosRepresentante() {
        const tipoSeleccionado = document.querySelector('input[name="tipo_representante"]:checked').value;

        if (tipoSeleccionado === 'madre') {
            document.getElementById('rep_nombres').value = document.getElementById('madre_nombres').value;
            document.getElementById('rep_edad').value = document.getElementById('madre_edad').value;
            document.getElementById('rep_estado_civil').value = document.getElementById('madre_estado_civil').value;
            document.getElementById('rep_instruccion').value = document.getElementById('madre_instruccion').value;
            document.getElementById('rep_profesion').value = document.getElementById('madre_profesion').value;
            document.getElementById('rep_lugar_trabajo').value = document.getElementById('madre_lugar_trabajo').value;
            document.getElementById('rep_telefono').value = document.getElementById('madre_telefono').value;
            parentescoContainer.style.display = 'none';
        } else if (tipoSeleccionado === 'padre') {
            document.getElementById('rep_nombres').value = document.getElementById('padre_nombres').value;
            document.getElementById('rep_edad').value = document.getElementById('padre_edad').value;
            document.getElementById('rep_estado_civil').value = document.getElementById('padre_estado_civil').value;
            document.getElementById('rep_instruccion').value = document.getElementById('padre_instruccion').value;
            document.getElementById('rep_profesion').value = document.getElementById('padre_profesion').value;
            document.getElementById('rep_lugar_trabajo').value = document.getElementById('padre_lugar_trabajo').value;
            document.getElementById('rep_telefono').value = document.getElementById('padre_telefono').value;
            parentescoContainer.style.display = 'none';
        } else {
            // Limpiar los campos si se selecciona "Otro"
            const campos = datosRepresentante.querySelectorAll('input[type="text"], input[type="number"], input[type="tel"]');
            campos.forEach(campo => campo.value = '');
            parentescoContainer.style.display = 'block';
        }
    }

    radios.forEach(radio => {
        radio.addEventListener('change', actualizarDatosRepresentante);
    });

    // Ejecutar al cargar la página para manejar datos pre-existentes
    actualizarDatosRepresentante();
});
</script>
</body>
</html>