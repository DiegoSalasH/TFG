"""Figura 4: modelo conceptual de asistencia, custodia e incidencias (capítulo 4).

Es el modelo de la especificación: solo las siete entidades del diccionario
(Tabla 32), con los nombres de atributos y roles que usan las restricciones
OCL01-OCL08. Contacto y Usuario aparecen como tipos de atributo, porque el
diseño conceptual del capítulo 5 es el que los convierte en clases (junto con
Actividad, Grupo, Inscripcion y Actuacion).

Uso: python generadores/gen_modelo_conceptual.py
Salida: Documentation/Docu_Final/Memoria/Latex_Memoria/imagenes/modelo_conceptual.png
"""

import estilo as E
from diagramas_bd import Caja, Rejilla, dibujar_caja, polilinea, etiqueta_extremo

C = {
    "autorizacion": Caja("Autorizacion", ["contacto : Contacto", "estado : EstadoAutorizacion", "validaDesde : Fecha", "validaHasta : Fecha"], 0, 0),
    "alumno": Caja("Alumno", ["identificador : Texto", "nombre : Texto", "fechaNacimiento : Fecha"], 1, 0, destacada=True),
    "incidencia": Caja("Incidencia", ["tipo : TipoIncidencia", "prioridad : Prioridad", "estado : EstadoIncidencia", "responsable : Usuario [0..1]", "actuaciones : Texto [0..*]"], 2, 0),
    "comunicacion": Caja("Comunicacion", ["canal : Canal", "destinatario : Contacto [0..1]", "enviadaEn : FechaHora [0..1]", "acuse : FechaHora [0..1]"], 3, 0),
    "entrega": Caja("EntregaCustodia", ["hora : FechaHora", "resultado : ResultadoEntrega", "receptor : Contacto [0..1]", "responsable : Usuario"], 0, 1),
    "asistencia": Caja("Asistencia", ["estado : EstadoAsistencia", "hora : FechaHora", "autor : Usuario", "motivo : Texto [0..1]"], 1, 1),
    "sesion": Caja("Sesion", ["inicio : FechaHora", "fin : FechaHora", "estado : EstadoSesion", "grupo : Texto"], 2, 1),
}

R = Rejilla(list(C.values()))
alto_extra = -40  # la ruta EntregaCustodia-Sesion cabe en el margen inferior de la rejilla
img, d = E.lienzo(R.ancho, R.alto + alto_extra)

au, al, inc, co = C["autorizacion"], C["alumno"], C["incidencia"], C["comunicacion"]
en, asi, se = C["entrega"], C["asistencia"], C["sesion"]
y0 = R.y_fila[0] + 60
y1 = R.y_fila[1] + 60
bajo1 = R.y_fila[1] + R.alto_fila[1] + 36

# (puntos, multiplicidad en el inicio, multiplicidad en el final)
asoc = [
    ([(au.x + au.w, y0), (al.x, y0)], "0..*", "1"),                                   # Autorizacion - Alumno
    ([(inc.x, y0), (al.x + al.w, y0)], "0..*", "0..1"),                               # Incidencia - Alumno
    ([(co.x, y0), (inc.x + inc.w, y0)], "0..*", "0..1"),                              # Comunicacion - Incidencia
    ([asi.arriba(0.5), al.abajo(0.5)], "0..*", "1"),                                  # Asistencia - Alumno
    ([(asi.x + asi.w, y1), (se.x, y1)], "0..*", "1"),                                 # Asistencia - Sesion
    ([en.arriba(0.75), (en.arriba(0.75)[0], R.hueco_y(0, 0)),
      (al.abajo(0.2)[0], R.hueco_y(0, 0)), al.abajo(0.2)], "0..*", "1"),             # EntregaCustodia - Alumno
    ([en.abajo(0.5), (en.abajo(0.5)[0], bajo1), (se.abajo(0.5)[0], bajo1), se.abajo(0.5)], "0..*", "1"),  # EntregaCustodia - Sesion
    ([inc.abajo(0.5), se.arriba(0.5)], "0..*", "0..1"),                               # Incidencia - Sesion
]

for pts, _, _ in asoc:
    polilinea(d, pts)
for c in C.values():
    dibujar_caja(d, c)
for pts, m1, m2 in asoc:
    etiqueta_extremo(d, pts, m1, en_inicio=True)
    etiqueta_extremo(d, pts, m2, en_inicio=False)

ruta = E.guardar(img, "modelo_conceptual.png")
print(ruta, img.size)
