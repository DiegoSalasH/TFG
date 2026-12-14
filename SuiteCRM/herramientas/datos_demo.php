<?php
/**
 * Carga datos ficticios de demostración para probar el prototipo en el navegador.
 *
 * Crea dos actividades con un grupo cada una, seis alumnos (códigos DEMO-001 a
 * DEMO-006) inscritos en ellas, cuatro personas autorizadas con sus
 * autorizaciones y una sesión de cada grupo para hoy. Todos los registros
 * llevan la marca DEMO; si se vuelve a ejecutar, primero borra los anteriores.
 * Los datos son inventados: nunca se usan datos reales (RNF02).
 *
 * Uso (desde PowerShell):
 *   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/herramientas/datos_demo.sh"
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

function crear($modulo, array $campos)
{
    $bean = BeanFactory::newBean($modulo);
    foreach ($campos as $campo => $valor) {
        $bean->$campo = $valor;
    }
    $bean->assigned_user_id = '1';
    $bean->save();
    return $bean;
}

function fecha($dias)
{
    return date('Y-m-d', strtotime(($dias >= 0 ? '+' : '') . $dias . ' days'));
}

// Borrar la demostración anterior
$alumnos = "SELECT id FROM ext_alumnos WHERE codigo LIKE 'DEMO-%'";
$actividades = "SELECT id FROM ext_actividades WHERE description = 'DEMO'";
$grupos = "SELECT id FROM ext_grupos WHERE actividad_id IN (SELECT id FROM ({$actividades}) a)";
$sesiones = "SELECT id FROM ext_sesiones WHERE grupo_id IN (SELECT id FROM ({$grupos}) g)";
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
    'ext_actividades' => "description = 'DEMO'",
    'ext_alumnos' => "codigo LIKE 'DEMO-%'",
    'contacts_cstm' => "id_c IN (SELECT id FROM (SELECT id FROM contacts WHERE description = 'DEMO') c)",
    'contacts' => "description = 'DEMO'",
);
foreach ($borrar as $tabla => $condicion) {
    $auditoria = $tabla . '_audit';
    if ($db->tableExists($auditoria)) {
        $db->query("DELETE FROM {$auditoria} WHERE parent_id IN (SELECT id FROM (SELECT id FROM {$tabla} WHERE {$condicion}) t)");
    }
    $db->query("DELETE FROM {$tabla} WHERE {$condicion}");
}

// Actividades y grupos
$robotica = crear('ext_Actividades', array('name' => 'Robótica', 'curso_escolar' => '2026-2027',
    'entidad_organizadora' => 'AFA de la escuela', 'description' => 'DEMO'));
$ajedrez = crear('ext_Actividades', array('name' => 'Ajedrez', 'curso_escolar' => '2026-2027',
    'entidad_organizadora' => 'Club de ajedrez del barrio', 'description' => 'DEMO'));
$grupoR = crear('ext_Grupos', array('name' => 'Robótica 3.º-4.º', 'actividad_id' => $robotica->id,
    'horario' => 'Lunes y miércoles de 16:30 a 17:30', 'plazas' => 12));
$grupoA = crear('ext_Grupos', array('name' => 'Ajedrez 5.º-6.º', 'actividad_id' => $ajedrez->id,
    'horario' => 'Martes de 16:30 a 17:30', 'plazas' => 10));

// Alumnos e inscripciones
$datos = array(
    array('DEMO-001', 'Lucía', 'García Martín', '3P', $grupoR),
    array('DEMO-002', 'Pau', 'Serra Vidal', '3P', $grupoR),
    array('DEMO-003', 'Martina', 'Rovira Sanz', '4P', $grupoR),
    array('DEMO-004', 'Hugo', 'Ferrer Soler', '5P', $grupoA),
    array('DEMO-005', 'Laia', 'Puig Moreno', '6P', $grupoA),
    array('DEMO-006', 'Omar', 'El Idrissi', '5P', $grupoA),
);
$alumno = array();
foreach ($datos as $d) {
    $alumno[$d[0]] = crear('ext_Alumnos', array('codigo' => $d[0], 'nombre' => $d[1], 'apellidos' => $d[2],
        'curso' => $d[3]));
    crear('ext_Inscripciones', array('alumno_id' => $alumno[$d[0]]->id, 'grupo_id' => $d[4]->id,
        'fecha_alta' => fecha(-60), 'estado' => 'activa'));
}

// Personas autorizadas y autorizaciones
$personas = array(
    array('Ana', 'López Ruiz', 'madre', 'DEMO-001', 180),
    array('Jordi', 'García Pons', 'padre', 'DEMO-001', -30),   // autorización vencida
    array('Carmen', 'Serra Gil', 'otro_familiar', 'DEMO-002', 180),
    array('Youssef', 'El Idrissi', 'padre', 'DEMO-006', 180),
);
foreach ($personas as $p) {
    $c = crear('Contacts', array('first_name' => $p[0], 'last_name' => $p[1], 'relacion_c' => $p[2],
        'description' => 'DEMO'));
    crear('ext_Autorizaciones', array('alumno_id' => $alumno[$p[3]]->id, 'contact_id' => $c->id,
        'tipo' => $p[2] === 'otro_familiar' ? 'recogida' : 'responsable_legal', 'estado' => 'activa',
        'valida_desde' => fecha(-400), 'valida_hasta' => fecha($p[4]),
        'metodo_comprobacion' => 'DNI mostrado en secretaría'));
}

// Una sesión de cada grupo hoy
crear('ext_Sesiones', array('grupo_id' => $grupoR->id, 'fecha' => fecha(0), 'hora_inicio' => '16:30',
    'hora_fin' => '17:30', 'estado' => 'publicada'));
crear('ext_Sesiones', array('grupo_id' => $grupoA->id, 'fecha' => fecha(0), 'hora_inicio' => '16:30',
    'hora_fin' => '17:30', 'estado' => 'publicada'));

echo "Datos de demostración cargados: 2 actividades, 2 grupos, 6 alumnos (DEMO-001 a DEMO-006),\n"
    . "4 personas autorizadas (la de Jordi García está vencida) y 2 sesiones para hoy.\n";
