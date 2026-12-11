<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    http_response_code(403);
    echo json_encode(['error' => 'No autorizado']);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$periodo_id = $_SESSION['periodo_id'] ?? null;

// Consulta para obtener estudiantes sin citas registradas
$query = "SELECT e.id, e.nombres, e.apellidos, e.curso_ingreso 
          FROM estudiantes e
          WHERE NOT EXISTS (
              SELECT 1 FROM citas_dece cd 
              WHERE cd.estudiante_id = e.id
          ) AND periodo_id = :periodo_id
          ORDER BY e.apellidos, e.nombres";

$stmt = $db->prepare($query);
$stmt->bindParam(':periodo_id', $periodo_id, PDO::PARAM_INT);
$stmt->execute();
$estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($estudiantes);