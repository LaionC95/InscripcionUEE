<?php
// Iniciar sesión (por si acaso necesitas manejar sesiones en el futuro)
session_start();

// Redirigir a login.php
header("Location: login.php");
exit();
?>