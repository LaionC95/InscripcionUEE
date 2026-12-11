<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

// Verificar si el usuario ha iniciado sesión y es del DECE
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    header("Location: login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$dece = new DECE($db);

if (isset($_GET['id'])) {
    $cita_id = $_GET['id'];
    
    if ($dece->cancelarCita($cita_id)) {
        $_SESSION['mensaje'] = "La cita ha sido cancelada exitosamente.";
    } else {
        $_SESSION['mensaje'] = "Hubo un error al intentar cancelar la cita.";
    }
} else {
    $_SESSION['mensaje'] = "No se proporcionó un ID de cita válido.";
}

// Redirigir de vuelta al dashboard
header("Location: dece_dashboard.php");
exit();
?>