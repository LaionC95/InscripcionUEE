<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Verificar si el usuario ha iniciado sesión y tiene permisos
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_type'], ['secretaria', 'dece', 'directivo'])) {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

if ($_SESSION['user_type'] === 'secretaria') {
    $usuario = new Secretaria($db);
} else {
    $usuario = new DECE($db);
}

if ($_SESSION['user_type'] === 'directivo') {
    $usuario = new Directivo($db);
}


$datos = $usuario->obtenerDatosEstudiantesParaExportar();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Encabezados
$encabezados = ['ID', 'Nombres', 'Apellidos', 'Curso', 'Grupo', 'Fecha Inscripción', 'Responsable', 
                'Email Padre', 'Email Madre', 'Observaciones', 'Estado', 'Entrevista DECE', 
                'Observaciones DECE', 'Evaluaciones'];
$sheet->fromArray($encabezados, NULL, 'A1');

// Datos
$row = 2;
foreach ($datos as $estudiante) {
    $sheet->fromArray([
        $estudiante['id'],
        $estudiante['nombres'],
        $estudiante['apellidos'],
        $estudiante['curso_ingreso'],
        $estudiante['grupo'],
        $estudiante['fecha_inscripcion'],
        $estudiante['nombre_responsable'],
        $estudiante['email_padre'],
        $estudiante['email_madre'],
        $estudiante['observaciones'],
        $estudiante['estado'],
        $estudiante['entrevista_dece'],
        $estudiante['observaciones_dece'],
        $estudiante['evaluaciones']
    ], NULL, 'A' . $row);
    $row++;
}

// Autoajustar columnas
foreach (range('A', 'N') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Crear el archivo Excel
$writer = new Xlsx($spreadsheet);

// Establecer las cabeceras para la descarga
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="estudiantes_inscritos.xlsx"');
header('Cache-Control: max-age=0');

$writer->save('php://output');
exit;
?>