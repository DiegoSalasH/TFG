<?php
/**
 * Logic hooks del módulo Incidencias (ext_Incidencias).
 *
 * before_save:
 *   - RD08: la incidencia se refiere al menos a un alumno o a una sesión
 *     (también restricción CHECK chk_incidencia_contexto).
 *   - Descripción obligatoria; al crear, registra la fecha y hora si falta.
 *   - Escalado (RF05): una incidencia nueva de prioridad alta se abre como
 *     escalada, para que coordinación la vea entre las pendientes de atención.
 *   - OCL05: no se puede cerrar sin responsable ni sin ninguna actuación registrada.
 *   - Compone el nombre visible: «Tipo – alumno o sesión – dd/mm/aaaa».
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class IncidenciasHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        if (Reglas::vacio($bean->alumno_id) && Reglas::vacio($bean->sesion_id)) {
            Reglas::error('Indica el alumno, la sesión o ambos: toda incidencia tiene que poder situarse.');
        }
        Reglas::obligatorios($bean, array('descripcion' => 'la descripción de lo ocurrido'));
        foreach (array('alumno_id', 'sesion_id', 'responsable_id') as $campo) {
            if (Reglas::vacio($bean->$campo)) {
                $bean->$campo = null;
            }
        }
        if (Reglas::vacio($bean->fecha_hora)) {
            $bean->fecha_hora = Reglas::ahora();
        }
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'abierta';
        }
        if (Reglas::esNuevo($bean) && $bean->prioridad === 'alta' && $bean->estado === 'abierta') {
            $bean->estado = 'escalada';
        }

        if ($bean->estado === 'cerrada') {
            if (Reglas::vacio($bean->responsable_id)) {
                Reglas::error('Para cerrar la incidencia hay que asignar un responsable.');
            }
            $actuacion = Reglas::vacio($bean->id) ? false : Reglas::fila(
                'SELECT id FROM ext_actuaciones WHERE deleted = 0 AND incidencia_id = ' . Reglas::q($bean->id)
            );
            if (!$actuacion) {
                Reglas::error('Para cerrar la incidencia hay que registrar al menos una actuación.');
            }
        }

        $contexto = !Reglas::vacio($bean->alumno_id)
            ? Reglas::nombre('ext_alumnos', $bean->alumno_id)
            : Reglas::nombre('ext_sesiones', $bean->sesion_id);
        $bean->name = Reglas::etiqueta('ext_tipo_incidencia_list', $bean->tipo) . ' – ' . $contexto . ' – '
            . Reglas::fechaCorta($bean->fecha_hora);
    }
}
