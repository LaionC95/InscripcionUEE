<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

// Verificar si el usuario ha iniciado sesión y es una secretaria
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_type'], ['secretaria', 'directivo'])) {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

// Obtener los datos ordenados por curso y estado
$datos = $secretaria->obtenerEstudiantesPorEstado();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Establecer el título del reporte
$sheet->setCellValue('A1', 'UNIDAD EDUCATIVA FISCOMISIONAL "EJEMPLO"');
$sheet->mergeCells('A1:F1');
$sheet->setCellValue('A2', 'REPORTE DE ESTADO DE ESTUDIANTES');
$sheet->mergeCells('A2:F2');
$sheet->setCellValue('A3', 'AÑO LECTIVO 2026-2027');
$sheet->mergeCells('A3:F3');

// Estilo para los títulos
$titleStyle = [
    'font' => [
        'bold' => true,
        'size' => 14
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
];

$sheet->getStyle('A1:F3')->applyFromArray($titleStyle);

// Encabezados de la tabla
$headers = ['Nº', 'Curso', 'Apellidos', 'Nombres', 'Estado', 'Observaciones'];
$sheet->fromArray($headers, NULL, 'A5');

// Estilo para los encabezados
$headerStyle = [
    'font' => [
        'bold' => true
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => [
            'rgb' => 'CCCCCC'
        ]
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN
        ]
    ]
];

$sheet->getStyle('A5:F5')->applyFromArray($headerStyle);

// Insertar datos
$row = 6;
$counter = 1;
$currentCurso = '';

foreach ($datos as $estudiante) {
    // Si cambia el curso, agregar una fila en blanco
    if ($currentCurso != '' && $currentCurso != $estudiante['curso_ingreso']) {
        $row++;
        $counter = 1;
    }
    
    $currentCurso = $estudiante['curso_ingreso'];
    
    $sheet->setCellValue('A' . $row, $counter);
    $sheet->setCellValue('B' . $row, $estudiante['curso_ingreso']);
    $sheet->setCellValue('C' . $row, $estudiante['apellidos']);
    $sheet->setCellValue('D' . $row, $estudiante['nombres']);
    $sheet->setCellValue('E' . $row, ucfirst($estudiante['estado']));
    $sheet->setCellValue('F' . $row, $estudiante['observaciones']);
    
    // Aplicar color de fondo según el estado
    $estadoColor = [
        'aprobado' => 'C6EFCE', // Verde claro
        'negado' => 'FFC7CE',   // Rojo claro
        'pendiente' => 'FFEB9C'  // Amarillo claro
    ];
    
    if (isset($estadoColor[$estudiante['estado']])) {
        $sheet->getStyle('E' . $row)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->setStartColor(new \PhpOffice\PhpSpreadsheet\Style\Color($estadoColor[$estudiante['estado']]));
    }
    
    $counter++;
    $row++;
}

// Aplicar bordes a toda la tabla
$sheet->getStyle('A5:F' . ($row-1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

// Autoajustar columnas
foreach (range('A', 'F') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Configurar encabezado para la descarga
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="reporte_estado_estudiantes.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;