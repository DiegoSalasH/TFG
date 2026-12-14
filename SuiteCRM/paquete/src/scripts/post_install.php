<?php
/**
 * Restricciones físicas que SuiteCRM no crea a partir de los vardefs
 * (apartado 5.4.3 de la memoria, Tabla «Implementación física de las
 * restricciones de integridad»):
 *   - restricciones CHECK de las reglas sobre una sola fila
 *     (OCL01, OCL07, RD02, RD03, RD08);
 *   - columnas generadas persistentes con índice único para las reglas de
 *     unicidad compatibles con el borrado lógico (OCL03, OCL04, RD04, RD05).
 *     Las claves son CHAR(36): MariaDB no admite CHAR en una columna generada
 *     (el resultado dependería de PAD_CHAR_TO_FULL_LENGTH), así que se usa RTRIM.
 *
 * El Module Loader ejecuta post_install() al terminar la instalación, y
 * herramientas/instalar_paquete.php la vuelve a llamar después de reparar la
 * base de datos. Cada sentencia se puede repetir sin efectos (IF EXISTS / IF NOT EXISTS).
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function extraescolares_restricciones()
{
    $checks = array(
        // tabla, nombre, condición
        array('ext_autorizaciones', 'chk_autorizacion_periodo', 'valida_desde <= valida_hasta'),           // OCL01
        array('ext_sesiones', 'chk_sesion_intervalo', 'hora_inicio < hora_fin'),                          // OCL07
        array('ext_grupos', 'chk_grupo_plazas', 'plazas > 0'),                                            // RD02
        array('ext_inscripciones', 'chk_inscripcion_periodo', 'fecha_baja IS NULL OR fecha_alta <= fecha_baja'), // RD03
        array('ext_incidencias', 'chk_incidencia_contexto',
            "COALESCE(alumno_id, '') <> '' OR COALESCE(sesion_id, '') <> ''"),                            // RD08
    );
    $unicos = array(
        // tabla, columna generada, expresión, índice único
        array('ext_asistencias', 'clave_activa',
            'IF(deleted = 0, CONCAT(RTRIM(alumno_id), RTRIM(sesion_id)), NULL)', 'uq_asistencia_alumno_sesion'),        // OCL03
        array('ext_entregas', 'clave_confirmada',
            "IF(deleted = 0 AND resultado = 'confirmada', CONCAT(RTRIM(alumno_id), RTRIM(sesion_id)), NULL)",
            'uq_entrega_confirmada'),                                                                      // OCL04
        array('ext_inscripciones', 'clave_activa',
            "IF(deleted = 0 AND estado = 'activa', CONCAT(RTRIM(alumno_id), RTRIM(grupo_id)), NULL)",
            'uq_inscripcion_activa'),                                                                      // RD04
        array('ext_grupos_users', 'clave_activa',
            'IF(deleted = 0, CONCAT(RTRIM(grupo_id), RTRIM(user_id)), NULL)', 'uq_grupo_monitor'),                      // RD05
    );

    $sql = array();
    foreach ($checks as $c) {
        list($tabla, $nombre, $condicion) = $c;
        $sql[] = "ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS {$nombre}";
        $sql[] = "ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} CHECK ({$condicion})";
    }
    foreach ($unicos as $u) {
        list($tabla, $columna, $expresion, $indice) = $u;
        $sql[] = "ALTER TABLE {$tabla} ADD COLUMN IF NOT EXISTS {$columna} CHAR(72)"
            . " AS ({$expresion}) PERSISTENT";
        $sql[] = "ALTER TABLE {$tabla} ADD UNIQUE INDEX IF NOT EXISTS {$indice} ({$columna})";
    }
    return $sql;
}

function post_install()
{
    $db = DBManagerFactory::getInstance();
    $errores = 0;
    foreach (extraescolares_restricciones() as $sentencia) {
        if (!$db->query($sentencia, false)) {
            $errores++;
            $GLOBALS['log']->fatal('Gestión de Extraescolares: no se pudo aplicar ' . $sentencia . ': '
                . $db->lastDbError());
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, "ERROR: {$sentencia}\n  " . $db->lastDbError() . "\n");
            }
        }
    }
    if (PHP_SAPI === 'cli') {
        echo $errores === 0 ? "Restricciones aplicadas\n" : "Restricciones con {$errores} error(es)\n";
    }

    // Roles y grupos de seguridad (RF07, OCL06)
    require_once 'custom/include/Extraescolares/Seguridad.php';
    $roles = Roles::instalar();
    Seguridad::sincronizarTodo();
    if (PHP_SAPI === 'cli') {
        echo 'Roles: ' . implode(', ', array_keys($roles)) . "\n";
    }
    return $errores === 0;
}
