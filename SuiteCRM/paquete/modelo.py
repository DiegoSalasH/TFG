"""Definición de los módulos del paquete «Gestión de Extraescolares».

Es la traducción a SuiteCRM del diseño lógico (capítulo 5.3 de la memoria).
`generar_paquete.py` lee este fichero y produce el paquete instalable.

Cada módulo:
    clave       nombre del módulo en SuiteCRM (prefijo ext_, D-11)
    tabla       tabla de la base de datos
    singular / plural   etiquetas en la interfaz
    campos      lista de campos propios (los comunes de SuiteCRM los añade la
                plantilla «basic»: id, name, date_entered, date_modified,
                created_by, modified_user_id, description, deleted, assigned_user_id)
    listado     campos visibles en la vista de lista
    busqueda    campos del filtro
    hooks       logic hooks escritos a mano (src/modules/<clave>/)

Tipos de campo admitidos: varchar, text, date, int, enum.
`auditado=True` activa la auditoría de SuiteCRM en ese campo (D-09).
"""

# Listas desplegables (Tabla 46 de la memoria). Clave interna -> etiqueta.
LISTAS = {
    "ext_curso_list": {
        "": "",
        "1P": "1.º de primaria",
        "2P": "2.º de primaria",
        "3P": "3.º de primaria",
        "4P": "4.º de primaria",
        "5P": "5.º de primaria",
        "6P": "6.º de primaria",
    },
}

MODULOS = [
    {
        "clave": "ext_Actividades",
        "tabla": "ext_actividades",
        "singular": "Actividad",
        "plural": "Actividades",
        "etiqueta_name": "Nombre de la actividad",
        "campos": [
            {"nombre": "curso_escolar", "tipo": "varchar", "len": 9, "etiqueta": "Curso escolar",
             "ayuda": "Formato 2026-2027"},
            {"nombre": "entidad_organizadora", "tipo": "varchar", "len": 150, "etiqueta": "Entidad organizadora"},
        ],
        "edicion": [["name", "curso_escolar"], ["entidad_organizadora", ""], ["description"]],
        "listado": ["name", "curso_escolar", "entidad_organizadora"],
        "busqueda": ["name", "curso_escolar"],
        "hooks": [],
    },
    {
        "clave": "ext_Alumnos",
        "tabla": "ext_alumnos",
        "singular": "Alumno",
        "plural": "Alumnos",
        "etiqueta_name": "Nombre completo",
        "campos": [
            {"nombre": "codigo", "tipo": "varchar", "len": 20, "etiqueta": "Código del alumno",
             "obligatorio": True, "indice": True},
            {"nombre": "nombre", "tipo": "varchar", "len": 100, "etiqueta": "Nombre", "obligatorio": True},
            {"nombre": "apellidos", "tipo": "varchar", "len": 150, "etiqueta": "Apellidos", "obligatorio": True},
            {"nombre": "fecha_nacimiento", "tipo": "date", "etiqueta": "Fecha de nacimiento"},
            {"nombre": "curso", "tipo": "enum", "lista": "ext_curso_list", "etiqueta": "Curso", "auditado": True},
        ],
        # «name» lo rellena el hook (apellidos, nombre), así que no se edita a mano
        "name_calculado": True,
        "edicion": [["codigo", "curso"], ["nombre", "apellidos"], ["fecha_nacimiento", ""], ["description"]],
        "listado": ["name", "codigo", "curso"],
        "busqueda": ["name", "codigo", "curso"],
        "hooks": [
            {"evento": "before_save", "orden": 10, "clase": "AlumnosHooks", "fichero": "AlumnosHooks.php",
             "funcion": "antesDeGuardar", "descripcion": "Nombre completo y código único"},
        ],
    },
]

PAQUETE = {
    "id": "GestionExtraescolares",
    "nombre": "Gestión de Extraescolares",
    "descripcion": "Módulos para el control de asistencia, custodia e incidencias de actividades extraescolares (TFG FIB-UPC).",
    "autor": "Diego Salas",
    "version": "0.1.0",
}
