<?php
/**
 * Funciones comunes de las pruebas automáticas (prueba_*.php).
 *
 * Arranca SuiteCRM como el usuario administrador, ofrece comprobar() y
 * rechaza() para anotar resultados, crea registros de prueba y los borra
 * físicamente al terminar. Todos los datos son sintéticos y llevan la marca
 * PRUEBA (código, nombre o apellidos) para poder limpiarlos aunque una
 * ejecución anterior se interrumpiera.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('sugarEntry', true);
chdir(getenv('SUITECRM_LEGACY') ?: '/var/www/suitecrm/public/legacy');
require_once 'include/entryPoint.php';

global $current_user;
$current_user = BeanFactory::getBean('Users', '1');
$GLOBALS['fallos'] = 0;

function comprobar($condicion, $texto)
{
    echo ($condicion ? '  OK     ' : '  FALLO  ') . $texto . "\n";
    if (!$condicion) {
        $GLOBALS['fallos']++;
    }
}

/** Ejecuta $accion y comprueba que lanza una excepción de regla; devuelve el mensaje. */
function rechaza(callable $accion, $texto)
{
    $mensaje = null;
    try {
        $accion();
    } catch (InvalidArgumentException $e) {
        $mensaje = $e->getMessage();
    }
    comprobar($mensaje !== null, $texto . ($mensaje ? " («{$mensaje}»)" : ' (no se rechazó)'));
    return $mensaje;
}

/** Crea y guarda un registro del módulo con los campos indicados. */
function crear($modulo, array $campos)
{
    $bean = BeanFactory::newBean($modulo);
    foreach ($campos as $campo => $valor) {
        $bean->$campo = $valor;
    }
    $bean->save();
    return $bean;
}

/** Lee el registro como la interfaz al editar (fetched_row relleno, sin codificar HTML). */
function leer($modulo, $id)
{
    $bean = BeanFactory::newBean($modulo);
    $bean->retrieve($id, false);
    return $bean;
}

function db()
{
    return DBManagerFactory::getInstance();
}

/** Ejecuta SQL directamente (sin hooks) y devuelve true si la base de datos lo acepta. */
function sqlDirecto($sql)
{
    return (bool) db()->query($sql, false);
}

function fecha($dias)
{
    return date('Y-m-d', strtotime(($dias >= 0 ? '+' : '') . $dias . ' days'));
}

function uuid()
{
    return create_guid();
}

/** Borra físicamente todos los datos de prueba (marca PRUEBA) y sus tablas de auditoría. */
function limpiar()
{
    $db = db();
    $alumnos = "SELECT id FROM ext_alumnos WHERE codigo LIKE 'PRUEBA-%'";
    $actividades = "SELECT id FROM ext_actividades WHERE name LIKE 'PRUEBA%'";
    $grupos = "SELECT id FROM ext_grupos WHERE actividad_id IN (SELECT id FROM ({$actividades}) a)";
    $sesiones = "SELECT id FROM ext_sesiones WHERE grupo_id IN (SELECT id FROM ({$grupos}) g)";
    $contactos = "SELECT id FROM contacts WHERE last_name LIKE 'PRUEBA%'";
    $incidencias = "SELECT id FROM ext_incidencias WHERE alumno_id IN (SELECT id FROM ({$alumnos}) a)"
        . " OR sesion_id IN (SELECT id FROM ({$sesiones}) s)";
    $borrar = array(
        'ext_actuaciones' => "incidencia_id IN (SELECT id FROM ({$incidencias}) i)",
        'ext_comunicaciones' => "incidencia_id IN (SELECT id FROM ({$incidencias}) i)",
        'ext_incidencias' => "id IN (SELECT id FROM ({$incidencias}) i)",
        'ext_entregas' => "alumno_id IN (SELECT id FROM ({$alumnos}) a)",
        'ext_asistencias' => "alumno_id IN (SELECT id FROM ({$alumnos}) a)",
        'ext_inscripciones' => "alumno_id IN (SELECT id FROM ({$alumnos}) a)",
        'ext_autorizaciones' => "alumno_id IN (SELECT id FROM ({$alumnos}) a)",
        'ext_sesiones' => "id IN (SELECT id FROM ({$sesiones}) s)",
        'ext_grupos_users' => "grupo_id IN (SELECT id FROM ({$grupos}) g)",
        'ext_grupos' => "id IN (SELECT id FROM ({$grupos}) g)",
        'ext_actividades' => "name LIKE 'PRUEBA%'",
        'ext_alumnos' => "codigo LIKE 'PRUEBA-%'",
        'contacts_cstm' => "id_c IN (SELECT id FROM ({$contactos}) c)",
        'contacts' => "last_name LIKE 'PRUEBA%'",
    );
    foreach ($borrar as $tabla => $condicion) {
        $auditoria = $tabla . '_audit';
        if ($db->tableExists($auditoria)) {
            $db->query("DELETE FROM {$auditoria} WHERE parent_id IN (SELECT id FROM (SELECT id FROM {$tabla} WHERE {$condicion}) t)");
        }
        $db->query("DELETE FROM {$tabla} WHERE {$condicion}");
    }
}

/**
 * Escenario base: actividad con dos grupos, una sesión hoy en el grupo A,
 * dos alumnos inscritos en A (Lucía y Pau), una alumna del grupo B (Marta)
 * y tres personas: Ana (autorizada vigente de Lucía), Joan (autorización
 * vencida de Lucía) y Rosa (sin autorización).
 */
function escenario()
{
    $e = array();
    $e['actividad'] = crear('ext_Actividades', array('name' => 'PRUEBA Robótica', 'curso_escolar' => '2026-2027'));
    $e['grupoA'] = crear('ext_Grupos', array('name' => 'PRUEBA Robótica A', 'actividad_id' => $e['actividad']->id, 'plazas' => 12));
    $e['grupoB'] = crear('ext_Grupos', array('name' => 'PRUEBA Robótica B', 'actividad_id' => $e['actividad']->id, 'plazas' => 12));
    $e['lucia'] = crear('ext_Alumnos', array('codigo' => 'PRUEBA-101', 'nombre' => 'Lucía', 'apellidos' => 'García', 'curso' => '3P'));
    $e['pau'] = crear('ext_Alumnos', array('codigo' => 'PRUEBA-102', 'nombre' => 'Pau', 'apellidos' => 'Serra', 'curso' => '3P'));
    $e['marta'] = crear('ext_Alumnos', array('codigo' => 'PRUEBA-103', 'nombre' => 'Marta', 'apellidos' => 'Puig', 'curso' => '4P'));
    foreach (array(array('lucia', 'grupoA'), array('pau', 'grupoA'), array('marta', 'grupoB')) as $par) {
        crear('ext_Inscripciones', array('alumno_id' => $e[$par[0]]->id, 'grupo_id' => $e[$par[1]]->id,
            'fecha_alta' => fecha(-60), 'estado' => 'activa'));
    }
    $e['sesion'] = crear('ext_Sesiones', array('grupo_id' => $e['grupoA']->id, 'fecha' => fecha(0),
        'hora_inicio' => '16:30', 'hora_fin' => '17:30', 'estado' => 'publicada'));
    $e['ana'] = crear('Contacts', array('first_name' => 'Ana', 'last_name' => 'PRUEBA López', 'relacion_c' => 'madre'));
    $e['joan'] = crear('Contacts', array('first_name' => 'Joan', 'last_name' => 'PRUEBA García', 'relacion_c' => 'padre'));
    $e['rosa'] = crear('Contacts', array('first_name' => 'Rosa', 'last_name' => 'PRUEBA Vidal', 'relacion_c' => 'otra'));
    $e['autAna'] = crear('ext_Autorizaciones', array('alumno_id' => $e['lucia']->id, 'contact_id' => $e['ana']->id,
        'tipo' => 'recogida', 'estado' => 'activa', 'valida_desde' => fecha(-90), 'valida_hasta' => fecha(180),
        'metodo_comprobacion' => 'DNI mostrado en secretaría'));
    $e['autJoan'] = crear('ext_Autorizaciones', array('alumno_id' => $e['lucia']->id, 'contact_id' => $e['joan']->id,
        'tipo' => 'recogida', 'estado' => 'activa', 'valida_desde' => fecha(-400), 'valida_hasta' => fecha(-30),
        'metodo_comprobacion' => 'DNI mostrado en secretaría'));
    return $e;
}

function terminar($nombre)
{
    limpiar();
    $fallos = $GLOBALS['fallos'];
    echo $fallos === 0 ? "{$nombre}: todo correcto\n" : "{$nombre}: {$fallos} comprobación(es) fallida(s)\n";
    exit($fallos === 0 ? 0 : 1);
}
