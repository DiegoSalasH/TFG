<?php
/**
 * Logic hooks del módulo Entregas (ext_Entregas): control de custodia (RF04).
 *
 * before_save:
 *   - Sesión y alumno obligatorios; al crear, registra la hora y el monitor responsable.
 *   - RD07: si se indica la autorización aplicada, el alumno y el receptor de la
 *     entrega son los de esa autorización.
 *   - RD06: el alumno tiene una inscripción activa en el grupo de la sesión.
 *   - OCL02: una entrega solo queda confirmada si el receptor tiene una
 *     autorización activa y vigente en la fecha de la sesión. Si no, la entrega
 *     se guarda como bloqueada (nunca confirmada) y se anota el motivo.
 *   - OCL04: como máximo una entrega confirmada por alumno y sesión (también
 *     índice único uq_entrega_confirmada sobre la columna generada clave_confirmada).
 *   - Compone el nombre visible: «alumno – sesión».
 *
 * after_save:
 *   - Una entrega que pasa a bloqueada se escala: se abre una incidencia de
 *     tipo recogida y prioridad alta, que IncidenciasHooks marca como escalada,
 *     para que coordinación intervenga (CU04, extensión 3a; HU06).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class EntregasHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        Reglas::obligatorios($bean, array('sesion_id' => 'la sesión', 'alumno_id' => 'el alumno'));
        if (Reglas::vacio($bean->resultado)) {
            $bean->resultado = 'confirmada';
        }
        if (Reglas::vacio($bean->hora_entrega)) {
            $bean->hora_entrega = Reglas::ahora();
        }
        if (Reglas::vacio($bean->responsable_id)) {
            $bean->responsable_id = Reglas::usuarioActual();
        }

        // RD07: coherencia con la autorización aplicada
        if (!Reglas::vacio($bean->autorizacion_id)) {
            $aut = Reglas::fila('SELECT alumno_id, contact_id FROM ext_autorizaciones WHERE deleted = 0 AND id = '
                . Reglas::q($bean->autorizacion_id));
            if (!$aut) {
                Reglas::error('La autorización indicada no existe.');
            }
            if ($aut['alumno_id'] !== $bean->alumno_id) {
                Reglas::error('La autorización indicada es de otro alumno.');
            }
            if (Reglas::vacio($bean->receptor_id)) {
                $bean->receptor_id = $aut['contact_id'];
            } elseif ($aut['contact_id'] !== $bean->receptor_id) {
                Reglas::error('La autorización indicada es de otra persona, no de quien recoge al alumno.');
            }
        }

        // RD06
        $sesion = Reglas::comprobarInscrito($bean->alumno_id, $bean->sesion_id);

        // OCL02: solo se confirma con una autorización vigente
        if ($bean->resultado === 'confirmada') {
            $vigente = Reglas::autorizacionVigente($bean->alumno_id, $bean->receptor_id, $sesion['fecha']);
            if (Reglas::vacio($bean->receptor_id)) {
                $this->bloquear($bean, 'la persona que recoge no está registrada como autorizada');
            } elseif (!$vigente) {
                $this->bloquear($bean, 'la persona que recoge no tiene una autorización activa y vigente para este alumno');
            } else {
                $bean->autorizacion_id = $vigente;
            }
        }

        // OCL04
        if ($bean->resultado === 'confirmada') {
            $condicion = "resultado = 'confirmada' AND alumno_id = " . Reglas::q($bean->alumno_id)
                . ' AND sesion_id = ' . Reglas::q($bean->sesion_id);
            if (Reglas::existeOtro('ext_entregas', $condicion, $bean->id)) {
                Reglas::error('Este alumno ya tiene una entrega confirmada en esta sesión.');
            }
        }

        $bean->name = Reglas::nombre('ext_alumnos', $bean->alumno_id) . ' – '
            . Reglas::nombre('ext_sesiones', $bean->sesion_id);
    }

    public function despuesDeGuardar($bean, $event, $arguments)
    {
        $antes = isset($bean->fetched_row['resultado']) ? $bean->fetched_row['resultado'] : null;
        if ($bean->resultado !== 'bloqueada' || $antes === 'bloqueada') {
            return;
        }
        $incidencia = BeanFactory::newBean('ext_Incidencias');
        $incidencia->alumno_id = $bean->alumno_id;
        $incidencia->sesion_id = $bean->sesion_id;
        $incidencia->tipo = 'recogida';
        $incidencia->prioridad = 'alta';
        $incidencia->estado = 'abierta';
        $incidencia->fecha_hora = $bean->hora_entrega;
        $incidencia->descripcion = 'Entrega bloqueada. ' . trim((string) $bean->observaciones);
        $incidencia->assigned_user_id = $bean->assigned_user_id;
        $incidencia->save();
    }

    /** Guarda la entrega como bloqueada y anota el motivo en las observaciones. */
    private function bloquear($bean, $motivo)
    {
        $bean->resultado = 'bloqueada';
        $bean->autorizacion_id = null;
        $nota = 'Entrega bloqueada automáticamente: ' . $motivo . '.';
        $bean->observaciones = trim($nota . "\n" . (string) $bean->observaciones);
    }
}
