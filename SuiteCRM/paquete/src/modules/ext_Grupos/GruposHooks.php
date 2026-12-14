<?php
/**
 * Logic hooks del módulo Grupos (ext_Grupos).
 *
 * before_save:
 *   - Actividad obligatoria.
 *   - RD02: las plazas son un número mayor que cero (también lo garantiza la
 *     restricción CHECK chk_grupo_plazas).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class GruposHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array('name' => 'el nombre del grupo', 'actividad_id' => 'la actividad'));
        if (!is_numeric($bean->plazas) || (int) $bean->plazas <= 0) {
            Reglas::error('El número de plazas del grupo debe ser mayor que cero.');
        }
        $bean->plazas = (int) $bean->plazas;
    }
}
