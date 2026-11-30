"""Figura 3: diagrama de casos de uso del sistema (capítulo 4, especificación).

Actores, casos de uso y actores principal/secundario tomados de la Tabla 24 y de
las fichas CU01-CU07 de la memoria. La especificación no define relaciones
include/extend, así que no se dibujan.

Uso: python generadores/gen_casos_uso.py
Salida: Documentation/Docu_Final/Memoria/Latex_Memoria/imagenes/casos_uso.png
"""

import estilo as E
from diagramas_bd import polilinea

img, d = E.lienzo(1400, 920)
f_cu = E.fuente(17)
f_actor = E.fuente(16, negrita=True)
f_leyenda = E.fuente(15)

# --- Casos de uso (elipses dentro del límite del sistema) ---------------------
CX, RX, RY = 700, 195, 36
casos = [
    ("CU01", "Gestionar ficha y autorizaciones"),
    ("CU02", "Preparar sesión y lista"),
    ("CU03", "Registrar asistencia"),
    ("CU04", "Registrar entrega y custodia"),
    ("CU05", "Gestionar incidencia"),
    ("CU06", "Comunicar incidencia"),
    ("CU07", "Consultar historial autorizado"),
]
cy = {cid: 120 + i * 112 for i, (cid, _) in enumerate(casos)}

# --- Actores --------------------------------------------------------------------
# Coordinación participa en los siete casos: va sola en el centro de la izquierda
# para que su abanico de líneas no cruce las de los demás actores.
actores = {
    "admin": ("Administración", 160, 110),
    "coord": ("Coordinación", 160, 446),
    "direccion": ("Dirección", 160, 800),
    "familia": ("Familia o persona\nautorizada", 1240, 130),
    "monitor": ("Monitor", 1240, 470),
}

# (actor, caso, principal)
asociaciones = [
    ("admin", "CU01", True), ("coord", "CU01", True), ("familia", "CU01", False),
    ("coord", "CU02", True), ("monitor", "CU02", False),
    ("monitor", "CU03", True), ("coord", "CU03", False),
    ("monitor", "CU04", True), ("coord", "CU04", False), ("familia", "CU04", False),
    ("monitor", "CU05", True), ("coord", "CU05", True), ("direccion", "CU05", False),
    ("coord", "CU06", True), ("familia", "CU06", False),
    ("coord", "CU07", True), ("direccion", "CU07", True),
]


def dibujar_actor(nombre, x, y):
    """Monigote UML. El nombre va debajo, salvo en los actores cuyas líneas bajan
    hacia los casos (Familia), donde iría encima de ellas: entonces va arriba."""
    s = E.px
    d.ellipse((s(x - 13), s(y - 62), s(x + 13), s(y - 36)), outline=E.TEXTO, width=s(2), fill=E.FONDO)
    d.line((s(x), s(y - 36), s(x), s(y + 2)), fill=E.TEXTO, width=s(2))
    d.line((s(x - 22), s(y - 24), s(x + 22), s(y - 24)), fill=E.TEXTO, width=s(2))
    d.line((s(x), s(y + 2), s(x - 16), s(y + 30)), fill=E.TEXTO, width=s(2))
    d.line((s(x), s(y + 2), s(x + 16), s(y + 30)), fill=E.TEXTO, width=s(2))
    if nombre.startswith("Familia"):
        E.texto_centrado(d, (x - 110, y - 112, x + 110, y - 66), nombre, f_actor)
    else:
        E.texto_centrado(d, (x - 110, y + 34, x + 110, y + 80), nombre, f_actor)


# Límite del sistema
d.rectangle((E.px(370), E.px(30), E.px(1030), E.px(880)), outline=E.ACENTO, width=E.px(E.GROSOR_LINEA))
E.texto_centrado(d, (370, 36, 1030, 62), "Sistema de gestión de extraescolares (CRM)", E.fuente(17, negrita=True), color=E.ACENTO)

# Asociaciones (debajo de elipses y actores)
# Cada línea llega al extremo lateral de su elipse (izquierdo o derecho según el
# lado del actor): como todas las elipses están alineadas, así ninguna línea
# atraviesa otra elipse.
for actor, caso, principal in asociaciones:
    _, ax, ay = actores[actor]
    izquierda = ax < CX
    ancla = (ax + 30, ay - 20) if izquierda else (ax - 30, ay - 20)
    fin = (CX - RX, cy[caso]) if izquierda else (CX + RX, cy[caso])
    polilinea(d, [ancla, fin], discontinua=not principal)

for cid, nombre in casos:
    y = cy[cid]
    d.ellipse((E.px(CX - RX), E.px(y - RY), E.px(CX + RX), E.px(y + RY)), fill=E.RELLENO, outline=E.LINEA, width=E.px(E.GROSOR_LINEA))
    E.texto_centrado(d, (CX - RX + 20, y - RY + 4, CX + RX - 20, y + RY - 4), f"{cid}. {nombre}", f_cu)

for nombre, x, y in actores.values():
    dibujar_actor(nombre, x, y)

# Leyenda
polilinea(d, [(1090, 840), (1150, 840)])
d.text((E.px(1160), E.px(832)), "actor principal", font=f_leyenda, fill=E.TEXTO)
polilinea(d, [(1090, 870), (1150, 870)], discontinua=True)
d.text((E.px(1160), E.px(862)), "actor secundario", font=f_leyenda, fill=E.TEXTO)

ruta = E.guardar(img, "casos_uso.png")
print(ruta, img.size)
