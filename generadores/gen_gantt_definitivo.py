"""Figura: Gantt de la planificación definitiva (informe de seguimiento).

Muestra, por tarea, los periodos ya realizados (relleno azul) y los
planificados para las semanas restantes (relleno claro), la fecha del informe
y los hitos H1-H6.

Uso: python generadores/gen_gantt_definitivo.py
Salida: Documentation/Docu_Final/Informe_Seguimiento/Latex_Informe/imagenes/gantt_definitivo.png
"""

from datetime import date, timedelta

import estilo as E

SALIDA = E.RAIZ / "Documentation" / "Docu_Final" / "Informe_Seguimiento" / "Latex_Informe" / "imagenes"
INICIO = date(2026, 10, 19)
SEMANAS = 12
HOY = 8 + 2.5 / 7  # miércoles 16/12/2026: semana 9 (índice 8) y dos días y medio

# (código, nombre, [(semana inicial, semana final)], semanas 1..12, ambas incluidas)
TAREAS = [
    ("T1", "Planificación y seguimiento", [(1, 12)]),
    ("T2", "Actores y casos de uso", [(1, 3)]),
    ("T3", "Proceso, requisitos y especificación", [(2, 5)]),
    ("T4", "Criterios, preselección y candidatos", [(3, 6)]),
    ("T5", "Selección del CRM y prueba de concepto", [(5, 7), (11, 11)]),
    ("T6", "Diseño de la base de datos", [(5, 8)]),
    ("T7", "Entorno de desarrollo", [(6, 7)]),
    ("T8", "Inscripciones, actividades y asistencia", [(7, 8)]),
    ("T9", "Custodia, autorizaciones y entregas", [(8, 8)]),
    ("T10", "Incidencias y comunicaciones", [(8, 8)]),
    ("T11", "Diseño de pruebas y datos sintéticos", [(8, 9)]),
    ("T12", "Ejecución de pruebas y correcciones", [(8, 11)]),
    ("T13", "Validación con usuarios", [(11, 11)]),
    ("T14", "Documentación continua", [(1, 12)]),
    ("T15", "Memoria final, anexos y guías", [(5, 12)]),
    ("T16", "Revisión, entrega y defensa", [(12, 12)]),
]
HITOS = [("H1", 3.0), ("H2", 6.15), ("H3", 7.85), ("H4", 10.7), ("H5", 11.15), ("H6", 12.0)]

X0, ANCHO_ETIQ, COL, FILA = 20, 330, 88, 30
Y_SPRINT, Y_SEM, Y0 = 20, 50, 100
ANCHO = X0 + ANCHO_ETIQ + SEMANAS * COL + 40
ALTO = Y0 + len(TAREAS) * FILA + 120

img, d = E.lienzo(ANCHO, ALTO)
f, fn, fp = E.fuente(13), E.fuente(13, negrita=True), E.fuente(11)
xg = X0 + ANCHO_ETIQ


def xs(semana: float) -> float:
    """Coordenada x del inicio de la semana (índice desde 0, admite fracciones)."""
    return xg + semana * COL


def rect(x0, y0, x1, y1, relleno, borde=None, grosor=1):
    d.rectangle([E.px(x0), E.px(y0), E.px(x1), E.px(y1)], fill=relleno,
                outline=borde, width=E.px(grosor) if borde else 0)


# Cabecera: sprints y semanas
for s in range(4):
    rect(xs(3 * s), Y_SPRINT, xs(3 * s + 3), Y_SEM, E.CABECERA, E.LINEA)
    E.texto_centrado(d, (xs(3 * s), Y_SPRINT, xs(3 * s + 3), Y_SEM), f"Sprint {s + 1}", fn)
for w in range(SEMANAS):
    lunes = INICIO + timedelta(weeks=w)
    rect(xs(w), Y_SEM, xs(w + 1), Y0, E.RELLENO, E.LINEA)
    E.texto_centrado(d, (xs(w), Y_SEM + 2, xs(w + 1), Y0 - 2), f"S{w + 1}\n{lunes:%d/%m}", fp)
rect(X0, Y_SPRINT, xg, Y0, E.CABECERA, E.LINEA)
E.texto_centrado(d, (X0, Y_SPRINT, xg, Y0), "Tarea", fn)

# Filas
for i, (cod, nombre, tramos) in enumerate(TAREAS):
    y = Y0 + i * FILA
    if i % 2 == 0:
        rect(X0, y, xs(SEMANAS), y + FILA, (250, 250, 250))
    d.text((E.px(X0 + 8), E.px(y + 7)), f"{cod}  {nombre}", font=f, fill=E.TEXTO)
    for a, b in tramos:
        ini, fin = a - 1, b
        yb0, yb1 = y + 7, y + FILA - 7
        hecho_fin = min(fin, HOY)
        if ini < hecho_fin:
            rect(xs(ini) + 2, yb0, xs(hecho_fin), yb1, E.ACENTO)
        if fin > HOY:
            rect(xs(max(ini, HOY)) + (2 if ini >= HOY else 0), yb0, xs(fin) - 2, yb1, E.ACENTO_SUAVE, E.ACENTO)

# Rejilla vertical y fin de cada sprint
yf = Y0 + len(TAREAS) * FILA
for w in range(SEMANAS + 1):
    grosor = 2 if w % 3 == 0 else 1
    color = E.LINEA if w % 3 == 0 else (200, 200, 200)
    d.line([E.px(xs(w)), E.px(Y0), E.px(xs(w)), E.px(yf)], fill=color, width=E.px(grosor))
d.rectangle([E.px(X0), E.px(Y0), E.px(xs(SEMANAS)), E.px(yf)], outline=E.LINEA, width=E.px(1))

# Fecha del informe
xh = xs(HOY)
for y in range(int(Y0), int(yf + 22), 8):
    d.line([E.px(xh), E.px(y), E.px(xh), E.px(min(y + 4, yf + 22))], fill=(190, 40, 40), width=E.px(2))
d.text((E.px(xh - 52), E.px(yf + 24)), "Hoy (16/12)", font=fp, fill=(190, 40, 40))

# Hitos
yh = yf + 52
d.text((E.px(X0 + 8), E.px(yh - 9)), "Hitos", font=fn, fill=E.TEXTO)
for nombre, sem in HITOS:
    x = xs(sem)
    r = 8
    pts = [(x, yh - r), (x + r, yh), (x, yh + r), (x - r, yh)]
    d.polygon([(E.px(a), E.px(b)) for a, b in pts], fill=E.ACENTO if sem <= HOY else E.FONDO, outline=E.ACENTO)
    d.text((E.px(x - 9), E.px(yh + 11)), nombre, font=fp, fill=E.TEXTO)

# Leyenda
yl = ALTO - 26
lx = X0 + 8
rect(lx, yl, lx + 34, yl + 14, E.ACENTO)
d.text((E.px(lx + 42), E.px(yl - 1)), "Realizado", font=fp, fill=E.TEXTO)
lx += 150
rect(lx, yl, lx + 34, yl + 14, E.ACENTO_SUAVE, E.ACENTO)
d.text((E.px(lx + 42), E.px(yl - 1)), "Planificado (semanas restantes)", font=fp, fill=E.TEXTO)
lx += 300
d.text((E.px(lx), E.px(yl - 1)), "Hito alcanzado: rombo relleno; pendiente: rombo vacío", font=fp, fill=E.TEXTO)

SALIDA.mkdir(parents=True, exist_ok=True)
ruta = SALIDA / "gantt_definitivo.png"
img.save(ruta, dpi=(E.DPI, E.DPI))
print(ruta, img.size)
