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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Configurar manejo de errores para detectar problemas
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Aumentar el límite de memoria si es necesario
ini_set('memory_limit', '256M');

// Función para registrar errores en un archivo
function logError($message) {
    error_log(date('[Y-m-d H:i:s] ') . $message . PHP_EOL, 3, 'export_error.log');
}

try {
    // Verificar autenticación
    if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_type'], ['secretaria', 'directivo'])) {
        header("Location: login.php");
        exit();
    }

    $database = new Database();
    $db = $database->getConnection();
    $directivo = new Directivo($db);

    // Obtener datos con manejo de errores
    try {
        $estudiantes = $directivo->obtenerDatosInformeDetallado();
        if (empty($estudiantes)) {
            logError("No se encontraron estudiantes para el informe");
            // Continuar con un array vacío para evitar errores
            $estudiantes = [];
        }
    } catch (Exception $e) {
        logError("Error al obtener datos de estudiantes: " . $e->getMessage());
        $estudiantes = [];
    }

    try {
        $grupos = $directivo->obtenerGruposUnicos();
        if (empty($grupos)) {
            logError("No se encontraron grupos para el informe");
            // Continuar con un grupo por defecto para evitar errores
            $grupos = ['1'];
        }
    } catch (Exception $e) {
        logError("Error al obtener grupos: " . $e->getMessage());
        $grupos = ['1'];
    }

    // Datos fijos para el resumen
    $cursos = [
        'INICIAL', 'PREPARATORIA', '2DO EGB', '3ERO EGB', '4TO EGB', '5TO EGB', 
        '6TO EGB', '7MO EGB', '8VO EGB', '9NO EGB', '10MO EGB', '1ERO BGU', 
        '2DO BGU', '3ERO BGU'
    ];

    $paralelos2024 = [1, 1, 2, 2, 2, 2, 2, 2, 3, 3, 3, 4, 4, 5];
    $estudiantes2024 = [22, 30, 37, 41, 47, 59, 58, 61, 96, 102, 109, 126, 148, 171];
    $proyeccion2025 = ['', 22, 30, 37, 41, 47, 59, 58, 61, 96, 102, 109, 126, 148];

    // Crear nueva hoja de cálculo
    $spreadsheet = new Spreadsheet();

    // Crear hoja de resumen
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Resumen');

    // IMPORTANTE: Limitar la cantidad de grupos para evitar exceder el límite de columnas de Excel
    // Excel tiene un límite de 26 columnas con una letra (A-Z)
    // Si hay demasiados grupos, limitamos para evitar errores
    $max_grupos = 20; // Un número seguro para evitar superar el límite de columnas
    if (count($grupos) > $max_grupos) {
        logError("Se limitó el número de grupos de " . count($grupos) . " a " . $max_grupos);
        $grupos = array_slice($grupos, 0, $max_grupos);
    }

    // Establecer encabezados del resumen con verificación de límite
    $headers = ['CURSO', 'Nº DE PARALELOS 2024', 'Nº DE ESTUDIANTES 2024', 'PROYECCIÓN 2025'];
    
    // Añadir encabezados para grupos - asegurarnos de no exceder el límite de columnas
    $headerCount = count($headers);
    $availableColumns = 26 - $headerCount - 3; // 26 columnas (A-Z) - headers iniciales - 3 columnas finales
    
    $gruposIncluidos = [];
    foreach ($grupos as $grupo) {
        if (count($gruposIncluidos) >= $availableColumns) {
            break;
        }
        $gruposIncluidos[] = $grupo;
        $headers[] = "GRUPO " . $grupo;
    }
    
    // Añadir las columnas finales
    $headers[] = "SUBTOTAL";
    $headers[] = "REPROBADOS";
    $headers[] = "TOTAL APROBADOS";

    // Verificar que no excedamos el límite de columnas
    if (count($headers) > 26) {
        logError("El número de columnas excede el límite de Excel. Se limitará a 26 columnas.");
        $headers = array_slice($headers, 0, 26);
    }

    // Escribir encabezados y definir anchos
    $lastColumnIndex = count($headers) - 1;
    $lastColumn = chr(65 + $lastColumnIndex); // Convertir a letra (65 = ASCII 'A')
    
    // Verificar que la letra de columna no exceda 'Z'
    if (65 + $lastColumnIndex > 90) { // 90 = ASCII 'Z'
        $lastColumn = 'Z';
        logError("Se limitó la última columna a Z");
    }
    
    // Autoajustar anchos
    foreach (range('A', $lastColumn) as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // Escribir encabezados
    $sheet->fromArray([$headers], NULL, 'A1');

    // Estilo para encabezados
    $headerStyle = [
        'font' => ['bold' => true],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => 'CCCCCC']
        ],
        'borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN]
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER
        ]
    ];

    $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray($headerStyle);

    // Llenar datos del resumen
    $row = 2;
    foreach ($cursos as $i => $curso) {
        $colIndex = 0;
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, $curso);
        
        // Verificar que existan los índices en los arrays
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, isset($paralelos2024[$i]) ? $paralelos2024[$i] : 0);
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, isset($estudiantes2024[$i]) ? $estudiantes2024[$i] : 0);
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, isset($proyeccion2025[$i]) ? $proyeccion2025[$i] : 0);

        // Contar estudiantes por grupo de manera segura
        foreach ($gruposIncluidos as $grupo) {
            $count = 0;
            foreach ($estudiantes as $e) {
                if (isset($e['curso_ingreso']) && isset($e['grupo']) && 
                    $e['curso_ingreso'] == $curso && $e['grupo'] == $grupo) {
                    $count++;
                }
            }
            $sheet->setCellValue(chr(65 + $colIndex++) . $row, $count);
        }

        // Calcular subtotal de manera segura
        $subtotal = 0;
        foreach ($estudiantes as $e) {
            if (isset($e['curso_ingreso']) && $e['curso_ingreso'] == $curso) {
                $subtotal++;
            }
        }
        $subtotalColIndex = $colIndex;
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, $subtotal);

        // Contar reprobados de manera segura
        $reprobados = 0;
        foreach ($estudiantes as $e) {
            if (isset($e['curso_ingreso']) && isset($e['estado']) && 
                $e['curso_ingreso'] == $curso && $e['estado'] == 'negado') {
                $reprobados++;
            }
        }
        $reprobadosColIndex = $colIndex;
        $sheet->setCellValue(chr(65 + $colIndex++) . $row, $reprobados);

        // Total (Subtotal - Reprobados)
        if ($colIndex < 26) { // Asegurar que estamos dentro del rango A-Z
            $subtotalCol = chr(65 + $subtotalColIndex);
            $reprobadosCol = chr(65 + $reprobadosColIndex);
            $sheet->setCellValue(chr(65 + $colIndex) . $row, "={$subtotalCol}{$row}-{$reprobadosCol}{$row}");
        }
        
        $row++;
    }

    // Agregar totales en la última fila
    $lastRow = $row;
    $sheet->setCellValue('A' . $lastRow, 'TOTAL');
    
    for ($colIndex = 1; $colIndex < count($headers); $colIndex++) {
        if ($colIndex + 65 <= 90) { // Asegurar que estamos dentro del rango A-Z
            $col = chr(65 + $colIndex);
            $sheet->setCellValue(
                $col . $lastRow, 
                "=SUM(" . $col . "2:" . $col . ($lastRow-1) . ")"
            );
        }
    }

    // Agregar bordes a toda la tabla de resumen
    $sheet->getStyle('A1:' . $lastColumn . $lastRow)->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN
            ]
        ]
    ]);

    // Crear hojas para cada grupo
    foreach ($gruposIncluidos as $grupo) {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Grupo ' . $grupo);
        
        // Establecer encabezados
        $headers = ['Nº', 'Curso', 'Apellidos', 'Nombres', 'Estado', 'Observaciones', 
                    'Observación Estado', 'Observaciones DECE', 'Evaluaciones'];
        $sheet->fromArray([$headers], NULL, 'A1');
        
        // Estilo para encabezados
        $sheet->getStyle('A1:I1')->applyFromArray($headerStyle);
        
        // Filtrar estudiantes del grupo de manera segura
        $estudiantesGrupo = [];
        foreach ($estudiantes as $e) {
            if (isset($e['grupo']) && $e['grupo'] == $grupo) {
                $estudiantesGrupo[] = $e;
            }
        }
        
        // Ordenar estudiantes por curso
        usort($estudiantesGrupo, function($a, $b) use ($cursos) {
            // Verificar que los campos existan
            $cursoA = isset($a['curso_ingreso']) ? array_search($a['curso_ingreso'], $cursos) : -1;
            $cursoB = isset($b['curso_ingreso']) ? array_search($b['curso_ingreso'], $cursos) : -1;
            
            // Si el curso no se encuentra, asignar un valor alto
            if ($cursoA === false) $cursoA = 999;
            if ($cursoB === false) $cursoB = 999;
            
            if ($cursoA === $cursoB) {
                $apellidoA = isset($a['apellidos']) ? $a['apellidos'] : '';
                $apellidoB = isset($b['apellidos']) ? $b['apellidos'] : '';
                return strcmp($apellidoA, $apellidoB);
            }
            return $cursoA - $cursoB;
        });

        // Llenar datos
        $row = 2;
        $counter = 1;
        foreach ($estudiantesGrupo as $estudiante) {
            $sheet->setCellValue('A' . $row, $counter++);
            $sheet->setCellValue('B' . $row, isset($estudiante['curso_ingreso']) ? $estudiante['curso_ingreso'] : '');
            $sheet->setCellValue('C' . $row, isset($estudiante['apellidos']) ? $estudiante['apellidos'] : '');
            $sheet->setCellValue('D' . $row, isset($estudiante['nombres']) ? $estudiante['nombres'] : '');
            $sheet->setCellValue('E' . $row, isset($estudiante['estado']) ? $estudiante['estado'] : '');
            $sheet->setCellValue('F' . $row, isset($estudiante['observaciones']) ? $estudiante['observaciones'] : '');
            $sheet->setCellValue('G' . $row, isset($estudiante['observacion_estado']) ? $estudiante['observacion_estado'] : '');
            $sheet->setCellValue('H' . $row, isset($estudiante['observaciones_dece']) ? $estudiante['observaciones_dece'] : '');
            $sheet->setCellValue('I' . $row, isset($estudiante['evaluaciones']) ? $estudiante['evaluaciones'] : '');

            // Aplicar color según el estado
            $estadoColor = [
                'aprobado' => 'C6EFCE', // Verde claro
                'pendiente' => 'FFEB9C', // Amarillo claro
                'negado' => 'FFC7CE'     // Rojo claro
            ];
            
            if (isset($estudiante['estado']) && isset($estadoColor[$estudiante['estado']])) {
                $sheet->getStyle('E' . $row)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->setStartColor(new \PhpOffice\PhpSpreadsheet\Style\Color($estadoColor[$estudiante['estado']]));
            }

            // Ajustar el formato de las celdas de observaciones y evaluaciones
            $sheet->getStyle('H' . $row)->getAlignment()
                ->setWrapText(true)
                ->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle('I' . $row)->getAlignment()
                ->setWrapText(true)
                ->setVertical(Alignment::VERTICAL_TOP);

            $row++;
        }
        
        // Agregar bordes a toda la tabla
        $lastRow = $row - 1;
        if ($lastRow >= 1) { // Asegurarse de que hay al menos una fila de datos
            $sheet->getStyle('A1:I' . $lastRow)->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN
                    ]
                ]
            ]);

            // Establecer altura mínima para las filas con observaciones
            for ($i = 2; $i <= $lastRow; $i++) {
                $sheet->getRowDimension($i)->setRowHeight(-1); // -1 significa ajuste automático
            }
        }

        // Ajustar el ancho de las columnas de observaciones y evaluaciones
        $sheet->getColumnDimension('H')->setWidth(50); // Ancho fijo para observaciones DECE
        $sheet->getColumnDimension('I')->setWidth(50); // Ancho fijo para evaluaciones

        // Autoajustar otras columnas
        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    // Establecer la primera hoja como activa
    $spreadsheet->setActiveSheetIndex(0);

    // Generar el archivo Excel
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="informe_detallado_estudiantes.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
} catch (Exception $e) {
    // Registrar el error
    logError("Error general: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
    
    // Mostrar mensaje de error amigable
    echo "Ha ocurrido un error al generar el informe. Por favor contacte al administrador del sistema.";
    exit;
}
?>