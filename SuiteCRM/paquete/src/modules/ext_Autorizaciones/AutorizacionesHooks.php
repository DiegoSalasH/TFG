<?php
/**
 * Logic hooks del módulo Autorizaciones (ext_Autorizaciones).
 *
 * before_save:
 *   - Alumno y persona autorizada obligatorios.
 *   - OCL01: la fecha de inicio de la vigencia no es posterior a la de fin
 *     (también lo garantiza la restricción CHECK chk_autorizacion_periodo).
 *   - Compone el nombre visible: «Tipo: persona (alumno)».
 * La vigencia no se guarda: se calcula con las fechas en el momento de la
 * entrega (Reglas::autorizacionVigente).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class AutorizacionesHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array(
            'alumno_id' => 'el alumno',
            'contact_id' => 'la persona autorizada',
            'valida_desde' => 'el inicio de la vigencia',
            'valida_hasta' => 'el fin de la vigencia',
            'metodo_comprobacion' => 'el método de comprobación de la identidad',
        ));
        if ($bean->valida_desde > $bean->valida_hasta) {
            Reglas::error('La fecha de fin de la autorización no puede ser anterior a la de inicio.');
        }
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'activa';
        }
        $bean->name = Reglas::etiqueta('ext_tipo_autorizacion_list', $bean->tipo) . ': '
            . Reglas::nombreContacto($bean->contact_id)
            . ' (' . Reglas::nombre('ext_alumnos', $bean->alumno_id) . ')';
    }
}
