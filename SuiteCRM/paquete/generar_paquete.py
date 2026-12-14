"""Genera el paquete instalable de SuiteCRM «Gestión de Extraescolares».

Uso: python SuiteCRM/paquete/generar_paquete.py
Salida: SuiteCRM/paquete/build/GestionExtraescolares/ y GestionExtraescolares-<versión>.zip

El paquete tiene la misma estructura que uno exportado con Module Builder:
    manifest.php
    SugarModules/modules/<módulo>/...          (bean, vardefs, idioma, vistas, subpaneles, menú)
    SugarModules/language/application/...      (nombres de módulo y listas)
    SugarModules/relationships/...             (relación muchos a muchos grupos-monitores)
    SugarModules/language/modules/<núcleo>/... (etiquetas añadidas a Contacts y Users)
    SugarModules/include/Extraescolares/       (código común de las reglas, desde src/include)
    scripts/post_install.php                   (restricciones CHECK e índices únicos, desde src/scripts)
Los ficheros escritos a mano están en src/ y se copian tal cual.
No se edita nada de build/: se cambia modelo.py o src/ y se vuelve a generar.
"""

import shutil
import zipfile
from datetime import date
from pathlib import Path

from modelo import CAMPOS_NUCLEO, LISTAS, MODULOS, PAQUETE

AQUI = Path(__file__).resolve().parent
SRC = AQUI / "src"
BUILD = AQUI / "build"
DESTINO = BUILD / PAQUETE["id"]
IDIOMAS = ["en_us", "es_ES"]  # la instancia usa en_us; las etiquetas son en castellano en ambos

CABECERA = "<?php\n// Generado por SuiteCRM/paquete/generar_paquete.py a partir de modelo.py. No editar a mano.\n"
GUARDA = "if (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n"

PROPIOS = {m["clave"]: m for m in MODULOS}
# Tabla y campo visible de los módulos del núcleo a los que apuntan las claves ajenas
NUCLEO = {
    "Users": {"tabla": "users", "rname": "user_name"},
    "Contacts": {"tabla": "contacts", "rname": "name", "db_concat_fields": ["first_name", "last_name"]},
}
REL_MONITORES = "ext_grupos_users"


def php(valor, sangria=0):
    """Convierte un valor de Python en un literal de PHP."""
    esp = "    " * sangria
    if isinstance(valor, bool):
        return "true" if valor else "false"
    if isinstance(valor, int):
        return str(valor)
    if isinstance(valor, str):
        return "'" + valor.replace("\\", "\\\\").replace("'", "\\'") + "'"
    if isinstance(valor, list):
        if not valor:
            return "array()"
        items = [f"{esp}    {php(v, sangria + 1)}," for v in valor]
        return "array(\n" + "\n".join(items) + f"\n{esp})"
    if isinstance(valor, dict):
        if not valor:
            return "array()"
        items = [f"{esp}    {php(k)} => {php(v, sangria + 1)}," for k, v in valor.items()]
        return "array(\n" + "\n".join(items) + f"\n{esp})"
    raise TypeError(type(valor))


def escribir(ruta: Path, texto: str):
    ruta.parent.mkdir(parents=True, exist_ok=True)
    ruta.write_text(texto, encoding="utf-8", newline="\n")


def etiqueta(campo):
    return "LBL_" + campo.upper()


def relaciones_de(m):
    """Campos relate del módulo con el nombre de su relación y de sus enlaces."""
    for c in m["campos"]:
        if c["tipo"] == "relate":
            rel = f"{m['tabla']}_{c['id']}"
            yield c, rel


def hijos_de(clave):
    """Relaciones en las que `clave` es el módulo padre (lado «uno»)."""
    for m in MODULOS:
        for c, rel in relaciones_de(m):
            if c["modulo"] == clave:
                yield m, c, rel


def destino(c):
    """Tabla y datos del campo visible del módulo al que apunta un relate."""
    if c["modulo"] in PROPIOS:
        return {"tabla": PROPIOS[c["modulo"]]["tabla"], "rname": "name"}
    return NUCLEO[c["modulo"]]


# --- Vardefs -------------------------------------------------------------------

TIPOS = {
    "varchar": {"type": "varchar"},
    "text": {"type": "text"},
    "date": {"type": "date"},
    "time": {"type": "time"},
    "datetime": {"type": "datetimecombo", "dbType": "datetime"},
    "int": {"type": "int", "len": 11},
    "enum": {"type": "enum", "len": 100},
}


def vardef(c):
    d = {"name": c["nombre"], "vname": etiqueta(c["nombre"]), **TIPOS[c["tipo"]]}
    if c["tipo"] == "varchar":
        d["len"] = c.get("len", 255)
    if c["tipo"] == "enum":
        d["options"] = c["lista"]
    d["required"] = c.get("obligatorio", False)
    d["audited"] = c.get("auditado", False)
    d["massupdate"] = c["tipo"] == "enum"
    d["importable"] = "true"
    d["reportable"] = True
    if "defecto" in c:
        d["default"] = c["defecto"]
    if c.get("ayuda"):
        d["help"] = c["ayuda"]
    return d


def vardefs_relate(c, rel):
    """Clave ajena: columna id, campo visible (no se guarda) y enlace a la relación."""
    dst = destino(c)
    enlace = rel + "_link"
    id_ = {"name": c["id"], "vname": etiqueta(c["id"]), "type": "id", "required": False,
           "audited": c.get("auditado", False), "reportable": True, "importable": "true", "massupdate": False}
    visible = {"name": c["nombre"], "vname": etiqueta(c["nombre"]), "type": "relate", "source": "non-db",
               "rname": dst["rname"], "id_name": c["id"], "module": c["modulo"], "table": dst["tabla"],
               "link": enlace, "join_name": enlace, "isnull": "true", "required": c.get("obligatorio", False),
               "dbType": "varchar", "len": 255, "importable": "false", "massupdate": False, "reportable": True}
    if "db_concat_fields" in dst:
        visible["db_concat_fields"] = dst["db_concat_fields"]
    link = {"name": enlace, "vname": etiqueta(c["nombre"]), "type": "link", "relationship": rel,
            "source": "non-db", "link_type": "one", "side": "right", "module": c["modulo"]}
    relacion = {"lhs_module": c["modulo"], "lhs_table": dst["tabla"], "lhs_key": "id",
                "rhs_module": None, "rhs_table": None, "rhs_key": c["id"], "relationship_type": "one-to-many"}
    return id_, visible, link, relacion


def gen_vardefs(m):
    campos, relaciones, indices = {}, {}, []
    for c in m["campos"]:
        if c["tipo"] == "relate":
            continue
        campos[c["nombre"]] = vardef(c)
        if c.get("indice"):
            indices.append({"name": f"idx_{m['tabla']}_{c['nombre']}", "type": "index", "fields": [c["nombre"]]})
    for c, rel in relaciones_de(m):
        id_, visible, link, relacion = vardefs_relate(c, rel)
        relacion["rhs_module"], relacion["rhs_table"] = m["clave"], m["tabla"]
        campos[c["id"]], campos[c["nombre"]], campos[link["name"]] = id_, visible, link
        relaciones[rel] = relacion
        # Cada clave ajena tiene su índice (apartado 5.4.4)
        indices.append({"name": f"idx_{m['tabla']}_{c['id']}"[:64], "type": "index", "fields": [c["id"]]})
    for cols in m.get("indices", []):
        indices.append({"name": f"idx_{m['tabla']}_{'_'.join(cols)}"[:64], "type": "index", "fields": cols})
    # Enlaces del lado «uno» (los subpaneles de los registros hijos)
    for hijo, c, rel in hijos_de(m["clave"]):
        campos[rel] = {"name": rel, "vname": etiqueta(rel), "type": "link", "relationship": rel,
                       "source": "non-db", "module": hijo["clave"], "bean_name": hijo["clave"]}
    if m.get("monitores"):
        campos["monitores"] = {"name": "monitores", "vname": "LBL_MONITORES", "type": "link",
                               "relationship": REL_MONITORES, "source": "non-db", "module": "Users",
                               "bean_name": "User"}
    if m.get("name_calculado"):
        # «name» se calcula en el hook: no es obligatorio en el formulario
        campos["name"] = {"name": "name", "vname": "LBL_NAME", "type": "name", "dbType": "varchar",
                          "len": 255, "required": False, "unified_search": True, "full_text_search": {"boost": 3},
                          "importable": "false", "massupdate": False}
    dic = {
        "table": m["tabla"],
        "audited": True,
        "inline_edit": True,
        "duplicate_merge": True,
        "fields": campos,
        "relationships": relaciones,
        "indices": indices,
        "optimistic_locking": True,
        "unified_search": True,
    }
    return (CABECERA + GUARDA
            + f"\n$dictionary['{m['clave']}'] = {php(dic)};\n\n"
            + "if (!class_exists('VardefManager')) {\n    require_once 'include/SugarObjects/VardefManager.php';\n}\n"
            + f"VardefManager::createVardef('{m['clave']}', '{m['clave']}', array('basic', 'assignable', 'security_groups'));\n")


# --- Clases --------------------------------------------------------------------

def gen_bean_sugar(m):
    nombres = []
    for c in m["campos"]:
        nombres += [c["id"], c["nombre"]] if c["tipo"] == "relate" else [c["nombre"]]
    props = "\n".join(f"    public ${n};" for n in nombres)
    return (CABECERA + GUARDA + f"""
class {m['clave']}_sugar extends Basic
{{
    public $new_schema = true;
    public $module_dir = '{m['clave']}';
    public $object_name = '{m['clave']}';
    public $table_name = '{m['tabla']}';
    public $importable = true;

    public $id;
    public $name;
    public $date_entered;
    public $date_modified;
    public $modified_user_id;
    public $modified_by_name;
    public $created_by;
    public $created_by_name;
    public $description;
    public $deleted;
    public $assigned_user_id;
    public $assigned_user_name;
{props}

    public function bean_implements($interface)
    {{
        switch ($interface) {{
            case 'ACL':
                return true;
        }}
        return false;
    }}
}}
""")


def gen_bean(m):
    return (CABECERA + GUARDA + f"\nrequire_once 'modules/{m['clave']}/{m['clave']}_sugar.php';\n\n"
            f"class {m['clave']} extends {m['clave']}_sugar\n{{\n}}\n")


# --- Idioma --------------------------------------------------------------------

ETIQUETAS_BASE = {
    "LBL_ID": "ID",
    "LBL_DATE_ENTERED": "Fecha de creación",
    "LBL_DATE_MODIFIED": "Fecha de modificación",
    "LBL_MODIFIED": "Modificado por",
    "LBL_MODIFIED_ID": "Modificado por (ID)",
    "LBL_MODIFIED_NAME": "Modificado por",
    "LBL_CREATED": "Creado por",
    "LBL_CREATED_ID": "Creado por (ID)",
    "LBL_CREATED_USER": "Creado por",
    "LBL_MODIFIED_USER": "Modificado por",
    "LBL_DESCRIPTION": "Observaciones",
    "LBL_DELETED": "Eliminado",
    "LBL_LIST_NAME": "Nombre",
    "LBL_EDIT_BUTTON": "Editar",
    "LBL_REMOVE": "Quitar",
    "LBL_ASSIGNED_TO_ID": "Asignado a (ID)",
    "LBL_ASSIGNED_TO_NAME": "Asignado a",
    "LBL_ASSIGNED_TO": "Asignado a",
    "LBL_SECURITYGROUPS": "Grupos de seguridad",
    "LBL_SECURITYGROUPS_SUBPANEL_TITLE": "Grupos de seguridad",
    "LBL_HISTORY_SUBPANEL_TITLE": "Historial",
    "LBL_ACTIVITIES_SUBPANEL_TITLE": "Actividades",
}


def gen_idioma(m):
    fem = m.get("femenino", False)
    e = dict(ETIQUETAS_BASE)
    e.update({
        "LBL_NAME": m.get("etiqueta_name", "Nombre"),
        "LBL_MODULE_NAME": m["plural"],
        "LBL_MODULE_TITLE": m["plural"],
        "LBL_OBJECT_NAME": m["singular"],
        "LNK_NEW_RECORD": f"Crear {m['singular'].lower()}",
        "LNK_LIST": f"Ver {m['plural'].lower()}",
        "LNK_IMPORT_" + m["clave"].upper(): f"Importar {m['plural'].lower()}",
        "LBL_LIST_FORM_TITLE": f"Lista de {m['plural'].lower()}",
        "LBL_SEARCH_FORM_TITLE": f"Buscar {m['plural'].lower()}",
        "LBL_HOMEPAGE_TITLE": f"Mis {m['plural'].lower()}",
        "LBL_NEW_FORM_TITLE": f"{'Nueva' if fem else 'Nuevo'} {m['singular'].lower()}",
        "LBL_DEFAULT_SUBPANEL_TITLE": m["plural"],
        "LBL_EDITVIEW_PANEL1": "Datos",
    })
    for c in m["campos"]:
        e[etiqueta(c["nombre"])] = c["etiqueta"]
        if c["tipo"] == "relate":
            e[etiqueta(c["id"])] = c["etiqueta"] + " (ID)"
    for hijo, c, rel in hijos_de(m["clave"]):
        e[etiqueta(rel)] = hijo["plural"]
    if m.get("monitores"):
        e["LBL_MONITORES"] = "Monitores asignados"
    return CABECERA + GUARDA + f"\n$mod_strings = {php(e)};\n"


# --- Vistas --------------------------------------------------------------------

def fila(campos):
    return [c if c else "" for c in campos]


def gen_editview(m):
    paneles = [fila(f) if len(f) > 1 else [f[0]] for f in m["edicion"]]
    defs = {
        "templateMeta": {"maxColumns": "2",
                         "widths": [{"label": "10", "field": "30"}, {"label": "10", "field": "30"}]},
        "panels": {"default": paneles},
    }
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$viewdefs[$module_name]['EditView'] = {php(defs)};\n"


def gen_detailview(m):
    paneles = [fila(f) if len(f) > 1 else [f[0]] for f in m["edicion"]]
    if m.get("name_calculado"):
        paneles = [["name", ""]] + paneles
    paneles += [["assigned_user_name", "date_modified"]]
    defs = {
        "templateMeta": {"form": {"buttons": ["EDIT", "DUPLICATE", "DELETE"]}, "maxColumns": "2",
                         "widths": [{"label": "10", "field": "30"}, {"label": "10", "field": "30"}]},
        "panels": {"default": paneles},
    }
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$viewdefs[$module_name]['DetailView'] = {php(defs)};\n"


def campo(m, nombre):
    for c in m["campos"]:
        if c["nombre"] == nombre:
            return c
    return None


def gen_listview(m):
    cols = {}
    for i, n in enumerate(m["listado"]):
        lbl = "LBL_NAME" if n == "name" else etiqueta(n)
        d = {"width": "25%" if i == 0 else "15%", "label": lbl, "default": True}
        if n == "name":
            d["link"] = True
        c = campo(m, n)
        if c and c["tipo"] == "relate":
            d.update({"id": c["id"].upper(), "module": c["modulo"], "link": c["modulo"] in PROPIOS,
                      "related_fields": [c["id"]]})
        cols[n.upper()] = d
    cols["ASSIGNED_USER_NAME"] = {"width": "10%", "label": "LBL_ASSIGNED_TO_NAME", "module": "Employees",
                                  "id": "ASSIGNED_USER_ID", "default": False}
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$listViewDefs[$module_name] = {php(cols)};\n"


def gen_subpanel(m):
    """Columnas del módulo cuando se muestra como subpanel dentro de otro registro."""
    cols = {}
    for i, n in enumerate(m["subpanel"]):
        d = {"vname": "LBL_NAME" if n == "name" else etiqueta(n), "width": "25%" if i == 0 else "15%"}
        if i == 0:
            d["widget_class"] = "SubPanelDetailViewLink"
        c = campo(m, n)
        if c and c["tipo"] == "relate" and i > 0:
            d.update({"widget_class": "SubPanelDetailViewLink", "target_record_key": c["id"],
                      "target_module": c["modulo"]})
        cols[n] = d
    for c in m["campos"]:
        if c["tipo"] == "relate" and c["nombre"] in m["subpanel"]:
            cols[c["id"]] = {"usage": "query_only"}
    cols["edit_button"] = {"vname": "LBL_EDIT_BUTTON", "widget_class": "SubPanelEditButton",
                           "module": m["clave"], "width": "4%"}
    defs = {"top_buttons": [{"widget_class": "SubPanelTopCreateButton"}], "where": "", "list_fields": cols}
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$subpanel_layout = {php(defs)};\n"


def gen_subpaneldefs(m):
    """Subpaneles de la ficha: los registros hijos y, en Grupos, los monitores."""
    setup, orden = {}, 100
    for hijo, c, rel in hijos_de(m["clave"]):
        if not c.get("subpanel"):
            continue
        setup[rel] = {"order": orden, "module": hijo["clave"], "subpanel_name": "default", "sort_order": "desc",
                      "sort_by": "date_entered", "title_key": etiqueta(rel), "get_subpanel_data": rel,
                      "top_buttons": [{"widget_class": "SubPanelTopButtonQuickCreate"}]}
        orden += 10
    if m.get("monitores"):
        setup["monitores"] = {"order": 90, "module": "Users", "subpanel_name": "default", "sort_order": "asc",
                              "sort_by": "user_name", "title_key": "LBL_MONITORES", "get_subpanel_data": "monitores",
                              "top_buttons": [{"widget_class": "SubPanelTopSelectButton", "mode": "MultiSelect"}]}
    if not setup:
        return None
    return (CABECERA + f"\n$layout_defs['{m['clave']}'] = {php({'subpanel_setup': setup})};\n")


def gen_searchdefs(m):
    defs = {
        "templateMeta": {"maxColumns": "3", "maxColumnsBasic": "4",
                         "widths": {"label": "10", "field": "30"}},
        "layout": {"basic_search": ["name"], "advanced_search": m["busqueda"]},
    }
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$searchdefs[$module_name] = {php(defs)};\n"


def gen_searchfields(m):
    campos = {c: {"query_type": "default"} for c in m["busqueda"]}
    campos.setdefault("name", {"query_type": "default"})
    for c in m["campos"]:
        if c["tipo"] == "enum" and c["nombre"] in campos:
            campos[c["nombre"]]["options"] = c["lista"]
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$searchFields[$module_name] = {php(campos)};\n"


def gen_menu(m):
    k = m["clave"]
    return (CABECERA + GUARDA + f"""
global $mod_strings;
$module_menu = array();
if (ACLController::checkAccess('{k}', 'edit', true)) {{
    $module_menu[] = array('index.php?module={k}&action=EditView&return_module={k}&return_action=DetailView', $mod_strings['LNK_NEW_RECORD'], 'Add', '{k}');
}}
if (ACLController::checkAccess('{k}', 'list', true)) {{
    $module_menu[] = array('index.php?module={k}&action=index&return_module={k}&return_action=DetailView', $mod_strings['LNK_LIST'], 'View', '{k}');
}}
""")


# --- Relación grupos-monitores (muchos a muchos, RD05) ------------------------------

def gen_rel_monitores():
    dic = {
        "true_relationship_type": "many-to-many",
        "relationships": {REL_MONITORES: {
            "lhs_module": "ext_Grupos", "lhs_table": "ext_grupos", "lhs_key": "id",
            "rhs_module": "Users", "rhs_table": "users", "rhs_key": "id",
            "relationship_type": "many-to-many", "join_table": REL_MONITORES,
            "join_key_lhs": "grupo_id", "join_key_rhs": "user_id"}},
        "table": REL_MONITORES,
        "fields": [
            {"name": "id", "type": "varchar", "len": 36},
            {"name": "date_modified", "type": "datetime"},
            {"name": "deleted", "type": "bool", "len": "1", "default": "0", "required": True},
            {"name": "grupo_id", "type": "varchar", "len": 36},
            {"name": "user_id", "type": "varchar", "len": 36},
        ],
        "indices": [
            {"name": "ext_grupos_users_pk", "type": "primary", "fields": ["id"]},
            {"name": "idx_ext_grupos_users_grupo", "type": "index", "fields": ["grupo_id"]},
            {"name": "idx_ext_grupos_users_user", "type": "index", "fields": ["user_id"]},
        ],
    }
    return CABECERA + f"\n$dictionary['{REL_MONITORES}'] = {php(dic)};\n"


def gen_vardefs_users():
    link = {"name": "ext_grupos", "vname": "LBL_EXT_GRUPOS", "type": "link", "relationship": REL_MONITORES,
            "source": "non-db", "module": "ext_Grupos", "bean_name": "ext_Grupos"}
    return CABECERA + f"\n$dictionary['User']['fields']['ext_grupos'] = {php(link)};\n"


# --- Ficheros de la aplicación y manifest --------------------------------------

def gen_idioma_app():
    lineas = [CABECERA]
    for m in MODULOS:
        lineas.append(f"$app_list_strings['moduleList']['{m['clave']}'] = {php(m['plural'])};")
        lineas.append(f"$app_list_strings['moduleListSingular']['{m['clave']}'] = {php(m['singular'])};")
    for nombre, valores in LISTAS.items():
        lineas.append(f"$app_list_strings['{nombre}'] = {php(valores)};")
    return "\n".join(lineas) + "\n"


def gen_idioma_nucleo(modulo):
    e = {}
    if modulo == "Users":
        e["LBL_EXT_GRUPOS"] = "Grupos asignados"
    for c in CAMPOS_NUCLEO:
        if c["modulo"] == modulo:
            e[etiqueta(c["nombre"])] = c["etiqueta"]
    lineas = [CABECERA] + [f"$mod_strings[{php(k)}] = {php(v)};" for k, v in e.items()]
    return "\n".join(lineas) + "\n"


SEGURIDAD = "custom/include/Extraescolares/Seguridad.php"


def hooks_seguridad():
    """Vinculación de cada registro a los grupos de seguridad de su grupo (Seguridad.php)."""
    hooks = [{"module": m["clave"], "hook": "after_save", "order": 90,
              "description": "Permisos por grupo (RF07)", "file": SEGURIDAD, "class": "SeguridadHooks",
              "function": "despuesDeGuardar"}
             for m in MODULOS if m["clave"] != "ext_Actividades"]
    for evento, funcion in (("after_relationship_add", "monitorAnadido"),
                            ("after_relationship_delete", "monitorRetirado")):
        hooks.append({"module": "ext_Grupos", "hook": evento, "order": 90,
                      "description": "Monitores del grupo de seguridad (RF07, OCL06)", "file": SEGURIDAD,
                      "class": "SeguridadHooks", "function": funcion})
    return hooks


def gen_manifest():
    v = PAQUETE
    manifest = {
        "acceptable_sugar_versions": {"regex_matches": [".*"]},
        "acceptable_sugar_flavors": ["CE"],
        "author": v["autor"],
        "description": v["descripcion"],
        "icon": "",
        "is_uninstallable": True,
        "name": v["nombre"],
        "published_date": date.today().isoformat(),
        "type": "module",
        "version": v["version"],
        "remove_tables": "prompt",
    }
    nucleo = sorted({c["modulo"] for c in CAMPOS_NUCLEO} | {"Users"})
    installdefs = {
        "id": v["id"],
        "beans": [{"module": m["clave"], "class": m["clave"],
                   "path": f"modules/{m['clave']}/{m['clave']}.php", "tab": True} for m in MODULOS],
        "layoutdefs": [],
        "relationships": [{"meta_data": f"<basepath>/SugarModules/relationships/relationships/{REL_MONITORES}MetaData.php"}],
        "vardefs": [{"from": "<basepath>/SugarModules/relationships/vardefs/Users.php", "to_module": "Users"}],
        "copy": ([{"from": f"<basepath>/SugarModules/modules/{m['clave']}", "to": f"modules/{m['clave']}"}
                  for m in MODULOS]
                 + [{"from": "<basepath>/SugarModules/include/Extraescolares", "to": "custom/include/Extraescolares"}]),
        "language": ([{"from": f"<basepath>/SugarModules/language/application/{i}.lang.php",
                       "to_module": "application", "language": i} for i in IDIOMAS]
                     + [{"from": f"<basepath>/SugarModules/language/modules/{n}/{i}.lang.php",
                         "to_module": n, "language": i} for n in nucleo for i in IDIOMAS]),
        "custom_fields": [{"name": c["nombre"], "label": etiqueta(c["nombre"]), "type": c["tipo"],
                           "module": c["modulo"], "ext1": c["lista"], "default_value": "", "required": False,
                           "audited": False, "mass_update": True, "reportable": True, "importable": "true",
                           "len": 100}
                          for c in CAMPOS_NUCLEO],
        "logic_hooks": ([{"module": m["clave"], "hook": h["evento"], "order": h["orden"],
                          "description": h["descripcion"], "file": f"modules/{m['clave']}/{h['fichero']}",
                          "class": h["clase"], "function": h["funcion"]}
                         for m in MODULOS for h in m["hooks"]]
                        + hooks_seguridad()),
    }
    return (CABECERA + f"\n$manifest = {php(manifest)};\n\n$installdefs = {php(installdefs)};\n")


def main():
    if BUILD.exists():
        shutil.rmtree(BUILD)
    sm = DESTINO / "SugarModules"
    for m in MODULOS:
        d = sm / "modules" / m["clave"]
        escribir(d / f"{m['clave']}_sugar.php", gen_bean_sugar(m))
        escribir(d / f"{m['clave']}.php", gen_bean(m))
        escribir(d / "vardefs.php", gen_vardefs(m))
        escribir(d / "Menu.php", gen_menu(m))
        for i in IDIOMAS:
            escribir(d / "language" / f"{i}.lang.php", gen_idioma(m))
        escribir(d / "metadata" / "editviewdefs.php", gen_editview(m))
        escribir(d / "metadata" / "detailviewdefs.php", gen_detailview(m))
        escribir(d / "metadata" / "listviewdefs.php", gen_listview(m))
        escribir(d / "metadata" / "searchdefs.php", gen_searchdefs(m))
        escribir(d / "metadata" / "SearchFields.php", gen_searchfields(m))
        escribir(d / "metadata" / "subpanels" / "default.php", gen_subpanel(m))
        sub = gen_subpaneldefs(m)
        if sub:
            escribir(d / "metadata" / "subpaneldefs.php", sub)
        # Código escrito a mano para este módulo
        propio = SRC / "modules" / m["clave"]
        if propio.exists():
            shutil.copytree(propio, d, dirs_exist_ok=True)
    for i in IDIOMAS:
        escribir(sm / "language" / "application" / f"{i}.lang.php", gen_idioma_app())
        for n in sorted({c["modulo"] for c in CAMPOS_NUCLEO} | {"Users"}):
            escribir(sm / "language" / "modules" / n / f"{i}.lang.php", gen_idioma_nucleo(n))
    escribir(sm / "relationships" / "relationships" / f"{REL_MONITORES}MetaData.php", gen_rel_monitores())
    escribir(sm / "relationships" / "vardefs" / "Users.php", gen_vardefs_users())
    shutil.copytree(SRC / "include" / "Extraescolares", sm / "include" / "Extraescolares")
    shutil.copytree(SRC / "scripts", DESTINO / "scripts")
    escribir(DESTINO / "manifest.php", gen_manifest())

    zip_ruta = BUILD / f"{PAQUETE['id']}-{PAQUETE['version']}.zip"
    with zipfile.ZipFile(zip_ruta, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(DESTINO.rglob("*")):
            if f.is_file():
                z.write(f, f.relative_to(DESTINO).as_posix())
    print(zip_ruta, f"({len(MODULOS)} módulos)")


if __name__ == "__main__":
    main()
