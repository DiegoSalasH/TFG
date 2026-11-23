<?php
/**
 * Logic hooks del módulo Alumnos (ext_Alumnos).
 *
 * before_save:
 *   - Normaliza nombre, apellidos y código.
 *   - Compone el nombre completo («Apellidos, Nombre»), que es el campo name
 *     que SuiteCRM muestra en listas, búsquedas y relaciones.
 *   - Impide guardar un alumno con un código que ya usa otro alumno no borrado.
 *     No se usa un índice único porque el borrado lógico (deleted = 1) dejaría
 *     bloqueado el código (apartado 5.4.2 de la memoria).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class AlumnosHooks
{
    public function antesDeGuardar($bean, $event, $arguments)
    {
        $bean->nombre = self::limpiar($bean->nombre);
        $bean->apellidos = self::limpiar($bean->apellidos);
        $bean->codigo = strtoupper(str_replace(' ', '', (string) $bean->codigo));

        $partes = array_filter(array($bean->apellidos, $bean->nombre), 'strlen');
        $bean->name = implode(', ', $partes);

        if ($bean->codigo === '') {
            throw new InvalidArgumentException('El código del alumno es obligatorio.');
        }

        $db = DBManagerFactory::getInstance();
        $sql = 'SELECT id FROM ext_alumnos'
            . ' WHERE deleted = 0'
            . ' AND codigo = ' . $db->quoted($bean->codigo)
            . ' AND id <> ' . $db->quoted((string) $bean->id);
        if ($db->getOne($sql)) {
            throw new InvalidArgumentException(
                'Ya existe un alumno con el código ' . $bean->codigo . '.'
            );
        }
    }

    /** Quita espacios sobrantes; deja un solo espacio entre palabras. */
    private static function limpiar($texto)
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $texto));
    }
}
