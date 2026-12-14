<?php
/**
 * P08 Permisos (RF07, HU10-HU11, OCL06).
 * Dos monitores con grupos distintos y un monitor sin grupo: cada uno solo
 * accede a los registros de sus grupos; coordinación accede a todos.
 */
require __DIR__ . '/comun.php';
require_once 'custom/include/Extraescolares/Seguridad.php';

echo "P08 Permisos por grupo\n";

function limpiarUsuarios()
{
    $db = db();
    $ids = "SELECT id FROM users WHERE user_name LIKE 'prueba\\_%'";
    foreach (array('acl_roles_users', 'securitygroups_users', 'ext_grupos_users') as $tabla) {
        $db->query("DELETE FROM {$tabla} WHERE user_id IN (SELECT id FROM ({$ids}) u)");
    }
    $db->query("DELETE FROM securitygroups_records WHERE record_id NOT IN (SELECT id FROM ext_grupos) AND module = 'ext_Grupos'");
    $db->query("DELETE FROM users WHERE user_name LIKE 'prueba\\_%'");
}

function usuario($nombre, $rol)
{
    $u = BeanFactory::newBean('Users');
    $u->user_name = $nombre;
    $u->first_name = 'Prueba';
    $u->last_name = $nombre;
    $u->status = 'Active';
    $u->is_admin = 0;
    $u->email1 = $nombre . '@example.invalid';
    $_POST['ut'] = 'off';  // preferencia que User::save() lee del formulario
    $u->save();
    unset($_POST['ut']);
    $id = db()->getOne('SELECT id FROM acl_roles WHERE deleted = 0 AND name = ' . db()->quoted($rol));
    $r = BeanFactory::getBean('ACLRoles', $id);
    $r->load_relationship('users');
    $r->users->add($u->id);
    return $u;
}

/** ¿Puede el usuario hacer la acción sobre el registro? (como la interfaz: ACL del rol + grupo de seguridad) */
function puede($usuario, $modulo, $id, $accion)
{
    global $current_user;
    $anterior = $current_user;
    $current_user = $usuario;
    unset($_SESSION['ACL']);
    $bean = BeanFactory::getBean($modulo, $id);
    $res = $bean->ACLAccess($accion);
    $current_user = $anterior;
    unset($_SESSION['ACL']);
    return $res;
}

limpiar();
limpiarUsuarios();
$e = escenario();
$m1 = usuario('prueba_m1', Roles::MONITOR);
$m2 = usuario('prueba_m2', Roles::MONITOR);
$m3 = usuario('prueba_m3', Roles::MONITOR);
$coord = usuario('prueba_coord', Roles::COORDINACION);

foreach (array(array('grupoA', $m1), array('grupoB', $m2)) as $par) {
    $g = leer('ext_Grupos', $e[$par[0]]->id);
    $g->load_relationship('monitores');
    $g->monitores->add($par[1]->id);
}
$sesionB = crear('ext_Sesiones', array('grupo_id' => $e['grupoB']->id, 'fecha' => fecha(0), 'hora_inicio' => '16:30',
    'hora_fin' => '17:30', 'estado' => 'publicada'));
$asisA = crear('ext_Asistencias', array('sesion_id' => $e['sesion']->id, 'alumno_id' => $e['lucia']->id, 'estado' => 'presente'));
$asisB = crear('ext_Asistencias', array('sesion_id' => $sesionB->id, 'alumno_id' => $e['marta']->id, 'estado' => 'presente'));
$incA = crear('ext_Incidencias', array('sesion_id' => $e['sesion']->id, 'alumno_id' => $e['lucia']->id, 'tipo' => 'conducta',
    'prioridad' => 'baja', 'descripcion' => 'Discusión entre compañeros; se resuelve hablando.'));

comprobar((bool) db()->getOne("SELECT id FROM securitygroups WHERE deleted = 0 AND id = '{$e['grupoA']->id}'"),
    'cada grupo de actividad tiene su grupo de seguridad');
comprobar((bool) db()->getOne("SELECT id FROM securitygroups_users WHERE deleted = 0 AND securitygroup_id = '{$e['grupoA']->id}' AND user_id = '{$m1->id}'"),
    'el monitor asignado al grupo es miembro de su grupo de seguridad');

comprobar(puede($m1, 'ext_Asistencias', $asisA->id, 'view'), 'el monitor del grupo A ve la asistencia de su sesión');
comprobar(puede($m1, 'ext_Asistencias', $asisA->id, 'edit'), 'el monitor del grupo A puede corregir la asistencia de su sesión');
comprobar(!puede($m1, 'ext_Asistencias', $asisB->id, 'view'), 'el monitor del grupo A no ve la asistencia del grupo B');
comprobar(!puede($m2, 'ext_Asistencias', $asisA->id, 'view'), 'el monitor del grupo B no ve la asistencia del grupo A');
comprobar(puede($m1, 'ext_Alumnos', $e['lucia']->id, 'view') && !puede($m1, 'ext_Alumnos', $e['marta']->id, 'view'),
    'el monitor ve la ficha de sus alumnos y no la de alumnos de otros grupos');
comprobar(puede($m1, 'Contacts', $e['ana']->id, 'view') && !puede($m2, 'Contacts', $e['ana']->id, 'view'),
    'solo el monitor del grupo ve a las personas autorizadas de sus alumnos');
comprobar(puede($m1, 'ext_Incidencias', $incA->id, 'view') && !puede($m2, 'ext_Incidencias', $incA->id, 'view'),
    'las incidencias siguen el mismo ámbito');
comprobar(!puede($m1, 'ext_Sesiones', $e['sesion']->id, 'edit'), 'el monitor consulta las sesiones pero no las modifica');
comprobar(!puede($m3, 'ext_Asistencias', $asisA->id, 'view') && !puede($m3, 'ext_Sesiones', $e['sesion']->id, 'view'),
    'OCL06: un monitor sin grupos no ve ningún registro');
comprobar(in_array($m3->id, Seguridad::monitoresSinGrupo(), true) && !in_array($m1->id, Seguridad::monitoresSinGrupo(), true),
    'OCL06: el informe de control lista los monitores sin grupo');
comprobar(puede($coord, 'ext_Asistencias', $asisA->id, 'view') && puede($coord, 'ext_Asistencias', $asisB->id, 'view'),
    'coordinación ve las asistencias de todos los grupos');

$g = leer('ext_Grupos', $e['grupoA']->id);
$g->load_relationship('monitores');
$g->monitores->delete($g->id, $m1->id);
comprobar(!puede($m1, 'ext_Asistencias', $asisA->id, 'view'), 'al retirar al monitor del grupo pierde el acceso');

limpiarUsuarios();
db()->query("DELETE FROM securitygroups_records WHERE securitygroup_id IN ('{$e['grupoA']->id}', '{$e['grupoB']->id}')");
db()->query("DELETE FROM securitygroups WHERE id IN ('{$e['grupoA']->id}', '{$e['grupoB']->id}')");
terminar('P08');
