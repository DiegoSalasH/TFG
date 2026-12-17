"""Prepara una copia del LaTeX de la memoria que Pandoc pueda convertir a .docx.

Pandoc no reproduce varias cosas de la memoria, y el .docx quedaría con
referencias que no se pueden seguir. Esta copia las resuelve:

  - Numeración: Pandoc no numera los pies de figura y tabla, y numera las
    referencias a su manera (por capítulo). Aquí se toman los números reales
    del .aux que genera LaTeX: se escriben en cada pie («Figura 7.», «Tabla 49.»)
    y en cada \\ref, de modo que el .docx usa los mismos números que el PDF.
  - sidewaysfigure (figuras apaisadas): Pandoc pierde el pie. Pasan a figure.
  - lstlisting: Pandoc pierde el título. El título se escribe delante del código.
  - Anexo: el capítulo se titula «Anexo A» y sus apartados A.1, A.2...
  - Citas: Pandoc deja vacíos los \\cite; se escriben con su número ([49])
    y la bibliografía pasa a una lista numerada.

No modifica los ficheros originales. Lo usa compilar.sh --docx.

Uso: python preparar_docx.py <directorio de salida> <main.aux>
"""

import re
import shutil
import sys
from pathlib import Path

ORIGEN = Path(__file__).resolve().parent


def leer_llaves(texto: str, inicio: int) -> tuple[str, int]:
    """Contenido entre la llave que abre en `inicio` y su pareja, y posición final."""
    nivel = 0
    for i in range(inicio, len(texto)):
        if texto[i] == "{":
            nivel += 1
        elif texto[i] == "}":
            nivel -= 1
            if nivel == 0:
                return texto[inicio + 1:i], i + 1
    raise ValueError("Llaves sin cerrar")


def opcion(opciones: str, nombre: str) -> str:
    i = opciones.find(nombre + "=")
    if i < 0:
        return ""
    j = i + len(nombre) + 1
    if opciones[j] == "{":
        return leer_llaves(opciones, j)[0]
    return re.match(r"[^,\]]*", opciones[j:]).group(0).strip()


def leer_etiquetas(aux: Path) -> tuple[dict[str, str], dict[str, str]]:
    """Etiqueta -> número (\\newlabel) y referencia bibliográfica -> número (\\bibcite)."""
    etiquetas, citas = {}, {}
    for linea in aux.read_text(encoding="utf-8", errors="replace").splitlines():
        m = re.match(r"\\newlabel\{([^}]+)\}\{\{([^}]*)\}", linea)
        if m and not m.group(1).endswith("@cref"):
            etiquetas[m.group(1)] = m.group(2)
        m = re.match(r"\\bibcite\{([^}]+)\}\{([^}]*)\}", linea)
        if m:
            citas[m.group(1)] = m.group(2)
    return etiquetas, citas


def citar(m, citas: dict[str, str]) -> str:
    """\\cite{a,b} -> [1, 2] con los números de la bibliografía del PDF."""
    numeros = [citas.get(k.strip(), k.strip()) for k in m.group(1).split(",")]
    return "[" + ", ".join(numeros) + "]"


def bibliografia(t: str, citas: dict[str, str]) -> str:
    """thebibliography -> capítulo «Bibliografía» con las entradas numeradas."""
    t = re.sub(r"\\begin\{thebibliography\}\{[^}]*\}", r"\\chapter*{Bibliografía}", t)
    t = t.replace("\\end{thebibliography}", "")
    # Dentro de \textnormal{}: suelto, Pandoc toma «[1]» como argumento opcional y se come el corchete
    return re.sub(r"\\bibitem\{([^}]+)\}", lambda m: f"\\par\\noindent\\textnormal{{[{citas.get(m.group(1), '?')}]}} ", t)


def numerar_pies(texto: str, etiquetas: dict[str, str]) -> str:
    """Escribe «Figura N.» o «Tabla N.» al principio de cada pie con etiqueta."""
    salida, pos = [], 0
    for m in re.finditer(r"\\caption(\[[^\]]*\])?\{", texto):
        if m.start() < pos:
            continue
        inicio_llave = m.end() - 1
        contenido, fin = leer_llaves(texto, inicio_llave)
        resto = texto[fin:fin + 120]
        lab = re.match(r"\s*\\label\{([^}]+)\}", resto) or re.search(r"\\label\{([^}]+)\}", contenido)
        prefijo = ""
        if lab:
            etiqueta = lab.group(1)
            tipo = "Figura" if etiqueta.startswith("fig:") else "Tabla" if etiqueta.startswith("tab:") else ""
            if tipo and etiqueta in etiquetas:
                prefijo = f"{tipo} {etiquetas[etiqueta]}. "
        salida.append(texto[pos:m.start()])
        salida.append("\\caption{" + prefijo + contenido + "}")
        pos = fin
    salida.append(texto[pos:])
    return "".join(salida)


def main(destino: Path, aux: Path) -> None:
    if destino.exists():
        shutil.rmtree(destino)
    shutil.copytree(ORIGEN, destino, ignore=shutil.ignore_patterns("*.pdf", "*.docx", "__pycache__"))
    etiquetas, citas = leer_etiquetas(aux)

    ficheros = ([destino / "main.tex", destino / "bibliografia.tex"] + sorted((destino / "capitulos").glob("*.tex"))
                + sorted((destino / "anexos").glob("*.tex")))
    textos = {f: f.read_text(encoding="utf-8") for f in ficheros}

    for f, t in textos.items():
        # Figuras apaisadas -> figuras normales
        # Pandoc no entiende \special: se quita la definición y su uso
        t = re.sub(r"\\newcommand\{\\paginahorizontal\}.*\n", "", t)
        t = t.replace("\\paginahorizontal", "")
        t = t.replace("\\begin{sidewaysfigure}", "\\begin{figure}[H]").replace("\\end{sidewaysfigure}", "\\end{figure}")
        t = t.replace("width=\\textheight,height=0.92\\textwidth,keepaspectratio", "width=\\textwidth")

        # Listados: título delante y código en verbatim (el número sale del .aux)
        def listado(m):
            opciones, codigo = m.group(1), m.group(2)
            # Líneas resaltadas con escapeinside: se deja solo el código
            codigo = re.sub(r"\(\*\\actualizado\{\\ttfamily\\footnotesize (.*?)\}\*\)", lambda e: e.group(1).replace("\\_", "_"), codigo)
            n = etiquetas.get(opcion(opciones, "label"), "")
            return (f"\\noindent\\textbf{{Listado {n}.}} {opcion(opciones, 'caption')}\n\n"
                    f"\\begin{{verbatim}}\n{codigo}\\end{{verbatim}}\n")
        t = re.sub(r"\\begin\{lstlisting\}\[(.*?)\]\n(.*?)\\end\{lstlisting\}", listado, t, flags=re.S)

        # Pies con su número real
        t = numerar_pies(t, etiquetas)

        # Referencias con el número real (figuras, tablas, listados y apartados)
        t = re.sub(r"\\ref\{([^}]+)\}", lambda m: etiquetas.get(m.group(1), m.group(0)), t)

        # Citas y bibliografía con los números del PDF (Pandoc las deja vacías)
        t = re.sub(r"\\cite\{([^}]+)\}", lambda m: citar(m, citas), t)
        if f.name == "bibliografia.tex":
            t = bibliografia(t, citas)

        # Anexo: «Anexo A» y apartados A.1, A.2... sin numeración automática
        if f.parent.name == "anexos":
            # Pandoc no expande entornos propios: el entorno «diccionario» se escribe entero
            t = re.sub(r"\\newenvironment\{diccionario\}.*?\\par\\medskip\}\n", "", t, flags=re.S)
            cabecera = ("\\begin{tabularx}{\\textwidth}{XXXX}\n\\toprule\n"
                        "\\textbf{Columna} & \\textbf{Tipo} & \\textbf{Nulo} & \\textbf{Significado} \\\\\n\\midrule\n")
            t = t.replace("\\begin{diccionario}\n", cabecera)
            t = t.replace("\\end{diccionario}", "\\bottomrule\n\\end{tabularx}")
            letra = "A"
            t = re.sub(r"\\chapter\{([^}]*)\}", lambda m: f"\\chapter*{{Anexo {letra}. {m.group(1)}}}", t, count=1)
            contador = iter(range(1, 1000))
            t = re.sub(r"\\section\{", lambda m: f"\\section*{{{letra}.{next(contador)}. ", t)
        textos[f] = t

    for f, t in textos.items():
        f.write_text(t, encoding="utf-8", newline="\n")
    print(f"Copia para Pandoc en {destino} ({len(etiquetas)} etiquetas del .aux)")


if __name__ == "__main__":
    if len(sys.argv) != 3:
        sys.exit("Uso: python preparar_docx.py <directorio de salida> <main.aux>")
    main(Path(sys.argv[1]), Path(sys.argv[2]))
