<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['periodo_id'])) {
    $database = new Database();
    $db = $database->getConnection();
    $periodoLectivo = new PeriodoLectivo($db);
    
    $periodo = $periodoLectivo->obtenerPeriodoPorId($_POST['periodo_id']);
    
    if ($periodo) {
        $_SESSION['periodo_id'] = $periodo['id'];
        $_SESSION['periodo_nombre'] = $periodo['nombre'];
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Periodo no encontrado']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Solicitud inválida']);
}
?>