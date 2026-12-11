<?php
/**
 * =====================================================================
 *  InscripcionesUEE - generar_acta_compromiso.php  (perfil Académico)
 * =====================================================================
 *
 *  v10: texto y formato del documento "Acta de compromiso.docx":
 *    - Membrete de Vicerrectorado (membrete_acta.jpg) como fondo.
 *    - Times New Roman 10, igual que el Word, para que entre en UNA hoja.
 *    - El año lectivo sale del período seleccionado en la sesión.
 *    - "Aplica ____ / No aplica ____" del curso de inglés queda en blanco
 *      para marcarlo a mano al imprimir.
 * =====================================================================
 */

// Suprimir warnings y notices en la salida (el PDF debe salir limpio)
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'error_acta.log');

while (ob_get_level()) {
    ob_end_clean();
}
ob_start();

session_start();
require_once 'conexion.php';
require_once 'clases.php';
require('vendor/setasign/fpdf/fpdf.php');

// Verificar autenticación
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'academico') {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['estudiante_id'])) {
    die('ID de estudiante no proporcionado');
}

$database = new Database();
$db = $database->getConnection();
$academico = new Academico($db);

$estudiante_id = $_GET['estudiante_id'];
$datos = $academico->obtenerDatosParaActa($estudiante_id);

if (!$datos) {
    die('No se encontraron datos del estudiante');
}

/* ---------------------------------------------------------------------
 *  Año lectivo del período de la sesión (ej. "2027-2028" y 2027)
 * ------------------------------------------------------------------- */
$anio_inicio = (int)date('Y');
$anio_lectivo = $anio_inicio . '-' . ($anio_inicio + 1);
$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;
if ($periodo_id > 0) {
    $stmt = $db->prepare('SELECT nombre, anio_inicio FROM periodos_lectivos WHERE id = ?');
    if ($stmt && $stmt->execute(array($periodo_id))) {
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($p) {
            if (!empty($p['anio_inicio'])) {
                $anio_inicio = (int)$p['anio_inicio'];
                $anio_lectivo = $anio_inicio . '-' . ($anio_inicio + 1);
            } elseif (preg_match('/(\d{4})\s*-\s*(\d{4})/', (string)$p['nombre'], $m)) {
                $anio_inicio = (int)$m[1];
                $anio_lectivo = $m[1] . '-' . $m[2];
            }
        }
    }
}

/* ---------------------------------------------------------------------
 *  Asignaturas con calificación menor a 7 (refuerzo)
 * ------------------------------------------------------------------- */
$materias_refuerzo = array();
$notas = array(
    'Matemática'          => $datos['nota_matematicas'],
    'Lengua y Literatura' => $datos['nota_lenguaje'],
    'Inglés'              => $datos['nota_ingles'],
);
foreach ($notas as $materia => $nota) {
    if (is_numeric($nota) && (float)$nota < 7) {
        $materias_refuerzo[] = $materia;
    }
}
$texto_materias = implode(', ', $materias_refuerzo);

/** Texto UTF-8 -> codificación de FPDF (Windows-1252). */
function t($texto)
{
    $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
    return $r === false ? utf8_decode((string)$texto) : $r;
}

class PDF extends FPDF
{
    private $membrete;

    function setMembrete($ruta)
    {
        $this->membrete = $ruta;
    }

    function Header()
    {
        // Membrete de Vicerrectorado a página completa (igual que el Word)
        if ($this->membrete && file_exists($this->membrete)) {
            $this->Image($this->membrete, 0, 0, 210, 297);
        }
    }

    function Footer()
    {
        // El pie forma parte del membrete.
    }

    /**
     * Párrafo con tramos de distinto estilo y alineación justificada.
     * $tramos: lista de array(texto UTF-8, estilo FPDF: '', 'B', 'I', 'BU'...)
     */
    function Parrafo(array $tramos, $alto, $sangria = 0, $justificar = true)
    {
        $tam = $this->FontSizePt;

        // Palabras con su estilo
        $palabras = array();
        foreach ($tramos as $tramo) {
            $estilo = isset($tramo[1]) ? $tramo[1] : '';
            $partes = preg_split('/(\s+)/u', $tramo[0], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
            foreach ($partes as $parte) {
                if (trim($parte) === '') {
                    if ($palabras) {
                        $palabras[count($palabras) - 1]['espacio'] = true;
                    }
                    continue;
                }
                $palabras[] = array('txt' => t($parte), 'estilo' => $estilo, 'espacio' => false);
            }
        }
        if (!$palabras) {
            return;
        }

        $x0 = $this->lMargin + $sangria;
        $ancho = $this->w - $this->rMargin - $x0;

        // Medidas
        foreach ($palabras as $i => $p) {
            $this->SetFont($this->FontFamily, str_replace('U', '', $p['estilo']), $tam);
            $palabras[$i]['w'] = $this->GetStringWidth($p['txt']);
        }
        $this->SetFont($this->FontFamily, '', $tam);
        $esp = $this->GetStringWidth(' ');

        // Armado de líneas. Solo se corta donde hay un espacio: una palabra
        // pegada a la anterior (ej. "Inglés" + ".") viaja con ella.
        $lineas = array();
        $linea = array();
        $usado = 0;
        foreach ($palabras as $p) {
            $previa = $linea ? $linea[count($linea) - 1] : null;
            $pegada = $previa && !$previa['espacio'];
            $necesario = $p['w'] + (($previa && !$pegada) ? $esp : 0);
            if ($previa && !$pegada && $usado + $necesario > $ancho) {
                $lineas[] = array($linea, $usado);
                $linea = array();
                $usado = 0;
                $necesario = $p['w'];
            }
            $linea[] = $p;
            $usado += $necesario;
        }
        $lineas[] = array($linea, $usado);

        // Dibujo
        $total = count($lineas);
        foreach ($lineas as $n => $l) {
            list($items, $usado) = $l;
            $huecos = 0;
            for ($k = 0; $k < count($items) - 1; $k++) {
                if ($items[$k]['espacio']) {
                    $huecos++;
                }
            }
            $extra = ($justificar && $n < $total - 1 && $huecos > 0) ? ($ancho - $usado) / $huecos : 0;
            $x = $x0;
            $y = $this->GetY();
            foreach ($items as $k => $p) {
                $this->SetFont($this->FontFamily, $p['estilo'], $tam);
                $this->SetXY($x, $y);
                $this->Cell($p['w'], $alto, $p['txt'], 0, 0, 'L');
                $x += $p['w'];
                if ($k < count($items) - 1 && $p['espacio']) {
                    $hueco = $esp + $extra;
                    // El subrayado continúa entre palabras subrayadas.
                    if (strpos($p['estilo'], 'U') !== false && strpos($items[$k + 1]['estilo'], 'U') !== false) {
                        $this->SetFont($this->FontFamily, $p['estilo'], $tam);
                        $this->SetXY($x, $y);
                        $this->Cell($hueco, $alto, '', 0, 0);
                        $this->Line($x, $y + $alto - 0.9, $x + $hueco, $y + $alto - 0.9);
                    }
                    $x += $hueco;
                }
            }
            $this->SetXY($this->lMargin, $y + $alto);
        }
        $this->SetFont($this->FontFamily, '', $tam);
    }

    /** Elemento de lista con viñeta o número y sangría francesa. */
    function Item($marca, array $tramos, $alto, $sangria = 9, $pos_marca = 3)
    {
        $y = $this->GetY();
        $this->SetFont($this->FontFamily, '', $this->FontSizePt);
        $this->SetXY($this->lMargin + $pos_marca, $y);
        $this->Cell($sangria - $pos_marca, $alto, t($marca), 0, 0, 'L');
        $this->SetXY($this->lMargin, $y);
        $this->Parrafo($tramos, $alto, $sangria);
    }
}

/** Valor del sistema o línea en blanco si falta. */
function dato($valor, $linea = '______________________________')
{
    $valor = trim((string)$valor);
    return $valor === '' ? array($linea, '') : array($valor, 'B');
}

$pdf = new PDF('P', 'mm', 'A4');
if (file_exists('membrete_acta.jpg')) {
    $pdf->setMembrete('membrete_acta.jpg');
}

// Márgenes del Word: izquierdo 22,5 mm, derecho 20 mm. Arriba se deja
// libre la franja del membrete.
$pdf->SetMargins(22.5, 33, 20);
$pdf->SetAutoPageBreak(false);
$pdf->AddPage();

$LH = 4.05;   // interlineado sencillo de Times 10 (como el Word)
$pdf->SetFont('Times', 'B', 10);
$pdf->Cell(0, $LH, t('ACTA DE COMPROMISO'), 0, 1, 'C');
$pdf->Cell(0, $LH, t('PROCESO DE ADMISIÓN'), 0, 1, 'C');
$pdf->SetFont('Times', '', 10);

// Párrafo introductorio
$curso = trim((string)$datos['curso_ingreso']);
$pdf->Parrafo(array(
    array('Por medio del presente documento yo, '),
    dato($datos['nombre_responsable']),
    array(' representante legal de: '),
    dato($datos['nombre_estudiante']),
    array(' aspirante a ingresar a '),
    dato($curso, '____________________ de EGB/BG'),
    array(' en esta institución para el año escolar ' . $anio_lectivo . '.'),
), $LH);
$pdf->Ln($LH);

$pdf->Parrafo(array(array(
    'Reconociendo que la educación es un proceso compartido entre la familia y la institución '
    . 'educativa, y considerando que, de acuerdo con la Evaluación de Admisión aplicada por la '
    . 'Institución, el/la estudiante obtuvo bajos resultados que requieren atención y refuerzo, se '
    . 'presenta a continuación las calificaciones obtenidas:'
)), $LH);
$pdf->Ln(2);

// Tabla de calificaciones (centrada, como en el Word)
$c1 = 65;
$c2 = 35;
$xt = (210 - $c1 - $c2) / 2;
$pdf->SetX($xt);
$pdf->SetFillColor(142, 170, 219);
$pdf->SetFont('Times', 'B', 10);
$pdf->Cell($c1, $LH + 0.3, t('ASIGNATURA'), 1, 0, 'C', true);
$pdf->Cell($c2, $LH + 0.3, t('CALIFICACIÓN'), 1, 1, 'C', true);
foreach ($notas as $materia => $nota) {
    $pdf->SetX($xt);
    $pdf->SetFont('Times', 'B', 10);
    $pdf->Cell($c1, $LH + 0.3, t($materia), 1, 0, 'C');
    $pdf->SetFont('Times', '', 10);
    $pdf->Cell($c2, $LH + 0.3, t($nota), 1, 1, 'C');
}
$pdf->Ln($LH);

$pdf->Parrafo(array(
    array('Por este motivo, el/la representante se compromete a asumir de manera particular el proceso de '
        . 'refuerzo pedagógico en la(s) asignatura(s) de: '),
    $texto_materias !== '' ? array($texto_materias, 'B') : array('_________________________________________', ''),
    array('. En este sentido, una vez que el/la estudiante es matriculado/a en la Institución Educativa la '
        . 'presente Carta de Compromiso Educativo establece lo siguiente:'),
), $LH);
$pdf->Ln(2);

$compromisos = array(
    'Garantizar que el/la estudiante mantenga un proceso de nivelación particular con las asignaturas de '
    . 'matemática, lengua y literatura, e inglés, que de acuerdo con el proceso de admisión se refleja bajo '
    . 'rendimiento académico.',
    'El/la representante legal se compromete a que su representado/a participe de las semanas de nivelación '
    . 'que la institución realizará al finalizar el año lectivo.',
    'El/la representante legal deberá revisar correos y plataformas institucionales de forma permanente.',
    'El/la representante se compromete a ayudar a su representado/a organizar el tiempo de estudio en casa, '
    . 'proporcionarle las mejores condiciones posibles para que realice el refuerzo necesario y pueda superar '
    . 'aquellas falencias educativas que presenta.',
    'Apoyar y motivar a su representado/a, especialmente cuando existan dificultades en el proceso de '
    . 'aprendizaje, de manera constructiva y creativa.',
    'Valorar siempre el esfuerzo y la superación de dificultades y limitaciones en su trabajo.',
    'Asistir a los llamados que la institución realice durante el proceso educativo de mi representado/a.',
);
foreach ($compromisos as $i => $texto) {
    $pdf->Item(($i + 1) . '.', array(array($texto)), $LH);
}
$pdf->Ln($LH);

// Curso de inglés
$pdf->Parrafo(array(
    array('Importante:', 'B'),
    array(' el/la representante legal acepta que fue informado/a del proyecto de fortalecimiento del idioma '
        . 'inglés que la institución lleva desde hace 8 años, por lo que una vez ha conocido de los resultados '
        . 'que el/la aspirante obtuvo en dicha asignatura de forma libre y voluntaria se compromete a:'),
), $LH);
$bullet = "\xE2\x80\xA2"; // viñeta
$pdf->Item($bullet, array(array(
    'Inscribir al/la estudiante en el curso de inglés de Jornada Escolar Extendida, el cual tiene una duración '
    . 'de 7 meses, mismo que da inicio en el mes de junio del ' . $anio_inicio . '. Asimismo, se obliga a cancelar '
    . 'el valor adicional correspondiente a la mensualidad del curso, el cual no está incluido en la matrícula ni '
    . 'en la pensión. Este compromiso se mantendrá hasta la finalización del curso durante el año lectivo '
    . $anio_lectivo . '.'
)), $LH);
// Se marca a mano al imprimir
$pdf->Item($bullet, array(array('Aplica ____')), $LH);
$pdf->Item($bullet, array(array('No aplica ____')), $LH);
$pdf->Ln($LH);

// LOEI
$pdf->Parrafo(array(array(
    'De la misma manera, se recuerda a los representantes legales las obligaciones que señala la LOEI, en el '
    . 'Art. 13, literales b y c, se estipula que los padres de familia y representantes legales están obligados a:'
)), $LH);
$pdf->Parrafo(array(array(
    'b. Garantizar que sus representados asistan regularmente a los centros educativos, durante el periodo de '
    . 'educación obligatoria, de conformidad con la modalidad educativa;', 'I'
)), $LH);
$pdf->Parrafo(array(array(
    'c. Apoyar y hacer seguimiento al aprendizaje de sus representados y atender los llamados y requerimientos '
    . 'de las y los profesores y autoridades de los planteles.', 'I'
)), $LH);
$pdf->Ln($LH);

$pdf->Parrafo(array(array(
    'Firmo la presente acta, comprometiéndome a cumplir y hacer cumplir todos los puntos estipulados en el '
    . 'presente documento.'
)), $LH);

// Firmas: al pie del área útil, sobre la franja roja del membrete
$y_firma = min(max($pdf->GetY() + 12, 238), 252);
$ancho_util = 210 - 22.5 - 20;
$col = $ancho_util / 2;
$pdf->SetXY(22.5, $y_firma);
$pdf->SetFont('Times', '', 10);
$pdf->Cell($col, $LH, '____________________________________', 0, 0, 'C');
$pdf->Cell($col, $LH, '____________________________________', 0, 1, 'C');
$pdf->SetX(22.5);
$pdf->SetFont('Times', 'B', 10);
$pdf->Cell($col, $LH, t('Representante'), 0, 0, 'C');
$pdf->Cell($col, $LH, t('Vicerrectorado/ Coordinación Académica'), 0, 1, 'C');

// Limpiar buffer y generar PDF
ob_end_clean();
$pdf->Output('D', 'Acta_Compromiso_' . $datos['apellidos'] . '_' . $datos['nombres'] . '.pdf');
?>
