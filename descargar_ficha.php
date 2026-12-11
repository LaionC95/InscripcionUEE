<?php
session_start();
require_once 'conexion.php';
require_once 'clases.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'dece') {
    header("HTTP/1.1 403 Forbidden");
    exit('Acceso denegado');
}

if (!isset($_GET['ruta'])) {
    header("HTTP/1.1 400 Bad Request");
    exit('Parámetro no proporcionado');
}

$ruta = $_GET['ruta'];

// Verificar que el archivo existe
if (!file_exists($ruta)) {
    header("HTTP/1.1 404 Not Found");
    exit('Archivo no encontrado');
}

// Verificar que el archivo está dentro del directorio permitido
$real_path = realpath($ruta);
$uploads_dir = realpath('uploads');
if (strpos($real_path, $uploads_dir) !== 0) {
    header("HTTP/1.1 403 Forbidden");
    exit('Acceso al archivo denegado');
}

// Obtener el nombre del archivo
$nombre_archivo = basename($ruta);

// Establecer las cabeceras para la descarga
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: no-cache, must-revalidate');

// Leer y enviar el archivo
readfile($ruta);
exit;