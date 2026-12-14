<?php
/**
 * P03 Asistencia (RF03, HU04, OCL03, RD06).
 * Existe un único registro por alumno y sesión, con estado, hora, autor y
 * motivo; las correcciones quedan en la auditoría (D-09).
 */
require __DIR__ . '/comun.php';

echo "P03 Asistencia\n";
limpiar();
$e = escenario();
$sesion = $e['sesion']->id;

rechaza(function () use ($e, $sesion) {
    crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['marta']->id, 'estado' => 'presente'));
}, 'RD06: se rechaza la asistencia de una alumna de otro grupo');

$lucia = crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id, 'estado' => 'presente'));
$guardada = leer('ext_Asistencias', $lucia->id);
comprobar(!empty($guardada->hora_registro) && $guardada->registrada_por === '1',
    'el registro guarda la hora y el usuario que lo registra');

rechaza(function () use ($e, $sesion) {
    crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id, 'estado' => 'ausente'));
}, 'OCL03: se rechaza un segundo registro del mismo alumno en la misma sesión');
comprobar(!sqlDirecto("INSERT INTO ext_asistencias (id, deleted, sesion_id, alumno_id, estado, hora_registro, registrada_por)"
    . " VALUES ('" . uuid() . "', 0, '{$sesion}', '{$e['lucia']->id}', 'ausente', NOW(), '1')"),
    'OCL03: el índice único de la base de datos también lo impide');

rechaza(function () use ($e, $sesion) {
    crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['pau']->id, 'estado' => 'retraso'));
}, 'se rechaza un retraso sin motivo');
$pau = crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['pau']->id, 'estado' => 'retraso',
    'motivo' => 'Llega del comedor a las 16:45'));
comprobar(!empty($pau->id), 'un retraso con motivo se registra');

// Corrección trazable
$guardada->estado = 'ausente';
rechaza(function () use ($guardada) {
    $guardada->save();
}, 'una corrección de estado sin motivo se rechaza');
$guardada = leer('ext_Asistencias', $lucia->id);
$guardada->estado = 'ausente';
$guardada->motivo = 'Corrección: se marcó presente por error';
$guardada->save();
$fila = db()->fetchOne("SELECT before_value_string, after_value_string, created_by FROM ext_asistencias_audit"
    . " WHERE parent_id = '{$lucia->id}' AND field_name = 'estado'");
comprobar($fila && $fila['before_value_string'] === 'presente' && $fila['after_value_string'] === 'ausente'
    && $fila['created_by'] === '1', 'la auditoría guarda la corrección presente -> ausente y su autor (D-09)');
$n = db()->getOne("SELECT COUNT(*) FROM ext_asistencias WHERE deleted = 0 AND alumno_id = '{$e['lucia']->id}' AND sesion_id = '{$sesion}'");
comprobar((int) $n === 1, 'la corrección no crea un segundo registro');

// Borrado lógico
$guardada->mark_deleted($guardada->id);
$nueva = crear('ext_Asistencias', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id, 'estado' => 'presente'));
comprobar(!empty($nueva->id), 'tras el borrado lógico se puede volver a registrar la asistencia');

terminar('P03');
