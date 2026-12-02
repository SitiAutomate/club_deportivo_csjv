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

// Ventana visible: mes actual + siguiente (calendario).
// Si el siguiente es enero y el año de inscripción ya cambió, consultar también ese año.
$mesActual = str_pad((string) $mesCalendario, 2, '0', STR_PAD_LEFT);
$mesSiguienteNum = $mesCalendario >= 12 ? 1 : $mesCalendario + 1;
$mesSiguiente = str_pad((string) $mesSiguienteNum, 2, '0', STR_PAD_LEFT);

$estadosValidos = ['ACTIVO', 'Confirmado', 'confirmado', 'Incapacitado', 'incapacitado', 'Activo'];

$aniosConsulta = [$anioCalendario];
if ($anioInscripcion !== $anioCalendario) {
    $aniosConsulta[] = $anioInscripcion;
}
$aniosConsulta = array_values(array_unique($aniosConsulta));

$rows = $database->select('inscripciones_1', [
    'IDCurso',
    'nombreCurso',
    'Mes',
    'Sede',
    'año',
], [
    'validador_participante' => $participanteDoc,
    'Mes' => [$mesActual, $mesSiguiente],
    'Estado' => $estadosValidos,
    'año' => $aniosConsulta,
    'Tipo' => 1,
    'ORDER' => ['IDInscripcion' => 'DESC'],
]) ?: [];

// Evitar duplicados por curso+mes+año.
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

// En nov/dic mostrar el nombre del cursoPosterior para no confundir con el ciclo nuevo.
// Desde enero se muestran los nombres actuales.
$mostrarPosteriores = in_array($mesCalendario, [11, 12], true);

$cursos = [];
foreach ($rowsUnicos as $r) {
    $idCurso = trim((string) ($r['IDCurso'] ?? ''));
    $nombre = trim((string) ($r['nombreCurso'] ?? ''));
    $mes = str_pad(preg_replace('/\D/', '', (string) ($r['Mes'] ?? '')) ?: '', 2, '0', STR_PAD_LEFT);

    if ($idCurso !== '' && $mostrarPosteriores) {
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
                            $idCurso = $resolved;
                        }
                    } else {
                        // Posterior solo texto / sin curso activo: mostrar el texto.
                        $nombre = $post;
                    }
                } else {
                    // Posterior igual al actual o texto sin ID: usar el texto si es distinto.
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
    } elseif ($idCurso !== '' && !$mostrarPosteriores) {
        // Desde enero: nombre actual del catálogo.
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
        $nombre = $idCurso !== '' ? $idCurso : 'Curso';
    }

    $cursos[] = [
        'id' => $idCurso,
        'nombre' => $nombre,
        'mes' => $mes,
        'mes_nombre' => $nombresMes[$mes] ?? $mes,
        'sede' => trim((string) ($r['Sede'] ?? '')),
        'anio' => (int) ($r['año'] ?? $anioCalendario),
    ];
}

jsonResponse(['success' => true, 'cursos' => $cursos]);
