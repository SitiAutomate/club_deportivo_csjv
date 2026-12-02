<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/tipo1_gate.php';

header('Content-Type: application/json; charset=utf-8');

$participanteDoc = trim($_GET['participante_id'] ?? $_GET['documento'] ?? '');

if ($participanteDoc === '') {
    jsonResponse(['success' => true, 'cursos' => []]);
    exit;
}

$ahora = tipo1GateAhora();
$mesCalendario = (int) $ahora->format('n');
$anioCalendario = (int) $ahora->format('Y');
$anioInscripcion = tipo1AnioInscripcionDefault();

$mesActual = str_pad((string) $mesCalendario, 2, '0', STR_PAD_LEFT);
$mesSiguienteNum = $mesCalendario >= 12 ? 1 : $mesCalendario + 1;
$mesSiguiente = str_pad((string) $mesSiguienteNum, 2, '0', STR_PAD_LEFT);
$anioMesSiguiente = $mesCalendario >= 12 ? $anioCalendario + 1 : $anioCalendario;
// Si ya aplica el ciclo de inscripción (enero 2027), el "siguiente" de diciembre es ese año.
if ($mesSiguiente === '01' && $anioInscripcion > $anioCalendario) {
    $anioMesSiguiente = $anioInscripcion;
}

$estadosValidos = ['ACTIVO', 'Confirmado', 'confirmado', 'Incapacitado', 'incapacitado', 'Activo'];

// Pares exactos mes+año (evita mezclar enero 2026 con enero 2027).
$pares = [
    [$mesActual, $anioCalendario],
    [$mesSiguiente, $anioMesSiguiente],
];

$rows = [];
foreach ($pares as [$mesPar, $anioPar]) {
    $part = $database->select('inscripciones_1', [
        'IDCurso',
        'nombreCurso',
        'Mes',
        'Sede',
        'año',
        'IDInscripcion',
    ], [
        'validador_participante' => $participanteDoc,
        'Mes' => $mesPar,
        'año' => $anioPar,
        'Estado' => $estadosValidos,
        'Tipo' => 1,
        'ORDER' => ['IDInscripcion' => 'DESC'],
    ]) ?: [];
    foreach ($part as $r) {
        $rows[] = $r;
    }
}

// Un curso por IDCurso+mes+año (la inscripción más reciente ya viene primero).
$vistos = [];
$rowsUnicos = [];
foreach ($rows as $r) {
    $key = trim((string) ($r['IDCurso'] ?? '')) . '|' . trim((string) ($r['Mes'] ?? '')) . '|' . (string) ($r['año'] ?? '');
    if ($key === '||' || isset($vistos[$key])) {
        continue;
    }
    $vistos[$key] = true;
    $rowsUnicos[] = $r;
}

$nombresMes = [
    '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
    '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
    '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
];

// En nov/dic: nombre posterior. Desde enero: nombre actual.
$mostrarPosteriores = in_array($mesCalendario, [11, 12], true);

$cursos = [];
$idsMostrados = []; // evitar duplicar el mismo curso si dic mapea al mismo que ya está en enero
foreach ($rowsUnicos as $r) {
    $idCurso = trim((string) ($r['IDCurso'] ?? ''));
    $nombre = trim((string) ($r['nombreCurso'] ?? ''));
    $mes = str_pad(preg_replace('/\D/', '', (string) ($r['Mes'] ?? '')) ?: '', 2, '0', STR_PAD_LEFT);
    $anioRow = (int) ($r['año'] ?? $anioCalendario);
    $idDisplay = $idCurso;

    if ($idCurso !== '' && $mostrarPosteriores) {
        // Solo reescribir nombre de inscripciones del año calendario (dic/nov actuales).
        // Las de enero del ciclo nuevo ya son el curso destino.
        if ($anioRow === $anioCalendario) {
            $meta = $database->get('cursos_2025', [
                'Nombre_del_curso',
                'Nombre_Corto_Curso',
                'cursoPosterior',
            ], ['ID_Curso' => $idCurso]);
            if ($meta) {
                $post = trim((string) ($meta['cursoPosterior'] ?? ''));
                if ($post !== '') {
                    $resolved = tipo1ResolverCursoId($database, $post);
                    if ($resolved !== '' && $resolved !== $idCurso) {
                        $metaPost = $database->get('cursos_2025', [
                            'Nombre_del_curso',
                            'Nombre_Corto_Curso',
                            'Estado_del_curso',
                        ], ['ID_Curso' => $resolved]);
                        if ($metaPost && strtoupper(trim((string) ($metaPost['Estado_del_curso'] ?? ''))) === 'ACTIVO') {
                            $nombrePost = trim((string) ($metaPost['Nombre_del_curso'] ?? $metaPost['Nombre_Corto_Curso'] ?? ''));
                            if ($nombrePost !== '') {
                                $nombre = $nombrePost;
                                $idDisplay = $resolved;
                            }
                        } else {
                            $nombre = $post;
                        }
                    } else {
                        $nombreCat = trim((string) ($meta['Nombre_del_curso'] ?? $meta['Nombre_Corto_Curso'] ?? ''));
                        if ($post !== '' && ($nombreCat === '' || tipo1NormalizarNombreCurso($post) !== tipo1NormalizarNombreCurso($nombreCat))) {
                            $nombre = $post;
                        } elseif ($nombreCat !== '') {
                            $nombre = $nombreCat;
                        }
                    }
                } else {
                    $nombreCat = trim((string) ($meta['Nombre_del_curso'] ?? $meta['Nombre_Corto_Curso'] ?? ''));
                    if ($nombreCat !== '') {
                        $nombre = $nombreCat;
                    }
                }
            }
        } else {
            // Enero ciclo nuevo: nombre guardado o catálogo del mismo ID.
            $meta = $database->get('cursos_2025', [
                'Nombre_del_curso',
                'Nombre_Corto_Curso',
            ], ['ID_Curso' => $idCurso]);
            if ($meta) {
                $nombreCat = trim((string) ($meta['Nombre_del_curso'] ?? $meta['Nombre_Corto_Curso'] ?? ''));
                if ($nombreCat !== '') {
                    $nombre = $nombreCat;
                }
            }
        }
    } elseif ($idCurso !== '' && !$mostrarPosteriores) {
        $meta = $database->get('cursos_2025', [
            'Nombre_del_curso',
            'Nombre_Corto_Curso',
        ], ['ID_Curso' => $idCurso]);
        if ($meta) {
            $nombreCat = trim((string) ($meta['Nombre_del_curso'] ?? $meta['Nombre_Corto_Curso'] ?? ''));
            if ($nombreCat !== '') {
                $nombre = $nombreCat;
            }
        }
    }

    if ($nombre === '') {
        $nombre = $idDisplay !== '' ? $idDisplay : 'Curso';
    }

    // Si ya mostramos ese curso destino (p. ej. reserva enero), no repetir el de dic mapeado.
    if ($idDisplay !== '' && isset($idsMostrados[$idDisplay])) {
        continue;
    }
    if ($idDisplay !== '') {
        $idsMostrados[$idDisplay] = true;
    }

    $cursos[] = [
        'id' => $idDisplay,
        'nombre' => $nombre,
        'mes' => $mes,
        'mes_nombre' => $nombresMes[$mes] ?? $mes,
        'sede' => trim((string) ($r['Sede'] ?? '')),
        'anio' => $anioRow,
    ];
}

jsonResponse(['success' => true, 'cursos' => $cursos]);
