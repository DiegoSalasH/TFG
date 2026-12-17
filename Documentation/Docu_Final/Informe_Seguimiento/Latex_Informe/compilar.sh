#!/usr/bin/env bash
# Compila el informe de seguimiento del TFG.
#
# Uso (desde cualquier carpeta, con Git Bash en Windows o con bash en Linux):
#   ./compilar.sh
#
# Salida: Documentation/Docu_Final/Informe_Seguimiento/Informe_Seguimiento_TFG_Diego_Salas.pdf
# Los ficheros auxiliares se generan en un directorio temporal.

set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SALIDA="$(cd "$DIR/.." && pwd)"
NOMBRE="Informe_Seguimiento_TFG_Diego_Salas"

TECTONIC="$(command -v tectonic || true)"
if [ -z "$TECTONIC" ] && [ -n "${LOCALAPPDATA:-}" ]; then
  ALT="$(cygpath -u "$LOCALAPPDATA" 2>/dev/null || echo "$LOCALAPPDATA")/Programs/Tectonic/tectonic.exe"
  [ -x "$ALT" ] && TECTONIC="$ALT"
fi
if [ -z "$TECTONIC" ]; then
  echo "ERROR: no se encuentra Tectonic. Instálalo (https://tectonic-typesetting.github.io)." >&2
  exit 1
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

echo "Compilando el informe con $(basename "$TECTONIC")..."
( cd "$DIR" && "$TECTONIC" --keep-logs --outdir "$TMP" main.tex )
cp "$TMP/main.pdf" "$SALIDA/$NOMBRE.pdf"
echo "PDF: $SALIDA/$NOMBRE.pdf"

if grep -q "There were undefined references" "$TMP/main.log"; then
  echo "AVISO: hay referencias sin resolver (revisa \\ref y \\cite)." >&2
fi
