<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

// Verificar si el usuario ha iniciado sesión y es de economato
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'economato') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$economato = new Economato($db);

// Obtener datos para el reporte
$datosReporte = $economato->obtenerDatosReporteAbonos();

// Crear el libro de Excel
$spreadsheet = new Spreadsheet();
$spreadsheet->getProperties()
    ->setCreator('Sistema de Inscripción')
    ->setTitle('Reporte de Abonos de Matrícula')
    ->setDescription('Reporte detallado de abonos por curso');

// Estilos comunes
$estiloEncabezado = [
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF'],
        'size' => 11
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '4472C4']
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => '000000']
        ]
    ]
];

$estiloTitulo = [
    'font' => [
        'bold' => true,
        'size' => 14,
        'color' => ['rgb' => '1F4E79']
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
];

$estiloTotal = [
    'font' => [
        'bold' => true,
        'size' => 11
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => 'D9E2F3']
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => '000000']
        ]
    ]
];

$estiloCelda = [
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => 'CCCCCC']
        ]
    ],
    'alignment' => [
        'vertical' => Alignment::VERTICAL_CENTER
    ]
];

// =====================================================
// HOJA 1: RESUMEN
// =====================================================
$hojaResumen = $spreadsheet->getActiveSheet();
$hojaResumen->setTitle('RESUMEN');

// Título
$hojaResumen->setCellValue('A1', 'REPORTE DE ABONOS DE MATRÍCULA - RESUMEN');
$hojaResumen->mergeCells('A1:D1');
$hojaResumen->getStyle('A1')->applyFromArray($estiloTitulo);
$hojaResumen->getRowDimension(1)->setRowHeight(25);

// Fecha de generación
$hojaResumen->setCellValue('A2', 'Fecha de generación: ' . date('d/m/Y H:i'));
$hojaResumen->mergeCells('A2:D2');
$hojaResumen->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Encabezados del resumen
$hojaResumen->setCellValue('A4', 'Curso');
$hojaResumen->setCellValue('B4', 'Total Estudiantes');
$hojaResumen->setCellValue('C4', 'Con Abono');
$hojaResumen->setCellValue('D4', 'Total Abonado');
$hojaResumen->getStyle('A4:D4')->applyFromArray($estiloEncabezado);

// Datos del resumen
$filaResumen = 5;
$totalEstudiantes = 0;
$totalConAbono = 0;
$totalAbonado = 0;

foreach ($datosReporte as $curso => $estudiantes) {
    $cantidadEstudiantes = count($estudiantes);
    $estudiantesConAbono = 0;
    $sumaAbonos = 0;
    
    foreach ($estudiantes as $est) {
        if ($est['monto_abono'] !== null && floatval($est['monto_abono']) > 0) {
            $estudiantesConAbono++;
            $sumaAbonos += floatval($est['monto_abono']);
        }
    }
    
    $hojaResumen->setCellValue('A' . $filaResumen, $curso);
    $hojaResumen->setCellValue('B' . $filaResumen, $cantidadEstudiantes);
    $hojaResumen->setCellValue('C' . $filaResumen, $estudiantesConAbono);
    $hojaResumen->setCellValue('D' . $filaResumen, $sumaAbonos);
    $hojaResumen->getStyle('D' . $filaResumen)->getNumberFormat()->setFormatCode('$#,##0.00');
    $hojaResumen->getStyle('A' . $filaResumen . ':D' . $filaResumen)->applyFromArray($estiloCelda);
    
    $totalEstudiantes += $cantidadEstudiantes;
    $totalConAbono += $estudiantesConAbono;
    $totalAbonado += $sumaAbonos;
    
    $filaResumen++;
}

// Fila de totales en resumen
$hojaResumen->setCellValue('A' . $filaResumen, 'TOTAL GENERAL');
$hojaResumen->setCellValue('B' . $filaResumen, $totalEstudiantes);
$hojaResumen->setCellValue('C' . $filaResumen, $totalConAbono);
$hojaResumen->setCellValue('D' . $filaResumen, $totalAbonado);
$hojaResumen->getStyle('D' . $filaResumen)->getNumberFormat()->setFormatCode('$#,##0.00');
$hojaResumen->getStyle('A' . $filaResumen . ':D' . $filaResumen)->applyFromArray($estiloTotal);

// Ajustar ancho de columnas en resumen
$hojaResumen->getColumnDimension('A')->setWidth(20);
$hojaResumen->getColumnDimension('B')->setWidth(18);
$hojaResumen->getColumnDimension('C')->setWidth(15);
$hojaResumen->getColumnDimension('D')->setWidth(18);

// =====================================================
// HOJAS POR CURSO
// =====================================================
foreach ($datosReporte as $curso => $estudiantes) {
    // Crear nueva hoja
    $hojaCurso = $spreadsheet->createSheet();
    
    // Limpiar nombre del curso para usarlo como nombre de hoja (máx 31 caracteres, sin caracteres especiales)
    $nombreHoja = preg_replace('/[^a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s]/', '', $curso);
    $nombreHoja = substr($nombreHoja, 0, 31);
    $hojaCurso->setTitle($nombreHoja);
    
    // Título de la hoja
    $hojaCurso->setCellValue('A1', 'ABONOS DE MATRÍCULA - ' . $curso);
    $hojaCurso->mergeCells('A1:D1');
    $hojaCurso->getStyle('A1')->applyFromArray($estiloTitulo);
    $hojaCurso->getRowDimension(1)->setRowHeight(25);
    
    // Encabezados
    $hojaCurso->setCellValue('A3', 'Apellidos');
    $hojaCurso->setCellValue('B3', 'Nombres');
    $hojaCurso->setCellValue('C3', 'Monto Abono');
    $hojaCurso->setCellValue('D3', 'Observación');
    $hojaCurso->getStyle('A3:D3')->applyFromArray($estiloEncabezado);
    
    // Datos de estudiantes
    $fila = 4;
    $totalCurso = 0;
    
    foreach ($estudiantes as $est) {
        $hojaCurso->setCellValue('A' . $fila, $est['apellidos']);
        $hojaCurso->setCellValue('B' . $fila, $est['nombres']);
        
        $monto = $est['monto_abono'];
        if ($monto !== null && floatval($monto) > 0) {
            $hojaCurso->setCellValue('C' . $fila, floatval($monto));
            $totalCurso += floatval($monto);
        } else {
            $hojaCurso->setCellValue('C' . $fila, 0);
            $hojaCurso->getStyle('C' . $fila)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('999999'));
        }
        $hojaCurso->getStyle('C' . $fila)->getNumberFormat()->setFormatCode('$#,##0.00');
        
        $observacion = $est['observacion_abono'];
        $hojaCurso->setCellValue('D' . $fila, $observacion ? $observacion : 'Sin observación');
        if (!$observacion || (floatval($monto) <= 0)) {
            $hojaCurso->getStyle('D' . $fila)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('999999'));
        }
        
        $hojaCurso->getStyle('A' . $fila . ':D' . $fila)->applyFromArray($estiloCelda);
        $fila++;
    }
    
    // Fila de total del curso
    $hojaCurso->setCellValue('A' . $fila, 'TOTAL ' . $curso);
    $hojaCurso->mergeCells('A' . $fila . ':B' . $fila);
    $hojaCurso->setCellValue('C' . $fila, $totalCurso);
    $hojaCurso->getStyle('C' . $fila)->getNumberFormat()->setFormatCode('$#,##0.00');
    $hojaCurso->setCellValue('D' . $fila, '');
    $hojaCurso->getStyle('A' . $fila . ':D' . $fila)->applyFromArray($estiloTotal);
    
    // Ajustar ancho de columnas
    $hojaCurso->getColumnDimension('A')->setWidth(25);
    $hojaCurso->getColumnDimension('B')->setWidth(25);
    $hojaCurso->getColumnDimension('C')->setWidth(15);
    $hojaCurso->getColumnDimension('D')->setWidth(35);
}

// Volver a la primera hoja
$spreadsheet->setActiveSheetIndex(0);

// Crear el archivo Excel
$writer = new Xlsx($spreadsheet);

// Nombre del archivo con fecha
$nombreArchivo = 'Reporte_Abonos_' . date('Y-m-d_His') . '.xlsx';

// Establecer las cabeceras para la descarga
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');
header('Pragma: public');

$writer->save('php://output');
exit;
?>
