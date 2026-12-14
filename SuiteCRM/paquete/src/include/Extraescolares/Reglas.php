<?php
/**
 * Funciones comunes de las reglas de negocio del paquete «Gestión de Extraescolares».
 *
 * Los logic hooks de cada módulo (modules/ext_<Módulo>/<Módulo>Hooks.php) usan estas
 * funciones para las comprobaciones que implican varias tablas (Tabla
 * «Implementación física de las restricciones de integridad» de la memoria).
 * Cuando una regla no se cumple se lanza ReglaIncumplida: el registro no se
 * guarda y el mensaje explica el motivo.
 *
 * Se instala en custom/include/Extraescolares/.
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ReglaIncumplida extends InvalidArgumentException
{
}

class Reglas
{
    public static function db()
    {
        return DBManagerFactory::getInstance();
    }

    /** Lanza ReglaIncumplida con el mensaje indicado. */
    public static function error($mensaje)
    {
        throw new ReglaIncumplida($mensaje);
    }

    public static function vacio($valor)
    {
        return $valor === null || trim((string) $valor) === '';
    }

    /** Comprueba que los campos indicados no están vacíos (campo => etiqueta). */
    public static function obligatorios($bean, array $campos)
    {
        foreach ($campos as $campo => $etiqueta) {
            if (self::vacio($bean->$campo)) {
                self::error("Falta indicar: {$etiqueta}.");
            }
        }
    }

    /** Momento actual en formato de base de datos (UTC). */
    public static function ahora()
    {
        return TimeDate::getInstance()->nowDb();
    }

    /** Fecha actual en formato de base de datos (Y-m-d). */
    public static function hoy()
    {
        return TimeDate::getInstance()->nowDbDate();
    }

    public static function usuarioActual()
    {
        global $current_user;
        return isset($current_user->id) ? $current_user->id : '';
    }

    /** Hora en formato H:i:s, para comparar horas escritas como H:i o H:i:s. */
    public static function hora($valor)
    {
        $valor = trim((string) $valor);
        return strlen($valor) === 5 ? $valor . ':00' : $valor;
    }

    /** true si el registro ya existía y el campo ha cambiado en este guardado. */
    public static function haCambiado($bean, $campo)
    {
        if (empty($bean->fetched_row) || !array_key_exists($campo, $bean->fetched_row)) {
            return false;
        }
        return (string) $bean->fetched_row[$campo] !== (string) $bean->$campo;
    }

    public static function esNuevo($bean)
    {
        return empty($bean->fetched_row) || !empty($bean->new_with_id);
    }

    /** Primera fila de una consulta, o false. */
    public static function fila($sql)
    {
        return self::db()->fetchOne($sql);
    }

    public static function q($valor)
    {
        return self::db()->quoted((string) $valor);
    }

    /** Nombre visible de un registro de una tabla con columna name. */
    public static function nombre($tabla, $id)
    {
        if (self::vacio($id)) {
            return '';
        }
        $fila = self::fila("SELECT name FROM {$tabla} WHERE id = " . self::q($id));
        return $fila ? $fila['name'] : '';
    }

    /** Nombre completo de un contacto (persona autorizada). */
    public static function nombreContacto($id)
    {
        if (self::vacio($id)) {
            return '';
        }
        $fila = self::fila('SELECT first_name, last_name FROM contacts WHERE id = ' . self::q($id));
        return $fila ? trim($fila['first_name'] . ' ' . $fila['last_name']) : '';
    }

    /** Etiqueta de un valor de una lista desplegable. */
    public static function etiqueta($lista, $valor)
    {
        global $app_list_strings;
        return isset($app_list_strings[$lista][$valor]) ? $app_list_strings[$lista][$valor] : (string) $valor;
    }

    /** Fecha Y-m-d como d/m/Y para los nombres visibles. */
    public static function fechaCorta($fecha)
    {
        $partes = explode('-', substr((string) $fecha, 0, 10));
        return count($partes) === 3 ? "{$partes[2]}/{$partes[1]}/{$partes[0]}" : (string) $fecha;
    }

    /** Grupo y fecha de una sesión no borrada, o false. */
    public static function sesion($sesionId)
    {
        return self::fila('SELECT id, grupo_id, fecha FROM ext_sesiones WHERE deleted = 0 AND id = ' . self::q($sesionId));
    }

    /**
     * RD06: el alumno tiene una inscripción activa en el grupo de la sesión,
     * vigente en la fecha de la sesión.
     */
    public static function comprobarInscrito($alumnoId, $sesionId)
    {
        $sesion = self::sesion($sesionId);
        if (!$sesion) {
            self::error('La sesión indicada no existe.');
        }
        $fecha = self::q($sesion['fecha']);
        $sql = 'SELECT id FROM ext_inscripciones WHERE deleted = 0 AND estado = \'activa\''
            . ' AND alumno_id = ' . self::q($alumnoId) . ' AND grupo_id = ' . self::q($sesion['grupo_id'])
            . " AND fecha_alta <= {$fecha} AND (fecha_baja IS NULL OR fecha_baja >= {$fecha})";
        if (!self::fila($sql)) {
            self::error('El alumno no tiene una inscripción activa en el grupo de esta sesión.');
        }
        return $sesion;
    }

    /**
     * OCL02: autorización activa y vigente en la fecha indicada de la persona
     * para el alumno. Devuelve su id o false.
     */
    public static function autorizacionVigente($alumnoId, $contactId, $fecha)
    {
        if (self::vacio($alumnoId) || self::vacio($contactId)) {
            return false;
        }
        $fecha = self::q($fecha);
        $fila = self::fila(
            'SELECT id FROM ext_autorizaciones WHERE deleted = 0 AND estado = \'activa\''
            . ' AND alumno_id = ' . self::q($alumnoId) . ' AND contact_id = ' . self::q($contactId)
            . " AND valida_desde <= {$fecha} AND valida_hasta >= {$fecha}"
            . ' ORDER BY valida_hasta DESC'
        );
        return $fila ? $fila['id'] : false;
    }

    /** true si existe otro registro no borrado de la tabla que cumple la condición. */
    public static function existeOtro($tabla, $condicion, $id)
    {
        $sql = "SELECT id FROM {$tabla} WHERE deleted = 0 AND {$condicion}";
        if (!self::vacio($id)) {
            $sql .= ' AND id <> ' . self::q($id);
        }
        return (bool) self::fila($sql);
    }
}
