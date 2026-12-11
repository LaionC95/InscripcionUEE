<?php
require_once 'conexion.php';
require_once 'clases.php';
require('vendor/setasign/fpdf/fpdf.php');
ob_start();

class PDF extends FPDF
{
    private $fotoEstudiante;
    private $esPrimeraPagina = true;
    private $anchoFoto = 30; // Ancho de la foto en mm
    private $altoFoto = 35;  // Alto de la foto en mm

    function setFotoEstudiante($foto) {
        $this->fotoEstudiante = $foto;
    }

    function Header()
    {
        $this->Image('encabezado.jpg', 0, 0, 210); // Asegúrate de tener este logo en tu servidor
        $this->SetY(25);

        if ($this->esPrimeraPagina) {
            $this->PrimeraPagina();
        }
        
    }

    function PrimeraPagina()
    {
        if ($this->fotoEstudiante) {
            $margenDerecho = 10; // Margen derecho en mm
            $posX = 210 - $this->anchoFoto - $margenDerecho; // 210 es el ancho de una página A4
            $posY = 50; // Ajusta según sea necesario

            // Añadir la foto
            $this->Image($this->fotoEstudiante, $posX, $posY, $this->anchoFoto, $this->altoFoto);
        }
        
        $this->esPrimeraPagina = false;
    }

        function CheckFoto($h)
    {
        if ($this->GetY() + $h > 50 + $this->altoFoto) {
            $this->SetLeftMargin(10);
            $this->SetX(10);
        } elseif ($this->GetX() > 170 - $this->anchoFoto && $this->GetY() < 50 + $this->altoFoto) {
            $this->Ln();
        }
    }

        function CellFoto($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '')
    {
        $this->CheckFoto($h);
        $this->Cell($w, $h, $txt, $border, $ln, $align, $fill, $link);
    }

    function MultiCellFoto($w, $h, $txt, $border = 0, $align = 'J', $fill = false)
    {
        $this->CheckFoto($h);
        $this->MultiCell($w, $h, $txt, $border, $align, $fill);
    }


    function Footer()
    {
        $this->SetY(-20);
        $this->Image('pie.jpg', 0, null, 210); // Asegúrate de tener este logo en tu servidor
    }
}

// Obtener el ID del estudiante de la URL
$estudiante_id = isset($_GET['id']) ? $_GET['id'] : die('ID de estudiante no proporcionado');

// Inicializar la conexión a la base de datos y la clase DECE
$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

// Obtener todos los datos del estudiante
$datos_estudiante = $dece->obtenerDatosCompletosEstudiante($estudiante_id);

// Inicialización del PDF
$pdf = new PDF();
$pdf->AliasNbPages();

// Establecer la foto del estudiante
if (!empty($datos_estudiante['foto_estudiante'])) {
    $pdf->setFotoEstudiante($datos_estudiante['foto_estudiante']);
}

$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 15);
$pdf->Cell(0, 10, utf8_decode('DEPARTAMENTO DE CONSEJERÍA ESTUDIANTIL'), 0, 1, 'C');
$pdf->Cell(0, 10, 'REGISTRO ACUMULATIVO GENERAL', 0, 1, 'C');
$pdf->Cell(0, 10, utf8_decode('AÑO LECTIVO 2024 -2025'), 0, 1, 'C');
$pdf->Ln(10);

// 1. DATOS DE IDENTIFICACIÓN / INFORMACIÓN
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('1. DATOS DE IDENTIFICACIÓN / INFORMACIÓN'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->Cell(0, 7, 'CURSO AL QUE VA: ' . utf8_decode($datos_estudiante['curso_ingreso']), 0, 1);
$pdf->Cell(0, 7, 'APELLIDOS Y NOMBRES DEL/LA ESTUDIANTE: ' . utf8_decode($datos_estudiante['apellidos'] . ' ' . $datos_estudiante['nombres']), 0, 1);

$pdf->Cell(0, 7, 'LUGAR Y FECHA DE NACIMIENTO: ' . utf8_decode($datos_estudiante['lugar_nacimiento'] . ', ' . $datos_estudiante['fecha_nacimiento']), 0, 1);
$pdf->Cell(0, 7, 'EDAD: ' . utf8_decode($datos_estudiante['edad']), 0, 1);


$pdf->Cell(0, 7, 'FECHA DE LA ENTREVISTA: ' . utf8_decode($datos_estudiante['fecha_entrevista']), 0, 1);

$pdf->Cell(0, 7, utf8_decode('DIRECCIÓN DEL DOMICILIO: ' . $datos_estudiante['direccion_domicilio']), 0, 1);

$pdf->Cell(0, 7, 'PUNTO DE REFERENCIA: ' . utf8_decode($datos_estudiante['punto_referencia']), 0, 1);

$pdf->Cell(0, 7, utf8_decode('TELÉFONO: ' . $datos_estudiante['telefono_contacto']), 0, 1);

// 2. DATOS FAMILIARES
$pdf->Ln(5);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, '2. DATOS FAMILIARES', 0, 1);
$pdf->SetFont('Arial', '', 12);

// Datos de la madre
$pdf->Ln(5);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'DATOS DE LA MADRE:', 0, 1);
$pdf->SetFont('Arial', '', 12);

// Configuración de la tabla
$pdf->SetFillColor(240, 240, 240); // Color de fondo para encabezados
$pdf->SetDrawColor(0, 0, 0); // Color de línea negro
$pdf->SetLineWidth(0.3); // Ancho de línea

// Encabezados de la tabla
$pdf->SetFont('Arial', 'B', 10);
$header = array('Campo', 'Información');
$w = array(60, 130); // Anchos de las columnas

// Imprimir encabezados
for($i = 0; $i < count($header); $i++)
    $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
$pdf->Ln();

// Datos de la madre
$pdf->SetFont('Arial', '', 10);
$datos_madre = array(
    array('Nombres y Apellidos', $datos_estudiante['madre']['nombre_apellido']),
    array('Edad', $datos_estudiante['madre']['edad']),
    array('Estado Civil', $datos_estudiante['madre']['estado_civil']),
    array('Instrucción', $datos_estudiante['madre']['instruccion']),
    array('Profesión u Ocupación', $datos_estudiante['madre']['profesion_ocupacion']),
    array('Lugar de Trabajo', $datos_estudiante['madre']['lugar_trabajo']),
    array('Teléfono de Contacto', $datos_estudiante['madre']['telefono_contacto'])
);

// Imprimir filas
$fill = false;
foreach($datos_madre as $row)
{
    $pdf->Cell($w[0], 6, utf8_decode($row[0]), 'LR', 0, 'L', $fill);
    $pdf->Cell($w[1], 6, utf8_decode($row[1]), 'LR', 0, 'L', $fill);
    $pdf->Ln();
    $fill = !$fill;
}
$pdf->Cell(array_sum($w), 0, '', 'T'); // Línea de cierre

// Datos del padre (similar a la madre)
// Datos del padre
$pdf->Ln(5);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'DATOS DEL PADRE:', 0, 1);
$pdf->SetFont('Arial', '', 12);

// Configuración de la tabla
$pdf->SetFillColor(240, 240, 240); // Color de fondo para encabezados
$pdf->SetDrawColor(0, 0, 0); // Color de línea negro
$pdf->SetLineWidth(0.3); // Ancho de línea

// Encabezados de la tabla
$pdf->SetFont('Arial', 'B', 10);
$header = array('Campo', 'Información');
$w = array(60, 130); // Anchos de las columnas

// Imprimir encabezados
for($i = 0; $i < count($header); $i++)
    $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
$pdf->Ln();

// Datos del padre
$pdf->SetFont('Arial', '', 10);
$datos_padre = array(
    array('Nombres y Apellidos', $datos_estudiante['padre']['nombre_apellido']),
    array('Edad', $datos_estudiante['padre']['edad']),
    array('Estado Civil', $datos_estudiante['padre']['estado_civil']),
    array('Instrucción', $datos_estudiante['padre']['instruccion']),
    array('Profesión u Ocupación', $datos_estudiante['padre']['profesion_ocupacion']),
    array('Lugar de Trabajo', $datos_estudiante['padre']['lugar_trabajo']),
    array('Teléfono de Contacto', $datos_estudiante['padre']['telefono_contacto'])
);

// Imprimir filas
$fill = false;
foreach($datos_padre as $row)
{
    $pdf->Cell($w[0], 6, utf8_decode($row[0]), 'LR', 0, 'L', $fill);
    $pdf->Cell($w[1], 6, utf8_decode($row[1]), 'LR', 0, 'L', $fill);
    $pdf->Ln();
    $fill = !$fill;
}
$pdf->Cell(array_sum($w), 0, '', 'T'); // Línea de cierre

// Datos del representante (si es diferente de los padres)
if (isset($datos_estudiante['representante']) && $datos_estudiante['representante']['tipo'] == 'otro') {
    $pdf->Ln(5);
    $pdf->Cell(0, 10, 'DATOS DEL REPRESENTANTE:', 0, 1);
    // ... (repetir el formato usado para la madre)
}

// 3. REFERENCIAS FAMILIARES DEL ESTUDIANTE
$pdf->Ln(5);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, '3. REFERENCIAS FAMILIARES DEL ESTUDIANTE', 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Personas con quien vive el estudiante: ' . $datos_estudiante['personas_vive']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Descripción de la estructura familiar: ' . $datos_estudiante['descripcion_estructura_familiar']), 0, 'L');

$pdf->Cell(0, 7, 'Familiar con alguna discapacidad: ' . ($datos_estudiante['familiar_con_discapacidad'] ? 'Si' : 'No'), 0, 1);
if ($datos_estudiante['familiar_con_discapacidad']) {
    $pdf->MultiCell(0, 7, utf8_decode('Determinar quién: ' . $datos_estudiante['familiar_discapacidad_detalle']), 0, 'L');
}

$pdf->MultiCell(0, 7, utf8_decode('Observaciones: ' . $datos_estudiante['observaciones_familiares']), 0, 'L');

// 3.1 REFERENCIAS SOCIOECONOMICAS
$pdf->Ln(5);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, '3.1 REFERENCIAS SOCIOECONOMICAS GENERALES', 0, 1);

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'INGRESOS Y EGRESOS DE LOS MIEMBROS DE LA FAMILIA', 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('PADRE: ' . $datos_estudiante['ingresos_padre']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('MADRE: ' . $datos_estudiante['ingresos_madre']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('OTROS: ' . $datos_estudiante['ingresos_otros']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('TOTAL: ' . $datos_estudiante['total_ingresos']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('TOTAL EGRESOS: ' . $datos_estudiante['total_egresos']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Observaciones: ' . $datos_estudiante['observaciones_familiares']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'CONDICIONES DE VIVIENDA', 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode($datos_estudiante['condicion_vivienda']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, 'SERVICIOS', 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode($datos_estudiante['servicios_basicos']), 0, 'L');

$pdf->MultiCell(0, 7, utf8_decode('Observaciones: ' . $datos_estudiante['observaciones_socieconomicas']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, '4. DATOS DE SALUD DEL/LA ESTUDIANTE', 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->Cell(0, 7, utf8_decode('El/La estudiante tiene algún tipo de discapacidad: ') . ($datos_estudiante['tiene_discapacidad'] ? 'Si' : 'No'), 0, 1);

if ($datos_estudiante['tiene_discapacidad']) {
    $pdf->MultiCell(0, 7, utf8_decode('Nº de Carnet: ' . $datos_estudiante['numero_carnet_discapacidad']), 0, 'L');
    $pdf->MultiCell(0, 7, utf8_decode('Discapacidad: ' . $datos_estudiante['detalle_discapacidad']), 0, 'L');
}

$pdf->Cell(0, 7, utf8_decode('El/La estudiante tiene alguna condición médica específica: ') . ($datos_estudiante['condicion_medica_especifica'] ? 'Si' : 'No'), 0, 1);

if ($datos_estudiante['condicion_medica_especifica']) {
    $pdf->MultiCell(0, 7, utf8_decode('Condición: ' . $datos_estudiante['condicion_medica']), 0, 'L');
}

$pdf->Cell(0, 7, utf8_decode('El/La estudiante padece de alergias: ') . ($datos_estudiante['tiene_alergias'] ? 'Si' : 'No'), 0, 1);

if ($datos_estudiante['tiene_alergias']) {
    $pdf->MultiCell(0, 7, utf8_decode('Alergia a: ' . $datos_estudiante['detalle_alergias']), 0, 'L');
    $pdf->MultiCell(0, 7, utf8_decode('Medicamento que utiliza: ' . $datos_estudiante['medicamentos_alergias']), 0, 'L');
}

$pdf->MultiCell(0, 7, utf8_decode('El/La estudiante recibe atención médica en: ' . $datos_estudiante['atencion_medica']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Nombre del médico que atiende regularmente al estudiante: ' . $datos_estudiante['medico_regular']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Observaciones: ' . $datos_estudiante['observaciones_salud']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('5. DATOS ACADÉMICOS / RENDIMIENTO ESCOLAR'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Fecha de ingreso a la institución: ' . $datos_estudiante['fecha_ingreso_institucion']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Institución educativa que procede: ' . $datos_estudiante['institucion_procedencia']), 0, 'L');
$pdf->Cell(0, 7, utf8_decode('El/La estudiante ha repetido de año: ') . ($datos_estudiante['tiene_alergias'] ? 'Si' : 'No'), 0, 1);

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('5.1 DATOS ACADÉMICOS'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Asignatura de preferencia del estudiante: ' . $datos_estudiante['asignaturas_preferencia']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Asignaturas en las que ha tenido dificultades: ' . $datos_estudiante['asignaturas_dificultades']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Dignidades alcanzadas: ' . $datos_estudiante['dignidades_alcanzadas']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Logros académicos: ' . $datos_estudiante['logros_academicos']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Clubes: ' . $datos_estudiante['participacion_clubes']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Extracurricular: ' . $datos_estudiante['participacion_clubes']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6. HISTORIA VITAL'), 0, 1);
$pdf->Cell(0, 10, utf8_decode('6.1 EMBARAZO Y PARTO'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Accidentes durante el embarazo: ' . $datos_estudiante['accidentes_embarazo']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Dificultades emocionales durante el embarazo: ' . $datos_estudiante['dificultades_emocionales_embarazo']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Tipo de parto: ' . $datos_estudiante['tipo_parto']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Método de parto: ' . $datos_estudiante['metodo_parto']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Especificar cualquier otra dificultad en el embarazo: ' . $datos_estudiante['otras_dificultades_embarazo']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6.2 DATOS DE ÉL/LA NIÑO/A RECIÉN NACIDO'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Peso al nacer: ' . $datos_estudiante['peso_nacer']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Talla al nacer: ' . $datos_estudiante['talla_nacer']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Edad que empezó a caminar: ' . $datos_estudiante['edad_caminar']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Edad que habló por primera vez: ' . $datos_estudiante['edad_hablar']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Periodo de lactancia: ' . $datos_estudiante['periodo_lactancia']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Edad hasta la cual utilizó el biberón: ' . $datos_estudiante['edad_dejar_biberon']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Edad que aprendió a controlar esfinteres: ' . $datos_estudiante['edad_control_esfinteres']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6.3 ENFERMEDADES (DESDE LA INFANCIA HASTA LA ACTUALIDAD)'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Enfermedades: ' . $datos_estudiante['enfermedades']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Accidentes: ' . $datos_estudiante['accidentes']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Alergias: ' . $datos_estudiante['cirugias']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Pérdida del conocimiento: ' . $datos_estudiante['perdida_conocimiento']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Otros: ' . $datos_estudiante['otros_datos_salud']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6.4 ANTECEDENTES PATOLÓGICOS FAMILIARES'), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode($datos_estudiante['antecedentes_patologicos']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Enfermedades mentales: ' . $datos_estudiante['enfermedades_mentales']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6.5 COMO DESCRIBE LA RELACIÓN DEL/LA ESTUDIANTE CON: '), 0, 1);
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode('Padre: ' . $datos_estudiante['relacion_padre']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Madre: ' . $datos_estudiante['relacion_madre']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Otros: ' . $datos_estudiante['relacion_otros']), 0, 'L');
$pdf->MultiCell(0, 7, utf8_decode('Observaciones: ' . $datos_estudiante['observaciones_relaciones']), 0, 'L');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 10, utf8_decode('6.6 COSTUMBRES, HÁBITOS:'), 0, 1);
$pdf->SetFont('Arial', 'B', 10);
$pdf->MultiCell(0, 6, utf8_decode('(EN ESTA PARTE SE DESCRIBE LIBREMENTE: HÁBITOS DE SUEÑO, HÁBITOS ALIMENTICIOS, ACTIVIDADES EN EL TIEMPO LIBRE, CUANTAS TAREAS TIENE DIARIAMENTE Y EL TIEMPO QUE LES DEDICA)'), 0, 'L');
$pdf->SetFont('Arial', '', 11);

$pdf->MultiCell(0, 7, utf8_decode($datos_estudiante['habitos_costumbres']), 0, 'L');


// ... Continuar con las demás secciones (4, 5, 6) siguiendo el mismo patrón

// Firma
$pdf->Ln(20);
$pdf->Cell(95, 10, '______________________________', 0, 0, 'C');
$pdf->Cell(95, 10, '______________________________', 0, 1, 'C');
$pdf->Cell(95, 10, 'REPRESENTANTE LEGAL', 0, 0, 'C');
$pdf->Cell(95, 10, 'DECE', 0, 1, 'C');
$pdf->Cell(95, 10, 'C.I________________________', 0, 0, 'C');

// Generar el PDF
// Crear un directorio para los reportes si no existe
$dir = 'reportes/';
if (!file_exists($dir)) {
    mkdir($dir, 0755, true);
}

// Generar un nombre de archivo único
$pdf->Output('D', 'reporte_' . $datos_estudiante['apellidos'] . '_' . $datos_estudiante['nombres'] . '.pdf');
ob_end_flush();
echo "PDF generado con éxito.";
?>