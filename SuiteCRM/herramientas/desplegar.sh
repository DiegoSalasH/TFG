#!/usr/bin/env bash
# Copia el paquete generado a WSL, lo instala en SuiteCRM y limpia la caché.
#
# Uso (desde PowerShell, después de «python SuiteCRM/paquete/generar_paquete.py»):
#   wsl -u root -e bash "/mnt/c/.../TFG/SuiteCRM/herramientas/desplegar.sh"

set -euo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ORIGEN="$AQUI/../paquete/build/GestionExtraescolares"
TRABAJO="/tmp/GestionExtraescolares"
RAIZ="/var/www/suitecrm"

if [ ! -f "$ORIGEN/manifest.php" ]; then
  echo "No hay paquete generado: ejecuta antes generar_paquete.py" >&2
  exit 1
fi

# WSL puede estar arrancando: se espera a que SuiteCRM pueda conectarse a MariaDB
source "$AQUI/esperar_bd.sh"
echo "Comprobando la sintaxis PHP"
errores=0
while IFS= read -r -d '' f; do
  if ! salida="$(php -l "$f" 2>&1)"; then
    echo "$salida" >&2
    errores=$((errores + 1))
  fi
done < <(find "$ORIGEN" -name '*.php' -print0)
if [ "$errores" -gt 0 ]; then
  echo "Hay $errores fichero(s) con errores de sintaxis: no se despliega" >&2
  exit 1
fi

rm -rf "$TRABAJO"
cp -r "$ORIGEN" "$TRABAJO"
cp "$AQUI/instalar_paquete.php" /tmp/instalar_paquete.php
chown -R www-data:www-data "$TRABAJO" /tmp/instalar_paquete.php

cd "$RAIZ"
sudo -u www-data php /tmp/instalar_paquete.php "$TRABAJO"
sudo -u www-data php bin/console cache:clear -q
echo "Desplegado"
