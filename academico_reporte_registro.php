<?php
/**
 * =====================================================================
 *  InscripcionesUEE - academico_reporte_registro.php  (perfil Académico)
 * =====================================================================
 *
 *  Descarga del reporte "Registro del proceso de admisión" con el mismo
 *  formato de REGISTRO.xlsx.
 *
 *    ?formato=excel  -> .xlsx (PhpSpreadsheet, ya instalado en vendor)
 *    ?formato=pdf    -> .pdf  (FPDF, A4 horizontal)
 *
 *  Filtros opcionales: curso, grupo (mismos de academico_reportes.php).
 * =====================================================================
 */

require_once __DIR__ . '/academico_reporte_datos.php';

preinsc_requiere_perfil(array('academico'));

$formato    = isset($_GET['formato']) ? $_GET['formato'] : 'excel';
$curso      = isset($_GET['curso']) ? trim((string)$_GET['curso']) : '';
$grupo      = isset($_GET['grupo']) ? trim((string)$_GET['grupo']) : '';
$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;

if ($periodo_id <= 0) {
    exit('No hay un período lectivo seleccionado en la sesión.');
}

$filas = reporte_registro_filas($periodo_id, $curso, $grupo);
$anio  = reporte_anio_lectivo($periodo_id);
$logo  = __DIR__ . '/logo_institucionales.jpg';

$titulo = array(
    'UNIDAD EDUCATIVA FISCOMISIONAL "EJEMPLO"',
    'PROCESO DE ADMISIÓN',
    'AÑO LECTIVO ' . $anio,
);
$encabezados = array('Nº', 'NOMBRES DEL /LA ESTUDIANTE', 'CURSO', 'NOMBRE DEL/LA REPRESENTANTE',
                     'TELÉFONO', 'GRUPO', 'CURSO DE INGLÉS');
$archivo = 'Registro_Admision_' . str_replace(' ', '', $anio)
         . ($curso !== '' ? '_' . str_replace(' ', '', $curso) : '')
         . ($grupo !== '' ? '_G' . $grupo : '');

/* =====================================================================
 *  EXCEL
 * ===================================================================== */
if ($formato === 'excel') {
    require_once __DIR__ . '/vendor/autoload.php';

    $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $libro->getProperties()->setCreator('Sistema de Inscripción')->setTitle('Registro proceso de admisión');
    $hoja = $libro->getActiveSheet();
    $hoja->setTitle('Hoja1');
    $hoja->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

    // Anchos de columna del registro
    foreach (array('A' => 4.9, 'B' => 41.7, 'C' => 15, 'D' => 40, 'E' => 14, 'F' => 13, 'G' => 19.6) as $col => $ancho) {
        $hoja->getColumnDimension($col)->setWidth($ancho);
    }

    // Fila 1: título (A1:G1 combinado) y logo
    $hoja->mergeCells('A1:G1');
    $hoja->setCellValue('A1', implode("\n", $titulo));
    $hoja->getStyle('A1')->applyFromArray(array(
        'font'      => array('bold' => true, 'size' => 16),
        'alignment' => array('horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true),
    ));
    $hoja->getRowDimension(1)->setRowHeight(112.5);

    if (is_file($logo)) {
        $dibujo = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
        $dibujo->setName('Logo');
        $dibujo->setPath($logo);
        $dibujo->setCoordinates('F1');
        $dibujo->setOffsetX(60);
        $dibujo->setOffsetY(19);
        $dibujo->setWidth(123);
        $dibujo->setHeight(123);
        $dibujo->setWorksheet($hoja);
    }

    // Fila 2: encabezados (rojo, letra blanca en negrita)
    $hoja->fromArray($encabezados, null, 'A2');
    $hoja->getStyle('A2:G2')->applyFromArray(array(
        'font'      => array('bold' => true, 'color' => array('rgb' => 'FFFFFF')),
        'fill'      => array('fillType' => 'solid', 'startColor' => array('rgb' => 'C00000')),
        'alignment' => array('horizontal' => 'center', 'vertical' => 'center'),
    ));

    // Datos
    $fila = 3;
    foreach ($filas as $f) {
        $hoja->setCellValue('A' . $fila, $f['ni']);
        $hoja->setCellValue('B' . $fila, $f['estudiante']);
        $hoja->setCellValue('C' . $fila, $f['curso']);
        $hoja->setCellValue('D' . $fila, $f['representante']);
        // Teléfono como texto para conservar el 0 inicial
        $hoja->setCellValueExplicit('E' . $fila, $f['telefono'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        if ($f['grupo'] !== '' && ctype_digit($f['grupo'])) {
            $hoja->setCellValue('F' . $fila, (int)$f['grupo']);
        } else {
            $hoja->setCellValue('F' . $fila, $f['grupo']);
        }
        // G (curso de inglés) en blanco: se llena a mano
        $fila++;
    }
    $ultima = max(3, $fila - 1);
    $hoja->getStyle('A3:G' . $ultima)->applyFromArray(array(
        'borders' => array('allBorders' => array('borderStyle' => 'thin', 'color' => array('rgb' => '000000'))),
    ));
    foreach (array('A', 'C', 'F', 'G') as $col) {
        $hoja->getStyle($col . '3:' . $col . $ultima)->getAlignment()->setHorizontal('center');
    }

    // Impresión: A4, una página de ancho, encabezados repetidos
    $hoja->getPageSetup()
         ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
         ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
         ->setFitToWidth(1)
         ->setFitToHeight(0)
         ->setRowsToRepeatAtTopByStartAndEnd(1, 2);
    $hoja->getPageMargins()->setLeft(0.7)->setRight(0.7)->setTop(0.75)->setBottom(0.75);
    $hoja->getPageSetup()->setHorizontalCentered(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $archivo . '.xlsx"');
    header('Cache-Control: max-age=0');
    $escritor = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro);
    $escritor->save('php://output');
    exit;
}

/* =====================================================================
 *  PDF (A4 horizontal)
 * ===================================================================== */
require_once __DIR__ . '/vendor/setasign/fpdf/fpdf.php';

function rr_t($texto)
{
    $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
    return $r === false ? utf8_decode((string)$texto) : $r;
}

class RegistroPDF extends FPDF
{
    public $titulo = array();
    public $encabezados = array();
    public $anchos = array();
    public $logo = '';

    function Header()
    {
        $y0 = 10;
        // Título centrado en tres líneas (como la fila 1 del Excel)
        $this->SetY($y0 + 7);
        $this->SetFont('Arial', 'B', 14);
        foreach ($this->titulo as $linea) {
            $this->Cell(0, 7, rr_t($linea), 0, 1, 'C');
        }
        // Logo a la derecha, a la altura del título
        if ($this->logo && is_file($this->logo)) {
            $this->Image($this->logo, $this->w - $this->rMargin - 30, $y0, 30, 30);
        }
        $this->SetY($y0 + 34);
        // Encabezados de la tabla (rojo, letra blanca)
        $this->SetFillColor(192, 0, 0);
        $this->SetTextColor(255, 255, 255);
        $this->SetDrawColor(0, 0, 0);
        $this->SetFont('Arial', 'B', 9);
        foreach ($this->encabezados as $i => $texto) {
            $this->Cell($this->anchos[$i], 7, rr_t($texto), 1, 0, 'C', true);
        }
        $this->Ln();
        $this->SetTextColor(0, 0, 0);
    }

    function Footer()
    {
        $this->SetY(-12);
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(110, 110, 110);
        $this->Cell(0, 5, rr_t('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
    }

    /** Celda que reduce la letra si el texto no cabe. */
    function CeldaAjustada($w, $h, $texto, $alin)
    {
        $tam = 9;
        $this->SetFont('Arial', '', $tam);
        while ($tam > 6 && $this->GetStringWidth($texto) > $w - 2) {
            $tam -= 0.5;
            $this->SetFont('Arial', '', $tam);
        }
        $this->Cell($w, $h, $texto, 1, 0, $alin);
        $this->SetFont('Arial', '', 9);
    }
}

$pdf = new RegistroPDF('L', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->titulo = $titulo;
$pdf->encabezados = $encabezados;
$pdf->logo = $logo;
// Anchos proporcionales a las columnas del Excel (277 mm útiles)
$pdf->anchos = array(10, 78, 28, 75, 26, 24, 36);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

$alin = array('C', 'L', 'C', 'L', 'L', 'C', 'C');
foreach ($filas as $f) {
    $valores = array($f['ni'], $f['estudiante'], $f['curso'], $f['representante'], $f['telefono'], $f['grupo'], '');
    foreach ($valores as $i => $v) {
        $pdf->CeldaAjustada($pdf->anchos[$i], 6, rr_t($v), $alin[$i]);
    }
    $pdf->Ln();
}
if (!$filas) {
    $pdf->SetFont('Arial', 'I', 9);
    $pdf->Cell(array_sum($pdf->anchos), 8, rr_t('No hay estudiantes para este reporte.'), 1, 1, 'C');
}

$pdf->Output('D', $archivo . '.pdf');
exit;
