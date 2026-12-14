<?php
/**
 * P02 Sesión y lista (RF02, HU03, OCL07) y reglas de diseño de grupos e
 * inscripciones (RD02, RD03, RD04, RD05).
 * La lista de la sesión contiene solo las inscripciones activas de su grupo.
 */
require __DIR__ . '/comun.php';

echo "P02 Grupos, inscripciones, sesiones y lista\n";
limpiar();
$e = escenario();

// RD02
rechaza(function () use ($e) {
    crear('ext_Grupos', array('name' => 'PRUEBA sin plazas', 'actividad_id' => $e['actividad']->id, 'plazas' => 0));
}, 'RD02: se rechaza un grupo sin plazas');
comprobar(!sqlDirecto("UPDATE ext_grupos SET plazas = 0 WHERE id = '{$e['grupoA']->id}'"),
    'RD02: la restricción CHECK de la base de datos también lo impide');

// OCL07
$sesion = leer('ext_Sesiones', $e['sesion']->id);
comprobar($sesion->name === 'PRUEBA Robótica A – ' . date('d/m/Y') . ' 16:30', "nombre de la sesión «{$sesion->name}»");
rechaza(function () use ($e) {
    crear('ext_Sesiones', array('grupo_id' => $e['grupoA']->id, 'fecha' => fecha(1), 'hora_inicio' => '17:30',
        'hora_fin' => '16:30'));
}, 'OCL07: se rechaza una sesión que acaba antes de empezar');
comprobar(!sqlDirecto("UPDATE ext_sesiones SET hora_fin = hora_inicio WHERE id = '{$sesion->id}'"),
    'OCL07: la restricción CHECK de la base de datos también lo impide');

// RD03 y RD04
rechaza(function () use ($e) {
    crear('ext_Inscripciones', array('alumno_id' => $e['marta']->id, 'grupo_id' => $e['grupoA']->id,
        'fecha_alta' => fecha(0), 'fecha_baja' => fecha(-1)));
}, 'RD03: se rechaza una baja anterior al alta');
rechaza(function () use ($e) {
    crear('ext_Inscripciones', array('alumno_id' => $e['lucia']->id, 'grupo_id' => $e['grupoA']->id,
        'fecha_alta' => fecha(0), 'estado' => 'activa'));
}, 'RD04: se rechaza una segunda inscripción activa del mismo alumno en el grupo');
$cancelada = crear('ext_Inscripciones', array('alumno_id' => $e['lucia']->id, 'grupo_id' => $e['grupoA']->id,
    'fecha_alta' => fecha(-200), 'fecha_baja' => fecha(-100), 'estado' => 'cancelada'));
comprobar(!empty($cancelada->id), 'RD04: una inscripción cancelada del mismo alumno sí se admite');
$activa = db()->getOne("SELECT id FROM ext_inscripciones WHERE estado = 'activa' AND deleted = 0"
    . " AND alumno_id = '{$e['lucia']->id}' AND grupo_id = '{$e['grupoA']->id}'");
comprobar(!sqlDirecto("UPDATE ext_inscripciones SET estado = 'activa' WHERE id = '{$cancelada->id}'"),
    'RD04: el índice único de la base de datos impide dos inscripciones activas');

// Lista de la sesión (RF02)
$lista = array();
$r = db()->query("SELECT a.codigo FROM ext_inscripciones i JOIN ext_alumnos a ON a.id = i.alumno_id"
    . " JOIN ext_sesiones s ON s.grupo_id = i.grupo_id WHERE s.id = '{$sesion->id}' AND i.deleted = 0"
    . " AND i.estado = 'activa' AND a.deleted = 0 ORDER BY a.codigo");
while ($f = db()->fetchByAssoc($r)) {
    $lista[] = $f['codigo'];
}
comprobar($lista === array('PRUEBA-101', 'PRUEBA-102'),
    'la lista de la sesión contiene solo los alumnos con inscripción activa en su grupo: ' . implode(', ', $lista));

// RD05: monitores asignados
$grupo = leer('ext_Grupos', $e['grupoA']->id);
$grupo->load_relationship('monitores');
$grupo->monitores->add('1');
$grupo->monitores->add('1');
$n = db()->getOne("SELECT COUNT(*) FROM ext_grupos_users WHERE deleted = 0 AND grupo_id = '{$grupo->id}' AND user_id = '1'");
comprobar((int) $n === 1, 'RD05: asignar dos veces el mismo monitor deja una sola asignación');
comprobar(!sqlDirecto("INSERT INTO ext_grupos_users (id, date_modified, deleted, grupo_id, user_id)"
    . " VALUES ('" . uuid() . "', NOW(), 0, '{$grupo->id}', '1')"),
    'RD05: el índice único de la base de datos impide la asignación duplicada');

terminar('P02');
