<?php
/**
 * P01 Alta y vigencia (RF01, HU01-HU02, OCL01).
 * Solo la autorización activa y vigente se puede usar en la fecha de entrega.
 */
require __DIR__ . '/comun.php';
require_once 'custom/include/Extraescolares/Reglas.php';

echo "P01 Autorizaciones y vigencia\n";
limpiar();
$e = escenario();
$hoy = fecha(0);

$ana = leer('Contacts', $e['ana']->id);
comprobar($ana->relacion_c === 'madre', 'el contacto guarda la relación con el alumno (contacts_cstm.relacion_c)');

$aut = leer('ext_Autorizaciones', $e['autAna']->id);
comprobar($aut->name === 'Recogida: Ana PRUEBA López (García, Lucía)', "nombre visible «{$aut->name}»");

rechaza(function () use ($e) {
    crear('ext_Autorizaciones', array('alumno_id' => $e['lucia']->id, 'contact_id' => $e['ana']->id, 'tipo' => 'recogida',
        'valida_desde' => fecha(10), 'valida_hasta' => fecha(5), 'metodo_comprobacion' => 'DNI'));
}, 'OCL01: se rechaza una autorización con la fecha de fin anterior a la de inicio');
comprobar(
    !sqlDirecto("UPDATE ext_autorizaciones SET valida_hasta = '2000-01-01' WHERE id = '{$aut->id}'"),
    'OCL01: la restricción CHECK de la base de datos también lo impide'
);
rechaza(function () use ($e) {
    crear('ext_Autorizaciones', array('alumno_id' => $e['lucia']->id, 'contact_id' => $e['rosa']->id, 'tipo' => 'recogida',
        'valida_desde' => fecha(0), 'valida_hasta' => fecha(5)));
}, 'se rechaza una autorización sin método de comprobación de la identidad');

comprobar(Reglas::autorizacionVigente($e['lucia']->id, $e['ana']->id, $hoy) === $aut->id,
    'la autorización activa y vigente se encuentra en la fecha de entrega');
comprobar(Reglas::autorizacionVigente($e['lucia']->id, $e['joan']->id, $hoy) === false,
    'la autorización vencida no es válida');
comprobar(Reglas::autorizacionVigente($e['lucia']->id, $e['rosa']->id, $hoy) === false,
    'una persona sin autorización no es válida');

$aut->estado = 'revocada';
$aut->save();
comprobar(Reglas::autorizacionVigente($e['lucia']->id, $e['ana']->id, $hoy) === false,
    'la autorización revocada deja de ser válida');
$fila = db()->fetchOne("SELECT before_value_string, after_value_string FROM ext_autorizaciones_audit"
    . " WHERE parent_id = '{$aut->id}' AND field_name = 'estado'");
comprobar($fila && $fila['before_value_string'] === 'activa' && $fila['after_value_string'] === 'revocada',
    'la auditoría guarda el cambio de estado activa -> revocada');

terminar('P01');
