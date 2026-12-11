<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es un académico
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'academico') {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso no autorizado']);
    exit();
}

if (!isset($_GET['estudiante_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de estudiante no proporcionado']);
    exit();
}

$database = new Database();
$db = $database->getConnection();
$academico = new Academico($db);

$evaluaciones = $academico->obtenerEvaluacionesEstudiante($_GET['estudiante_id']);

header('Content-Type: application/json');
echo json_encode($evaluaciones);
?>