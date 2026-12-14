<?php
/**
 * Permisos por grupo (RF07, RNF01, OCL06) con los grupos de seguridad de SuiteCRM.
 *
 * Cada grupo de una actividad (ext_grupos) tiene un grupo de seguridad con el
 * mismo id. Los monitores asignados al grupo (relación «monitores») son
 * miembros de ese grupo de seguridad, y los registros que pertenecen al grupo
 * quedan vinculados a él:
 *   - el propio grupo, sus sesiones e inscripciones;
 *   - los alumnos con una inscripción en el grupo, sus autorizaciones y las
 *     personas autorizadas (contactos);
 *   - las asistencias y entregas de las sesiones del grupo;
 *   - las incidencias de esas sesiones o de esos alumnos, con sus actuaciones
 *     y comunicaciones.
 * El rol «Extraescolares - Monitor» da acceso de nivel «grupo» a estos módulos,
 * así que un monitor solo ve los registros de sus grupos y un monitor sin
 * grupos no ve ninguno (OCL06). Monitores::sinGrupo() alimenta el informe de
 * control que revisa coordinación.
 *
 * Los vínculos se añaden y no se retiran: si un alumno cambia de grupo, el
 * monitor anterior conserva el acceso a su historial en ese grupo.
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/Extraescolares/Reglas.php';

class Seguridad
{
    const PREFIJO = 'Extraescolares: ';

    /** Crea o actualiza el grupo de seguridad de un grupo de actividad (mismo id). */
    public static function asegurarGrupo($grupoId, $nombre)
    {
        $db = Reglas::db();
        $nombre = self::PREFIJO . $nombre;
        $fila = Reglas::fila('SELECT id, name, deleted FROM securitygroups WHERE id = ' . Reglas::q($grupoId));
        if (!$fila) {
            $db->query('INSERT INTO securitygroups (id, name, date_entered, date_modified, modified_user_id, created_by,'
                . ' description, deleted, noninheritable) VALUES (' . Reglas::q($grupoId) . ', ' . Reglas::q($nombre)
                . ', ' . Reglas::q(Reglas::ahora()) . ', ' . Reglas::q(Reglas::ahora()) . ', ' . Reglas::q(Reglas::usuarioActual())
                . ', ' . Reglas::q(Reglas::usuarioActual()) . ", 'Grupo de seguridad del grupo de actividad', 0, 1)");
        } elseif ($fila['name'] !== $nombre || (int) $fila['deleted'] !== 0) {
            $db->query('UPDATE securitygroups SET name = ' . Reglas::q($nombre) . ', deleted = 0, date_modified = '
                . Reglas::q(Reglas::ahora()) . ' WHERE id = ' . Reglas::q($grupoId));
        }
    }

    /** Vincula un registro a los grupos de seguridad indicados (si no lo estaba ya). */
    public static function vincular($modulo, $registroId, array $grupos)
    {
        if (Reglas::vacio($registroId)) {
            return;
        }
        $db = Reglas::db();
        foreach (array_unique(array_filter($grupos)) as $grupoId) {
            $existe = Reglas::fila('SELECT id FROM securitygroups_records WHERE deleted = 0 AND securitygroup_id = '
                . Reglas::q($grupoId) . ' AND record_id = ' . Reglas::q($registroId) . ' AND module = ' . Reglas::q($modulo));
            if (!$existe) {
                $db->query('INSERT INTO securitygroups_records (id, securitygroup_id, record_id, module, date_modified, deleted)'
                    . ' VALUES (' . Reglas::q(create_guid()) . ', ' . Reglas::q($grupoId) . ', ' . Reglas::q($registroId)
                    . ', ' . Reglas::q($modulo) . ', ' . Reglas::q(Reglas::ahora()) . ', 0)');
            }
        }
    }

    /** Añade o retira a un usuario del grupo de seguridad de un grupo de actividad. */
    public static function miembro($grupoId, $userId, $alta)
    {
        $db = Reglas::db();
        $cond = ' WHERE securitygroup_id = ' . Reglas::q($grupoId) . ' AND user_id = ' . Reglas::q($userId);
        if (!$alta) {
            $db->query('UPDATE securitygroups_users SET deleted = 1, date_modified = ' . Reglas::q(Reglas::ahora()) . $cond);
            return;
        }
        if (!Reglas::fila('SELECT id FROM securitygroups_users' . $cond . ' AND deleted = 0')) {
            $db->query('INSERT INTO securitygroups_users (id, date_modified, deleted, securitygroup_id, user_id, noninheritable)'
                . ' VALUES (' . Reglas::q(create_guid()) . ', ' . Reglas::q(Reglas::ahora()) . ', 0, ' . Reglas::q($grupoId)
                . ', ' . Reglas::q($userId) . ', 0)');
        }
    }

    /** ids de la columna indicada de una consulta. */
    private static function columna($sql)
    {
        $db = Reglas::db();
        $res = $db->query($sql);
        $ids = array();
        while ($fila = $db->fetchByAssoc($res)) {
            $ids[] = reset($fila);
        }
        return $ids;
    }

    /** Grupos en los que el alumno tiene o ha tenido una inscripción. */
    public static function gruposDeAlumno($alumnoId)
    {
        return self::columna('SELECT DISTINCT grupo_id FROM ext_inscripciones WHERE deleted = 0 AND alumno_id = '
            . Reglas::q($alumnoId));
    }

    public static function grupoDeSesion($sesionId)
    {
        return self::columna('SELECT grupo_id FROM ext_sesiones WHERE id = ' . Reglas::q($sesionId));
    }

    public static function gruposDeIncidencia($incidenciaId)
    {
        $inc = Reglas::fila('SELECT alumno_id, sesion_id FROM ext_incidencias WHERE id = ' . Reglas::q($incidenciaId));
        if (!$inc) {
            return array();
        }
        return !Reglas::vacio($inc['sesion_id']) ? self::grupoDeSesion($inc['sesion_id'])
            : self::gruposDeAlumno($inc['alumno_id']);
    }

    /** Vincula a un alumno, sus autorizaciones y sus personas autorizadas a sus grupos. */
    public static function vincularAlumno($alumnoId)
    {
        $grupos = self::gruposDeAlumno($alumnoId);
        self::vincular('ext_Alumnos', $alumnoId, $grupos);
        $db = Reglas::db();
        $res = $db->query('SELECT id, contact_id FROM ext_autorizaciones WHERE deleted = 0 AND alumno_id = ' . Reglas::q($alumnoId));
        while ($aut = $db->fetchByAssoc($res)) {
            self::vincular('ext_Autorizaciones', $aut['id'], $grupos);
            self::vincular('Contacts', $aut['contact_id'], $grupos);
        }
    }

    /** Vincula el registro guardado a los grupos de seguridad que le corresponden. */
    public static function sincronizar($bean)
    {
        switch ($bean->module_dir) {
            case 'ext_Grupos':
                self::asegurarGrupo($bean->id, $bean->name);
                self::vincular('ext_Grupos', $bean->id, array($bean->id));
                break;
            case 'ext_Sesiones':
                self::vincular('ext_Sesiones', $bean->id, array($bean->grupo_id));
                break;
            case 'ext_Inscripciones':
                self::vincular('ext_Inscripciones', $bean->id, array($bean->grupo_id));
                self::vincularAlumno($bean->alumno_id);
                break;
            case 'ext_Alumnos':
                self::vincularAlumno($bean->id);
                break;
            case 'ext_Autorizaciones':
                self::vincularAlumno($bean->alumno_id);
                break;
            case 'ext_Asistencias':
            case 'ext_Entregas':
                self::vincular($bean->module_dir, $bean->id, self::grupoDeSesion($bean->sesion_id));
                break;
            case 'ext_Incidencias':
                self::vincular('ext_Incidencias', $bean->id, self::gruposDeIncidencia($bean->id));
                break;
            case 'ext_Actuaciones':
            case 'ext_Comunicaciones':
                self::vincular($bean->module_dir, $bean->id, self::gruposDeIncidencia($bean->incidencia_id));
                break;
        }
    }

    /** Vuelve a calcular todos los vínculos (se usa al instalar el paquete). */
    public static function sincronizarTodo()
    {
        $db = Reglas::db();
        $res = $db->query('SELECT id, name FROM ext_grupos WHERE deleted = 0');
        while ($g = $db->fetchByAssoc($res)) {
            self::asegurarGrupo($g['id'], $g['name']);
            self::vincular('ext_Grupos', $g['id'], array($g['id']));
        }
        $res = $db->query('SELECT grupo_id, user_id FROM ext_grupos_users WHERE deleted = 0');
        while ($m = $db->fetchByAssoc($res)) {
            self::miembro($m['grupo_id'], $m['user_id'], true);
        }
        $modulos = array('ext_Sesiones', 'ext_Inscripciones', 'ext_Asistencias', 'ext_Entregas', 'ext_Incidencias',
            'ext_Actuaciones', 'ext_Comunicaciones');
        foreach ($modulos as $modulo) {
            $tabla = strtolower($modulo);
            $res = $db->query("SELECT id FROM {$tabla} WHERE deleted = 0");
            while ($f = $db->fetchByAssoc($res)) {
                $bean = BeanFactory::getBean($modulo, $f['id']);
                if ($bean) {
                    self::sincronizar($bean);
                }
            }
        }
    }

    /** OCL06: usuarios con el rol de monitor que no tienen ningún grupo asignado. */
    public static function monitoresSinGrupo()
    {
        return self::columna('SELECT u.id FROM users u'
            . ' JOIN acl_roles_users ru ON ru.user_id = u.id AND ru.deleted = 0'
            . ' JOIN acl_roles r ON r.id = ru.role_id AND r.deleted = 0 AND r.name = ' . Reglas::q(Roles::MONITOR)
            . ' WHERE u.deleted = 0 AND u.status = \'Active\' AND NOT EXISTS (SELECT 1 FROM ext_grupos_users gu'
            . ' JOIN ext_grupos g ON g.id = gu.grupo_id AND g.deleted = 0'
            . ' WHERE gu.user_id = u.id AND gu.deleted = 0) ORDER BY u.user_name');
    }
}

/** Logic hooks comunes de seguridad (after_save de los módulos y relación de monitores). */
class SeguridadHooks
{
    public function despuesDeGuardar($bean, $event, $arguments)
    {
        Seguridad::sincronizar($bean);
    }

    public function monitorAnadido($bean, $event, $arguments)
    {
        if (isset($arguments['link']) && $arguments['link'] === 'monitores') {
            Seguridad::asegurarGrupo($bean->id, $bean->name);
            Seguridad::miembro($bean->id, $arguments['related_id'], true);
        }
    }

    public function monitorRetirado($bean, $event, $arguments)
    {
        if (isset($arguments['link']) && $arguments['link'] === 'monitores') {
            Seguridad::miembro($bean->id, $arguments['related_id'], false);
        }
    }
}

/**
 * Roles del paquete (Tabla de actores del capítulo 4). Nivel de acceso por
 * módulo y acción: 90 todos los registros, 80 los de sus grupos, -99 ninguno.
 */
class Roles
{
    const MONITOR = 'Extraescolares - Monitor';
    const COORDINACION = 'Extraescolares - Coordinación';
    const ADMINISTRACION = 'Extraescolares - Administración';
    const DIRECCION = 'Extraescolares - Dirección';

    private static $acciones = array('view', 'list', 'edit', 'delete', 'import', 'export', 'massupdate');

    /** Permisos [view, list, edit, delete, import, export, massupdate] por rol y módulo. */
    public static function matriz()
    {
        $T = 90;  // todos
        $G = 80;  // sus grupos
        $N = -99; // ninguno
        $consulta = array($G, $G, $N, $N, $N, $N, $N);
        $registro = array($G, $G, $G, $N, $N, $N, $N);
        $verTodo = array($T, $T, $N, $N, $N, $N, $N);
        $gestion = array($T, $T, $T, $N, $N, $T, $T);
        $carga = array($T, $T, $T, $N, $T, $T, $T);
        $nada = null;
        return array(
            self::MONITOR => array(
                'ext_Actividades' => $verTodo, 'ext_Grupos' => $consulta, 'ext_Sesiones' => $consulta,
                'ext_Inscripciones' => $consulta, 'ext_Alumnos' => $consulta, 'ext_Autorizaciones' => $consulta,
                'Contacts' => $consulta, 'ext_Asistencias' => $registro, 'ext_Entregas' => $registro,
                'ext_Incidencias' => $registro, 'ext_Actuaciones' => $registro, 'ext_Comunicaciones' => $nada,
            ),
            self::COORDINACION => array(
                'ext_Actividades' => $gestion, 'ext_Grupos' => $gestion, 'ext_Sesiones' => $gestion,
                'ext_Inscripciones' => $gestion, 'ext_Alumnos' => $gestion, 'ext_Autorizaciones' => $gestion,
                'Contacts' => $gestion, 'ext_Asistencias' => $gestion, 'ext_Entregas' => $gestion,
                'ext_Incidencias' => $gestion, 'ext_Actuaciones' => $gestion, 'ext_Comunicaciones' => $gestion,
            ),
            self::ADMINISTRACION => array(
                'ext_Actividades' => $carga, 'ext_Grupos' => $carga, 'ext_Sesiones' => $verTodo,
                'ext_Inscripciones' => $carga, 'ext_Alumnos' => $carga, 'ext_Autorizaciones' => $carga,
                'Contacts' => $carga, 'ext_Asistencias' => $nada, 'ext_Entregas' => $nada,
                'ext_Incidencias' => $nada, 'ext_Actuaciones' => $nada, 'ext_Comunicaciones' => $nada,
            ),
            self::DIRECCION => array(
                'ext_Actividades' => $verTodo, 'ext_Grupos' => $verTodo, 'ext_Sesiones' => $verTodo,
                'ext_Inscripciones' => $nada, 'ext_Alumnos' => $nada, 'ext_Autorizaciones' => $nada,
                'Contacts' => $nada, 'ext_Asistencias' => $nada, 'ext_Entregas' => $nada,
                'ext_Incidencias' => $verTodo, 'ext_Actuaciones' => $verTodo, 'ext_Comunicaciones' => $verTodo,
            ),
        );
    }

    /** Crea los roles si no existen y fija sus permisos. Devuelve nombre => id. */
    public static function instalar()
    {
        require_once 'modules/ACLRoles/ACLRole.php';
        $db = Reglas::db();
        $ids = array();
        foreach (self::matriz() as $nombre => $modulos) {
            $id = $db->getOne('SELECT id FROM acl_roles WHERE deleted = 0 AND name = ' . Reglas::q($nombre));
            if (!$id) {
                $rol = BeanFactory::newBean('ACLRoles');
                $rol->name = $nombre;
                $rol->description = 'Rol del paquete Gestión de Extraescolares';
                $rol->save();
                $id = $rol->id;
            }
            $ids[$nombre] = $id;
            $rol = BeanFactory::getBean('ACLRoles', $id);
            foreach ($modulos as $modulo => $niveles) {
                $acciones = self::acciones($modulo);
                $rol->setAction($id, $acciones['access'], $niveles === null ? ACL_ALLOW_DISABLED : ACL_ALLOW_ENABLED);
                foreach (self::$acciones as $i => $accion) {
                    if (isset($acciones[$accion])) {
                        $rol->setAction($id, $acciones[$accion], $niveles === null ? ACL_ALLOW_NONE : $niveles[$i]);
                    }
                }
            }
        }
        return $ids;
    }

    /** Acciones ACL de un módulo: nombre => id. */
    private static function acciones($modulo)
    {
        $db = Reglas::db();
        $res = $db->query("SELECT id, name FROM acl_actions WHERE deleted = 0 AND acltype = 'module' AND category = "
            . Reglas::q($modulo));
        $acciones = array();
        while ($f = $db->fetchByAssoc($res)) {
            $acciones[$f['name']] = $f['id'];
        }
        return $acciones;
    }
}
