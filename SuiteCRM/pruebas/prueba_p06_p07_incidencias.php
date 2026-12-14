<?php
/**
 * P06 Incidencia (RF05, HU07-HU08, OCL05, RD08) y
 * P07 Comunicación (RF06, HU09, OCL08).
 */
require __DIR__ . '/comun.php';

echo "P06-P07 Incidencias, actuaciones y comunicaciones\n";
limpiar();
$e = escenario();
$sesion = $e['sesion']->id;

// P06
rechaza(function () {
    crear('ext_Incidencias', array('tipo' => 'conducta', 'prioridad' => 'media', 'descripcion' => 'Sin contexto'));
}, 'RD08: se rechaza una incidencia sin alumno ni sesión');
$media = crear('ext_Incidencias', array('alumno_id' => $e['lucia']->id, 'sesion_id' => $sesion, 'tipo' => 'salud',
    'prioridad' => 'media', 'descripcion' => 'Se golpea la rodilla en el patio; se aplica frío.'));
comprobar(leer('ext_Incidencias', $media->id)->estado === 'abierta', 'una incidencia de prioridad media se abre como abierta');
comprobar(!sqlDirecto("UPDATE ext_incidencias SET alumno_id = NULL, sesion_id = NULL WHERE id = '{$media->id}'"),
    'RD08: la restricción CHECK de la base de datos también lo impide');
$alta = crear('ext_Incidencias', array('sesion_id' => $sesion, 'tipo' => 'accidente', 'prioridad' => 'alta',
    'descripcion' => 'Corte de luz en el aula durante la sesión.'));
comprobar(leer('ext_Incidencias', $alta->id)->estado === 'escalada', 'una incidencia de prioridad alta se escala al crearla');

$inc = leer('ext_Incidencias', $media->id);
$inc->estado = 'cerrada';
rechaza(function () use ($inc) {
    $inc->save();
}, 'OCL05: no se cierra una incidencia sin responsable');
$inc = leer('ext_Incidencias', $media->id);
$inc->estado = 'cerrada';
$inc->responsable_id = '1';
rechaza(function () use ($inc) {
    $inc->save();
}, 'OCL05: no se cierra una incidencia sin ninguna actuación');
$actuacion = crear('ext_Actuaciones', array('incidencia_id' => $media->id,
    'descripcion' => 'Se llama a la familia y se deja constancia en el parte.'));
$actuacion = leer('ext_Actuaciones', $actuacion->id);
comprobar($actuacion->autor_id === '1' && !empty($actuacion->fecha_hora), 'la actuación guarda su autor y su momento');
$inc = leer('ext_Incidencias', $media->id);
$inc->estado = 'cerrada';
$inc->responsable_id = '1';
$inc->save();
comprobar(leer('ext_Incidencias', $media->id)->estado === 'cerrada', 'OCL05: con responsable y actuación la incidencia se cierra');
comprobar((int) db()->getOne("SELECT COUNT(*) FROM ext_incidencias_audit WHERE parent_id = '{$media->id}' AND field_name = 'estado'") === 1,
    'el cierre queda en la auditoría');

// P07
$preparada = crear('ext_Comunicaciones', array('incidencia_id' => $media->id, 'canal' => 'telefono'));
comprobar(leer('ext_Comunicaciones', $preparada->id)->estado === 'preparada',
    'una comunicación se puede preparar sin destinatario');
rechaza(function () use ($media) {
    crear('ext_Comunicaciones', array('incidencia_id' => $media->id, 'canal' => 'telefono', 'estado' => 'enviada'));
}, 'OCL08: no se envía una comunicación sin destinatario');
rechaza(function () use ($media, $e) {
    crear('ext_Comunicaciones', array('incidencia_id' => $media->id, 'canal' => 'email', 'estado' => 'enviada',
        'destinatario_id' => $e['rosa']->id));
}, 'P07: no se envía a una persona sin autorización sobre la alumna');
rechaza(function () use ($media, $e) {
    crear('ext_Comunicaciones', array('incidencia_id' => $media->id, 'canal' => 'email', 'estado' => 'enviada',
        'destinatario_id' => $e['joan']->id));
}, 'P07: no se envía a una persona con la autorización vencida');
rechaza(function () use ($alta, $e) {
    crear('ext_Comunicaciones', array('incidencia_id' => $alta->id, 'canal' => 'email', 'estado' => 'enviada',
        'destinatario_id' => $e['ana']->id));
}, 'P07: no se envía si la incidencia no indica alumno');
$enviada = crear('ext_Comunicaciones', array('incidencia_id' => $media->id, 'canal' => 'telefono', 'estado' => 'enviada',
    'destinatario_id' => $e['ana']->id));
$enviada = leer('ext_Comunicaciones', $enviada->id);
comprobar(!empty($enviada->enviada_en) && $enviada->enviada_por === '1',
    'P07: la comunicación al destinatario autorizado registra el envío y quién envía');
comprobar($enviada->name === 'Teléfono: Ana PRUEBA López', "nombre visible «{$enviada->name}»");
$enviada->estado = 'con_acuse';
$enviada->save();
comprobar(!empty(leer('ext_Comunicaciones', $enviada->id)->acuse_en), 'P07: el acuse queda registrado con su momento');

terminar('P06-P07');
