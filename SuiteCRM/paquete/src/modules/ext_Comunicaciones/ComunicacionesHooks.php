<?php
/**
 * Logic hooks del módulo Comunicaciones (ext_Comunicaciones).
 *
 * before_save:
 *   - Incidencia obligatoria.
 *   - OCL08: una comunicación enviada (o con acuse) tiene destinatario e incidencia.
 *   - RF06: solo se envía a una persona con una autorización activa y vigente
 *     del alumno al que se refiere la incidencia (prueba P07). Si la incidencia
 *     solo indica la sesión, no hay alumno con el que comprobarlo y no se envía.
 *   - Registra el momento del envío y quién envía al pasar a enviada, y el
 *     momento del acuse al pasar a «con acuse».
 *   - Compone el nombre visible: «Canal: destinatario».
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class ComunicacionesHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array('incidencia_id' => 'la incidencia'));
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'preparada';
        }
        if (Reglas::vacio($bean->destinatario_id)) {
            $bean->destinatario_id = null;
        }

        if (in_array($bean->estado, array('enviada', 'con_acuse'), true)) {
            if (Reglas::vacio($bean->destinatario_id)) {
                Reglas::error('Una comunicación enviada necesita un destinatario.');
            }
            $incidencia = Reglas::fila('SELECT alumno_id FROM ext_incidencias WHERE deleted = 0 AND id = '
                . Reglas::q($bean->incidencia_id));
            if (!$incidencia) {
                Reglas::error('La incidencia indicada no existe.');
            }
            if (Reglas::vacio($incidencia['alumno_id'])) {
                Reglas::error('La incidencia no indica ningún alumno: no se puede comprobar que el destinatario esté autorizado.');
            }
            if (!Reglas::autorizacionVigente($incidencia['alumno_id'], $bean->destinatario_id, Reglas::hoy())) {
                Reglas::error('El destinatario no tiene una autorización activa y vigente sobre el alumno de la incidencia.');
            }
            if (Reglas::vacio($bean->enviada_en)) {
                $bean->enviada_en = Reglas::ahora();
            }
            if (Reglas::vacio($bean->enviada_por)) {
                $bean->enviada_por = Reglas::usuarioActual();
            }
        }
        if ($bean->estado === 'con_acuse' && Reglas::vacio($bean->acuse_en)) {
            $bean->acuse_en = Reglas::ahora();
        }

        $destinatario = Reglas::nombreContacto($bean->destinatario_id);
        $bean->name = Reglas::etiqueta('ext_canal_list', $bean->canal) . ': '
            . ($destinatario !== '' ? $destinatario : 'sin destinatario');
    }
}
