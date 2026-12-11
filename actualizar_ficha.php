<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    echo json_encode(['success' => false, 'message' => 'Acceso denegado']);
    exit;
}

$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['ficha_pdf']) && isset($_POST['estudiante_id'])) {
    $estudiante_id = $_POST['estudiante_id'];
    $resultado = true;
    $mensaje = '';

    if ($_FILES['ficha_pdf']['error'] == 0) {
        if ($_FILES['ficha_pdf']['type'] == 'application/pdf') {
            $upload_dir = 'uploads/fichas';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            // Obtener la ficha actual para eliminarla
            $ficha_actual = $dece->obtenerRutaFichaActual($estudiante_id);
            if ($ficha_actual && file_exists($ficha_actual)) {
                unlink($ficha_actual);
            }

            $nuevo_nombre = uniqid() . '_ficha.pdf';
            $ruta_destino = $upload_dir . '/' . $nuevo_nombre;

            if (move_uploaded_file($_FILES['ficha_pdf']['tmp_name'], $ruta_destino)) {
                $resultado = $dece->guardarFichaPDF($estudiante_id, $ruta_destino);
                if ($resultado) {
                    $mensaje = "Ficha PDF actualizada exitosamente.";
                } else {
                    $mensaje = "Error al guardar la ficha en la base de datos.";
                    $resultado = false;
                }
            } else {
                $mensaje = "Error al subir el archivo.";
                $resultado = false;
            }
        } else {
            $mensaje = "Solo se permiten archivos PDF.";
            $resultado = false;
        }
    } else {
        $mensaje = "Error al procesar el archivo.";
        $resultado = false;
    }

    echo json_encode(['success' => $resultado, 'message' => $mensaje]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Solicitud inválida']);
exit;