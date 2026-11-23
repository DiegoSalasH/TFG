"""Genera el paquete instalable de SuiteCRM «Gestión de Extraescolares».

Uso: python SuiteCRM/paquete/generar_paquete.py
Salida: SuiteCRM/paquete/build/GestionExtraescolares/ y GestionExtraescolares-<versión>.zip

El paquete tiene la misma estructura que uno exportado con Module Builder:
    manifest.php
    SugarModules/modules/<módulo>/...      (bean, vardefs, idioma, vistas, menú)
    SugarModules/language/application/...  (nombres de módulo y listas)
Los ficheros escritos a mano (logic hooks) están en src/ y se copian tal cual.
No se edita nada de build/: se cambia modelo.py o src/ y se vuelve a generar.
"""

import shutil
import zipfile
from datetime import date
from pathlib import Path

from modelo import LISTAS, MODULOS, PAQUETE

AQUI = Path(__file__).resolve().parent
SRC = AQUI / "src"
BUILD = AQUI / "build"
DESTINO = BUILD / PAQUETE["id"]
IDIOMAS = ["en_us", "es_ES"]  # la instancia usa en_us; las etiquetas son en castellano en ambos

CABECERA = "<?php\n// Generado por SuiteCRM/paquete/generar_paquete.py a partir de modelo.py. No editar a mano.\n"
GUARDA = "if (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n"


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


# --- Ficheros de cada módulo -------------------------------------------------

def vardef(c):
    d = {"name": c["nombre"], "vname": etiqueta(c["nombre"]), "type": c["tipo"]}
    if c["tipo"] == "varchar":
        d["len"] = c.get("len", 255)
    if c["tipo"] == "enum":
        d["options"] = c["lista"]
        d["len"] = 100
    if c["tipo"] == "int":
        d["len"] = 11
    d["required"] = c.get("obligatorio", False)
    d["audited"] = c.get("auditado", False)
    d["massupdate"] = c["tipo"] == "enum"
    d["importable"] = "true"
    d["reportable"] = True
    if c.get("ayuda"):
        d["help"] = c["ayuda"]
    return d


def gen_vardefs(m):
    campos = {c["nombre"]: vardef(c) for c in m["campos"]}
    if m.get("name_calculado"):
        # «name» se calcula en el hook: no es obligatorio en el formulario
        campos["name"] = {"name": "name", "vname": "LBL_NAME", "type": "name", "dbType": "varchar",
                          "len": 255, "required": False, "unified_search": True, "full_text_search": {"boost": 3},
                          "importable": "false", "massupdate": False}
    indices = [{"name": f"idx_{m['tabla']}_{c['nombre']}", "type": "index", "fields": [c["nombre"]]}
               for c in m["campos"] if c.get("indice")]
    dic = {
        "table": m["tabla"],
        "audited": True,
        "inline_edit": True,
        "duplicate_merge": True,
        "fields": campos,
        "relationships": {},
        "indices": indices,
        "optimistic_locking": True,
        "unified_search": True,
    }
    return (CABECERA + GUARDA
            + f"\n$dictionary['{m['clave']}'] = {php(dic)};\n\n"
            + "if (!class_exists('VardefManager')) {\n    require_once 'include/SugarObjects/VardefManager.php';\n}\n"
            + f"VardefManager::createVardef('{m['clave']}', '{m['clave']}', array('basic', 'assignable', 'security_groups'));\n")


def gen_bean_sugar(m):
    props = "\n".join(f"    public ${c['nombre']};" for c in m["campos"])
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
        "LBL_NEW_FORM_TITLE": f"Nuevo {m['singular'].lower()}",
        "LBL_DEFAULT_SUBPANEL_TITLE": m["plural"],
        "LBL_EDITVIEW_PANEL1": "Datos",
    })
    for c in m["campos"]:
        e[etiqueta(c["nombre"])] = c["etiqueta"]
    return CABECERA + GUARDA + f"\n$mod_strings = {php(e)};\n"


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


def gen_listview(m):
    cols = {}
    for i, c in enumerate(m["listado"]):
        lbl = "LBL_NAME" if c == "name" else etiqueta(c)
        d = {"width": "30%" if i == 0 else "15%", "label": lbl, "default": True}
        if c == "name":
            d["link"] = True
        cols[c.upper()] = d
    cols["ASSIGNED_USER_NAME"] = {"width": "10%", "label": "LBL_ASSIGNED_TO_NAME", "module": "Employees",
                                  "id": "ASSIGNED_USER_ID", "default": False}
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$listViewDefs[$module_name] = {php(cols)};\n"


def gen_searchdefs(m):
    defs = {
        "templateMeta": {"maxColumns": "3", "maxColumnsBasic": "4",
                         "widths": {"label": "10", "field": "30"}},
        "layout": {"basic_search": ["name"], "advanced_search": m["busqueda"]},
    }
    return CABECERA + f"\n$module_name = '{m['clave']}';\n$searchdefs[$module_name] = {php(defs)};\n"


def gen_searchfields(m):
    campos = {c: {"query_type": "default"} for c in m["busqueda"]}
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


# --- Ficheros de la aplicación y manifest --------------------------------------

def gen_idioma_app():
    lineas = [CABECERA]
    for m in MODULOS:
        lineas.append(f"$app_list_strings['moduleList']['{m['clave']}'] = {php(m['plural'])};")
        lineas.append(f"$app_list_strings['moduleListSingular']['{m['clave']}'] = {php(m['singular'])};")
    for nombre, valores in LISTAS.items():
        lineas.append(f"$app_list_strings['{nombre}'] = {php(valores)};")
    return "\n".join(lineas) + "\n"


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
    installdefs = {
        "id": v["id"],
        "beans": [{"module": m["clave"], "class": m["clave"],
                   "path": f"modules/{m['clave']}/{m['clave']}.php", "tab": True} for m in MODULOS],
        "layoutdefs": [],
        "relationships": [],
        "copy": [{"from": f"<basepath>/SugarModules/modules/{m['clave']}", "to": f"modules/{m['clave']}"}
                 for m in MODULOS],
        "language": [{"from": f"<basepath>/SugarModules/language/application/{i}.lang.php",
                      "to_module": "application", "language": i} for i in IDIOMAS],
        "logic_hooks": [{"module": m["clave"], "hook": h["evento"], "order": h["orden"],
                         "description": h["descripcion"], "file": f"modules/{m['clave']}/{h['fichero']}",
                         "class": h["clase"], "function": h["funcion"]}
                        for m in MODULOS for h in m["hooks"]],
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
        # Código escrito a mano para este módulo
        propio = SRC / "modules" / m["clave"]
        if propio.exists():
            shutil.copytree(propio, d, dirs_exist_ok=True)
    for i in IDIOMAS:
        escribir(sm / "language" / "application" / f"{i}.lang.php", gen_idioma_app())
    escribir(DESTINO / "manifest.php", gen_manifest())

    zip_ruta = BUILD / f"{PAQUETE['id']}-{PAQUETE['version']}.zip"
    with zipfile.ZipFile(zip_ruta, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(DESTINO.rglob("*")):
            if f.is_file():
                z.write(f, f.relative_to(DESTINO).as_posix())
    print(zip_ruta, f"({len(MODULOS)} módulos)")


if __name__ == "__main__":
    main()
