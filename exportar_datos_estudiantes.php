<?php
/*
 * =====================================================================
 *  InscripcionesUEE - exportar_datos_estudiantes.php   (ARCHIVO NUEVO)
 *  Exporta a Excel (.xlsx) TODOS los datos guardados de cada estudiante
 *  del período de la sesión: estudiante, madre, padre, representante,
 *  pre-inscripción, cita y entrevista DECE, notas y envíos.
 *
 *  - Solo lectura: no modifica la base de datos.
 *  - Una fila por estudiante, todos los estados.
 *  - De la ficha acumulativa solo toma datos de contacto y familiares
 *    (no incluye salud, datos socioeconómicos ni historia vital).
 *  - Si alguna tabla o columna no existe en la base, la deja en blanco
 *    sin fallar.
 *
 *  Uso: subir a la raíz del sistema y abrir, con sesión iniciada
 *  (secretaria, dece o directivo):
 *      https://<servidor>/exportar_datos_estudiantes.php
 * =====================================================================
 */
session_start();
require_once 'conexion.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_type'], array('secretaria', 'dece', 'directivo'))) {
    header('Location: login.php');
    exit();
}

$periodo_id = isset($_SESSION['periodo_id']) ? (int)$_SESSION['periodo_id'] : 0;

$database = new Database();
$db = $database->getConnection();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* ---------------------------------------------------------------
 *  Utilidades
 * ------------------------------------------------------------- */
$cache_columnas = array();

/** Columnas existentes de una tabla (vacío si la tabla no existe). */
function ede_columnas(PDO $db, $tabla)
{
    global $cache_columnas;
    if (!isset($cache_columnas[$tabla])) {
        $st = $db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $st->execute(array($tabla));
        $cache_columnas[$tabla] = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    }
    return $cache_columnas[$tabla];
}

function ede_existe(PDO $db, $tabla, $columna = null)
{
    $cols = ede_columnas($db, $tabla);
    return $columna === null ? !empty($cols) : isset($cols[$columna]);
}

/** Valor de un arreglo o '' si no existe / es null. */
function ede_v($arr, $clave)
{
    return (is_array($arr) && isset($arr[$clave]) && $arr[$clave] !== null) ? $arr[$clave] : '';
}

/** Primer valor no vacío. */
function ede_primero()
{
    foreach (func_get_args() as $v) {
        if ($v !== null && trim((string)$v) !== '') {
            return $v;
        }
    }
    return '';
}

function ede_fecha($v)
{
    if ($v === '' || $v === null || strpos((string)$v, '0000-00-00') === 0) {
        return '';
    }
    $t = strtotime($v);
    return $t ? date('d/m/Y', $t) : $v;
}

function ede_hora($v)
{
    if ($v === '' || $v === null) {
        return '';
    }
    $t = strtotime($v);
    return $t ? date('H:i', $t) : $v;
}

/* Etiquetas legibles */
$ESTADOS = array(
    'pendiente'     => 'Pendiente',
    'aprobado'      => 'Aprobado (pendiente Rectorado)',
    'aprobadofinal' => 'Aprobado final',
    'negado'        => 'Negado',
);

/* ---------------------------------------------------------------
 *  1. Estudiantes del período
 * ------------------------------------------------------------- */
$periodo_nombre = '';
$st = $db->prepare('SELECT nombre FROM periodos_lectivos WHERE id = ?');
$st->execute(array($periodo_id));
$periodo_nombre = (string)$st->fetchColumn();

$st = $db->prepare("SELECT e.* FROM estudiantes e
                     WHERE e.periodo_id = :periodo_id
                     ORDER BY FIELD(e.curso_ingreso, 'INICIAL','PREPARATORIA','2DO EGB','3ERO EGB','4TO EGB',
                                    '5TO EGB','6TO EGB','7MO EGB','8VO EGB','9NO EGB','10MO EGB',
                                    '1ERO BGU','2DO BGU','3ERO BGU'),
                              e.apellidos, e.nombres");
$st->execute(array(':periodo_id' => $periodo_id));
$estudiantes = $st->fetchAll(PDO::FETCH_ASSOC);

$ids = array();
foreach ($estudiantes as $e) {
    $ids[] = (int)$e['id'];
}
$in = $ids ? implode(',', $ids) : '0';   // enteros ya convertidos

/* ---------------------------------------------------------------
 *  2. Pre-inscripción en línea (estudiante, solicitud y personas)
 * ------------------------------------------------------------- */
$pre_est = array();      // estudiante_id => fila
$personas = array();     // preinscripcion_id => tipo => fila
if (ede_existe($db, 'preinscripcion_estudiantes', 'estudiante_id') && ede_existe($db, 'preinscripciones')) {
    $rows = $db->query("SELECT pe.*, p.codigo, p.estado_pago, p.metodo_pago, p.valor_unitario,
                               p.fecha_registro, p.id AS pre_id
                          FROM preinscripcion_estudiantes pe
                          JOIN preinscripciones p ON p.id = pe.preinscripcion_id
                         WHERE pe.estudiante_id IN ($in)
                         ORDER BY pe.id")->fetchAll(PDO::FETCH_ASSOC);
    $pre_ids = array();
    foreach ($rows as $r) {
        $pre_est[(int)$r['estudiante_id']] = $r;
        $pre_ids[] = (int)$r['pre_id'];
    }
    // Motivos "sin datos" de madre/padre (cambios v3)
    $extra = array();
    foreach (array('madre_sin_datos_motivo', 'padre_sin_datos_motivo') as $c) {
        if (ede_existe($db, 'preinscripciones', $c)) {
            $extra[] = $c;
        }
    }
    if ($pre_ids && $extra) {
        $mot = $db->query('SELECT id, ' . implode(', ', $extra) . ' FROM preinscripciones
                            WHERE id IN (' . implode(',', array_unique($pre_ids)) . ')')->fetchAll(PDO::FETCH_ASSOC);
        $mot_por_id = array();
        foreach ($mot as $m) {
            $mot_por_id[(int)$m['id']] = $m;
        }
        foreach ($pre_est as $k => $r) {
            if (isset($mot_por_id[(int)$r['pre_id']])) {
                $pre_est[$k] = array_merge($r, $mot_por_id[(int)$r['pre_id']]);
            }
        }
    }
    if ($pre_ids && ede_existe($db, 'preinscripcion_personas')) {
        $rows = $db->query('SELECT * FROM preinscripcion_personas
                             WHERE preinscripcion_id IN (' . implode(',', array_unique($pre_ids)) . ')')
                   ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $personas[(int)$r['preinscripcion_id']][$r['tipo']] = $r;
        }
    }
}

/* ---------------------------------------------------------------
 *  3. Ficha acumulativa (solo contacto) y familiares
 * ------------------------------------------------------------- */
$fichas = array();       // estudiante_id => fila
$familiares = array();   // estudiante_id => tipo => fila
if (ede_existe($db, 'ficha_acumulativa', 'estudiante_id')) {
    $campos = array('id', 'estudiante_id');
    foreach (array('lugar_nacimiento', 'fecha_nacimiento', 'edad', 'direccion_domicilio', 'punto_referencia',
                   'telefono_contacto', 'institucion_procedencia', 'fecha_entrevista') as $c) {
        if (ede_existe($db, 'ficha_acumulativa', $c)) {
            $campos[] = $c;
        }
    }
    $rows = $db->query('SELECT ' . implode(', ', $campos) . " FROM ficha_acumulativa
                         WHERE estudiante_id IN ($in) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $ficha_a_est = array();
    foreach ($rows as $r) {
        $fichas[(int)$r['estudiante_id']] = $r;
        $ficha_a_est[(int)$r['id']] = (int)$r['estudiante_id'];
    }

    if (ede_existe($db, 'familiares')) {
        $cond = array();
        if (ede_existe($db, 'familiares', 'ficha_acumulativa_id') && $ficha_a_est) {
            $cond[] = 'ficha_acumulativa_id IN (' . implode(',', array_keys($ficha_a_est)) . ')';
        }
        if (ede_existe($db, 'familiares', 'estudiante_id')) {
            $cond[] = "estudiante_id IN ($in)";
        }
        if ($cond) {
            $rows = $db->query('SELECT * FROM familiares WHERE ' . implode(' OR ', $cond) . ' ORDER BY id')
                       ->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $est = null;
                if (!empty($r['ficha_acumulativa_id']) && isset($ficha_a_est[(int)$r['ficha_acumulativa_id']])) {
                    $est = $ficha_a_est[(int)$r['ficha_acumulativa_id']];
                } elseif (!empty($r['estudiante_id'])) {
                    $est = (int)$r['estudiante_id'];
                }
                $tipo = strtolower(trim((string)ede_v($r, 'tipo')));
                if ($est === null || !in_array($tipo, array('madre', 'padre', 'representante'))) {
                    continue;
                }
                // Si hay más de uno, se queda el último (el más reciente)
                $familiares[$est][$tipo] = $r;
            }
        }
    }
}

/* ---------------------------------------------------------------
 *  4. Cita DECE (la más reciente no cancelada; si no, la última)
 * ------------------------------------------------------------- */
$citas = array();
$num_citas = array();
if (ede_existe($db, 'citas_dece')) {
    $rows = $db->query("SELECT estudiante_id, fecha_hora, estado FROM citas_dece
                         WHERE estudiante_id IN ($in) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $k = (int)$r['estudiante_id'];
        $num_citas[$k] = isset($num_citas[$k]) ? $num_citas[$k] + 1 : 1;
        if (!isset($citas[$k]) || $r['estado'] !== 'cancelada' || $citas[$k]['estado'] === 'cancelada') {
            $citas[$k] = $r;
        }
    }
}

/* ---------------------------------------------------------------
 *  5. Entrevista DECE
 * ------------------------------------------------------------- */
$entrevistas = array();
if (ede_existe($db, 'entrevistas_dece')) {
    $rows = $db->query("SELECT * FROM entrevistas_dece WHERE estudiante_id IN ($in) ORDER BY id")
               ->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $entrevistas[(int)$r['estudiante_id']] = $r;
    }
}

/* ---------------------------------------------------------------
 *  6. Evaluación académica (una columna por materia)
 * ------------------------------------------------------------- */
$notas = array();
$obs_notas = array();
$materias = array();
if (ede_existe($db, 'evaluaciones_academicas')) {
    $rows = $db->query("SELECT estudiante_id, materia, nota, observacion FROM evaluaciones_academicas
                         WHERE estudiante_id IN ($in) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $k = (int)$r['estudiante_id'];
        $m = strtolower(trim((string)$r['materia']));
        $materias[$m] = true;
        $notas[$k][$m] = $r['nota'];
        if (trim((string)$r['observacion']) !== '') {
            $obs_notas[$k][] = ucfirst($m) . ': ' . trim($r['observacion']);
        }
    }
}
$orden_materias = array('matematicas', 'lenguaje', 'ingles', 'evaluacion');
$lista_materias = array_values(array_intersect($orden_materias, array_keys($materias)));
foreach (array_keys($materias) as $m) {
    if (!in_array($m, $lista_materias)) {
        $lista_materias[] = $m;
    }
}
$NOMBRE_MATERIA = array('matematicas' => 'Matemáticas', 'lenguaje' => 'Lenguaje',
                        'ingles' => 'Inglés', 'evaluacion' => 'Evaluación');

/* ---------------------------------------------------------------
 *  7. Último correo enviado a aprobados (cita de matrícula / acta)
 * ------------------------------------------------------------- */
$envios = array();
if (ede_existe($db, 'envios_aprobados')) {
    $rows = $db->query("SELECT estudiante_id, tipo_mensaje, fecha_cita, hora_cita, fecha_envio
                          FROM envios_aprobados
                         WHERE estudiante_id IN ($in) AND resultado = 'enviado'
                         ORDER BY fecha_envio, id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $envios[(int)$r['estudiante_id']] = $r;
    }
}

/* ---------------------------------------------------------------
 *  Columnas del Excel: [sección, encabezado, función que da el valor,
 *  es_texto (cédulas/teléfonos: se guardan como texto)]
 * ------------------------------------------------------------- */
$SECCION_COLOR = array(
    'Estudiante'       => 'D9E1F2',
    'Madre'            => 'FCE4D6',
    'Padre'            => 'E2EFDA',
    'Representante'    => 'FFF2CC',
    'Pre-inscripción'  => 'EDEDED',
    'DECE'             => 'DDEBF7',
    'Académico'        => 'E4DFEC',
    'Secretaría / Financiero' => 'F8CBAD',
);

$cols = array();
$add = function ($seccion, $titulo, $fn, $texto = false) use (&$cols) {
    $cols[] = array($seccion, $titulo, $fn, $texto);
};

/* --- Estudiante --- */
$add('Estudiante', 'ID', function ($c) { return (int)$c['e']['id']; });
$add('Estudiante', 'Apellidos', function ($c) { return ede_v($c['e'], 'apellidos'); });
$add('Estudiante', 'Nombres', function ($c) { return ede_v($c['e'], 'nombres'); });
$add('Estudiante', 'Cédula', function ($c) { return ede_v($c['pre'], 'cedula'); }, true);
$add('Estudiante', 'Fecha de nacimiento', function ($c) {
    return ede_fecha(ede_primero(ede_v($c['pre'], 'fecha_nacimiento'), ede_v($c['fa'], 'fecha_nacimiento')));
});
$add('Estudiante', 'Edad (ficha DECE)', function ($c) { return ede_v($c['fa'], 'edad'); });
$add('Estudiante', 'Lugar de nacimiento', function ($c) { return ede_v($c['fa'], 'lugar_nacimiento'); });
$add('Estudiante', 'Curso', function ($c) { return ede_v($c['e'], 'curso_ingreso'); });
$add('Estudiante', 'Grupo', function ($c) { return ede_v($c['e'], 'grupo'); });
$add('Estudiante', 'Institución de procedencia', function ($c) {
    return ede_primero(ede_v($c['pre'], 'escuela_procedencia'), ede_v($c['fa'], 'institucion_procedencia'));
});
$add('Estudiante', 'Dirección domicilio', function ($c) { return ede_v($c['fa'], 'direccion_domicilio'); });
$add('Estudiante', 'Punto de referencia', function ($c) { return ede_v($c['fa'], 'punto_referencia'); });
$add('Estudiante', 'Teléfono de contacto', function ($c) {
    return ede_primero(ede_v($c['e'], 'telefono'), ede_v($c['fa'], 'telefono_contacto'));
}, true);
$add('Estudiante', 'Fecha de inscripción', function ($c) { return ede_fecha(ede_v($c['e'], 'fecha_inscripcion')); });
$add('Estudiante', 'Estado', function ($c) use ($ESTADOS) {
    $s = ede_v($c['e'], 'estado');
    return isset($ESTADOS[$s]) ? $ESTADOS[$s] : $s;
});
$add('Estudiante', 'Observación del estado', function ($c) { return ede_v($c['e'], 'observacion_estado'); });
$add('Estudiante', 'Observaciones (Secretaría)', function ($c) { return ede_v($c['e'], 'observaciones'); });
$add('Estudiante', 'Usuario Moodle', function ($c) { return ede_v($c['e'], 'usuario_moodle'); });

/* --- Madre / Padre --- */
foreach (array('madre' => 'Madre', 'padre' => 'Padre') as $tipo => $sec) {
    $email_est = $tipo === 'madre' ? 'email_madre' : 'email_padre';
    $add($sec, $sec . ' - Nombres y apellidos', function ($c) use ($tipo) {
        $p = isset($c['per'][$tipo]) ? $c['per'][$tipo] : null;
        $f = isset($c['fam'][$tipo]) ? $c['fam'][$tipo] : null;
        return ede_primero($p ? trim($p['nombres'] . ' ' . $p['apellidos']) : '', ede_v($f, 'nombre_apellido'));
    });
    $add($sec, $sec . ' - Cédula', function ($c) use ($tipo) {
        return isset($c['per'][$tipo]) ? ede_v($c['per'][$tipo], 'cedula') : '';
    }, true);
    $add($sec, $sec . ' - Fecha de nacimiento', function ($c) use ($tipo) {
        return isset($c['per'][$tipo]) ? ede_fecha(ede_v($c['per'][$tipo], 'fecha_nacimiento')) : '';
    });
    $add($sec, $sec . ' - Teléfono', function ($c) use ($tipo) {
        return ede_primero(isset($c['per'][$tipo]) ? ede_v($c['per'][$tipo], 'telefono') : '',
                           isset($c['fam'][$tipo]) ? ede_v($c['fam'][$tipo], 'telefono_contacto') : '');
    }, true);
    $add($sec, $sec . ' - Correo', function ($c) use ($tipo, $email_est) {
        // Con pre-inscripción en línea se usa lo que registró la familia
        // (en estudiantes.email_padre puede estar el correo del representante).
        if ($c['pre']) {
            return isset($c['per'][$tipo]) ? ede_v($c['per'][$tipo], 'email') : '';
        }
        return ede_v($c['e'], $email_est);
    });
    foreach (array('edad' => 'Edad', 'estado_civil' => 'Estado civil', 'instruccion' => 'Instrucción',
                   'profesion_ocupacion' => 'Profesión / ocupación', 'lugar_trabajo' => 'Lugar de trabajo') as $campo => $tit) {
        $add($sec, $sec . ' - ' . $tit, function ($c) use ($tipo, $campo) {
            return isset($c['fam'][$tipo]) ? ede_v($c['fam'][$tipo], $campo) : '';
        });
    }
    $add($sec, $sec . ' - Motivo sin datos', function ($c) use ($tipo) {
        return ede_v($c['pre'], $tipo . '_sin_datos_motivo');
    });
}

/* --- Representante --- */
$add('Representante', 'Representante - Nombres y apellidos', function ($c) {
    $p = isset($c['per']['representante']) ? $c['per']['representante'] : null;
    return ede_primero($p ? trim($p['nombres'] . ' ' . $p['apellidos']) : '',
                       ede_v($c['e'], 'nombre_responsable'),
                       isset($c['fam']['representante']) ? ede_v($c['fam']['representante'], 'nombre_apellido') : '');
});
$add('Representante', 'Representante - Parentesco', function ($c) {
    return ede_primero(isset($c['per']['representante']) ? ede_v($c['per']['representante'], 'parentesco') : '',
                       isset($c['fam']['representante']) ? ede_v($c['fam']['representante'], 'parentesco') : '');
});
$add('Representante', 'Representante - Cédula', function ($c) {
    return isset($c['per']['representante']) ? ede_v($c['per']['representante'], 'cedula') : '';
}, true);
$add('Representante', 'Representante - Fecha de nacimiento', function ($c) {
    return isset($c['per']['representante']) ? ede_fecha(ede_v($c['per']['representante'], 'fecha_nacimiento')) : '';
});
$add('Representante', 'Representante - Teléfono', function ($c) {
    return ede_primero(isset($c['per']['representante']) ? ede_v($c['per']['representante'], 'telefono') : '',
                       isset($c['fam']['representante']) ? ede_v($c['fam']['representante'], 'telefono_contacto') : '',
                       ede_v($c['e'], 'telefono'));
}, true);
$add('Representante', 'Representante - Correo', function ($c) {
    return isset($c['per']['representante']) ? ede_v($c['per']['representante'], 'email') : '';
});
foreach (array('edad' => 'Edad', 'estado_civil' => 'Estado civil', 'instruccion' => 'Instrucción',
               'profesion_ocupacion' => 'Profesión / ocupación', 'lugar_trabajo' => 'Lugar de trabajo') as $campo => $tit) {
    $add('Representante', 'Representante - ' . $tit, function ($c) use ($campo) {
        return isset($c['fam']['representante']) ? ede_v($c['fam']['representante'], $campo) : '';
    });
}

/* --- Pre-inscripción en línea --- */
$add('Pre-inscripción', 'Código pre-inscripción', function ($c) { return ede_v($c['pre'], 'codigo'); });
$add('Pre-inscripción', 'Fecha de registro en línea', function ($c) { return ede_fecha(ede_v($c['pre'], 'fecha_registro')); });
$add('Pre-inscripción', 'Estado del pago', function ($c) { return ede_v($c['pre'], 'estado_pago'); });
$add('Pre-inscripción', 'Método de pago', function ($c) { return ede_v($c['pre'], 'metodo_pago'); });
$add('Pre-inscripción', 'Valor pagado', function ($c) {
    $v = ede_v($c['pre'], 'valor_unitario');
    return $v === '' ? '' : (float)$v;
});
$add('Pre-inscripción', 'Observación del formulario', function ($c) { return ede_v($c['pre'], 'observacion'); });

/* --- DECE --- */
$add('DECE', 'Fecha cita DECE', function ($c) {
    return $c['cita'] ? ede_fecha($c['cita']['fecha_hora']) : '';
});
$add('DECE', 'Hora cita DECE', function ($c) {
    return $c['cita'] ? ede_hora($c['cita']['fecha_hora']) : '';
});
$add('DECE', 'Estado cita DECE', function ($c) { return $c['cita'] ? $c['cita']['estado'] : ''; });
$add('DECE', 'Número de citas registradas', function ($c) { return $c['num_citas'] ?: ''; });
$add('DECE', 'Fecha entrevista (ficha)', function ($c) { return ede_fecha(ede_v($c['fa'], 'fecha_entrevista')); });
$add('DECE', 'Entrevista DECE realizada', function ($c) {
    if (!$c['ent']) {
        return 'No';
    }
    return (string)ede_v($c['ent'], 'realizada') === '0' ? 'Registrada (no realizada)' : 'Sí';
});
$add('DECE', 'Observaciones DECE', function ($c) { return ede_v($c['ent'], 'observaciones'); });

/* --- Académico --- */
foreach ($lista_materias as $m) {
    $tit = isset($NOMBRE_MATERIA[$m]) ? $NOMBRE_MATERIA[$m] : ucfirst($m);
    $add('Académico', 'Nota ' . $tit, function ($c) use ($m) {
        if (!isset($c['notas'][$m]) || $c['notas'][$m] === null || $c['notas'][$m] === '') {
            return '';
        }
        return is_numeric($c['notas'][$m]) ? (float)$c['notas'][$m] : $c['notas'][$m];
    });
}
$add('Académico', 'Observaciones evaluación', function ($c) { return implode("\n", $c['obs_notas']); });

/* --- Secretaría / Financiero --- */
$add('Secretaría / Financiero', 'Pago de inscripción', function ($c) {
    $p = ede_v($c['e'], 'pago_inscripcion');
    return $p === '' ? 'Pendiente' : ((string)$p === '1' ? 'Pagado' : $p);
});
$add('Secretaría / Financiero', 'Monto abono', function ($c) {
    $v = ede_v($c['e'], 'monto_abono');
    return $v === '' ? '' : (float)$v;
});
$add('Secretaría / Financiero', 'Observación abono', function ($c) { return ede_v($c['e'], 'observacion_abono'); });
$add('Secretaría / Financiero', 'Último correo a aprobados - fecha cita', function ($c) {
    return $c['env'] ? ede_fecha($c['env']['fecha_cita']) : '';
});
$add('Secretaría / Financiero', 'Último correo a aprobados - hora cita', function ($c) {
    return $c['env'] ? ede_hora($c['env']['hora_cita']) : '';
});
$add('Secretaría / Financiero', 'Último correo a aprobados - enviado el', function ($c) {
    return $c['env'] ? date('d/m/Y H:i', strtotime($c['env']['fecha_envio'])) : '';
});

/* ---------------------------------------------------------------
 *  Construcción del Excel
 * ------------------------------------------------------------- */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Estudiantes');

$ncols = count($cols);
$ultima = Coordinate::stringFromColumnIndex($ncols);

foreach ($cols as $i => $col) {
    $letra = Coordinate::stringFromColumnIndex($i + 1);
    $sheet->setCellValue($letra . '1', $col[1]);
    $sheet->getStyle($letra . '1')->getFill()->setFillType(Fill::FILL_SOLID)
          ->getStartColor()->setRGB($SECCION_COLOR[$col[0]]);
}
$sheet->getStyle('A1:' . $ultima . '1')->applyFromArray(array(
    'font'      => array('bold' => true),
    'alignment' => array('wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER,
                         'horizontal' => Alignment::HORIZONTAL_CENTER),
));
$sheet->getRowDimension(1)->setRowHeight(45);

$fila = 2;
foreach ($estudiantes as $e) {
    $id  = (int)$e['id'];
    $pre = isset($pre_est[$id]) ? $pre_est[$id] : array();
    $ctx = array(
        'e'         => $e,
        'pre'       => $pre,
        'per'       => ($pre && isset($personas[(int)$pre['pre_id']])) ? $personas[(int)$pre['pre_id']] : array(),
        'fa'        => isset($fichas[$id]) ? $fichas[$id] : array(),
        'fam'       => isset($familiares[$id]) ? $familiares[$id] : array(),
        'cita'      => isset($citas[$id]) ? $citas[$id] : null,
        'num_citas' => isset($num_citas[$id]) ? $num_citas[$id] : 0,
        'ent'       => isset($entrevistas[$id]) ? $entrevistas[$id] : array(),
        'notas'     => isset($notas[$id]) ? $notas[$id] : array(),
        'obs_notas' => isset($obs_notas[$id]) ? $obs_notas[$id] : array(),
        'env'       => isset($envios[$id]) ? $envios[$id] : null,
    );
    foreach ($cols as $i => $col) {
        $valor = call_user_func($col[2], $ctx);
        if ($valor === '' || $valor === null) {
            continue;
        }
        $celda = Coordinate::stringFromColumnIndex($i + 1) . $fila;
        if ($col[3]) {
            $sheet->setCellValueExplicit($celda, (string)$valor, DataType::TYPE_STRING);
        } else {
            $sheet->setCellValue($celda, $valor);
        }
    }
    $fila++;
}

// Anchos: columnas de texto largo fijas con ajuste; el resto automático
$largas = array('Observaciones DECE', 'Observaciones evaluación', 'Observaciones (Secretaría)',
                'Observación del estado', 'Observación del formulario', 'Dirección domicilio',
                'Punto de referencia', 'Observación abono');
foreach ($cols as $i => $col) {
    $letra = Coordinate::stringFromColumnIndex($i + 1);
    if (in_array($col[1], $largas)) {
        $sheet->getColumnDimension($letra)->setWidth($col[1] === 'Observaciones DECE' ? 80 : 40);
        $sheet->getStyle($letra . '2:' . $letra . max(2, $fila - 1))->getAlignment()->setWrapText(true);
    } else {
        $sheet->getColumnDimension($letra)->setWidth(min(40, max(12, mb_strlen($col[1]) * 0.6 + 6)));
    }
}
$sheet->getStyle('A2:' . $ultima . max(2, $fila - 1))->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
$sheet->freezePane('D2');
$sheet->setAutoFilter('A1:' . $ultima . max(1, $fila - 1));

/* Hoja de información */
$info = $spreadsheet->createSheet();
$info->setTitle('Información');
$filas_info = array(
    array('Datos de estudiantes - Sistema de Inscripciones UEE', ''),
    array('Período lectivo', $periodo_nombre),
    array('Estudiantes exportados', count($estudiantes)),
    array('Generado el', date('d/m/Y H:i')),
    array('Generado por', isset($_SESSION['username']) ? $_SESSION['username'] : ''),
    array('', ''),
    array('Origen de los datos', ''),
    array('Estudiante', 'Tabla estudiantes; cédula y fecha de nacimiento desde la pre-inscripción en línea; dirección, lugar de nacimiento y edad desde la ficha acumulativa del DECE.'),
    array('Madre / Padre / Representante', 'Nombre, cédula, teléfono y correo desde la pre-inscripción en línea (o desde estudiantes si se inscribió en Secretaría); edad, estado civil, instrucción, profesión y lugar de trabajo desde la ficha acumulativa del DECE.'),
    array('Pre-inscripción', 'Solo existe para estudiantes que se registraron por el formulario en línea.'),
    array('DECE', 'Cita DECE más reciente (no cancelada) y entrevista registrada.'),
    array('Académico', 'Notas de la evaluación de conocimiento por materia.'),
    array('Secretaría / Financiero', 'Pago de inscripción, abono y último correo enviado a aprobados.'),
    array('', ''),
    array('Celdas vacías', 'El dato no fue registrado en el sistema.'),
    array('No incluye', 'Datos de salud, socioeconómicos ni historia vital de la ficha acumulativa.'),
);
$info->fromArray($filas_info, null, 'A1');
$info->getStyle('A1')->getFont()->setBold(true)->setSize(13);
$info->getStyle('A2:A16')->getFont()->setBold(true);
$info->getColumnDimension('A')->setWidth(32);
$info->getColumnDimension('B')->setWidth(110);
$info->getStyle('B1:B16')->getAlignment()->setWrapText(true);

$spreadsheet->setActiveSheetIndex(0);

$nombre = 'datos_estudiantes_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $periodo_nombre ?: 'periodo') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $nombre . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
