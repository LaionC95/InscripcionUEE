<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

header('Content-Type: application/json');

// Verificar si el usuario ha iniciado sesión y es de economato
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'economato') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit();
}

// Verificar método POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit();
}

// Obtener datos del POST
$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['estudiante_id']) || !isset($data['monto'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Faltan parámetros requeridos']);
    exit();
}

$estudiante_id = intval($data['estudiante_id']);
$monto = floatval($data['monto']);
$observacion = isset($data['observacion']) ? trim($data['observacion']) : null;

// Validar monto
if ($monto < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El monto debe ser mayor o igual a 0']);
    exit();
}

$database = new Database();
$db = $database->getConnection();
$economato = new Economato($db);

// Registrar el abono
$resultado = $economato->registrarAbono($estudiante_id, $monto, $observacion);

if ($resultado) {
    echo json_encode(['success' => true, 'message' => 'Abono registrado correctamente']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al registrar el abono']);
}
?>
