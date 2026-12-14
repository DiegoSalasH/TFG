<?php
/**
 * Logic hooks del módulo Sesiones (ext_Sesiones).
 *
 * before_save:
 *   - Grupo, fecha y horas obligatorios.
 *   - OCL07: la hora de inicio es anterior a la de fin (también restricción
 *     CHECK chk_sesion_intervalo).
 *   - Compone el nombre visible: «grupo – dd/mm/aaaa hh:mm».
 * La lista de la sesión son las inscripciones activas de su grupo
 * (subpanel Inscripciones del grupo; RD06 lo exige al registrar asistencia).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class SesionesHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array(
            'grupo_id' => 'el grupo',
            'fecha' => 'la fecha',
            'hora_inicio' => 'la hora de inicio',
            'hora_fin' => 'la hora de fin',
        ));
        $bean->hora_inicio = Reglas::hora($bean->hora_inicio);
        $bean->hora_fin = Reglas::hora($bean->hora_fin);
        if ($bean->hora_inicio >= $bean->hora_fin) {
            Reglas::error('La hora de inicio de la sesión debe ser anterior a la hora de fin.');
        }
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'programada';
        }
        $bean->name = Reglas::nombre('ext_grupos', $bean->grupo_id) . ' – '
            . Reglas::fechaCorta($bean->fecha) . ' ' . substr($bean->hora_inicio, 0, 5);
    }
}
