<?php
/**
 * Prueba automática del módulo Alumnos (datos sintéticos).
 *
 * Comprueba el logic hook AlumnosHooks y la auditoría de campos:
 *   1. El nombre completo se compone como «Apellidos, Nombre» y el código se normaliza.
 *   2. No se puede guardar otro alumno activo con el mismo código.
 *   3. Un cambio de curso queda en ext_alumnos_audit con el valor anterior y el nuevo (D-09).
 *   4. Tras el borrado lógico, el código vuelve a estar disponible.
 * Al acabar borra físicamente los registros de prueba (código PRUEBA-*).
 *
 * Uso: sudo -u www-data php prueba_alumnos.php   (ver ejecutar_pruebas.sh)
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('sugarEntry', true);
chdir(getenv('SUITECRM_LEGACY') ?: '/var/www/suitecrm/public/legacy');
require_once 'include/entryPoint.php';

global $current_user;
$current_user = BeanFactory::getBean('Users', '1');
$db = DBManagerFactory::getInstance();
$fallos = 0;

function comprobar($condicion, $texto)
{
    global $fallos;
    echo ($condicion ? '  OK     ' : '  FALLO  ') . $texto . "\n";
    if (!$condicion) {
        $fallos++;
    }
}

function nuevoAlumno($codigo, $nombre, $apellidos, $curso)
{
    $a = BeanFactory::newBean('ext_Alumnos');
    $a->codigo = $codigo;
    $a->nombre = $nombre;
    $a->apellidos = $apellidos;
    $a->curso = $curso;
    $a->save();
    return $a;
}

/**
 * Lee el registro de la base de datos como hace la interfaz al editar: con
 * retrieve(), que rellena fetched_row (la auditoría compara con él), y sin
 * codificar en HTML los valores (encode = false).
 */
function leerAlumno($id)
{
    $a = BeanFactory::newBean('ext_Alumnos');
    $a->retrieve($id, false);
    return $a;
}

function limpiar($db)
{
    $ids = "SELECT id FROM ext_alumnos WHERE codigo LIKE 'PRUEBA-%'";
    $db->query("DELETE FROM ext_alumnos_audit WHERE parent_id IN (SELECT id FROM ($ids) t)");
    $db->query("DELETE FROM ext_alumnos WHERE codigo LIKE 'PRUEBA-%'");
}

echo "Prueba del módulo Alumnos\n";
limpiar($db);

// 1. Nombre completo y normalización
$a = nuevoAlumno(' prueba-001 ', '  Lucía ', 'García   Pérez', '1P');
$guardado = leerAlumno($a->id);
comprobar($guardado->name === 'García Pérez, Lucía', "nombre completo «{$guardado->name}»");
comprobar($guardado->codigo === 'PRUEBA-001', "código normalizado «{$guardado->codigo}»");

// 2. Código duplicado
$rechazado = false;
try {
    nuevoAlumno('PRUEBA-001', 'Pau', 'Serra', '2P');
} catch (InvalidArgumentException $e) {
    $rechazado = true;
}
comprobar($rechazado, 'se rechaza un segundo alumno activo con el código PRUEBA-001');

// 3. Auditoría de un cambio de curso
$guardado->curso = '2P';
$guardado->save();
$fila = $db->fetchOne(
    'SELECT before_value_string, after_value_string, created_by FROM ext_alumnos_audit'
    . ' WHERE parent_id = ' . $db->quoted($guardado->id) . " AND field_name = 'curso'"
);
comprobar(
    $fila && $fila['before_value_string'] === '1P' && $fila['after_value_string'] === '2P' && $fila['created_by'] === '1',
    'la auditoría guarda curso 1P -> 2P y el autor'
);

// 4. Borrado lógico libera el código
$guardado->mark_deleted($guardado->id);
$reutilizado = true;
try {
    nuevoAlumno('PRUEBA-001', 'Pau', 'Serra', '2P');
} catch (InvalidArgumentException $e) {
    $reutilizado = false;
}
comprobar($reutilizado, 'tras el borrado lógico el código se puede reutilizar');

limpiar($db);
echo $fallos === 0 ? "Todo correcto\n" : "{$fallos} comprobación(es) fallida(s)\n";
exit($fallos === 0 ? 0 : 1);
