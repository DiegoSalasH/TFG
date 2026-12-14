<?php
/**
 * P04 Entrega autorizada (RF04, HU05, OCL02, OCL04) y
 * P05 Excepción de entrega (RF04, HU06, RD06, RD07).
 */
require __DIR__ . '/comun.php';

echo "P04-P05 Entregas y custodia\n";
limpiar();
$e = escenario();
$sesion = $e['sesion']->id;

// P05: excepciones
$bloqueada = crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id,
    'receptor_id' => $e['rosa']->id, 'resultado' => 'confirmada'));
$bloqueada = leer('ext_Entregas', $bloqueada->id);
comprobar($bloqueada->resultado === 'bloqueada' && empty($bloqueada->autorizacion_id),
    'P05: la entrega a una persona sin autorización queda bloqueada');
comprobar(strpos($bloqueada->observaciones, 'Entrega bloqueada automáticamente') === 0,
    'P05: se anota el motivo del bloqueo');
$inc = db()->fetchOne("SELECT tipo, prioridad, estado FROM ext_incidencias WHERE deleted = 0"
    . " AND alumno_id = '{$e['lucia']->id}' AND sesion_id = '{$sesion}'");
comprobar($inc && $inc['tipo'] === 'recogida' && $inc['prioridad'] === 'alta' && $inc['estado'] === 'escalada',
    'P05: la excepción queda escalada en una incidencia de recogida de prioridad alta');

$vencida = crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id,
    'receptor_id' => $e['joan']->id, 'resultado' => 'confirmada'));
comprobar(leer('ext_Entregas', $vencida->id)->resultado === 'bloqueada',
    'P05: la entrega con una autorización vencida queda bloqueada');

rechaza(function () use ($e, $sesion) {
    crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['pau']->id,
        'autorizacion_id' => $e['autAna']->id, 'resultado' => 'confirmada'));
}, 'RD07: se rechaza aplicar la autorización de otro alumno');
rechaza(function () use ($e, $sesion) {
    crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['marta']->id,
        'receptor_id' => $e['ana']->id, 'resultado' => 'confirmada'));
}, 'RD06: se rechaza la entrega de una alumna de otro grupo');

// P04: entrega autorizada
$ok = crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id,
    'receptor_id' => $e['ana']->id, 'resultado' => 'confirmada'));
$ok = leer('ext_Entregas', $ok->id);
comprobar($ok->resultado === 'confirmada' && $ok->autorizacion_id === $e['autAna']->id,
    'P04: la entrega a la persona autorizada se confirma con la autorización aplicada');
comprobar($ok->responsable_id === '1' && !empty($ok->hora_entrega),
    'P04: la entrega guarda el monitor responsable y la hora');
comprobar($ok->name === 'García, Lucía – ' . leer('ext_Sesiones', $sesion)->name, "nombre visible «{$ok->name}»");

rechaza(function () use ($e, $sesion) {
    crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['lucia']->id,
        'receptor_id' => $e['ana']->id, 'resultado' => 'confirmada'));
}, 'OCL04: se rechaza una segunda entrega confirmada del mismo alumno en la sesión');
comprobar(!sqlDirecto("UPDATE ext_entregas SET resultado = 'confirmada' WHERE id = '{$vencida->id}'"),
    'OCL04: el índice único de la base de datos también lo impide');

// RD07: con la autorización indicada se toma el receptor de ella
$pauAut = crear('ext_Autorizaciones', array('alumno_id' => $e['pau']->id, 'contact_id' => $e['rosa']->id,
    'tipo' => 'responsable_legal', 'valida_desde' => fecha(-1), 'valida_hasta' => fecha(1),
    'metodo_comprobacion' => 'Conocida por el centro'));
$conAut = crear('ext_Entregas', array('sesion_id' => $sesion, 'alumno_id' => $e['pau']->id,
    'autorizacion_id' => $pauAut->id, 'resultado' => 'confirmada'));
$conAut = leer('ext_Entregas', $conAut->id);
comprobar($conAut->receptor_id === $e['rosa']->id && $conAut->resultado === 'confirmada',
    'RD07: al indicar la autorización, el receptor se toma de ella');

$auditada = db()->getOne("SELECT COUNT(*) FROM ext_entregas_audit WHERE parent_id = '{$ok->id}'");
$ok->observaciones = 'Recoge en la puerta del patio';
$ok->resultado = 'escalada';
$ok->save();
comprobar((int) db()->getOne("SELECT COUNT(*) FROM ext_entregas_audit WHERE parent_id = '{$ok->id}' AND field_name = 'resultado'") === 1,
    'el cambio del resultado de una entrega queda en la auditoría');

terminar('P04-P05');
