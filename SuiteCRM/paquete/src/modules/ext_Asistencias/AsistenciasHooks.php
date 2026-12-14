<?php
/**
 * Logic hooks del módulo Asistencias (ext_Asistencias).
 *
 * before_save:
 *   - Sesión y alumno obligatorios.
 *   - RD06: el alumno tiene una inscripción activa en el grupo de la sesión.
 *   - OCL03: un único registro por alumno y sesión (también índice único
 *     uq_asistencia_alumno_sesion sobre la columna generada clave_activa).
 *   - El motivo es obligatorio en los retrasos y en las ausencias justificadas.
 *   - Una corrección (cambio de estado de un registro ya guardado) exige un
 *     motivo nuevo. El registro se modifica y la auditoría guarda el valor
 *     anterior, el nuevo, el autor y la fecha (D-09).
 *   - Al crear, registra la hora y el usuario que registra.
 *   - Compone el nombre visible: «alumno – sesión».
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class AsistenciasHooks
{
    private static $conMotivo = array('retraso', 'ausencia_justificada');

    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array('sesion_id' => 'la sesión', 'alumno_id' => 'el alumno'));
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'presente';
        }
        Reglas::comprobarInscrito($bean->alumno_id, $bean->sesion_id);

        $condicion = 'alumno_id = ' . Reglas::q($bean->alumno_id) . ' AND sesion_id = ' . Reglas::q($bean->sesion_id);
        if (Reglas::existeOtro('ext_asistencias', $condicion, $bean->id)) {
            Reglas::error('Ya existe un registro de asistencia de este alumno en esta sesión: corrígelo en lugar de crear otro.');
        }

        $bean->motivo = trim((string) $bean->motivo);
        if (in_array($bean->estado, self::$conMotivo, true) && $bean->motivo === '') {
            Reglas::error('Indica el motivo del retraso o de la ausencia justificada.');
        }
        if (Reglas::haCambiado($bean, 'estado') && !Reglas::haCambiado($bean, 'motivo')) {
            Reglas::error('Para corregir el estado de la asistencia indica el motivo de la corrección.');
        }

        if (Reglas::vacio($bean->hora_registro)) {
            $bean->hora_registro = Reglas::ahora();
        }
        if (Reglas::vacio($bean->registrada_por)) {
            $bean->registrada_por = Reglas::usuarioActual();
        }
        $bean->name = Reglas::nombre('ext_alumnos', $bean->alumno_id) . ' – '
            . Reglas::nombre('ext_sesiones', $bean->sesion_id);
    }
}
