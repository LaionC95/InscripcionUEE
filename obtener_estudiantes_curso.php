<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es una secretaria
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'secretaria') {
    http_response_code(403);
    echo json_encode(['error' => 'No autorizado']);
    exit();
}

if (!isset($_GET['curso'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Falta el parámetro curso']);
    exit();
}

$database = new Database();
$db = $database->getConnection();
$secretaria = new Secretaria($db);

$curso = $_GET['curso'];
$estudiantes = $secretaria->obtenerEstudiantesPorCurso($curso);

header('Content-Type: application/json');
echo json_encode($estudiantes);

?>