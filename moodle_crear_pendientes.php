<?php
/**
 * =====================================================================
 *  InscripcionesUEE - moodle_crear_pendientes.php   (USO UNICO)
 * =====================================================================
 *
 *  Crea en Moodle las cuentas de los estudiantes del periodo actual que
 *  estan en un curso con aula virtual y todavia no tienen cuenta
 *  (por ejemplo, los de 7mo y 8vo EGB que quedaron fuera del mapeo
 *  anterior). Usa las mismas funciones de moodle_integracion.php.
 *
 *  - Cursos del mapeo ANTERIOR (9no EGB a 2do BGU): si ya existe en
 *    Moodle la cuenta con el formato anterior (sin numeros), solo se
 *    registra ese usuario; no se crea otra cuenta.
 *  - Resto: se crea la cuenta con 3 numeros aleatorios y se matricula
 *    en el curso nuevo (173-180).
 *
 *  Primero muestra una VISTA PREVIA; nada se crea hasta pulsar
 *  "Crear cuentas seleccionadas". Requiere sesion del perfil Academico.
 *
 *  Al terminar, ELIMINE este archivo del servidor.
 * =====================================================================
 */
session_start();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/moodle_integracion.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'academico') {
    header('Location: login.php');
    exit;
}

set_time_limit(300);

$database   = new Database();
$db         = $database->getConnection();
$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;
$mapeo      = moodle_cursos_mapeo();
$anterior   = moodle_cursos_mapeo_anterior();
$e          = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };

if (empty($_SESSION['moodle_pend_token'])) {
    $_SESSION['moodle_pend_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['moodle_pend_token'];

// 1. La columna debe existir (sql/moodle_usuario_v8.sql).
$columna_ok = false;
$chk = $db->query("SHOW COLUMNS FROM estudiantes LIKE 'usuario_moodle'");
if ($chk !== false && $chk->fetch()) {
    $columna_ok = true;
}

// 2. Estudiantes del periodo, en cursos con aula virtual, sin cuenta.
$pendientes = array();
if ($columna_ok && $periodo_id > 0) {
    $marcas = implode(',', array_fill(0, count($mapeo), '?'));
    $stmt = $db->prepare(
        "SELECT id, nombres, apellidos, curso_ingreso
           FROM estudiantes
          WHERE periodo_id = ?
            AND (usuario_moodle IS NULL OR usuario_moodle = '')
            AND curso_ingreso IN ($marcas)
          ORDER BY FIELD(curso_ingreso, $marcas), apellidos, nombres"
    );
    $cursos = array_keys($mapeo);
    $stmt->execute(array_merge(array($periodo_id), $cursos, $cursos));
    $pendientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Posibles duplicados: mismo nombre y curso en mas de un registro.
$vistos = array();
foreach ($pendientes as $i => $p) {
    $clave = strtoupper(trim($p['apellidos'] . '|' . $p['nombres'] . '|' . $p['curso_ingreso']));
    $pendientes[$i]['duplicado'] = isset($vistos[$clave]);
    $vistos[$clave] = true;
}

// Prueba de conexion con Moodle (?probar=1): muestra lo que responde el
// servidor y si el token tiene habilitadas las funciones necesarias.
$prueba = null;
if (isset($_GET['probar'])) {
    $url = MOODLE_URL . '/webservice/rest/server.php';
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(array(
        'wstoken' => MOODLE_TOKEN,
        'wsfunction' => 'core_webservice_get_site_info',
        'moodlewsrestformat' => 'json',
    )));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    $cuerpo = curl_exec($ch);
    $prueba = array(
        'url'      => $url,
        'curl'     => curl_error($ch),
        'http'     => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'tipo'     => (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        'redirige' => (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL),
        'cuerpo'   => substr((string)$cuerpo, 0, 1500),
        'json'     => json_decode((string)$cuerpo, true),
    );
    curl_close($ch);
}

// 3. Ejecucion.
$resultados = array();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $columna_ok) {
    if (!hash_equals($token, (string)($_POST['token'] ?? ''))) {
        exit('Solicitud no valida. Recargue la pagina.');
    }
    $elegidos = array_map('intval', (array)($_POST['ids'] ?? array()));

    foreach ($pendientes as $p) {
        if (!in_array((int)$p['id'], $elegidos, true)) {
            continue;
        }
        $nombre = $p['apellidos'] . ' ' . $p['nombres'];
        $fila = array('nombre' => $nombre, 'curso' => $p['curso_ingreso'], 'ok' => false, 'detalle' => '');

        try {
            // a) Cuenta anterior (sin numeros) ya existente: solo se registra.
            if (in_array($p['curso_ingreso'], $anterior, true)) {
                $vieja = generarCredencialesMoodle($p['nombres'], $p['apellidos']);
                $v = usuarioExisteEnMoodle($vieja['username']);
                if (isset($v['error'])) {
                    $fila['detalle'] = 'Error al consultar Moodle: ' . $v['error'];
                    $resultados[] = $fila;
                    continue;
                }
                if ($v['existe']) {
                    moodle_guardar_usuario($db, $p['id'], $vieja['username']);
                    $fila['ok'] = true;
                    $fila['detalle'] = 'Cuenta existente registrada: ' . $vieja['username']
                                     . ' (verifique en Moodle que corresponda a este estudiante).';
                    $resultados[] = $fila;
                    continue;
                }
            }

            // b) Cuenta nueva con 3 numeros, matriculada en el curso nuevo.
            $r = integrarConMoodle($p['nombres'], $p['apellidos'], $p['curso_ingreso'], $mapeo);
            if (!empty($r['username'])) {
                moodle_guardar_usuario($db, $p['id'], $r['username']);
            }
            $fila['ok'] = empty($r['error']);
            $fila['detalle'] = !empty($r['error']) ? $r['error'] : $r['mensaje'];
        } catch (Throwable $t) {
            $fila['detalle'] = 'Error: ' . $t->getMessage();
        }
        $resultados[] = $fila;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear cuentas Moodle pendientes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <h4>Crear cuentas Moodle pendientes <small class="text-muted">(uso único)</small></h4>
    <p class="text-muted small">
        Estudiantes del período actual en cursos con aula virtual (5to EGB a 2do BGU) que aún no tienen
        cuenta registrada. Contraseña inicial: la misma de siempre. Al terminar, elimine este archivo del servidor.
    </p>

    <p><a href="moodle_crear_pendientes.php?probar=1" class="btn btn-outline-primary btn-sm">Probar conexión con Moodle</a></p>

    <?php if ($prueba !== null): ?>
        <div class="card mb-3"><div class="card-body small">
            <h6>Prueba de conexión</h6>
            <div><strong>Dirección:</strong> <?php echo $e($prueba['url']); ?></div>
            <?php if ($prueba['curl'] !== ''): ?>
                <div class="text-danger"><strong>Error de conexión:</strong> <?php echo $e($prueba['curl']); ?></div>
            <?php else: ?>
                <div><strong>Código HTTP:</strong> <?php echo (int)$prueba['http']; ?>
                     &middot; <strong>Tipo:</strong> <?php echo $e($prueba['tipo']); ?></div>
                <?php if ($prueba['redirige'] !== ''): ?>
                    <div class="text-danger"><strong>Moodle redirige a:</strong> <?php echo $e($prueba['redirige']); ?>
                        (actualice MOODLE_URL en moodle_integracion.php con esa dirección)</div>
                <?php endif; ?>
                <?php $j = $prueba['json']; ?>
                <?php if (is_array($j) && isset($j['sitename'])): ?>
                    <div class="text-success"><strong>Conexión correcta:</strong> <?php echo $e($j['sitename']); ?>
                        (usuario del token: <?php echo $e($j['username'] ?? ''); ?>)</div>
                    <?php
                    $habilitadas = array();
                    foreach ((array)($j['functions'] ?? array()) as $fn) { $habilitadas[] = $fn['name'] ?? ''; }
                    foreach (array('core_user_get_users', 'core_user_create_users', 'enrol_manual_enrol_users') as $fn): ?>
                        <div><?php echo $e($fn); ?>:
                            <?php echo in_array($fn, $habilitadas, true)
                                ? '<span class="text-success">habilitada</span>'
                                : '<span class="text-danger">NO habilitada en el servicio web del token</span>'; ?></div>
                    <?php endforeach; ?>
                <?php elseif (is_array($j) && isset($j['exception'])): ?>
                    <div class="text-danger"><strong>Moodle respondió con error:</strong>
                        <?php echo $e(($j['message'] ?? '') . ' [' . ($j['errorcode'] ?? '') . ']'); ?></div>
                <?php else: ?>
                    <div class="text-danger"><strong>La respuesta no es JSON.</strong> Inicio de la respuesta:</div>
                    <pre class="bg-light p-2 border" style="white-space:pre-wrap;max-height:260px;overflow:auto;"><?php echo $e($prueba['cuerpo']); ?></pre>
                <?php endif; ?>
            <?php endif; ?>
        </div></div>
    <?php endif; ?>

    <?php if (!$columna_ok): ?>
        <div class="alert alert-danger">Falta la columna <code>estudiantes.usuario_moodle</code>.
            Ejecute primero <code>sql/moodle_usuario_v8.sql</code>.</div>
    <?php elseif ($periodo_id <= 0): ?>
        <div class="alert alert-warning">No hay un período lectivo seleccionado en la sesión.</div>
    <?php endif; ?>

    <?php if ($resultados): ?>
        <h5 class="mt-3">Resultado</h5>
        <table class="table table-sm bg-white">
            <thead><tr><th>Estudiante</th><th>Curso</th><th>Resultado</th></tr></thead>
            <tbody>
            <?php foreach ($resultados as $r): ?>
                <tr class="<?php echo $r['ok'] ? '' : 'table-danger'; ?>">
                    <td><?php echo $e($r['nombre']); ?></td>
                    <td><?php echo $e($r['curso']); ?></td>
                    <td class="small"><?php echo $e($r['detalle']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <a href="moodle_crear_pendientes.php" class="btn btn-outline-secondary btn-sm">Volver a revisar pendientes</a>
        <a href="academico_preinscripciones.php" class="btn btn-primary btn-sm">Ir a Preinscripciones</a>

    <?php elseif ($columna_ok && $periodo_id > 0): ?>
        <?php if (empty($pendientes)): ?>
            <div class="alert alert-success">No hay estudiantes pendientes de cuenta Moodle en este período.</div>
        <?php else: ?>
            <form method="POST" onsubmit="return confirm('¿Crear las cuentas seleccionadas en Moodle?');">
                <input type="hidden" name="token" value="<?php echo $e($token); ?>">
                <table class="table table-sm bg-white">
                    <thead><tr><th></th><th>Estudiante</th><th>Curso</th><th>Curso Moodle</th><th>Acción prevista</th></tr></thead>
                    <tbody>
                    <?php foreach ($pendientes as $p): ?>
                        <tr>
                            <td><input type="checkbox" name="ids[]" value="<?php echo (int)$p['id']; ?>" <?php echo $p['duplicado'] ? '' : 'checked'; ?>></td>
                            <td><?php echo $e($p['apellidos'] . ' ' . $p['nombres']); ?>
                                <?php if ($p['duplicado']): ?>
                                    <span class="badge bg-danger">Posible registro duplicado (id <?php echo (int)$p['id']; ?>): no se marca</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $e($p['curso_ingreso']); ?></td>
                            <td><?php echo $e($mapeo[$p['curso_ingreso']]); ?></td>
                            <td class="small">
                                <?php if (in_array($p['curso_ingreso'], $anterior, true)): ?>
                                    Si ya existe la cuenta anterior, solo se registra; si no, se crea una nueva.
                                <?php else: ?>
                                    Crear cuenta con 3 números y matricular.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-success">Crear cuentas seleccionadas</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
