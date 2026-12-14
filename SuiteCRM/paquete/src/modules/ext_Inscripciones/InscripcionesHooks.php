<?php
/**
 * Logic hooks del módulo Inscripciones (ext_Inscripciones).
 *
 * La inscripción vincula un alumno con un grupo, no con la actividad (D-08).
 *
 * before_save:
 *   - Alumno, grupo y fecha de alta obligatorios.
 *   - RD03: la fecha de baja, si existe, no es anterior a la de alta
 *     (también restricción CHECK chk_inscripcion_periodo).
 *   - RD04: un alumno tiene como máximo una inscripción activa en cada grupo
 *     (también índice único uq_inscripcion_activa).
 *   - Compone el nombre visible: «alumno – grupo».
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class InscripcionesHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array(
            'alumno_id' => 'el alumno',
            'grupo_id' => 'el grupo',
            'fecha_alta' => 'la fecha de alta',
        ));
        if (Reglas::vacio($bean->fecha_baja)) {
            $bean->fecha_baja = null;
        } elseif ($bean->fecha_baja < $bean->fecha_alta) {
            Reglas::error('La fecha de baja no puede ser anterior a la fecha de alta.');
        }
        if (Reglas::vacio($bean->estado)) {
            $bean->estado = 'activa';
        }
        if ($bean->estado === 'activa') {
            $condicion = "estado = 'activa' AND alumno_id = " . Reglas::q($bean->alumno_id)
                . ' AND grupo_id = ' . Reglas::q($bean->grupo_id);
            if (Reglas::existeOtro('ext_inscripciones', $condicion, $bean->id)) {
                Reglas::error('El alumno ya tiene una inscripción activa en este grupo.');
            }
        }
        $bean->name = Reglas::nombre('ext_alumnos', $bean->alumno_id) . ' – '
            . Reglas::nombre('ext_grupos', $bean->grupo_id);
    }
}
