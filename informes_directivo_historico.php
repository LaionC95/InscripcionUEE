<?php
/**
 * =====================================================================
 *  InscripcionesUEE - informes_directivo_historico.php
 *  Datos (JSON) del "Análisis histórico de inscripciones"
 *  Perfil: directivo (solo lectura)
 * =====================================================================
 *
 *  REGLA DE CONTEO (la misma del sistema):
 *    - Unidad: un registro de la tabla `estudiantes` (una inscripción
 *      por estudiante y período). Se cuenta sin JOIN, así que no hay
 *      duplicados por representantes, pagos ni documentos.
 *    - Período: `estudiantes.periodo_id` -> `periodos_lectivos`.
 *      Los registros sin período no se asignan a ninguno; se informan
 *      aparte.
 *    - Criterio "definitiva": estado = 'aprobadofinal' (aprobación final
 *      del directivo; es lo que los dashboards cuentan como "Aprobados").
 *    - Criterio "aceptada": estado IN ('aprobado', 'aprobadofinal')
 *      (aprobadas por Secretaría, incluidas las pendientes de Rectorado).
 *
 *  NIVEL EDUCATIVO: se deriva de `curso_ingreso`, cuyos valores son la
 *  lista fija del sistema (INICIAL, PREPARATORIA, 2DO EGB ... 3ERO BGU):
 *    INICIAL -> Inicial | PREPARATORIA y "... EGB" -> EGB | "... BGU" -> BGU
 *  Cualquier otro valor queda como "Sin clasificar" (no se fuerza).
 *
 *  Parámetros GET (todos validados aquí):
 *    principal, comparacion : id de período
 *    desde, hasta           : id de período (rango de la serie)
 *    barras                 : ids de períodos separados por coma (máx. 6)
 *    nivel                  : todos | inicial | egb | bgu
 *    criterio               : definitiva | aceptada | registros
 *    corte                  : completo | fecha | mes
 *    fecha                  : AAAA-MM-DD  (corte = fecha)
 *    mes                    : AAAA-MM     (corte = mes)
 *
 *  CORTE POR FECHA (v12): usa `estudiantes.fecha_inscripcion`.
 *    La fecha o el mes se eligen en términos del período seleccionado y
 *    se trasladan a cada período según la diferencia de `anio_inicio`.
 *    Ej.: 20/10/2026 en 2027-2028 equivale a 20/10/2025 en 2026-2027.
 *      fecha -> inscripciones registradas hasta esa fecha (acumulado)
 *      mes   -> inscripciones registradas solo en ese mes
 *    Los registros sin fecha de inscripción no entran en estos cortes
 *    (se informan aparte). Un período sin anio_inicio no puede
 *    trasladarse y se muestra sin dato.
 * =====================================================================
 */

session_start();
require_once 'conexion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function hist_responder($codigo, array $datos)
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'directivo') {
    hist_responder(403, array('ok' => false, 'mensaje' => 'Acceso no autorizado.'));
}

/** Nivel educativo a partir del curso registrado. */
function hist_nivel($curso)
{
    $c = strtoupper(trim((string)$curso));
    if ($c === 'INICIAL') {
        return 'inicial';
    }
    if ($c === 'PREPARATORIA' || preg_match('/^\d{1,2}\D*\s+EGB$/', $c)) {
        return 'egb';
    }
    if (preg_match('/^\d{1,2}\D*\s+BGU$/', $c)) {
        return 'bgu';
    }
    return 'otro';
}

$NIVELES = array(
    'inicial' => 'Educación Inicial',
    'egb'     => 'Educación General Básica',
    'bgu'     => 'Bachillerato',
    'otro'    => 'Sin clasificar',
);
$CRITERIOS = array(
    'definitiva' => array('aprobadofinal'),
    'aceptada'   => array('aprobado', 'aprobadofinal'),
    'registros'  => null,   // todas las inscripciones registradas, sin importar el estado
);

/** Traslada una fecha AAAA-MM-DD un número de años (29/02 -> 28/02). */
function hist_desplazar($ymd, $anios)
{
    list($y, $m, $d) = array_map('intval', explode('-', $ymd));
    $y += $anios;
    $ultimo = (int)date('t', mktime(0, 0, 0, $m, 1, $y));
    return sprintf('%04d-%02d-%02d', $y, $m, min($d, $ultimo));
}

function hist_fecha_corta($ymd)
{
    list($y, $m, $d) = explode('-', $ymd);
    return $d . '/' . $m . '/' . $y;
}

function hist_mes_nombre($ym)
{
    $meses = array('', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                   'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre');
    list($y, $m) = explode('-', $ym);
    return $meses[(int)$m] . ' ' . $y;
}

try {
    $db = (new Database())->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // ---- Períodos en orden cronológico ------------------------------
    $periodos = array();
    $stmt = $db->query('SELECT id, nombre, anio_inicio, activo FROM periodos_lectivos
                         ORDER BY (anio_inicio IS NULL), anio_inicio ASC, id ASC');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $periodos[] = array(
            'id'     => (int)$p['id'],
            'nombre' => (string)$p['nombre'],
            'activo' => (int)$p['activo'] === 1,
            'anio'   => $p['anio_inicio'] !== null ? (int)$p['anio_inicio'] : null,
        );
    }
    if (!$periodos) {
        hist_responder(200, array('ok' => true, 'vacio' => true, 'periodos' => array(),
                                  'mensaje' => 'No hay períodos académicos registrados.'));
    }
    $indice = array();               // id -> posición cronológica
    foreach ($periodos as $i => $p) {
        $indice[$p['id']] = $i;
    }

    // ---- Validación de parámetros -----------------------------------
    $leer_periodo = function ($clave, $defecto) use ($indice) {
        if (!isset($_GET[$clave]) || $_GET[$clave] === '') {
            return $defecto;
        }
        $v = filter_var($_GET[$clave], FILTER_VALIDATE_INT);
        if ($v === false || !isset($indice[$v])) {
            hist_responder(422, array('ok' => false, 'mensaje' => 'El período seleccionado no es válido.'));
        }
        return $v;
    };

    $ultimo = $periodos[count($periodos) - 1]['id'];
    // Por defecto: el período activo (o el último) frente al inmediatamente anterior.
    $activo = $ultimo;
    foreach ($periodos as $p) {
        if ($p['activo']) {
            $activo = $p['id'];
        }
    }
    $principal = $leer_periodo('principal', $activo);
    $ip = $indice[$principal];
    $vecino = $ip > 0 ? $periodos[$ip - 1]['id'] : (isset($periodos[$ip + 1]) ? $periodos[$ip + 1]['id'] : $principal);
    $comparacion = $leer_periodo('comparacion', $vecino);
    $desde       = $leer_periodo('desde', $periodos[0]['id']);
    $hasta       = $leer_periodo('hasta', $ultimo);

    if ($principal === $comparacion && count($periodos) > 1) {
        hist_responder(422, array('ok' => false,
            'mensaje' => 'Seleccione dos períodos distintos para la comparación.'));
    }
    if ($indice[$desde] > $indice[$hasta]) {
        hist_responder(422, array('ok' => false,
            'mensaje' => 'En el rango, el período inicial debe ser anterior o igual al final.'));
    }

    $nivel = isset($_GET['nivel']) ? (string)$_GET['nivel'] : 'todos';
    if ($nivel !== 'todos' && !in_array($nivel, array('inicial', 'egb', 'bgu'), true)) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'El nivel educativo no es válido.'));
    }
    $criterio = isset($_GET['criterio']) ? (string)$_GET['criterio'] : 'definitiva';
    if (!array_key_exists($criterio, $CRITERIOS)) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'El criterio no es válido.'));
    }

    // ---- Corte por fecha -------------------------------------------
    $por_id = array();
    foreach ($periodos as $p) {
        $por_id[$p['id']] = $p;
    }
    $corte = isset($_GET['corte']) && $_GET['corte'] !== ''
        ? (string)$_GET['corte']
        : ($por_id[$principal]['activo'] ? 'fecha' : 'completo');
    if (!in_array($corte, array('completo', 'fecha', 'mes'), true)) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'El tipo de corte no es válido.'));
    }
    $fecha_corte = isset($_GET['fecha']) && $_GET['fecha'] !== '' ? (string)$_GET['fecha'] : date('Y-m-d');
    $mes_corte   = isset($_GET['mes']) && $_GET['mes'] !== '' ? (string)$_GET['mes'] : date('Y-m');
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha_corte, $mf) || !checkdate((int)$mf[2], (int)$mf[3], (int)$mf[1])) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'La fecha de corte no es válida.'));
    }
    if (!preg_match('/^(\d{4})-(\d{2})$/', $mes_corte, $mm) || (int)$mm[2] < 1 || (int)$mm[2] > 12) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'El mes seleccionado no es válido.'));
    }
    if ($corte !== 'completo' && $por_id[$principal]['anio'] === null) {
        hist_responder(422, array('ok' => false,
            'mensaje' => 'El período seleccionado no tiene año de inicio registrado; no se puede aplicar un corte por fecha.'));
    }

    /**
     * Ventana de fechas de un período: array(desde|null, hasta) o null si
     * el período no puede trasladarse (sin anio_inicio).
     */
    $ventanas = array();
    foreach ($periodos as $p) {
        if ($corte === 'completo') {
            $ventanas[$p['id']] = array('desde' => null, 'hasta' => null, 'etiqueta' => 'Período completo');
            continue;
        }
        if ($p['anio'] === null) {
            $ventanas[$p['id']] = null;
            continue;
        }
        $desfase = $p['anio'] - $por_id[$principal]['anio'];
        if ($corte === 'fecha') {
            $hasta_f = hist_desplazar($fecha_corte, $desfase);
            $ventanas[$p['id']] = array('desde' => null, 'hasta' => $hasta_f,
                                        'etiqueta' => 'hasta el ' . hist_fecha_corta($hasta_f));
        } else {
            $ini = hist_desplazar($mes_corte . '-01', $desfase);
            $fin = date('Y-m-t', strtotime($ini));
            $ventanas[$p['id']] = array('desde' => $ini, 'hasta' => $fin,
                                        'etiqueta' => hist_mes_nombre(substr($ini, 0, 7)));
        }
    }

    $barras = array();
    if (isset($_GET['barras']) && $_GET['barras'] !== '') {
        foreach (explode(',', (string)$_GET['barras']) as $b) {
            $v = filter_var(trim($b), FILTER_VALIDATE_INT);
            if ($v === false || !isset($indice[$v])) {
                hist_responder(422, array('ok' => false, 'mensaje' => 'Un período de la comparación no es válido.'));
            }
            $barras[$v] = true;
        }
    }
    if (!$barras) {
        $barras = array($comparacion => true, $principal => true);
    }
    if (count($barras) > 6) {
        hist_responder(422, array('ok' => false, 'mensaje' => 'Compare como máximo 6 períodos a la vez.'));
    }
    $barras = array_keys($barras);
    usort($barras, function ($a, $b) use ($indice) { return $indice[$a] - $indice[$b]; });

    // ---- Una sola consulta agregada (sin datos personales) ----------
    $filas = $db->query(
        "SELECT periodo_id, UPPER(TRIM(curso_ingreso)) AS curso, estado,
                DATE(fecha_inscripcion) AS fecha, COUNT(*) AS n
           FROM estudiantes
          GROUP BY periodo_id, UPPER(TRIM(curso_ingreso)), estado, DATE(fecha_inscripcion)"
    )->fetchAll(PDO::FETCH_ASSOC);

    // conteo[periodo][nivel][estado]
    $conteo = array();
    $sin_periodo = 0;
    $sin_periodo_validas = 0;
    $validos = $CRITERIOS[$criterio];
    $es_valido = function ($estado) use ($validos) {
        return $validos === null || in_array($estado, $validos, true);
    };
    $sin_fecha = array();   // por período, registros que el corte no puede ubicar
    $meses = array();       // meses con inscripciones del período seleccionado
    foreach ($filas as $f) {
        $n = (int)$f['n'];
        $estado = (string)$f['estado'];
        if ($f['periodo_id'] === null || !isset($indice[(int)$f['periodo_id']])) {
            $sin_periodo += $n;
            if ($es_valido($estado)) {
                $sin_periodo_validas += $n;
            }
            continue;
        }
        $niv = hist_nivel($f['curso']);
        $pid = (int)$f['periodo_id'];
        if ($pid === $principal && $f['fecha'] !== null) {
            $meses[substr($f['fecha'], 0, 7)] = true;
        }
        if ($corte !== 'completo') {
            $v = $ventanas[$pid];
            if ($v === null) {
                continue;
            }
            if ($f['fecha'] === null) {
                $sin_fecha[$pid] = (isset($sin_fecha[$pid]) ? $sin_fecha[$pid] : 0) + $n;
                continue;
            }
            if ($f['fecha'] > $v['hasta'] || ($v['desde'] !== null && $f['fecha'] < $v['desde'])) {
                continue;
            }
        }
        if (!isset($conteo[$pid][$niv][$estado])) {
            $conteo[$pid][$niv][$estado] = 0;
        }
        $conteo[$pid][$niv][$estado] += $n;
    }

    /** Inscripciones válidas de un período, con el filtro de nivel. */
    $contar = function ($pid, $solo_nivel = null) use ($conteo, $nivel, $validos) {
        $total = 0;
        if (empty($conteo[$pid])) {
            return 0;
        }
        foreach ($conteo[$pid] as $niv => $estados) {
            if ($solo_nivel !== null && $niv !== $solo_nivel) {
                continue;
            }
            if ($solo_nivel === null && $nivel !== 'todos' && $niv !== $nivel) {
                continue;
            }
            foreach ($estados as $e => $n) {
                if ($validos === null || in_array($e, $validos, true)) {
                    $total += $n;
                }
            }
        }
        return $total;
    };

    /** Valor del período o null si el corte no puede aplicarse. */
    $valor = function ($pid, $solo_nivel = null) use ($contar, $ventanas) {
        return $ventanas[$pid] === null ? null : $contar($pid, $solo_nivel);
    };

    // ---- Indicadores ------------------------------------------------
    $vp = $valor($principal);
    $vc = $valor($comparacion);
    $dif = ($vp === null || $vc === null) ? null : $vp - $vc;
    $indicadores = array(
        'principal'   => array('id' => $principal, 'nombre' => $por_id[$principal]['nombre'],
                               'activo' => $por_id[$principal]['activo'], 'valor' => $vp,
                               'corte' => $ventanas[$principal] ? $ventanas[$principal]['etiqueta'] : 'sin año de inicio'),
        'comparacion' => array('id' => $comparacion, 'nombre' => $por_id[$comparacion]['nombre'],
                               'activo' => $por_id[$comparacion]['activo'], 'valor' => $vc,
                               'corte' => $ventanas[$comparacion] ? $ventanas[$comparacion]['etiqueta'] : 'sin año de inicio'),
        'diferencia'  => $dif,
        'variacion'   => ($dif !== null && $vc > 0) ? round($dif / $vc * 100, 1) : null,
    );

    // ---- Serie histórica (rango) ------------------------------------
    $rango = array_slice($periodos, $indice[$desde], $indice[$hasta] - $indice[$desde] + 1);
    $serie = array('etiquetas' => array(), 'valores' => array(), 'activos' => array(), 'cortes' => array());
    foreach ($rango as $p) {
        $serie['etiquetas'][] = $p['nombre'];
        $serie['valores'][]   = $valor($p['id']);
        $serie['activos'][]   = $p['activo'];
        $serie['cortes'][]    = $ventanas[$p['id']] ? $ventanas[$p['id']]['etiqueta'] : 'sin año de inicio';
    }

    // ---- Barras: períodos elegidos ----------------------------------
    $comparativo = array('etiquetas' => array(), 'valores' => array(), 'ids' => array(), 'cortes' => array());
    foreach ($barras as $pid) {
        $comparativo['etiquetas'][] = $por_id[$pid]['nombre'];
        $comparativo['valores'][]   = $valor($pid);
        $comparativo['ids'][]       = $pid;
        $comparativo['cortes'][]    = $ventanas[$pid] ? $ventanas[$pid]['etiqueta'] : 'sin año de inicio';
    }

    // ---- Distribución por nivel (rango) -----------------------------
    $niveles_mostrar = $nivel === 'todos' ? array('inicial', 'egb', 'bgu', 'otro') : array($nivel);
    $distribucion = array('etiquetas' => $serie['etiquetas'], 'series' => array());
    foreach ($niveles_mostrar as $niv) {
        $valores = array();
        foreach ($rango as $p) {
            $valores[] = $valor($p['id'], $niv);
        }
        // "Sin clasificar" solo aparece si tiene datos reales
        if ($niv === 'otro' && array_sum(array_map('intval', $valores)) === 0) {
            continue;
        }
        $distribucion['series'][] = array('clave' => $niv, 'nombre' => $NIVELES[$niv], 'valores' => $valores);
    }

    // ---- Detalle por estado (rango, con el filtro de nivel) ---------
    $detalle = array();
    foreach ($rango as $p) {
        $d = array('periodo' => $p['nombre'], 'activo' => $p['activo'],
                   'corte' => $ventanas[$p['id']] ? $ventanas[$p['id']]['etiqueta'] : 'sin año de inicio',
                   'sin_fecha' => isset($sin_fecha[$p['id']]) ? $sin_fecha[$p['id']] : 0, 'registros' => 0,
                   'aprobadofinal' => 0, 'aprobado' => 0, 'pendiente' => 0, 'negado' => 0, 'otros' => 0);
        if (!empty($conteo[$p['id']])) {
            foreach ($conteo[$p['id']] as $niv => $estados) {
                if ($nivel !== 'todos' && $niv !== $nivel) {
                    continue;
                }
                foreach ($estados as $e => $n) {
                    $d['registros'] += $n;
                    if (in_array($e, array('aprobadofinal', 'aprobado', 'pendiente', 'negado'), true)) {
                        $d[$e] += $n;
                    } else {
                        $d['otros'] += $n;
                    }
                }
            }
        }
        $detalle[] = $d;
    }

    hist_responder(200, array(
        'ok'           => true,
        'vacio'        => false,
        'criterio'     => $criterio,
        'nivel'        => $nivel,
        'periodos'     => $periodos,
        'filtros'      => array('principal' => $principal, 'comparacion' => $comparacion,
                                'desde' => $desde, 'hasta' => $hasta, 'barras' => $barras),
        'indicadores'  => $indicadores,
        'serie'        => $serie,
        'comparativo'  => $comparativo,
        'distribucion' => $distribucion,
        'detalle'      => $detalle,
        'sin_periodo'  => array('registros' => $sin_periodo, 'validas' => $sin_periodo_validas),
        'corte'        => array('modo' => $corte, 'fecha' => $fecha_corte, 'mes' => $mes_corte,
                                'meses' => array_map(function ($ym) {
                                    return array('valor' => $ym, 'nombre' => hist_mes_nombre($ym));
                                }, (function ($m) { $k = array_keys($m); sort($k); return $k; })($meses))),
    ));

} catch (Throwable $e) {
    error_log('informes_directivo_historico: ' . $e->getMessage());
    hist_responder(500, array('ok' => false, 'mensaje' => 'No se pudo generar el análisis. Intente nuevamente.'));
}
