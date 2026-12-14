<?php
/**
 * Logic hooks del módulo Actuaciones (ext_Actuaciones).
 *
 * before_save:
 *   - Incidencia y descripción obligatorias.
 *   - Al crear, registra la fecha y hora y el autor si faltan.
 *   - Compone el nombre visible con el principio de la descripción.
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class ActuacionesHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array(
            'incidencia_id' => 'la incidencia',
            'descripcion' => 'la actuación realizada',
        ));
        if (Reglas::vacio($bean->fecha_hora)) {
            $bean->fecha_hora = Reglas::ahora();
        }
        if (Reglas::vacio($bean->autor_id)) {
            $bean->autor_id = Reglas::usuarioActual();
        }
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bean->descripcion));
        $bean->name = mb_strlen($texto) > 60 ? mb_substr($texto, 0, 57) . '...' : $texto;
    }
}
