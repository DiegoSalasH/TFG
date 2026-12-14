"""Definición de los módulos del paquete «Gestión de Extraescolares».

Es la traducción a SuiteCRM del diseño lógico (capítulo 5.3 de la memoria) y
del diccionario de datos (Anexo A). `generar_paquete.py` lee este fichero y
produce el paquete instalable.

Cada módulo:
    clave       nombre del módulo en SuiteCRM (prefijo ext_, D-11)
    tabla       tabla de la base de datos
    singular / plural   etiquetas en la interfaz
    campos      lista de campos propios (los comunes de SuiteCRM los añade la
                plantilla «basic»: id, name, date_entered, date_modified,
                created_by, modified_user_id, description, deleted, assigned_user_id)
    name_calculado      True si el hook compone «name» (no se edita a mano)
    edicion     filas del formulario (también la vista de detalle)
    listado     columnas de la vista de lista
    subpanel    columnas del subpanel cuando el módulo aparece dentro de otro
    busqueda    campos del filtro
    indices     índices compuestos (Tabla «Consultas frecuentes» de la memoria)
    hooks       logic hooks escritos a mano (src/modules/<clave>/)

Tipos de campo: varchar, text, date, time, datetime, int, enum y relate.
Un campo relate es una clave ajena: crea la columna `id` (CHAR(36)), el campo
visible `nombre` (no se guarda) y la relación de uno a muchos. Si el módulo
apuntado es del paquete y `subpanel=True`, su ficha muestra un subpanel.
`auditado=True` activa la auditoría de SuiteCRM en ese campo (D-09).
`obligatorio=True` lo exige el formulario; los campos que rellena el hook
(autor, hora de registro...) no son obligatorios en el formulario, pero el
hook garantiza que nunca quedan vacíos.
"""

# Listas desplegables (Tabla de enumeraciones del apartado 5.2). Clave interna -> etiqueta.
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
    "ext_relacion_list": {
        "": "",
        "madre": "Madre",
        "padre": "Padre",
        "tutor_legal": "Tutor legal",
        "otro_familiar": "Otro familiar",
        "otra": "Otra persona",
    },
    "ext_tipo_autorizacion_list": {"responsable_legal": "Responsable legal", "recogida": "Recogida"},
    "ext_estado_autorizacion_list": {"activa": "Activa", "revocada": "Revocada"},
    "ext_estado_inscripcion_list": {"activa": "Activa", "cancelada": "Cancelada"},
    "ext_estado_sesion_list": {"programada": "Programada", "publicada": "Publicada", "cerrada": "Cerrada"},
    "ext_estado_asistencia_list": {
        "presente": "Presente",
        "ausente": "Ausente",
        "retraso": "Retraso",
        "ausencia_justificada": "Ausencia justificada",
    },
    "ext_resultado_entrega_list": {"confirmada": "Confirmada", "bloqueada": "Bloqueada", "escalada": "Escalada"},
    "ext_tipo_incidencia_list": {
        "salud": "Salud",
        "conducta": "Conducta",
        "accidente": "Accidente",
        "recogida": "Recogida",
        "otra": "Otra",
    },
    "ext_prioridad_list": {"baja": "Baja", "media": "Media", "alta": "Alta"},
    "ext_estado_incidencia_list": {
        "abierta": "Abierta",
        "en_curso": "En curso",
        "escalada": "Escalada",
        "cerrada": "Cerrada",
    },
    "ext_canal_list": {"email": "Correo electrónico", "telefono": "Teléfono", "presencial": "Presencial"},
    "ext_estado_comunicacion_list": {"preparada": "Preparada", "enviada": "Enviada", "con_acuse": "Con acuse"},
}


def relate(nombre, id_, modulo, etiqueta, **extra):
    """Clave ajena: columna `id_` y campo visible `nombre` hacia `modulo`."""
    return {"nombre": nombre, "id": id_, "tipo": "relate", "modulo": modulo, "etiqueta": etiqueta, **extra}


def hook(clase, descripcion, evento="before_save", funcion="antesDeGuardar", orden=10):
    return {"evento": evento, "orden": orden, "clase": clase, "fichero": f"{clase}.php",
            "funcion": funcion, "descripcion": descripcion}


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
        "subpanel": ["name", "curso_escolar"],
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
        "subpanel": ["name", "codigo", "curso"],
        "busqueda": ["name", "codigo", "curso"],
        "hooks": [hook("AlumnosHooks", "Nombre completo y código único (RD01)")],
    },
    {
        "clave": "ext_Autorizaciones",
        "tabla": "ext_autorizaciones",
        "singular": "Autorización",
        "plural": "Autorizaciones",
        "femenino": True,
        "campos": [
            relate("alumno_name", "alumno_id", "ext_Alumnos", "Alumno", obligatorio=True, subpanel=True),
            relate("contact_name", "contact_id", "Contacts", "Persona autorizada", obligatorio=True),
            {"nombre": "tipo", "tipo": "enum", "lista": "ext_tipo_autorizacion_list", "etiqueta": "Tipo",
             "obligatorio": True, "auditado": True, "defecto": "recogida"},
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_autorizacion_list", "etiqueta": "Estado",
             "obligatorio": True, "auditado": True, "defecto": "activa"},
            {"nombre": "valida_desde", "tipo": "date", "etiqueta": "Válida desde", "obligatorio": True,
             "auditado": True},
            {"nombre": "valida_hasta", "tipo": "date", "etiqueta": "Válida hasta", "obligatorio": True,
             "auditado": True},
            {"nombre": "metodo_comprobacion", "tipo": "varchar", "len": 100,
             "etiqueta": "Método de comprobación de la identidad", "obligatorio": True,
             "ayuda": "Cómo se comprobó la identidad. No se guarda ninguna copia del documento (RNF02)."},
        ],
        "name_calculado": True,
        "edicion": [["alumno_name", "contact_name"], ["tipo", "estado"], ["valida_desde", "valida_hasta"],
                    ["metodo_comprobacion", ""], ["description"]],
        "listado": ["name", "alumno_name", "contact_name", "tipo", "estado", "valida_hasta"],
        "subpanel": ["name", "contact_name", "tipo", "estado", "valida_desde", "valida_hasta"],
        "busqueda": ["alumno_name", "contact_name", "tipo", "estado"],
        "indices": [["alumno_id", "contact_id", "estado"]],
        "hooks": [hook("AutorizacionesHooks", "Periodo válido (OCL01) y nombre")],
    },
    {
        "clave": "ext_Grupos",
        "tabla": "ext_grupos",
        "singular": "Grupo",
        "plural": "Grupos",
        "etiqueta_name": "Nombre del grupo",
        "campos": [
            relate("actividad_name", "actividad_id", "ext_Actividades", "Actividad", obligatorio=True,
                   subpanel=True),
            {"nombre": "horario", "tipo": "varchar", "len": 100, "etiqueta": "Horario",
             "ayuda": "Por ejemplo, lunes y miércoles de 16:30 a 17:30"},
            {"nombre": "plazas", "tipo": "int", "etiqueta": "Plazas", "obligatorio": True},
        ],
        "edicion": [["name", "actividad_name"], ["horario", "plazas"], ["description"]],
        "listado": ["name", "actividad_name", "horario", "plazas"],
        "subpanel": ["name", "horario", "plazas"],
        "busqueda": ["name", "actividad_name"],
        # Monitores asignados: relación de muchos a muchos con Users (tabla ext_grupos_users, RD05)
        "monitores": True,
        "hooks": [hook("GruposHooks", "Plazas positivas (RD02)")],
    },
    {
        "clave": "ext_Inscripciones",
        "tabla": "ext_inscripciones",
        "singular": "Inscripción",
        "plural": "Inscripciones",
        "femenino": True,
        "campos": [
            relate("alumno_name", "alumno_id", "ext_Alumnos", "Alumno", obligatorio=True, subpanel=True),
            relate("grupo_name", "grupo_id", "ext_Grupos", "Grupo", obligatorio=True, subpanel=True),
            {"nombre": "fecha_alta", "tipo": "date", "etiqueta": "Fecha de alta", "obligatorio": True},
            {"nombre": "fecha_baja", "tipo": "date", "etiqueta": "Fecha de baja", "auditado": True},
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_inscripcion_list", "etiqueta": "Estado",
             "obligatorio": True, "auditado": True, "defecto": "activa"},
        ],
        "name_calculado": True,
        "edicion": [["alumno_name", "grupo_name"], ["fecha_alta", "fecha_baja"], ["estado", ""], ["description"]],
        "listado": ["name", "alumno_name", "grupo_name", "estado", "fecha_alta"],
        "subpanel": ["name", "alumno_name", "grupo_name", "estado", "fecha_alta"],
        "busqueda": ["alumno_name", "grupo_name", "estado"],
        "indices": [["grupo_id", "estado", "deleted"]],
        "hooks": [hook("InscripcionesHooks", "Periodo válido (RD03), una inscripción activa (RD04) y nombre")],
    },
    {
        "clave": "ext_Sesiones",
        "tabla": "ext_sesiones",
        "singular": "Sesión",
        "plural": "Sesiones",
        "femenino": True,
        "campos": [
            relate("grupo_name", "grupo_id", "ext_Grupos", "Grupo", obligatorio=True, subpanel=True),
            {"nombre": "fecha", "tipo": "date", "etiqueta": "Fecha", "obligatorio": True},
            {"nombre": "hora_inicio", "tipo": "time", "etiqueta": "Hora de inicio", "obligatorio": True},
            {"nombre": "hora_fin", "tipo": "time", "etiqueta": "Hora de fin", "obligatorio": True},
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_sesion_list", "etiqueta": "Estado",
             "obligatorio": True, "defecto": "programada"},
        ],
        "name_calculado": True,
        "edicion": [["grupo_name", "fecha"], ["hora_inicio", "hora_fin"], ["estado", ""], ["description"]],
        "listado": ["name", "grupo_name", "fecha", "hora_inicio", "estado"],
        "subpanel": ["name", "fecha", "hora_inicio", "hora_fin", "estado"],
        "busqueda": ["grupo_name", "fecha", "estado"],
        "hooks": [hook("SesionesHooks", "Intervalo válido (OCL07) y nombre")],
    },
    {
        "clave": "ext_Asistencias",
        "tabla": "ext_asistencias",
        "singular": "Asistencia",
        "plural": "Asistencias",
        "femenino": True,
        "campos": [
            relate("sesion_name", "sesion_id", "ext_Sesiones", "Sesión", obligatorio=True, subpanel=True),
            relate("alumno_name", "alumno_id", "ext_Alumnos", "Alumno", obligatorio=True, subpanel=True),
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_asistencia_list", "etiqueta": "Estado",
             "obligatorio": True, "auditado": True, "defecto": "presente"},
            {"nombre": "hora_registro", "tipo": "datetime", "etiqueta": "Hora de registro"},
            {"nombre": "motivo", "tipo": "varchar", "len": 255, "etiqueta": "Motivo", "auditado": True,
             "ayuda": "Obligatorio en retrasos, ausencias justificadas y correcciones"},
            relate("registrada_por_name", "registrada_por", "Users", "Registrada por"),
        ],
        "name_calculado": True,
        "edicion": [["sesion_name", "alumno_name"], ["estado", "motivo"], ["hora_registro", "registrada_por_name"],
                    ["description"]],
        "listado": ["name", "sesion_name", "alumno_name", "estado", "hora_registro"],
        "subpanel": ["alumno_name", "sesion_name", "estado", "motivo", "hora_registro"],
        "busqueda": ["sesion_name", "alumno_name", "estado"],
        "hooks": [hook("AsistenciasHooks", "Alumno inscrito (RD06), registro único (OCL03), motivo y autor")],
    },
    {
        "clave": "ext_Entregas",
        "tabla": "ext_entregas",
        "singular": "Entrega",
        "plural": "Entregas",
        "femenino": True,
        "campos": [
            relate("sesion_name", "sesion_id", "ext_Sesiones", "Sesión", obligatorio=True, subpanel=True),
            relate("alumno_name", "alumno_id", "ext_Alumnos", "Alumno", obligatorio=True, subpanel=True),
            relate("receptor_name", "receptor_id", "Contacts", "Persona que recoge", auditado=True),
            relate("autorizacion_name", "autorizacion_id", "ext_Autorizaciones", "Autorización aplicada",
                   auditado=True, subpanel=True),
            relate("responsable_name", "responsable_id", "Users", "Monitor responsable"),
            {"nombre": "hora_entrega", "tipo": "datetime", "etiqueta": "Hora de entrega"},
            {"nombre": "resultado", "tipo": "enum", "lista": "ext_resultado_entrega_list", "etiqueta": "Resultado",
             "obligatorio": True, "auditado": True, "defecto": "confirmada"},
            {"nombre": "observaciones", "tipo": "text", "etiqueta": "Observaciones de la entrega"},
        ],
        "name_calculado": True,
        "edicion": [["sesion_name", "alumno_name"], ["receptor_name", "resultado"],
                    ["autorizacion_name", "responsable_name"], ["hora_entrega", ""], ["observaciones"]],
        "listado": ["name", "sesion_name", "alumno_name", "receptor_name", "resultado", "hora_entrega"],
        "subpanel": ["alumno_name", "receptor_name", "resultado", "hora_entrega"],
        "busqueda": ["sesion_name", "alumno_name", "resultado"],
        "hooks": [
            hook("EntregasHooks", "Autorización vigente (OCL02, RD07), alumno inscrito (RD06), una confirmada (OCL04)"),
            hook("EntregasHooks", "Escalado de las entregas bloqueadas", evento="after_save",
                 funcion="despuesDeGuardar"),
        ],
    },
    {
        "clave": "ext_Incidencias",
        "tabla": "ext_incidencias",
        "singular": "Incidencia",
        "plural": "Incidencias",
        "femenino": True,
        "campos": [
            relate("alumno_name", "alumno_id", "ext_Alumnos", "Alumno", subpanel=True),
            relate("sesion_name", "sesion_id", "ext_Sesiones", "Sesión", subpanel=True),
            {"nombre": "tipo", "tipo": "enum", "lista": "ext_tipo_incidencia_list", "etiqueta": "Tipo",
             "obligatorio": True, "defecto": "otra"},
            {"nombre": "prioridad", "tipo": "enum", "lista": "ext_prioridad_list", "etiqueta": "Prioridad",
             "obligatorio": True, "auditado": True, "defecto": "media"},
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_incidencia_list", "etiqueta": "Estado",
             "obligatorio": True, "auditado": True, "defecto": "abierta"},
            {"nombre": "descripcion", "tipo": "text", "etiqueta": "Descripción de lo ocurrido", "obligatorio": True,
             "ayuda": "Hechos objetivos, sin más datos de salud de los necesarios (RNF02)"},
            {"nombre": "fecha_hora", "tipo": "datetime", "etiqueta": "Fecha y hora"},
            relate("responsable_name", "responsable_id", "Users", "Responsable del seguimiento", auditado=True),
        ],
        "name_calculado": True,
        "edicion": [["alumno_name", "sesion_name"], ["tipo", "prioridad"], ["estado", "responsable_name"],
                    ["fecha_hora", ""], ["descripcion"]],
        "listado": ["name", "alumno_name", "tipo", "prioridad", "estado", "fecha_hora"],
        "subpanel": ["name", "tipo", "prioridad", "estado", "fecha_hora"],
        "busqueda": ["alumno_name", "tipo", "prioridad", "estado"],
        "indices": [["estado", "prioridad"]],
        "hooks": [hook("IncidenciasHooks", "Alumno o sesión (RD08), cierre completo (OCL05) y escalado")],
    },
    {
        "clave": "ext_Actuaciones",
        "tabla": "ext_actuaciones",
        "singular": "Actuación",
        "plural": "Actuaciones",
        "femenino": True,
        "campos": [
            relate("incidencia_name", "incidencia_id", "ext_Incidencias", "Incidencia", obligatorio=True,
                   subpanel=True),
            {"nombre": "descripcion", "tipo": "text", "etiqueta": "Actuación realizada", "obligatorio": True},
            {"nombre": "fecha_hora", "tipo": "datetime", "etiqueta": "Fecha y hora"},
            relate("autor_name", "autor_id", "Users", "Autor"),
        ],
        "name_calculado": True,
        "edicion": [["incidencia_name", ""], ["fecha_hora", "autor_name"], ["descripcion"]],
        "listado": ["name", "incidencia_name", "fecha_hora", "autor_name"],
        "subpanel": ["name", "fecha_hora", "autor_name"],
        "busqueda": ["incidencia_name"],
        "hooks": [hook("ActuacionesHooks", "Autor, fecha y nombre")],
    },
    {
        "clave": "ext_Comunicaciones",
        "tabla": "ext_comunicaciones",
        "singular": "Comunicación",
        "plural": "Comunicaciones",
        "femenino": True,
        "campos": [
            relate("incidencia_name", "incidencia_id", "ext_Incidencias", "Incidencia", obligatorio=True,
                   subpanel=True),
            relate("destinatario_name", "destinatario_id", "Contacts", "Destinatario"),
            {"nombre": "canal", "tipo": "enum", "lista": "ext_canal_list", "etiqueta": "Canal",
             "obligatorio": True, "defecto": "telefono"},
            {"nombre": "estado", "tipo": "enum", "lista": "ext_estado_comunicacion_list", "etiqueta": "Estado",
             "obligatorio": True, "defecto": "preparada"},
            {"nombre": "enviada_en", "tipo": "datetime", "etiqueta": "Enviada el"},
            {"nombre": "acuse_en", "tipo": "datetime", "etiqueta": "Acuse el"},
            relate("enviada_por_name", "enviada_por", "Users", "Enviada por"),
        ],
        "name_calculado": True,
        "edicion": [["incidencia_name", "destinatario_name"], ["canal", "estado"], ["enviada_en", "acuse_en"],
                    ["enviada_por_name", ""], ["description"]],
        "listado": ["name", "incidencia_name", "destinatario_name", "canal", "estado", "enviada_en"],
        "subpanel": ["name", "destinatario_name", "canal", "estado", "enviada_en"],
        "busqueda": ["incidencia_name", "estado"],
        "hooks": [hook("ComunicacionesHooks", "Destinatario autorizado e incidencia (OCL08), envío y acuse")],
    },
]

# Campo añadido a un módulo del núcleo (se guarda en contacts_cstm)
CAMPOS_NUCLEO = [
    {"modulo": "Contacts", "nombre": "relacion_c", "tipo": "enum", "lista": "ext_relacion_list",
     "etiqueta": "Relación con el alumno"},
]

PAQUETE = {
    "id": "GestionExtraescolares",
    "nombre": "Gestión de Extraescolares",
    "descripcion": "Módulos para el control de asistencia, custodia e incidencias de actividades extraescolares (TFG FIB-UPC).",
    "autor": "Diego Salas",
    "version": "0.2.0",
}
