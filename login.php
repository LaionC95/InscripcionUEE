<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

try {
    require_once 'conexion.php';
    require_once 'clases.php';
} catch (Exception $e) {
    die("Error al cargar los archivos requeridos: " . $e->getMessage());
}

$error = '';
$database = new Database();
$db = $database->getConnection();

// Obtener periodos disponibles
$periodoLectivo = new PeriodoLectivo($db);
$periodos = $periodoLectivo->obtenerTodosPeriodos();
$periodo_activo = $periodoLectivo->obtenerPeriodoActivo();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];
    $periodo_seleccionado = $_POST['periodo_id'] ?? $periodo_activo['id'];

    try {
        // Guardar el periodo seleccionado en la sesión
        $_SESSION['periodo_id'] = $periodo_seleccionado;
        $_SESSION['periodo_nombre'] = '';
        
        // Obtener nombre del periodo
        $periodo_info = $periodoLectivo->obtenerPeriodoPorId($periodo_seleccionado);
        if ($periodo_info) {
            $_SESSION['periodo_nombre'] = $periodo_info['nombre'];
        }

        // Intentar login como Secretaria
        $secretaria = new Secretaria($db);
        if ($secretaria->login($email, $password)) {
            $_SESSION['user_id'] = $secretaria->id;
            $_SESSION['user_type'] = 'secretaria';
            $_SESSION['username'] = $secretaria->nombre;
            header("Location: secretaria_dashboard.php");
            exit();
        }

        // Intentar login como DECE
        $dece = new DECE($db);
        if ($dece->login($email, $password)) {
            $_SESSION['user_id'] = $dece->id;
            $_SESSION['user_type'] = 'dece';
            $_SESSION['username'] = $dece->nombre;
            header("Location: dece_dashboard.php");
            exit();
        }

        // Intentar login como Académico
        $academico = new Academico($db);
        if ($academico->login($email, $password)) {
            $_SESSION['user_id'] = $academico->id;
            $_SESSION['user_type'] = 'academico';
            header("Location: academico_dashboard.php");
            exit();
        }

        // Intentar login como Economato
        $economato = new Economato($db);
        if ($economato->login($email, $password)) {
            $_SESSION['user_id'] = $economato->id;
            $_SESSION['user_type'] = 'economato';
            $_SESSION['username'] = $economato->nombre;
            header("Location: economato_dashboard.php");
            exit();
        }

        // Intentar login como Directivo
        $directivo = new Directivo($db);
        if ($directivo->login($email, $password)) {
            $_SESSION['user_id'] = $directivo->id;
            $_SESSION['user_type'] = 'directivo';
            $_SESSION['username'] = $directivo->nombre;
            header("Location: directivo_dashboard.php");
            exit();
        }

        $error = "Correo electrónico o contraseña incorrectos";
    } catch (Exception $e) {
        $error = "Error en el proceso de login: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Sistema de Inscripción Estudiantil</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-image: url('background.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            height: 100vh;
        }
        .login-container {
            background-color: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 0 20px rgba(0,0,0,0.2);
        }
        .logo {
            max-width: 150px;
            margin-bottom: 20px;
        }
        .periodo-selector {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container h-100">
        <div class="row h-100 justify-content-center align-items-center">
            <div class="col-md-6">
                <div class="login-container">
                    <div class="text-center">
                        <img src="logo.png" alt="Logo" class="logo">
                        <h2 class="mb-4">Inscripciones UEE</h2>
                    </div>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <div class="periodo-selector">
                            <label for="periodo_id" class="form-label fw-bold">
                                <i class="bi bi-calendar3"></i> Periodo Lectivo
                            </label>
                            <select class="form-select" id="periodo_id" name="periodo_id" required>
                                <?php foreach ($periodos as $periodo): ?>
                                    <option value="<?php echo $periodo['id']; ?>" 
                                            <?php echo ($periodo['activo'] == 1) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($periodo['nombre']); ?>
                                        <?php echo ($periodo['activo'] == 1) ? ' (Actual)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Seleccione el periodo lectivo que desea consultar</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="email" class="form-label">Correo Electrónico</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">Contraseña</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">Iniciar Sesión</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>